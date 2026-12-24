"""Long-running worker: takes crawl jobs from Wasser.Market and runs the agent.

Jobs are queued by the site (admin "Quellen" + schedule). For each job the
worker refreshes the site catalog (duplicate guard), runs the agent command,
publishes ready cards through the signed import API and reports the result.
Changes to published products arrive in the admin as drafts with a diff.
"""

from __future__ import annotations

import json
import os
import subprocess
import threading
import sys
import time
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import urlopen

from sources.wasser_market_api import WasserMarketApiClient

ROOT = Path(__file__).resolve().parent
ALLOWED = {"discover", "discover-brands", "process", "process-url", "process-pending", "contacts", "vet-companies", "documents"}
POLL_SECONDS = int(os.getenv("WASSER_WORKER_POLL", "60"))
JOB_TIMEOUT = int(os.getenv("WASSER_WORKER_JOB_TIMEOUT", str(2 * 3600)))


def refresh_catalog(client: WasserMarketApiClient) -> None:
    with CATALOG_LOCK:
        _refresh_catalog(client)


def _fetch_json(url: str, waits: tuple[int, ...] = (5, 10, 20, 40, 60, 60, 60, 60)):
    """The site restarts during a deploy: retry a refused or reset connection for about five minutes."""
    for wait in (*waits, None):
        try:
            with urlopen(url, timeout=60) as response:
                return json.load(response)
        except OSError as error:  # URLError, HTTPError, ConnectionResetError, timeouts
            if wait is None or (isinstance(error, HTTPError) and error.code < 500):
                raise
            time.sleep(wait)


def _refresh_catalog(client: WasserMarketApiClient) -> None:
    site = client.base_url.removesuffix("/api")
    target = Path(os.getenv("WASSER_MARKET_PRODUCTS_JSON", str(ROOT / "data" / "products.json")))
    target.parent.mkdir(parents=True, exist_ok=True)
    data = _fetch_json(f"{site}/data/products.json")
    if not isinstance(data, list):
        raise RuntimeError("site catalog is not a list")
    _write_atomic(target, json.dumps(data, ensure_ascii=False))
    os.environ["WASSER_MARKET_PRODUCTS_JSON"] = str(target)
    try:
        # Signed list: public brands plus companies of the current discovery batch (hidden on the site).
        brands = client.post_json("/agent/jobs/sites", {}).get("sites", [])
    except Exception:
        brands = _fetch_json(f"{site}/data/brands.json")
    sites = [{"domain": b["website"], "brand": b["name"], "evidence_url": f"{site}/brands/{b.get('slug', '')}"}
             for b in brands if isinstance(b, dict) and b.get("website") and b.get("name")]
    official = target.parent / "official_sites.json"
    _write_atomic(official, json.dumps(sites, ensure_ascii=False))
    os.environ["WASSER_EXTRA_OFFICIAL_SITES"] = str(official)


# Per-command limits: one hung page or AI call must not hold the queue for hours.
COMMAND_TIMEOUTS = {
    "contacts": int(os.getenv("WASSER_TIMEOUT_CONTACTS", "600")),
    "vet-companies": int(os.getenv("WASSER_TIMEOUT_VET", "900")),
    "documents": int(os.getenv("WASSER_TIMEOUT_DOCUMENTS", "1500")),
    "discover-brands": int(os.getenv("WASSER_TIMEOUT_DISCOVER_BRANDS", "900")),
    "discover": int(os.getenv("WASSER_TIMEOUT_DISCOVER", "1500")),
    "process-pending": int(os.getenv("WASSER_TIMEOUT_PROCESS", "1500")),
    "publish": int(os.getenv("WASSER_TIMEOUT_PUBLISH", "600")),
}
CATALOG_LOCK = threading.Lock()
# one publish at a time: parallel threads would send the same new PUBLISH_READY card twice
PUBLISH_LOCK = threading.Lock()


def _write_atomic(path: Path, text: str) -> None:
    """Readers in other threads' agent processes never see a half-written file."""
    tmp = path.with_name(f".{path.name}.{threading.get_ident()}.tmp")
    tmp.write_text(text, encoding="utf-8")
    os.replace(tmp, path)


def run_agent(args: list[str]) -> tuple[int, str]:
    timeout = min(COMMAND_TIMEOUTS.get(args[0] if args else "", JOB_TIMEOUT), JOB_TIMEOUT)
    try:
        proc = subprocess.run([sys.executable, str(ROOT / "wasser_agent.py"), *args], cwd=ROOT,
                              capture_output=True, text=True, timeout=timeout)
    except subprocess.TimeoutExpired as error:
        out = error.stdout.decode() if isinstance(error.stdout, bytes) else (error.stdout or "")
        return 124, f"{out}\nTimeout after {timeout} s: {' '.join(args[:3])}"
    return proc.returncode, (proc.stdout + ("\n" + proc.stderr if proc.stderr else ""))


def handle(client: WasserMarketApiClient, job: dict) -> None:
    command = [str(part) for part in job.get("command") or []]
    log: list[str] = []
    status, stats = "done", {}

    def parsed(out: str) -> dict:
        try:
            value = json.loads(out[out.index("{"):])
            return value if isinstance(value, dict) else {}
        except ValueError:
            return {}

    try:
        if not command or command[0] not in ALLOWED:
            raise RuntimeError(f"command not allowed: {command[:1]}")
        refresh_catalog(client)
        code, out = run_agent(command)
        log.append(f"$ {' '.join(command)}\n{out}")
        first = parsed(out)
        stats["discovered"] = first.get("product_urls")
        for key in ("found", "already_known", "left"):  # "found N, crawled M": the cut-off shows in the admin
            if key in first:
                stats[key] = first[key]
        if command[0] in {"discover-brands", "vet-companies"}:
            stats["brands"] = first.get("brands", [])[:40]
            stats["query"] = first.get("query")
            stats["country"] = first.get("country")
        if command[0] == "documents":
            stats.update({key: first[key] for key in ("checked", "with_documents", "documents", "facts") if key in first})
        if command[0] == "contacts":
            stats["contacts"] = first.get("contacts", [])
            stats["pages"] = first.get("pages", [])
        if parsed(out).get("root_errors"):
            stats["root_errors"] = parsed(out)["root_errors"]
        if code == 0 and command[0] in {"discover", "process-pending"}:
            if command[0] != "process-pending":
                # Discovery only queues product URLs; classify and extract them before publishing.
                limit = os.getenv("WASSER_WORKER_PROCESS_LIMIT", "10")
                extra = []
                if "--domain" in command:
                    extra = ["--domain", command[command.index("--domain") + 1]]
                code, out = run_agent(["process-pending", "--limit", limit, *extra])
                log.append(f"$ process-pending --limit {limit}\n{out}")
            result = parsed(out)
            pre = [item.get("status") for item in result.get("preflight", [])]
            stats["preflight"] = {s: pre.count(s) for s in sorted(set(pre))}
            stats["processed"] = len(result.get("results", []))
            if "remaining" in result:
                stats["remaining"] = result["remaining"]
            if code == 0 and len(pre) >= 3 and not stats["processed"] and pre.count("ERROR") == len(pre):
                code = 1
                log.append("All candidate pages failed in preflight.")
        if code != 0:
            status = "failed"
        else:
            with PUBLISH_LOCK:
                code, out = run_agent(["publish", "--apply", "--transport", "api", "--limit", "50"])
            log.append(f"$ publish --apply --transport api\n{out}")
            published = parsed(out)
            items = published.get("products", []) or []
            responses = [(i.get("response") or {}) if isinstance(i, dict) else {} for i in items]
            fresh = [r for r in responses if not r.get("replayed")]
            stats["published"] = len(fresh)
            stats["created"] = sum(1 for r in fresh if r.get("action") == "created")
            stats["updated"] = sum(1 for r in fresh if r.get("action") == "updated")
            stats["replayed"] = len(responses) - len(fresh)
            stats["publish"] = {k: v for k, v in published.items() if k != "products"}
            if code != 0:
                status = "failed"
    except Exception as error:  # report everything back to the admin
        status = "failed"
        log.append(f"{type(error).__name__}: {error}")
    text = "\n\n".join(log)[-150000:]
    client.post_json(f"agent/jobs/{job['id']}/report",
                     {"status": status, "log": text, "stats": stats if isinstance(stats, dict) else {}},
                     idempotency_key=f"report-{job['id']}")
    print(f"job {job['id']}: {status}", flush=True)


def worker_loop(client: WasserMarketApiClient, once: bool, max_jobs: int, name: str) -> None:
    done = 0
    while True:
        if max_jobs and done >= max_jobs:
            return
        try:
            job = client.post_json("agent/jobs/claim", {}).get("job")
        except Exception as error:
            print(f"[{name}] claim failed: {error}", flush=True)
            job = None
        if job:
            try:
                handle(client, job)
            except Exception as error:  # a failed report must not kill the thread
                print(f"[{name}] job {job.get('id')} crashed: {error}", flush=True)
            done += 1
            continue
        if once:
            return
        time.sleep(POLL_SECONDS)


def main() -> int:
    client = WasserMarketApiClient()
    once = "--once" in sys.argv
    max_jobs = int(sys.argv[sys.argv.index("--max-jobs") + 1]) if "--max-jobs" in sys.argv else 0
    # Several companies at once (different domains: the site never hands out two jobs of one source).
    concurrency = max(1, int(os.getenv("WASSER_WORKER_CONCURRENCY", "1")))
    if concurrency == 1:
        worker_loop(client, once, max_jobs, "w1")
        return 0
    threads = [threading.Thread(target=worker_loop, args=(WasserMarketApiClient(), once, max_jobs, f"w{i + 1}"), daemon=True)
               for i in range(concurrency)]
    for index, thread in enumerate(threads):
        thread.start()
        time.sleep(2 * index)  # stagger the first claims
    for thread in threads:
        thread.join()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
