"""European company discovery: vet search hits as manufacturers/brands and read published business contacts.

Only contacts the company itself publishes on its own website (Impressum, contact, press, B2B pages)
are collected. They are stored in the Wasser.Market admin only and never shown on the site.
"""
from __future__ import annotations

import json
import os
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
    "europages.", "kompass.", "wlw.de", "directindustry.", "medicalexpo.", "industrystock.", "metoree.",
    "firmendatenbanken.", "firmenwissen.", "northdata.", "dnb.com", "chemie.de", "archiexpo.", "made-in-china.",
    "indiamart.", "tradeindia.", "globalsources.", "thomasnet.", "gelbeseiten.", "dasoertliche.", "11880.", "yelp.", "trustpilot.", "google.", "bing.", "apple.com", "medium.com",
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


_AI_BLOCKED = False


def is_non_brand_domain(domain: str) -> bool:
    domain = domain.lower()
    return any(item in domain for item in NON_BRAND_DOMAINS)


def visible_text(html: str, limit: int = 8000) -> str:
    html = re.sub(r"(?is)<(script|style|noscript|svg)[^>]*>.*?</\1>", " ", html)
    text = unescape(re.sub(r"(?s)<[^>]+>", " ", html))
    return re.sub(r"\s+", " ", text).strip()[:limit]


def fetch(url: str, timeout: int = 20, errors: list | None = None):
    try:
        response = polite_get(url, timeout=timeout, headers={"User-Agent": USER_AGENT}, allow_redirects=True)
    except Exception as error:
        if errors is not None:
            errors.append(error)
        return None
    if response.status_code != 200 or "html" not in response.headers.get("Content-Type", "html"):
        return None
    return response


MANUFACTURER_WORDS = ("hersteller", "manufacturer", "fabricant", "produttore", "fabricante", "fabrikant", "producent",
                      "tillverkare", "valmistaja", "výrobce", "made in germany", "made in italy", "eigene produktion",
                      "own production", "unsere produkte", "our products", "nos produits", "i nostri prodotti",
                      "entwickelt und produziert", "designed and manufactured", "gegründet", "founded", "seit 19", "since 19")
SHOP_WORDS = ("unsere marken", "alle marken", "our brands", "all brands", "nos marques", "le nostre marche",
              "markenübersicht", "top marken", "marken entdecken", "shop by brand", "vergleich", "testsieger",
              "ratgeber", "bestenliste", "preisvergleich")
# a local installer or service company: no products of its own, only jobs done for customers
INSTALLER_WORDS = ("meisterbetrieb", "heizungsbau", "badsanierung", "rohrreinigung", "plombier", "plomberie", "chauffagiste", "devis gratuit",
                   "idraulico", "termoidraulica", "sopralluogo", "preventivo gratuito", "i nostri lavori", "lavori eseguiti",
                   "fontanero", "fontanería", "instaladores", "presupuesto sin compromiso", "empresa instaladora",
                   "loodgieter", "installatiebedrijf", "plumber", "plumbing services", "local installers", "free home survey")
WATER_WORDS = ("osmose", "osmosis", "wasserfilter", "water filter", "enthärtung", "softener", "adoucisseur",
               "depuratore", "addolcitore", "descalcificador", "ósmosis", "waterfilter", "trinkwasser", "filtre à eau")


def _jsonld_brands(html: str) -> list[str]:
    brands = []
    for raw in re.findall(r'(?is)<script[^>]+application/ld\+json[^>]*>(.*?)</script>', html):
        for match in re.finditer(r'"brand"\s*:\s*(?:\{[^}]*?"name"\s*:\s*"([^"]{2,60})"|"([^"]{2,60})")', raw):
            brands.append((match.group(1) or match.group(2)).strip())
    return brands


# comparison, advice and lead sites say what they are in their own name (waterverzachter-info, adoucisseur-expert, prix-adoucisseur-…)
ADVICE_DOMAIN = re.compile(r"(?i)kiezen\.|(^|-)(expert|gids|info|prix|preis|preise|kosten|vergleich|comparatif|comparateur|test|tests|ratgeber|devis|"
                           r"guide|guida|prezzi|precios|proveedores|entreprise|vergelijk\w*|vergelijken)(-|\.)")


LANGUAGE_HOSTS = {"www", "shop", "store", "de", "en", "fr", "it", "es", "nl", "pl", "pt", "cs", "sv", "da", "fi", "ru", "tr", "eu"}
# exporters with a translated site (fr.chunkewatertreatment.com, inozner.com): not a European company
FAR_EAST = re.compile(r"\b(?:china|chinese|shanghai|shenzhen|guangdong|guangzhou|zhejiang|hangzhou|ningbo|jiangsu|qingdao|shandong|xiamen|"
                      r"beijing|foshan|dongguan|henan|zhengzhou|hebei|fujian|p\.?r\.? china)\b|\+\s?86[\s-]?\d|\b0086[\s-]?\d", re.I)


def site_label(domain: str) -> str:
    """The telling part of a host: "chunkewatertreatment" for fr.chunkewatertreatment.com."""
    labels = domain.lower().split(".")
    while len(labels) > 2 and labels[0] in LANGUAGE_HOSTS:
        labels = labels[1:]
    return labels[0]


def product_evidence(html: str) -> list[str]:
    """Signs of a product range on the homepage: Product markup, prices, a cart, links to product pages."""
    signs = []
    if re.search(r'"@type"\s*:\s*\[?\s*"(Product|ProductGroup)"|itemtype=["\']https?://schema\.org/Product["\']', html or "", re.I):
        signs.append("Product markup")
    text = visible_text(html, 60000)
    if len(re.findall(r"(?:€|EUR|CHF|£)\s?\d|\d\s?(?:€|EUR|CHF|£|zł|Kč)", text)) >= 3:
        signs.append("prices")
    if re.search(r"(?i)in den warenkorb|add to cart|add to basket|ajouter au panier|aggiungi al carrello|añadir al carrito|in winkelwagen|do koszyka", text):
        signs.append("cart")
    links = set(re.findall(r'(?i)href=["\'][^"\'#?]*/(?:produkte?|products?|produits?|prodott[oi]|productos?|producten|produkty|produto|tuotteet|p)/([^"\'#?]{3,})', html or ""))
    if len(links) >= 4:
        signs.append(f"{len(links)} product links")
    return signs


def _fold(value: str) -> str:
    return (value.casefold().replace("ä", "ae").replace("ö", "oe").replace("ü", "ue").replace("ß", "ss"))


def rule_vet(domain: str, title: str, description: str, html: str, known_brands: list[str] | None = None,
             extra_html: str = "") -> dict:
    """Classifier without AI: own brand in product markup, manufacturer wording, no foreign brands.
    extra_html: about/company/imprint pages, read for manufacturer wording only."""
    text = visible_text(html, 30000).casefold() if html else ""
    if not text:
        return {"kind": "unknown", "confidence": 0.0, "reason": "homepage not reachable", "method": "rules"}
    token = re.sub(r"[^a-z0-9]", "", _fold(site_label(domain)))
    about = visible_text(extra_html, 30000).casefold() if extra_html else ""
    jsonld = [b for b in _jsonld_brands(html)]
    own = [b for b in jsonld if token and token[:5] in re.sub(r"[^a-z0-9]", "", b.casefold())]
    foreign_markup = {b.casefold() for b in jsonld} - {b.casefold() for b in own}
    others = [b for b in (known_brands or []) if len(b) >= 4 and b.casefold() not in token
              and re.search(rf"\b{re.escape(b.casefold())}\b", text)]
    water = sum(1 for w in WATER_WORDS if w in text)
    maker = sum(1 for w in MANUFACTURER_WORDS if w in text)
    shop = sum(1 for w in SHOP_WORDS if w in text)
    installer = sum(1 for w in INSTALLER_WORDS if w in text or w in about)
    snippet = f"{title} {description}".casefold()
    maker += sum(1 for w in MANUFACTURER_WORDS if w in snippet)
    maker += sum(1 for w in MANUFACTURER_WORDS if w in about and w not in text)
    # the brand name all over its own homepage (BWT, Grünbeck) and no other brands
    token_hits = len(re.findall(re.escape(token), re.sub(r"[^a-z0-9]", "", _fold(text)))) if len(token) >= 3 else 0

    evidence = product_evidence(html)
    # a dealer names the maker over and over (Everpure, Kinetico): one foreign brand is enough then
    from crawler.candidate_worker import FOREIGN_BRANDS
    dealer = [b for b in FOREIGN_BRANDS if len(b) >= 5 and re.sub(r"[^a-z0-9]", "", _fold(b)) not in token
              and len(re.findall(rf"\b{re.escape(b.casefold())}\b", text)) >= 4]
    far_east = FAR_EAST.findall(visible_text(html, 60000) + " " + about)
    if len(far_east) >= 2 or any("86" in hit for hit in far_east):
        return {"kind": "other", "sells_own_water_treatment_systems": False, "brand_name": company_name(domain, title, html)[:80],
                "country": "CN", "confidence": 0.7, "reason": f"company in China: {', '.join(dict.fromkeys(far_east))}"[:240], "method": "rules"}
    if ADVICE_DOMAIN.search(domain.removeprefix("www.")) and not own:
        kind, conf, reason = "media", 0.7, "comparison, advice or lead site by its name"
    elif water == 0:
        kind, conf, reason = "other", 0.7, "no water treatment wording on the homepage"
    elif len(others) >= 3 or len(foreign_markup) >= 3 or (dealer and not own) or (shop >= 2 and not own and maker < 2):
        names = sorted(set(others) | set(dealer) | foreign_markup)[:5]
        kind, conf, reason = "retailer", 0.7, f"other brands on the homepage: {', '.join(names)}" if names else f"shop or comparison wording: {shop}"
    elif shop >= 2 and not own:
        kind, conf, reason = "unknown", 0.3, "both manufacturer and shop wording: check by hand"
    elif installer >= 2 and installer > maker and not own and not evidence:
        kind, conf, reason = "installer", 0.7, f"installer or service wording: {installer}, no own brand in product markup"
    # "fabricant" alone proves little (Calceo: an installer, Aquasonic: advertising pages): without a range a person looks
    elif maker >= 2 and not own and not evidence:
        kind, conf, reason = "unknown", 0.3, f"manufacturer wording ({maker}) but no products on the homepage: check by hand"
    # a site repeats its own name whatever it does (Depurtecnica 23x: an installer): the name counts only next to a range
    elif own or maker >= 2 or (token_hits >= 5 and not others and evidence):
        kind = "manufacturer" if maker >= 2 else "brand"
        conf = min(0.85, 0.6 + 0.05 * maker + (0.1 if own else 0) + (0.05 if token_hits >= 5 else 0))
        reason = f"own brand in markup: {bool(own)}, manufacturer wording: {maker}, brand name on page: {token_hits}x, range: {', '.join(evidence) or 'none seen'}"
    else:
        kind, conf, reason = "unknown", 0.3, "not enough signals"
    name = own[0] if own else company_name(domain, title, html)
    return {"kind": kind, "sells_own_water_treatment_systems": kind in {"manufacturer", "brand"}, "brand_name": name[:80],
            "confidence": round(conf, 2), "reason": reason[:240], "method": "rules"}


GENERIC_SITE_TITLES = re.compile(
    r"(?i)^(home|startseite|accueil|inicio|willkommen|welcome|benvenuti|homepage)$|"
    r"\b(depuratore|addolcitori?|osmosis|ósmosis|osmose|osmoseur|adoucisseurs?|wasserfilter|umkehrosmose|"
    r"water|filtration|fabricante|manufacturer|industriali|commerciali|casa)\b")
# a title made only of these words is a phrase ("Tratamiento de Agua"), not a name; "Eau Naturelle" keeps its name
PHRASE_WORDS = {"tratamiento", "traitement", "trattamento", "wasseraufbereitung", "agua", "eau", "acqua", "de", "del",
                "des", "du", "la", "le", "el", "di", "dell", "purificación", "purification", "y", "et", "e", "und",
                "inversa", "inverse", "aguas", "eaux", "acque", "des", "l", "d", "tratamientos", "traitements",
                "trattamenti", "sistemas", "sistema", "soluciones", "solutions", "systèmes", "sistemi", "soluzioni"}


def _generic_title(value: str) -> bool:
    words = re.findall(r"[^\W\d_]+", value.casefold())
    return bool(GENERIC_SITE_TITLES.search(value)) or bool(words) and all(w in PHRASE_WORDS for w in words)


def company_name(domain: str, title: str = "", html: str = "") -> str:
    """og:site_name, else the page title if it reads like a name, else the domain label ("Home",
    "Depuratore acqua casa" or "Ósmosis Inversa" are page titles, not company names)."""
    site = re.search(r'<meta[^>]+property=["\']og:site_name["\'][^>]+content=["\']([^"\']{2,60})', html or "", re.I) \
        or re.search(r'<meta[^>]+content=["\']([^"\']{2,60})["\'][^>]+property=["\']og:site_name["\']', html or "", re.I)
    if site and not _generic_title(site.group(1).strip()):
        return unescape(site.group(1).strip())
    head = re.split(r"\s+[|–—:-]\s+", title or "")[0].strip()
    if head and len(head.split()) <= 3 and not _generic_title(head):
        return head
    label = site_label(domain)
    return " ".join(part.capitalize() for part in label.split("-") if part) or domain


def vet_company(domain: str, title: str, description: str, gemini=None, known_brands: list[str] | None = None) -> dict:
    """Classify one search hit: Gemini when it is reachable, otherwise rules on the homepage."""
    root = f"https://{domain}/"
    response = fetch(root)
    html = response.text if response is not None else ""
    homepage = visible_text(html, 6000) if html else ""
    global _AI_BLOCKED
    if gemini is None or _AI_BLOCKED:
        extra = ""
        if html:
            for path in ("/ueber-uns", "/unternehmen", "/about-us", "/about", "/company", "/impressum"):
                page = fetch(urljoin(root, path.lstrip("/")), timeout=15)
                if page is not None:
                    extra += page.text[:200000]
                    if len(extra) > 50000:
                        break
        result = rule_vet(domain, title, description, html, known_brands, extra)
        result["reachable"] = response is not None
        return result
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
        result["method"] = "gemini"
        if not result.get("brand_name") or _generic_title(str(result.get("brand_name"))):
            result["brand_name"] = company_name(domain, title, html)
    except Exception as error:
        # e.g. "User location is not supported": fall back to rules instead of leaving the company unvetted
        if any(m in str(error).lower() for m in ("location is not supported", "403", "402", "depleted", "quota", "billing")):
            _AI_BLOCKED = True  # do not try again for every company of this run
        # installer wording often stands on the about page only
        about = fetch(urljoin(root, "about-us")) if html else None
        result = rule_vet(domain, title, description, html, known_brands, about.text[:200000] if about is not None else "")
        result["reason"] = (result.get("reason", "") + f" (AI unavailable: {str(error)[:80]})")[:240]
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


def _host_resolves(host: str) -> bool:
    import socket
    try:
        socket.getaddrinfo(host, 443)
        return True
    except OSError:
        return False


def _contact_base(domain: str) -> str:
    """The company's domain, or its official alias when the domain doesn't resolve (tappwater.at -> tappwater.co)."""
    base = domain if "://" in domain else f"https://{domain}"
    base = f"{urlsplit(base).scheme}://{urlsplit(base).netloc}"
    host = urlsplit(base).hostname or ""
    if not host or _host_resolves(host):
        return base
    try:
        from crawler.official_sites import _name_token, canonical_domain, load_official_registry
        registry = load_official_registry(os.getenv("WASSER_OFFICIAL_REGISTRY", "config/official_brand_domains.json"))
        own = canonical_domain(host)
        brand = (registry.get(own) or {}).get("brand", "")
        token = _name_token(own)
        for alias, site in registry.items():
            if alias != own and (_name_token(alias) == token or brand and site.get("brand") == brand) \
                    and _host_resolves(alias):
                return f"https://{alias}"
    except Exception:
        pass
    return base


def collect_contacts(domain: str, gemini=None, max_pages: int = 6) -> dict:
    """Business contacts published on the company's own site."""
    base = _contact_base(domain)
    host = urlsplit(base).netloc.lower().removeprefix("www.")
    pages = []
    failures = 0
    if not _host_resolves(urlsplit(base).hostname or ""):
        return {"domain": host, "pages": [], "contacts": []}  # the domain doesn't exist and has no alias
    for path in CONTACT_PATHS:
        if len(pages) >= max_pages or failures >= 2:
            break  # two network failures in a row: the site doesn't answer, don't walk all 20 paths
        errors: list = []
        response = fetch(urljoin(base + "/", path.lstrip("/")), errors=errors)
        failures = failures + 1 if errors else 0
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
