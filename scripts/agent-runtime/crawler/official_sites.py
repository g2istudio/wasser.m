import os
import json
from pathlib import Path
from urllib.parse import urlparse


def canonical_domain(value: str) -> str:
    parsed = urlparse(value if "://" in value else f"https://{value}")
    host = (parsed.hostname or "").lower().rstrip(".")
    return host[4:] if host.startswith("www.") else host


def load_official_registry(path: str | Path) -> dict[str, dict]:
    payload = json.loads(Path(path).read_text(encoding="utf-8"))
    sites = payload.get("sites", [])
    registry: dict[str, dict] = {}
    for site in sites:
        domain = canonical_domain(str(site.get("domain", "")))
        if not domain or not site.get("brand") or not site.get("evidence_url"):
            raise ValueError("Every official site needs domain, brand, and evidence_url")
        registry[domain] = site
    # Brand websites maintained in the Wasser.Market admin (written by agent_worker.py).
    extra = os.getenv("WASSER_EXTRA_OFFICIAL_SITES")
    if extra and Path(extra).is_file():
        for site in json.loads(Path(extra).read_text(encoding="utf-8")):
            domain = canonical_domain(str(site.get("domain", "")))
            if domain and site.get("brand") and domain not in registry:
                registry[domain] = {"domain": domain, "brand": site["brand"],
                                    "evidence_url": site.get("evidence_url") or f"https://{domain}/"}
    return registry


EUROPEAN_TLDS = {
    "com", "eu", "net", "org", "shop", "store", "de", "at", "ch", "li", "lu", "nl", "be", "fr", "it", "es", "pt",
    "pl", "cz", "sk", "hu", "si", "hr", "dk", "se", "no", "fi", "is", "ie", "uk", "gr", "ro", "bg", "ee", "lv", "lt",
}


def official_site_for_url(url: str, registry: dict[str, dict]) -> dict | None:
    domain = canonical_domain(url)
    if domain in registry:
        return registry[domain]
    # Sub-domains of a registered brand domain (usa.philips.com, water.viomi.com) belong to the brand.
    labels = domain.split(".")
    for start in range(1, len(labels) - 1):
        parent = ".".join(labels[start:])
        if parent in registry and len(labels[start:]) >= 2 and labels[start] not in {"co", "com", "org", "net"}:
            return registry[parent]
    # Sister domain of the same brand: shop.visionaqua.de for vision-aqua.de (distinctive names only).
    # only the registrable label counts (visionaqua in shop.visionaqua.de), never a deeper sub-domain label
    registrable = labels[-3] if len(labels) >= 3 and labels[-2] in {"co", "com", "org", "net"} else (labels[-2] if len(labels) >= 2 else "")
    wanted = {registrable.replace("-", "")} if len(registrable.replace("-", "")) >= 6 else set()
    # a regional shop outside Europe (alb-filter.ae with AED prices) is not the brand's European site
    if labels[-1] not in EUROPEAN_TLDS:
        wanted = set()
    if wanted:
        for registered, site in registry.items():
            token = registered.split(".")[0].replace("-", "")
            if len(token) >= 6 and token in wanted:
                return site
    return None
