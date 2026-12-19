"""European company discovery: vet search hits as manufacturers/brands and read published business contacts.

Only contacts the company itself publishes on its own website (Impressum, contact, press, B2B pages)
are collected. They are stored in the Wasser.Market admin only and never shown on the site.
"""
from __future__ import annotations

import json
import re
from html import unescape
from urllib.parse import urljoin, urlsplit

from crawler.politeness import polite_get

USER_AGENT = "Mozilla/5.0 (compatible; WasserMarketBot/1.0; +https://wasser.market)"

# Marketplaces, retailers, media and platforms are never brand candidates.
NON_BRAND_DOMAINS = (
    "amazon.", "ebay.", "walmart.", "alibaba.", "aliexpress.", "idealo.", "otto.", "kaufland.", "manomano.",
    "obi.", "hornbach.", "bauhaus.", "toom.", "mediamarkt.", "saturn.", "conrad.", "galaxus.", "digitec.",
    "cdiscount.", "leroymerlin.", "castorama.", "bol.com", "allegro.", "fnac.", "darty.", "boulanger.",
    "elcorteingles.", "coolblue.", "zalando.", "real.de", "check24.", "billiger.", "geizhals.", "pricerunner.",
    "wikipedia.", "youtube.", "facebook.", "instagram.", "linkedin.", "reddit.", "pinterest.", "tiktok.",
    "test.de", "chip.de", "stern.de", "spiegel.de", "focus.de", "faz.net", "welt.de", "bild.de", "t-online.",
    "computerbild.", "techradar.", "which.co.uk", "quechoisir.", "altroconsumo.", "ocu.org", "consumentenbond.",
    "europages.", "kompass.", "wlw.de", "yelp.", "trustpilot.", "google.", "bing.", "apple.com", "medium.com",
)

COMPANY_SCHEMA = {
    "type": "object",
    "properties": {
        "kind": {"type": "string", "enum": ["manufacturer", "brand", "retailer", "installer", "media", "other"]},
        "sells_own_water_treatment_systems": {"type": "boolean"},
        "company_name": {"type": "string"},
        "brand_name": {"type": "string"},
        "country": {"type": "string"},
        "product_types": {"type": "array", "items": {"type": "string"}},
        "confidence": {"type": "number"},
        "reason": {"type": "string"},
    },
    "required": ["kind", "sells_own_water_treatment_systems", "brand_name", "confidence"],
}

CONTACT_SCHEMA = {
    "type": "object",
    "properties": {
        "company_name": {"type": "string"},
        "contacts": {
            "type": "array",
            "items": {
                "type": "object",
                "properties": {
                    "name": {"type": "string"},
                    "role": {"type": "string"},
                    "email": {"type": "string"},
                    "phone": {"type": "string"},
                    "kind": {"type": "string", "enum": ["general", "sales", "b2b", "press", "support", "management", "other"]},
                },
            },
        },
    },
    "required": ["contacts"],
}

CONTACT_PATHS = ("/impressum", "/imprint", "/kontakt", "/contact", "/contact-us", "/pages/contact", "/pages/impressum",
                 "/presse", "/press", "/haendler", "/partner", "/b2b", "/mentions-legales", "/note-legali",
                 "/aviso-legal", "/colofon", "/legal-notice", "/about-us", "/ueber-uns", "/")

EMAIL_RE = re.compile(r"[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}", re.I)
PHONE_RE = re.compile(r"(?:\+|00)\d{2}[\s\d()/.\-]{6,18}\d")
JUNK_EMAIL = re.compile(r"\.(png|jpe?g|gif|webp|svg)$|noreply|no-reply|example\.|sentry|wixpress|@2x|datenschutz|privacy|gdpr|dpo@|abuse|webmaster|bewerbung|career|karriere|jobs?@|recruit", re.I)


def is_non_brand_domain(domain: str) -> bool:
    domain = domain.lower()
    return any(item in domain for item in NON_BRAND_DOMAINS)


def visible_text(html: str, limit: int = 8000) -> str:
    html = re.sub(r"(?is)<(script|style|noscript|svg)[^>]*>.*?</\1>", " ", html)
    text = unescape(re.sub(r"(?s)<[^>]+>", " ", html))
    return re.sub(r"\s+", " ", text).strip()[:limit]


def fetch(url: str, timeout: int = 20):
    try:
        response = polite_get(url, timeout=timeout, headers={"User-Agent": USER_AGENT}, allow_redirects=True)
    except Exception:
        return None
    if response.status_code != 200 or "html" not in response.headers.get("Content-Type", "html"):
        return None
    return response


def vet_company(domain: str, title: str, description: str, gemini=None) -> dict:
    """Classify one search hit. Without Gemini only the domain filter applies."""
    root = f"https://{domain}/"
    response = fetch(root)
    homepage = visible_text(response.text, 6000) if response is not None else ""
    if gemini is None:
        return {"kind": "unknown", "sells_own_water_treatment_systems": None, "brand_name": None,
                "confidence": 0.0, "reason": "no classifier", "reachable": response is not None}
    prompt = (
        "You vet companies for a European portal of water filtration systems (reverse osmosis, under-sink and "
        "countertop filters, whole-house filters, water softeners). Decide whether this website belongs to a "
        "MANUFACTURER or BRAND that sells water treatment systems under its OWN brand name. Multi-brand shops, "
        "installers, comparison/media sites and spare-part shops are not brands. "
        "brand_name is the brand under which the systems are sold. country is ISO-3166 alpha-2 of the company seat.\n"
        f"Domain: {domain}\nSearch title: {title}\nSearch snippet: {description}\n"
        f"Homepage text: {homepage or '(not reachable)'}"
    )
    try:
        text, _usage = gemini.generate_json(prompt, COMPANY_SCHEMA)
        result = json.loads(text)
    except Exception as error:
        return {"kind": "unknown", "confidence": 0.0, "reason": f"classifier error: {error}"[:200],
                "reachable": response is not None}
    result["reachable"] = response is not None
    return result


def _regex_contacts(html: str, source_url: str, host: str) -> list[dict]:
    text = unescape(html.replace("[at]", "@").replace("(at)", "@"))
    out = []
    for email in dict.fromkeys(e.lower().strip(".") for e in EMAIL_RE.findall(text)):
        if not JUNK_EMAIL.search(email):
            out.append({"email": email, "source_url": source_url, "kind": "general"})
    for tel in re.findall(r'href="tel:([^"]+)"', html):
        out.append({"phone": re.sub(r"[^\d+]", "", tel), "source_url": source_url, "kind": "general"})
    if not any(c.get("phone") for c in out):
        for phone in dict.fromkeys(PHONE_RE.findall(visible_text(html, 20000))):
            out.append({"phone": re.sub(r"[^\d+]", "", phone), "source_url": source_url, "kind": "general"})
            break
    return out


def collect_contacts(domain: str, gemini=None, max_pages: int = 6) -> dict:
    """Business contacts published on the company's own site."""
    base = domain if "://" in domain else f"https://{domain}"
    base = f"{urlsplit(base).scheme}://{urlsplit(base).netloc}"
    host = urlsplit(base).netloc.lower().removeprefix("www.")
    pages = []
    for path in CONTACT_PATHS:
        if len(pages) >= max_pages:
            break
        response = fetch(urljoin(base + "/", path.lstrip("/")))
        if response is None or urlsplit(response.url).netloc.lower().removeprefix("www.") != host:
            continue
        if any(p["url"] == response.url for p in pages):
            continue
        pages.append({"url": response.url, "html": response.text})

    contacts: list[dict] = []
    for page in pages:
        contacts.extend(_regex_contacts(page["html"], page["url"], host))

    if gemini is not None and pages:
        joined = "\n\n".join(f"[{p['url']}]\n{visible_text(p['html'], 5000)}" for p in pages[:4])
        prompt = (
            "Extract the business contacts that this company publishes on its own website pages below "
            "(Impressum/legal notice, contact, press, dealer/B2B pages). Include named managers or contact persons "
            "only together with the role the page gives them. Use only data that literally appears in the text. "
            "Do not invent anything. Skip data-protection officers and job application addresses.\n\n" + joined
        )
        try:
            text, _usage = gemini.generate_json(prompt, CONTACT_SCHEMA)
            for item in json.loads(text).get("contacts", []):
                if not isinstance(item, dict):
                    continue
                email = (item.get("email") or "").strip().lower()
                phone = re.sub(r"[^\d+]", "", item.get("phone") or "")
                if email and (JUNK_EMAIL.search(email) or not EMAIL_RE.fullmatch(email)):
                    email = ""
                if email and email not in joined.lower():
                    email = ""  # must appear on the page
                if not email and not phone:
                    continue
                contacts.append({"name": (item.get("name") or "").strip() or None,
                                 "role": (item.get("role") or "").strip() or None,
                                 "email": email or None, "phone": phone or None,
                                 "kind": item.get("kind") or "other", "source_url": pages[0]["url"]})
        except Exception:
            pass

    # Merge: one row per e-mail / phone, richer (named) rows win.
    merged: dict[str, dict] = {}
    for c in sorted(contacts, key=lambda c: 0 if c.get("name") else 1):
        key = (c.get("email") or "") + "|" + (c.get("phone") or "" if not c.get("email") else "")
        if key.strip("|") and key not in merged:
            merged[key] = c
    return {"domain": host, "pages": [p["url"] for p in pages], "contacts": list(merged.values())[:30]}
