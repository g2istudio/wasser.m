"""Standalone WasserMarket Agent CLI. No Codex/OpenAI runtime dependency."""

from __future__ import annotations

import argparse
import asyncio
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import time
from urllib.parse import urlsplit

from crawler.candidate_worker import preflight_url
from crawler.politeness import polite_get
from crawler.discovery import discover_site_product_urls, prioritize_urls
from crawler.official_sites import canonical_domain, load_official_registry, official_site_for_url
from crawler.sitemap import discover_sitemap_product_urls
from companies import collect_contacts, is_non_brand_domain, vet_company
from crawler.worker import process_url, run_batch
from database.repository import ProductRepository
from extractor.publication import assess_publication
from extractor.validation import validate_product
from models.product import ProductRecord, WaterFilterProduct
from provenance import persist_product_facts
from runtime_control import BudgetExceeded, Budgets, RuntimeMeter
from sources.brave_search import BraveSearchProvider, load_local_env
from sources.wasser_market_api import WasserMarketApiClient


ROOT = Path(__file__).resolve().parent
DEFAULT_SITE = ROOT.parents[1] if ROOT.name == "agent-runtime" else Path.cwd()


def budgets_from_args(args) -> Budgets:
    return Budgets(
        max_brave_queries=args.max_brave_queries,
        max_http_requests=args.max_http_requests,
        max_firecrawl_credits=args.max_firecrawl_credits,
        max_gemini_tokens=args.max_gemini_tokens,
        max_products=args.max_products,
        max_runtime_seconds=args.max_runtime,
    )


def brand_token(value: str) -> str:
    return re.sub(r"[^a-z0-9]", "", value.casefold())


def inferred_brand(title: str, domain: str) -> str:
    first = re.split(r"[|–—:\-]", title)[0].strip()
    if 1 < len(first.split()) <= 4 and len(first) <= 50:
        return first
    return domain.removeprefix("www.").split(".")[0].replace("-", " ").title()


async def discover_brands(repository, meter, args) -> dict:
    provider = BraveSearchProvider()
    registry = load_official_registry(str(ROOT / "config" / "official_brand_domains.json"))
    query = args.query or f'{args.category} water filtration systems manufacturer official {args.region}'
    meter.consume("brave", "queries", 1, metadata={"query": query})
    try:
        results = provider.search(query, count=min(args.search_limit, 20), country=args.country, search_lang=args.language)
    except Exception as brave_error:
        # Brave out of credit: Firecrawl search (monthly credits) answers the same query
        from sources.firecrawl_search import FirecrawlSearchProvider
        countries = {"DE": "Germany", "AT": "Austria", "CH": "Switzerland", "FR": "France", "IT": "Italy", "ES": "Spain",
                     "NL": "Netherlands", "BE": "Belgium", "PL": "Poland", "GB": "United Kingdom", "PT": "Portugal"}
        try:
            results = FirecrawlSearchProvider().search(query, limit=min(args.search_limit, 10),
                                                       location=countries.get(str(args.country).upper(), "Germany"))
        except Exception as firecrawl_error:
            raise RuntimeError(f"Search unavailable: Brave {brave_error}; Firecrawl {firecrawl_error}"[:500]) from firecrawl_error
    accepted = []
    seen_domains = set()
    gemini = None
    if getattr(args, "vet", False):
        try:
            from sources.gemini_client import GeminiClient
            gemini = GeminiClient()
        except Exception:
            gemini = None
    for result in results:
        domain = canonical_domain(result.url)
        if not domain or domain in seen_domains or is_non_brand_domain(domain):
            continue
        seen_domains.add(domain)
        official = official_site_for_url(result.url, registry)
        if official:
            name = str(official["brand"]).split(" / ")[0].strip()
        else:
            label = domain.split(".")[0].replace("-", " ")
            if label.casefold().endswith("filter") and len(label) > len("filter") + 3:
                label = label[:-len("filter")]
            name = label.title()
        repository.save_brand_candidate(domain, name, result.url, args.region, result.description)
        repository.enqueue_frontier(result.url, None, "brand", 0, args.max_depth)
        item = {"brand": name, "domain": domain, "url": result.url, "title": getattr(result, "title", "") or "",
                "description": (result.description or "")[:500], "known": bool(official)}
        if not official and getattr(args, "vet", False):
            meter.consume("http", "requests", 1, metadata={"url": f"https://{domain}/", "purpose": "vet"})
            item["vet"] = vet_company(domain, item["title"], item["description"], gemini, known_brand_names())
            if item["vet"].get("brand_name"):
                item["brand"] = item["vet"]["brand_name"][:80]
        accepted.append(item)
    meter.event("BRANDS_DISCOVERED", "brand_discovery", detail={"count": len(accepted), "query": query})
    return {"job_id": meter.job_id, "query": query, "country": args.country, "language": args.language,
            "brands": accepted}


def known_brand_names() -> list[str]:
    """Brand names of the site catalog, used to spot multi-brand shops."""
    names = set()
    for env in ("WASSER_EXTRA_OFFICIAL_SITES",):
        path = os.getenv(env)
        if path and Path(path).is_file():
            try:
                names.update(str(item.get("brand", "")).split(" / ")[0].strip() for item in json.loads(Path(path).read_text(encoding="utf-8")))
            except ValueError:
                pass
    return sorted(n for n in names if n)


def vet_companies(meter, args) -> dict:
    gemini = None
    try:
        from sources.gemini_client import GeminiClient
        gemini = GeminiClient()
    except Exception:
        gemini = None
    known = known_brand_names()
    items = []
    for domain in [d.strip().lower() for d in args.domains.split(",") if d.strip()][:25]:
        if is_non_brand_domain(domain):
            items.append({"domain": domain, "brand": domain, "vet": {"kind": "retailer", "confidence": 0.9, "reason": "marketplace/retailer domain"}})
            continue
        meter.consume("http", "requests", 1, metadata={"url": f"https://{domain}/", "purpose": "vet"})
        vet = vet_company(domain, "", "", gemini, known)
        items.append({"domain": domain, "brand": vet.get("brand_name") or domain, "vet": vet, "revet": True})
    return {"job_id": meter.job_id, "brands": items}


def resolve_redirect_alias(root: str, brand: str) -> str:
    """tappwater.at → tappwater.co: the shop the brand domain redirects to is the brand's official site too."""
    try:
        response = polite_get(root, headers={"User-Agent": "WasserMarketAgent/0.2"}, timeout=20, allow_redirects=True)
    except Exception:
        return root
    final_host = urlsplit(str(response.url)).netloc.lower()
    if not final_host or final_host.removeprefix("www.") == urlsplit(root).netloc.lower().removeprefix("www."):
        return root
    from crawler.official_sites import add_official_alias
    # the brand named on the target page vouches for it (apic → traitementdeleau.fr)
    brand_on_page = bool(brand) and brand.casefold() in (response.text or "")[:200_000].casefold()
    if add_official_alias(final_host, brand, root, trusted=brand_on_page):
        return f"{urlsplit(str(response.url)).scheme}://{final_host}/"
    return root


def _site_has(url: str) -> bool:
    try:
        from crawler.catalog_guard import find_site_product_by_url
        return find_site_product_by_url(url) is not None
    except Exception:  # catalogue not configured (tests): the agent queue alone decides
        return False


async def discover_products(repository, meter, args) -> dict:
    # a batch company comes with its own domain: its sitemap and catalogue need no paid search
    results = []
    if not args.domain:
        query = args.query or f'{args.brand} {args.category} official products models'
        meter.consume("brave", "queries", 1, metadata={"query": query})
        try:
            results = BraveSearchProvider().search(query, count=min(args.search_limit, 20), country=args.country,
                                                   search_lang=args.language)
        except Exception as error:
            raise RuntimeError(f"Search unavailable and no --domain given: {type(error).__name__}: {error}"[:500]) from error
    registry = load_official_registry(str(ROOT / "config" / "official_brand_domains.json"))
    token = brand_token(args.brand)
    roots = []
    for result in results:
        domain = canonical_domain(result.url)
        official = official_site_for_url(result.url, registry)
        if (official and brand_token(official["brand"]) == token) or (token and token in brand_token(domain)):
            root = f"{urlsplit(result.url).scheme or 'https'}://{urlsplit(result.url).netloc}/"
            if root not in roots:
                roots.append(root)
    if args.domain:
        domain = args.domain if "://" in args.domain else "https://" + args.domain
        domain = f"{urlsplit(domain).scheme}://{urlsplit(domain).netloc}/"
        # the company's own domain of a discovery batch is official for its brand (traitementdeleau.fr for APIC)
        from crawler.official_sites import add_official_alias
        add_official_alias(urlsplit(domain).netloc, args.brand, domain, trusted=True)
        if domain in roots:
            roots.remove(domain)
        roots.insert(0, domain)
    products = []
    root_errors = []
    found_total = known_total = 0
    for root in roots[:args.domain_limit]:
        root = resolve_redirect_alias(root, args.brand)
        try:
            meter.consume("http", "requests", 1, metadata={"url": root, "purpose": "sitemap"})
            found = await discover_sitemap_product_urls(root)
            if not found:
                meter.consume("http", "requests", 1, metadata={"url": root, "purpose": "catalog"})
                _, found = await discover_site_product_urls(root, catalog_limit=args.max_depth * 2)
            if not found:
                # no product URLs and no catalogue (eurofontanilla, aquasain): water pages from the sitemap
                from crawler.sitemap import discover_sitemap_pages
                found = await discover_sitemap_pages(root)
        except Exception as error:  # unreachable host, bad certificate, ...: try the next root
            root_errors.append({"root": root, "error": f"{type(error).__name__}: {error}"[:300]})
            continue
        root_host = urlsplit(root).netloc.lower().removeprefix("www.")
        # links to a sister shop of the same name (tappwater.at → tappwater.co) count as the brand's own
        from crawler.official_sites import _name_token, add_official_alias
        accepted_hosts = {root_host}
        for host in {urlsplit(u).netloc.lower().removeprefix("www.") for u in found} - {root_host}:
            if not host.endswith("." + root_host) and _name_token(host) == _name_token(root_host) \
                    and add_official_alias(host, args.brand, root):
                accepted_hosts.add(host)
        from crawler.discovery import language_of, one_language
        try:
            from crawler.catalog_guard import load_site_catalog
            published = [str(p.get("source") or p.get("source_url") or "") for p in load_site_catalog()]
            prefer = [language_of(u) for u in published
                      if urlsplit(u).netloc.lower().removeprefix("www.") in accepted_hosts]  # one entry per card
        except Exception:
            prefer = []
        found = [u for u in one_language(prioritize_urls(found), prefer)
                 if any(urlsplit(u).netloc.lower().removeprefix("www.").endswith(h) for h in accepted_hosts)]
        # spare parts and accessories last, so the systems are crawled first
        accessory = re.compile(r"(?i)/(accessor(y|ies|ios|i)|accessoires|zubeh(oe|ö)r|spare-?parts|ersatzteile|recambios|ricambi|"
                               r"pecas|pecas-de-substituicao|pièces|pieces|onderdelen|consumables|verbrauchsmaterial)(/|$|-)")
        found = sorted(found, key=lambda u: bool(accessory.search(urlsplit(u).path)))
        accepted_for_root = []
        remaining = max(0, args.max_products - len(products))
        known = 0
        # pages already queued or on the site are skipped first: every run moves on to the next pages
        for url in found:
            if remaining <= 0:
                break
            if repository.queue_status(url) is not None or _site_has(url):
                known += 1
                continue
            accepted_for_root.append(url)
            remaining -= 1
            if repository.enqueue_frontier(url, root, "product", 1, args.max_depth):
                products.append(url)
        found_total += len(found)
        known_total += known
        repository.enqueue_urls(accepted_for_root, root, provider="brave")
    meter.event("PRODUCT_URLS_DISCOVERED", "product_discovery", detail={"brand": args.brand, "count": len(products)})
    return {"job_id": meter.job_id, "brand": args.brand, "product_urls": len(products), "roots": roots,
            "root_errors": root_errors, "found": found_total, "already_known": known_total,
            "left": max(0, found_total - known_total - len(products))}


async def process_model(repository, meter, args) -> dict:
    url = args.url
    if not url:
        query = f'"{args.brand}" "{args.model}" official product'
        meter.consume("brave", "queries", 1, metadata={"query": query})
        results = BraveSearchProvider().search(query, count=min(args.search_limit, 20), country=args.country, search_lang=args.language)
        registry = load_official_registry(str(ROOT / "config" / "official_brand_domains.json"))
        token = brand_token(args.brand)
        for result in results:
            official = official_site_for_url(result.url, registry)
            if (official and brand_token(official["brand"]) == token) or token in brand_token(canonical_domain(result.url)):
                url = result.url
                break
    if not url:
        raise RuntimeError(f"No official product URL found for {args.brand} {args.model}")
    repository.enqueue_urls([url], url, provider="brave")
    result = await process_url(
        repository,
        url,
        meter=meter,
        force=args.force,
        expected_brand=args.brand,
        expected_model=args.model,
    )
    return {"job_id": meter.job_id, "result": result.__dict__, "usage": repository.usage_totals(meter.job_id)}


async def process_direct_url(repository, meter, args) -> dict:
    """Process one official product URL while allowing identity auto-detection."""
    repository.enqueue_urls([args.url], args.url, provider="panel")
    result = await process_url(
        repository,
        args.url,
        meter=meter,
        force=args.force,
        expected_brand=args.brand or None,
        expected_model=args.model or None,
    )
    return {"job_id": meter.job_id, "result": result.__dict__, "usage": repository.usage_totals(meter.job_id)}


async def process_pending(repository, meter, args) -> dict:
    if args.command == "resume":
        results = []
        for url in repository.resumable_urls(min(args.limit, args.max_products)):
            meter.consume("pipeline", "products", 1)
            results.append(await process_url(repository, url, meter=meter, force=args.force))
            repository.update_job(meter.job_id, "RUNNING", url)
    else:
        # Classify discovered URLs (system vs. cartridge/accessory, duplicates) first.
        preflight = []
        requeued = repository.requeue_rate_limited()
        queued = repository.queued_urls(limit=max(args.limit * 20, 200), domain=getattr(args, "domain", None))
        candidates = prioritize_urls(queued)
        # URLs that are never products (datasheets, policies, files) must leave the queue, otherwise
        # "remaining" never reaches zero and follow-up jobs run idle (Burkhalter datenblaetter_*).
        for url in set(queued) - set(candidates):
            repository.update_queue_status(url, "SKIPPED", "Not a product path")
        throttled: set[str] = set()
        for url in candidates[: max(args.limit * 3, 20)]:
            host = urlsplit(url).netloc
            if host in throttled:
                continue  # stay QUEUED for the next run
            meter.consume("http", "requests", 1, metadata={"url": url, "purpose": "preflight"})
            try:
                result = preflight_url(repository, url, str(ROOT / "config" / "official_brand_domains.json"))
            except Exception as error:  # one bad URL must not stop the job
                repository.update_queue_status(url, "ERROR", f"{type(error).__name__}: {error}"[:500])
                preflight.append({"url": url, "status": "ERROR", "detail": str(error)[:300]})
                continue
            if result.status == "DEFERRED":
                throttled.add(host)
            preflight.append(result.__dict__)
        if requeued:
            meter.event("RATE_LIMITED_REQUEUED", "preflight", detail={"count": requeued})
        domain = getattr(args, "domain", None)
        results = await run_batch(repository, min(args.limit, args.max_products), meter=meter, force=args.force, domain=domain)
        return {"job_id": meter.job_id, "preflight": preflight, "results": [item.__dict__ for item in results],
                "remaining": repository.pending_count(domain),
                "usage": repository.usage_totals(meter.job_id)}
    return {"job_id": meter.job_id, "results": [item.__dict__ for item in results],
            "usage": repository.usage_totals(meter.job_id)}


def read_documents(repository, meter, args) -> dict:
    """Read the manufacturers' PDFs (brochures, data sheets, manuals) for products the site names.

    The site keeps the state: it lists products without a check and stores documents and facts next to
    the card, so prices, names and hand-made corrections are never touched."""
    from crawler.page_collector import _decode_html
    from crawler.politeness import polite_get
    from extractor.documents import USER_AGENT, collect_documents

    client = WasserMarketApiClient()
    targets = client.post_json("/agent/jobs/documents", {"limit": args.limit, "slug": args.slug or None}).get("targets", [])
    results = []
    # stop well before the worker's time limit: unfinished products come back in the next job
    deadline = time.monotonic() + float(os.getenv("WASSER_DOCUMENTS_SECONDS", "900"))
    for target in targets:
        if time.monotonic() > deadline:
            break
        url, error, documents = target["source_url"], None, []

        def count(requested: str) -> None:
            meter.consume("http", "requests", 1, metadata={"url": requested, "purpose": "official_document"})

        try:
            snapshot = repository.latest_snapshot(url)
            html = str((snapshot or {}).get("raw_content") or "")
            if "<a" not in html.casefold():
                count(url)
                response = polite_get(url, retries=1, headers={"User-Agent": USER_AGENT}, timeout=30)
                response.raise_for_status()
                html = _decode_html(response)[:3_000_000]
            documents = collect_documents(html, url, target["model"], target.get("brand") or "", request_hook=count)
        except BudgetExceeded:
            break
        except Exception as problem:  # one bad page must not stop the job
            error = f"{type(problem).__name__}: {problem}"[:300]
        item = {"product_id": target["id"], "slug": target["slug"], "documents": len(documents),
                "facts": sum(len(d["facts"]) for d in documents), "error": error}
        if args.dry_run:
            item["found"] = documents
        else:
            try:
                client.post_json("/imports/documents", {"product_id": target["id"], "documents": documents, "error": error})
            except Exception as problem:
                item["error"] = f"{type(problem).__name__}: {problem}"[:300]
        results.append(item)
    return {"job_id": meter.job_id, "checked": len(results), "with_documents": sum(1 for r in results if r["documents"]),
            "documents": sum(r["documents"] for r in results), "facts": sum(r["facts"] for r in results), "results": results}


def reprocess(repository, meter, args) -> dict:
    results = []
    for row in repository.product_rows(args.brand)[:args.max_products]:
        product = WaterFilterProduct.model_validate_json(row["product_json"])
        snapshot = repository.latest_snapshot(row["source_url"])
        if not snapshot:
            results.append({"brand": row["brand"], "model": row["model"], "status": "NO_SNAPSHOT"})
            continue
        product.schema_version = args.schema_version
        product_id = repository.upsert_canonical_product(row["brand"], row["model"], taxonomy=product.taxonomy,
                                                         status=row["quality_status"], schema_version=args.schema_version)
        facts = persist_product_facts(repository, product_id, product, "reprocess")
        # Some commerce servers replace the multiplication sign in visible
        # dimension text with U+FFFD while the structured value remains intact.
        # Repair only the unambiguous numeric separator for evidence matching.
        evidence_text = re.sub(
            r"(?<=\d)\s*\N{REPLACEMENT CHARACTER}\s*(?=\d)",
            " × ",
            snapshot["normalized_content"],
        )
        report = validate_product(product, evidence_text, row["source_url"])
        publication = assess_publication(product)
        status = (
            "PUBLISH_READY"
            if report.valid and publication.ready and product.taxonomy != "UNKNOWN/NEW_TYPE"
            and not bool(row.get("source_conflict"))
            else "NEEDS_REVIEW"
        )
        repository.upsert_canonical_product(row["brand"], row["model"], taxonomy=product.taxonomy,
                                             status=status, schema_version=args.schema_version)
        repository.save(ProductRecord(
            product=product,
            status=status,
            needs_review=status == "NEEDS_REVIEW",
            source_conflict=bool(row.get("source_conflict")),
        ))
        meter.consume("pipeline", "products", 1, product_id)
        meter.event("PRODUCT_REPROCESSED", "reprocess", product_id,
                    {"schema_version": args.schema_version, "facts": facts, "status": status})
        results.append({"brand": row["brand"], "model": row["model"], "status": status, "facts": facts})
    return {"job_id": meter.job_id, "results": results}


def publish(args) -> dict:
    repository = ProductRepository(args.db)
    if bool(args.brand) != bool(args.model):
        raise RuntimeError("Targeted publication requires both --brand and --model")
    eligible = [
        row for row in repository.product_rows()
        if row["status"] == args.status and row["quality_status"] == args.status
    ]
    if args.brand and args.model:
        eligible = [
            row for row in eligible
            if row["brand"].casefold() == args.brand.casefold()
            and row["model"].casefold() == args.model.casefold()
        ]
        if len(eligible) != 1:
            raise RuntimeError(
                f"Expected exactly one PUBLISH_READY target for {args.brand} {args.model}; found {len(eligible)}"
            )
    targeted = bool(args.brand and args.model)

    if args.transport == "api" or args.transport == "auto" and os.getenv("WASSER_MARKET_API_URL"):
        from sources.wasser_market_api import content_hash
        client = WasserMarketApiClient()
        sent = repository.sent_card_hashes()
        # only new or changed cards, so the limit never keeps sending the same first rows
        pending = []
        for row in eligible:
            payload = json.loads(row["product_json"])
            product_id = payload.get("canonical_product_id") or f"{row['brand']}:{row['model']}"
            digest = content_hash(payload)
            if targeted or sent.get(product_id) != digest:
                pending.append((row, payload, product_id, digest))
        total_pending = len(pending)
        if not targeted:
            pending = pending[:args.limit]
        published = []
        for row, payload, product_id, digest in pending:
            version = payload.get("schema_version") or "1"
            if not args.apply:
                published.append({"canonical_product_id": product_id, "response": {"dry_run": True}})
                continue
            try:
                response = client.import_product(payload, product_id, version)
                repository.mark_card_sent(product_id, digest)
                published.append({"canonical_product_id": product_id, "response": response})
            except Exception as error:  # one card must not stop the others
                published.append({"canonical_product_id": product_id, "error": f"{type(error).__name__}: {error}"[:300]})
        filters = []
        if args.apply:
            if getattr(args, "retry_filters", False):
                repository.retry_filter_offers()
            for offer in repository.new_filter_offers(100):
                if offer.get("model_number") is not None:
                    offer["model_number"] = str(offer["model_number"])
                try:
                    response = client.post_json("/imports/filters", offer)
                    repository.mark_filter_offer(offer["url"], "SENT")
                    filters.append({"url": offer["url"], "matched": response.get("matched_products")})
                except Exception as error:
                    repository.mark_filter_offer(offer["url"], "ERROR")
                    filters.append({"url": offer["url"], "error": str(error)[:200]})
        failed = sum(1 for item in published if item.get("error"))
        return {"transport": "api", "mode": "apply" if args.apply else "dry-run", "products": published,
                "filters": filters, "failed": failed,
                "unsent": total_pending - (len(published) - failed if args.apply else 0)}

    if not targeted:
        eligible = eligible[:args.limit]
    script = args.site / "scripts" / "agent-auto-publish.ps1"
    command = ["powershell.exe", "-NoProfile", "-ExecutionPolicy", "Bypass", "-File", str(script),
               "-Database", str(args.db), "-Limit", str(args.limit)]
    if args.brand and args.model:
        command.extend(["-ProductId", str(eligible[0]["id"])])
    if not args.apply:
        command.append("-DryRun")
    completed = subprocess.run(command, cwd=args.site, text=True, capture_output=True)
    if completed.returncode:
        details = "\n".join(part.strip() for part in (completed.stdout[-3000:], completed.stderr[-3000:]) if part.strip())
        raise RuntimeError(details or "Publication command failed")
    return {"transport": "git", "mode": "apply" if args.apply else "dry-run", "output": completed.stdout[-4000:]}


def add_budget_args(parser):
    parser.add_argument("--max-brave-queries", type=int, default=10)
    parser.add_argument("--max-http-requests", type=int, default=100)
    parser.add_argument("--max-firecrawl-credits", type=int, default=20)
    parser.add_argument("--max-gemini-tokens", type=int, default=50_000)
    parser.add_argument("--max-products", type=int, default=100)
    parser.add_argument("--max-runtime", type=int, default=1800)


def parser() -> argparse.ArgumentParser:
    root = argparse.ArgumentParser(prog="wasser-agent")
    root.add_argument("--db", default=str(ROOT / "data" / "wasser_market.db"))
    root.add_argument("--site", type=Path, default=DEFAULT_SITE)
    root.add_argument("--allow-gemini", action=argparse.BooleanOptionalAction, default=True)
    sub = root.add_subparsers(dest="command", required=True)

    brands = sub.add_parser("discover-brands")
    brands.add_argument("--region", default="germany")
    brands.add_argument("--category", default="drinking water filtration")
    brands.add_argument("--query")
    brands.add_argument("--country", default="DE")
    brands.add_argument("--language", default="de")
    brands.add_argument("--search-limit", type=int, default=20)
    brands.add_argument("--max-depth", type=int, default=2)
    brands.add_argument("--vet", action="store_true", help="classify each new domain (manufacturer/brand vs. shop)")

    vet = sub.add_parser("vet-companies")
    vet.add_argument("--domains", required=True, help="comma-separated domains to classify again")

    contacts = sub.add_parser("contacts")
    contacts.add_argument("--domain", required=True)

    discover = sub.add_parser("discover")
    discover.add_argument("--brand", required=True)
    discover.add_argument("--category", default="reverse-osmosis")
    discover.add_argument("--query")
    discover.add_argument("--domain")
    discover.add_argument("--country", default="DE")
    discover.add_argument("--language", default="de")
    discover.add_argument("--search-limit", type=int, default=20)
    discover.add_argument("--domain-limit", type=int, default=2)
    discover.add_argument("--max-depth", type=int, default=3)

    process = sub.add_parser("process")
    process.add_argument("--brand", required=True)
    process.add_argument("--model", required=True)
    process.add_argument("--url")
    process.add_argument("--country", default="DE")
    process.add_argument("--language", default="de")
    process.add_argument("--search-limit", type=int, default=10)
    process.add_argument("--force", action="store_true")

    direct = sub.add_parser("process-url")
    direct.add_argument("--url", required=True)
    direct.add_argument("--brand")
    direct.add_argument("--model")
    direct.add_argument("--force", action="store_true")

    documents = sub.add_parser("documents")
    documents.add_argument("--limit", type=int, default=20)
    documents.add_argument("--slug", help="only this product, also when it was checked before")
    documents.add_argument("--dry-run", action="store_true", help="show what would be stored, send nothing")

    pending = sub.add_parser("process-pending")
    pending.add_argument("--limit", type=int, default=10)
    pending.add_argument("--domain", help="only URLs of this site (the brand of the current job)")
    pending.add_argument("--force", action="store_true")

    resume = sub.add_parser("resume")
    resume.add_argument("--limit", type=int, default=10)
    resume.add_argument("--force", action="store_true")

    again = sub.add_parser("reprocess")
    again.add_argument("--schema-version", required=True)
    again.add_argument("--brand")

    validate = sub.add_parser("validate")
    validate.add_argument("--pending", action="store_true")

    pub = sub.add_parser("publish")
    pub.add_argument("--status", choices=["PUBLISH_READY"], default="PUBLISH_READY")
    pub.add_argument("--limit", type=int, default=10)
    pub.add_argument("--retry-filters", action="store_true", help="send filter offers in ERROR state again")
    pub.add_argument("--brand")
    pub.add_argument("--model")
    pub.add_argument("--apply", action="store_true")
    pub.add_argument("--transport", choices=["auto", "api", "git"], default="auto")

    costs = sub.add_parser("costs")
    costs.add_argument("--job-id")
    costs.add_argument("--product-id")

    for item in (brands, discover, process, direct, pending, resume, again, validate, vet, contacts, documents):
        add_budget_args(item)
    return root


async def run(args) -> dict:
    env_file = Path(os.getenv("WASSER_AGENT_ENV_FILE", str(ROOT / ".env")))
    load_local_env(env_file)
    os.environ["WASSER_ALLOW_AI"] = "true" if args.allow_gemini else "false"
    os.environ["WASSER_AI_PROVIDER"] = "gemini"
    os.environ.setdefault("WASSER_AI_FALLBACK_LOCAL", "false")
    repository = ProductRepository(args.db)
    if args.command == "costs":
        return {"usage": repository.usage_totals(args.job_id, args.product_id)}
    if args.command == "publish":
        job_id = repository.start_job("publish", {key: str(value) for key, value in vars(args).items()}, {})
        try:
            result = publish(args)
            repository.audit(job_id, None, "PUBLICATION_FINISHED", "publish", result)
            repository.update_job(job_id, "COMPLETED", "publish")
            return {"job_id": job_id, **result}
        except Exception:
            repository.update_job(job_id, "FAILED", "publish")
            raise

    budgets = budgets_from_args(args)
    kind = "process-pending" if args.command == "resume" else args.command
    parameters = {key: str(value) if isinstance(value, Path) else value for key, value in vars(args).items()}
    job_id = repository.start_job(kind, parameters, budgets.to_dict())
    meter = RuntimeMeter(repository, job_id, budgets)
    try:
        if args.command == "discover-brands":
            result = await discover_brands(repository, meter, args)
        elif args.command == "discover":
            result = await discover_products(repository, meter, args)
        elif args.command == "process":
            result = await process_model(repository, meter, args)
        elif args.command == "process-url":
            result = await process_direct_url(repository, meter, args)
        elif args.command in {"process-pending", "resume"}:
            result = await process_pending(repository, meter, args)
        elif args.command == "vet-companies":
            result = vet_companies(meter, args)
        elif args.command == "contacts":
            gemini = None
            try:
                from sources.gemini_client import GeminiClient
                gemini = GeminiClient()
            except Exception:
                gemini = None
            meter.consume("http", "requests", 6, metadata={"url": args.domain, "purpose": "contacts"})
            result = {"job_id": job_id, **collect_contacts(args.domain, gemini)}
        elif args.command == "documents":
            result = read_documents(repository, meter, args)
        elif args.command == "reprocess":
            result = reprocess(repository, meter, args)
        elif args.command == "validate":
            args.schema_version = "current"
            args.brand = None
            result = reprocess(repository, meter, args)
        else:
            raise RuntimeError(f"Unsupported command: {args.command}")
        repository.update_job(job_id, "COMPLETED", args.command)
        return result
    except BudgetExceeded as error:
        repository.update_job(job_id, "BUDGET_STOPPED", args.command)
        return {"job_id": job_id, "status": "BUDGET_STOPPED", "reason": str(error),
                "usage": repository.usage_totals(job_id)}
    except Exception:
        repository.update_job(job_id, "FAILED", args.command)
        raise


def main() -> int:
    args = parser().parse_args()
    try:
        print(json.dumps(asyncio.run(run(args)), ensure_ascii=False, indent=2, default=str))
        return 0
    except Exception as error:
        print(json.dumps({"status": "ERROR", "error": f"{type(error).__name__}: {error}"}, ensure_ascii=False))
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
