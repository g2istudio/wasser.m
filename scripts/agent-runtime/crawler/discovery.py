from crawler.politeness import wait_for_host
from dataclasses import dataclass
from urllib.parse import urldefrag, urljoin, urlparse
import re

from playwright.async_api import async_playwright

from crawler.page_collector import PageSnapshot, product_json_ld_documents


@dataclass(frozen=True)
class Classification:
    value: str
    reason: str


@dataclass(frozen=True)
class CatalogCandidate:
    url: str
    label: str
    score: int


SYSTEM_TERMS = (
    "reverse osmosis system",
    "ro system",
    "ro water system",
    "water filtration system",
    "water filter system",
    "undersink water filter",
    "under sink water filter",
    "countertop water filter",
    "countertop ro",
    "umkehrosmoseanlage",
    "umkehrosmose anlage",
    "osmoseanlage",
    "wasserfiltersystem",
    "wasserfilter system",
    "trinkwasserfilter",
    "wasseraufbereitungsanlage",
    "wasserfilter",
    "campingfilter",
    "filteranlage",
    "filtersystem",
    "enthärtungsanlage",
    "wasserenthärter",
    "entkalkungsanlage",
    "uv-anlage",
    "uv anlage",
    "duschfilter",
    "kalkfilter",
    "untertischfilter",
    "kombifilter",
    "water filter",
    "water softener",
    "wasserveredelung",
    "molekularmembran",
    "osmoseur",
    "osmose inverse",
    "adoucisseur",
    "purificateur d'eau",
    "filtre à eau",
    "filtre a eau",
    "fontaine à eau",
    "système de filtration",
    "waterontharder",
    "waterfilter",
    "omgekeerde osmose",
    "osmose-installatie",
    "waterzuivering",
    "depuratore",
    "addolcitore",
    "osmosi inversa",
    "filtro acqua",
    "descalcificador",
    "ósmosis inversa",
    "osmosis inversa",
    "purificador de agua",
    "filtro de agua",
)

SKIP_TERMS = (
    "replacement",
    "replacement filter",
    "replacement for",
    "filter replacement",
    "cartridge",
    "faucet",
    "pump",
    "adapter",
    "remineralization filter",
    "alkaline filter",
    "ice maker kit",
    "installation kit",
    "filter set",
    "ersatzfilter",
    "ersatzpatrone",
    "filterpatrone",
    "zubehör",
    "wasserhahn",
    "armatur",
    "membran ersatz",
    "check valve",
    "ball valve",
    "shut off valve",
    "quick fitting",
    "drain saddle",
    "mounting kit",
    "sliding tray",
    "housing wrench",
    "filter timer",
    "leak detector",
)

STRONG_ACCESSORY_TERMS = (
    "replacement", "cartridge", "filter set", "kit for", "valve", "ersatz", "kartusche", "filterkerze",
    "adapter", "quick fitting", "drain saddle", "mounting kit",
    "sliding tray", "housing wrench", "filter timer", "leak detector",
)

CATALOG_TERMS = (
    "water filter", "filtration", "reverse osmosis", "ro system",
    "systems", "products", "shop", "solutions", "catalog",
    "undersink", "under sink", "countertop", "whole house",
    "produkte", "wasserfilter", "filtersysteme", "umkehrosmose",
    "osmoseanlagen", "wasseraufbereitung", "trinkwasser", "anlagen",
    "adoucisseur", "osmoseur", "osmose", "produits", "purificateur", "traitement", "gamme", "fontaine",
    "waterontharder", "producten", "addolcitore", "depuratori", "prodotti",
)

CATALOG_PATH_TERMS = (
    "/collections/", "/collection/", "/categories/", "/category/",
    "/product-category/", "/produkt-kategorie/", "/catalog", "/shop",
    "/systems", "/solutions", "/products",
)

NAVIGATION_EXCLUSIONS = (
    "blog", "news", "support", "contact", "about", "privacy", "terms",
    "account", "login", "cart", "manual", "faq", "track", "warranty",
)


def _canonical_product_url(url: str) -> str | None:
    parsed = urlparse(url)
    match = re.search(r"/(?:products|product|produkt|produit|prodotto|producto|produto)/([^/]+)", parsed.path)
    if not match:
        return None
    prefix = match.group(0).split("/")[1]
    return f"{parsed.scheme}://{parsed.netloc}/{prefix}/{match.group(1)}"


def is_likely_system_url(url: str) -> bool:
    """Cheap sitemap prefilter; page classification remains authoritative."""
    slug = urlparse(url).path.lower().replace("-", "_").replace("/", " ")
    text = slug.replace("_", " ")
    if any(term in text for term in SKIP_TERMS):
        return False
    return any(term in text for term in SYSTEM_TERMS)


FILE_EXTENSIONS = (".pdf", ".apk", ".zip", ".exe", ".dmg", ".jpg", ".jpeg", ".png", ".gif", ".webp",
                   ".svg", ".mp4", ".mov", ".doc", ".docx", ".xls", ".xlsx", ".xml", ".json", ".csv")

NON_PRODUCT_PATH_TERMS = (
    "blog", "news", "article", "artikel", "magazin", "ratgeber", "presse", "press", "career", "karriere",
    "jobs", "privacy", "datenschutz", "policy", "policies", "terms", "agb", "impressum", "imprint", "cookie",
    "contact", "kontakt", "about", "ueber-uns", "uber-uns", "account", "login", "cart", "warenkorb",
    "checkout", "faq", "support", "download", "manual", "warranty", "garantie", "event", "recipe", "rezept",
    "glossar", "lexikon", "wissen", "ratgeber", "journal", "stories", "datenblatt", "datenblaetter",
    "datasheet", "referenzen", "referenz", "projekte", "projekt", "beratung", "infopaket", "kosten", "contributeur",
    "annuaire", "mentions", "legales", "tarifs", "tarif", "politique", "conditions", "cgv", "recrutement",
    "assistenza", "azienda", "siamo", "chisiamo", "contatti", "contatto", "condizioni", "spedizioni",
    "sommes", "contactez", "overons", "klantenservice", "garanzia", "lavora",
    # form entries some WordPress sites publish in their sitemap (names and e-mails of customers): never opened
    "newsletter", "intervention", "interventions", "register", "registration", "quotation", "quotations", "quote",
    "devis", "preventivo", "presupuesto", "order", "orders", "commande", "user", "users", "author", "submission",
    "submissions", "entry", "entries", "lead", "leads", "formulaire", "inscription", "candidature", "flamingo",
    "garantia", "contacto", "opiniones", "opinion", "comparativa", "comparar", "comprar", "envio", "envios", "mantenimiento",
    "empresa", "renove", "quienes", "nosotros", "aviso", "legal", "devoluciones", "testimonios", "resenas",
)

PRODUCT_HINT_TERMS = (
    "osmose", "osmosis", "filter", "wasser", "water", "purifier", "softener", "enthaert", "enthärt",
    "aqua", "trinkwasser", "drinking", "hydrogen", "ultrafiltration", "carbon", "aktivkohle",
)


REPLACEMENT_TERMS = ("ersatzfilter", "filterpatrone", "filterkartusche", "replacement filter", "filter replacement",
                     "cartridge", "filter set", "filterset", "ersatzmembran", "cartouche", "cartuccia", "recambio")
HARD_SKIP_TERMS = ("faucet", "wasserhahn", "armatur", "pump", "adapter", "valve", "fitting", "mounting kit",
                   "drain saddle", "housing wrench", "leak detector", "tray", "timer")


def url_priority(url: str) -> int | None:
    """Order candidate URLs before limiting: 0 = clearly a system, 1 = water-related, 2 = unknown
    (open the page and classify by content), 3 = replacement filter, None = never useful (file, policy, tap)."""
    path = urlparse(url).path.lower()
    if not path or path == "/" or path.endswith(FILE_EXTENSIONS):
        return None
    segments = [part for part in re.split(r"[/_.-]+", path) if part]
    if any(term in segments for term in NON_PRODUCT_PATH_TERMS):
        return None
    text = path.replace("-", " ").replace("_", " ").replace("/", " ")
    if any(term in text for term in REPLACEMENT_TERMS) and not any(term in text for term in HARD_SKIP_TERMS):
        return 3  # replacement filters: opened last, linked to compatible systems
    if any(term in text for term in SKIP_TERMS):
        return None
    if any(term in text for term in SYSTEM_TERMS):
        return 0
    if any(term in text for term in PRODUCT_HINT_TERMS) or re.search(r"countertop|undersink|under sink|showerpro|shower filter", text):
        return 1  # "/products/countertop-eu" (TAPP Countertop RO SMR)
    return 2


LANG_PREFIX = re.compile(r"^/([a-z]{2}(?:[-_][a-z]{2})?)(?=/)", re.I)
LANGS = {"de", "en", "fr", "it", "es", "nl", "pt", "pl", "cs", "sk", "hu", "da", "sv", "fi", "no", "ro", "el", "ca", "eu"}


def language_of(url: str) -> str:
    match = LANG_PREFIX.match(urlparse(url).path)
    return match.group(1).lower().replace("_", "-") if match and match.group(1)[:2].lower() in LANGS else ""


def one_language(urls, prefer: list[str] | None = None) -> list[str]:
    """A shop in several languages (/en/…, /pt-pt/…, /es/…) gives every product once per language: keep one.
    Pages without a language prefix (the shop's default language) win; else German, English, then the largest group."""
    groups: dict[str, list[str]] = {}
    for url in urls:
        groups.setdefault(language_of(url), []).append(url)
    if len(groups) <= 1:
        return list(urls)
    # the languages of the company's cards already on the site win (Bbagua /en/, /pt-pt/): another language
    # would give the same models a second time under other names
    chosen = [lang for lang in (prefer or []) if lang in groups]
    if chosen:
        # the one language with most published cards (Bbagua: en); pages in other languages would come back
        # under other model names
        best = max(chosen, key=lambda lang: (prefer.count(lang), len(groups[lang])))
        keep_set = set(groups[best])
        return [url for url in urls if url in keep_set]
    if groups.get("") and len(groups[""]) >= 3:
        keep = ""
    else:
        prefixed = {k: v for k, v in groups.items() if k}
        keep = next((k for pref in ("de", "en") for k in prefixed if k.split("-")[0] == pref),
                    max(prefixed, key=lambda k: len(prefixed[k])))
    return [url for url in urls if url in set(groups[keep]) or (keep and url in set(groups.get("", [])))]


def prioritize_urls(urls) -> list[str]:
    ranked = [(url_priority(url), index, url) for index, url in enumerate(dict.fromkeys(urls))]
    return [url for rank, _, url in sorted(item for item in ranked if item[0] is not None)]


def _catalog_score(label: str, url: str) -> int:
    text = f"{label} {url}".lower()
    if any(term in text for term in NAVIGATION_EXCLUSIONS):
        return -1
    score = sum(3 for term in CATALOG_TERMS if term in label.lower())
    score += sum(2 for term in CATALOG_PATH_TERMS if term in url.lower())
    path = urlparse(url).path.lower()
    # "/osmoseanlagen-1", "/umkehrosmoseanlagen": the path names a product class even if the menu label is an image
    score += 2 if any(term in path for term in ("osmose", "wasserfilter", "filteranlage", "enthaert", "enthärt",
                                                "produkte", "products", "anlagen", "systeme", "filter",
                                                "adoucisseur", "produits", "gamme", "prodotti", "producten")) else 0
    if any(term in text for term in ("replacement", "accessories", "parts")):
        score -= 5
    return score


async def discover_catalogs(home_url: str, limit: int = 12) -> list[CatalogCandidate]:
    """Find likely product catalogs without assuming a fixed menu name or path."""
    async with async_playwright() as playwright:
        browser = await playwright.chromium.launch(headless=True)
        page = await browser.new_page(viewport={"width": 1440, "height": 1200})
        wait_for_host(home_url)
        await page.goto(home_url, wait_until="domcontentloaded", timeout=60_000)
        await page.wait_for_timeout(4_000)
        anchors = await page.locator("a[href]").evaluate_all(
            "elements => elements.map(element => ({href: element.href, label: (element.innerText || element.getAttribute('aria-label') || '').trim()}))"
        )
        final_url = page.url or home_url
        await browser.close()

    # the brand domain may redirect to the shop (krusta → krusta-wasserfilter.de): links are on the final host
    home_url = final_url
    host = urlparse(home_url).netloc.lower()
    by_url: dict[str, CatalogCandidate] = {}
    for anchor in anchors:
        url = urldefrag(urljoin(home_url, anchor["href"]))[0].rstrip("/")
        parsed = urlparse(url)
        if (
            parsed.netloc.lower() != host
            or _canonical_product_url(url)
            or "add-to-cart" in parsed.query.lower()
        ):
            continue
        # Menu ref/UTM parameters describe navigation attribution, not a
        # different catalog.
        url = parsed._replace(query="").geturl().rstrip("/")
        score = _catalog_score(anchor["label"], url)
        if score < 2:
            continue
        candidate = CatalogCandidate(url=url, label=anchor["label"], score=score)
        previous = by_url.get(url)
        if previous is None or candidate.score > previous.score:
            by_url[url] = candidate
    return sorted(by_url.values(), key=lambda item: (-item.score, item.url))[:limit]


async def discover_site_product_urls(home_url: str, catalog_limit: int = 12) -> tuple[list[CatalogCandidate], list[str]]:
    catalogs = await discover_catalogs(home_url, limit=catalog_limit)
    urls: set[str] = set()
    catalog_urls = {catalog.url.rstrip("/") for catalog in catalogs}
    for catalog in catalogs:
        try:
            urls.update(await discover_product_urls(catalog.url))
        except Exception:
            continue  # one broken catalog page must not stop discovery
    # Catalogs with sub-sections (HAWAKO /produkte/…): one more level below the sections found
    if len(urls) < 8:
        sections = [url for url in prioritize_urls(sorted(urls)) if not _canonical_product_url(url)
                    and url.rstrip("/") not in catalog_urls][:8]
        for section in sections:
            try:
                deeper = await discover_product_urls(section)
            except Exception:
                continue
            urls.update(deeper)
    # Product links straight on the home page or in the catalogs themselves (trinkklar /osmoseanlagen-1/infinity-basic/)
    urls.update(url for url in catalog_urls if _looks_like_product_path(url))
    return catalogs, prioritize_urls(sorted(urls))


def _looks_like_product_path(url: str) -> bool:
    path = urlparse(url).path.strip("/").lower()
    parts = [part for part in path.split("/") if part]
    return len(parts) >= 2 and url_priority(url) in {0, 1} and any(
        term in parts[0] for term in ("osmose", "filter", "anlagen", "produkt", "product", "shop", "wasser"))


async def discover_product_urls(catalog_url: str) -> list[str]:
    """Collect unique same-domain product links from an official catalog page."""
    async with async_playwright() as playwright:
        browser = await playwright.chromium.launch(headless=True)
        page = await browser.new_page(viewport={"width": 1440, "height": 1200})
        wait_for_host(catalog_url)
        await page.goto(catalog_url, wait_until="domcontentloaded", timeout=60_000)
        await page.wait_for_timeout(4_000)
        hrefs = await page.locator("a[href]").evaluate_all(
            "elements => elements.map(element => element.href)"
        )
        main_hrefs = await page.locator("a[href]").evaluate_all(
            "elements => elements.filter(element => !element.closest('nav, header, footer, aside, [role=navigation]'))"
            ".map(element => element.href)"
        )
        catalog_url = page.url or catalog_url
        await browser.close()

    catalog_host = urlparse(catalog_url).netloc.lower()
    urls = set()
    fallback_urls = set()
    catalog_path = urlparse(catalog_url).path.rstrip("/")
    catalog_depth = len([part for part in catalog_path.split("/") if part])
    for href in hrefs:
        url = urldefrag(urljoin(catalog_url, href))[0]
        parsed = urlparse(url)
        if parsed.netloc.lower() != catalog_host:
            continue
        # Shopify can expose one product through many collection paths. Keep
        # only the global product handle and drop variant/configuration queries.
        canonical = _canonical_product_url(url)
        if canonical:
            urls.add(canonical)
            continue
        # Some commerce engines (for example Shopware) place product pages
        # directly below a category path without /product/ or /produkt/.
        # Keep only direct descendants here; page-level Product JSON-LD and
        # standalone-system classification remain the authoritative gates.
        clean_path = parsed.path.rstrip("/")
        depth = len([part for part in clean_path.split("/") if part])
        if (
            catalog_path
            and clean_path.startswith(catalog_path + "/")
            and depth == catalog_depth + 1
            and not any(term in clean_path.lower() for term in NAVIGATION_EXCLUSIONS)
        ):
            fallback_urls.add(parsed._replace(query="", fragment="").geturl().rstrip("/"))
    if not urls and not fallback_urls:
        # products linked from the catalog body at another path (asana /umkehrosmoseanlagen → /produkt-x):
        # water-related same-host links from the main content, never the menu
        for href in main_hrefs:
            url = urldefrag(urljoin(catalog_url, href))[0]
            parsed = urlparse(url)
            clean = parsed._replace(query="", fragment="").geturl().rstrip("/")
            if parsed.netloc.lower() == catalog_host and clean != catalog_url.rstrip("/") and url_priority(clean) in {0, 1, 2}:
                fallback_urls.add(clean)
        fallback_urls = set(sorted(fallback_urls)[:40])
    return sorted(urls or fallback_urls)


def classify_snapshot(snapshot: PageSnapshot) -> Classification:
    """Classify a product page as a standalone system or something to skip."""
    documents = product_json_ld_documents(snapshot)
    if not documents:
        return Classification("SKIP", "No Product JSON-LD")

    node = documents[0]
    haystack = " ".join(
        str(node.get(key, "")) for key in ("name", "description", "sku", "mpn")
    ).lower()
    # Product JSON-LD can contain only a short variant name while the page
    # title states the actual product class (common in Shopware stores).
    haystack = f"{haystack} {snapshot.title} {urlparse(snapshot.url).path}".lower()
    name = str(node.get("name", "")).lower()

    # A complete system may legitimately include a faucet, pump or alkaline
    # filter. Only strong accessory wording overrides explicit system wording.
    if any(term in name for term in STRONG_ACCESSORY_TERMS):
        return Classification("SKIP", "Accessory or replacement product name")
    if any(term in haystack for term in SYSTEM_TERMS) or re.search(r"\d\s?gpd\b", haystack):
        return Classification("SYSTEM", "Standalone filtration system terminology")
    if any(term in name for term in SKIP_TERMS):
        return Classification("SKIP", "Accessory or replacement product name")
    # a manufacturer's page with a data sheet ("Dati tecnici Gold Evolution 130"): any word for a water device is enough
    if node.get("_source") == "datasheet" and re.search(
            r"filter|filtr|osmos|enthärt|entkalk|erogatore|depuratore|addolcitore|purificat|adoucisseur|descalcificador|ontharder", haystack):
        return Classification("SYSTEM", "Manufacturer page with a data sheet of a water device")
    return Classification("SKIP", "No explicit standalone-system terminology")


def identify_snapshot(snapshot: PageSnapshot) -> tuple[str | None, str | None]:
    """Resolve brand/model cheaply from official Product JSON-LD before AI."""
    documents = product_json_ld_documents(snapshot)
    if not documents:
        return None, None
    node = documents[0]
    name = str(node.get("name") or "").strip()
    raw_brand = node.get("brand")
    brand = raw_brand.get("name") if isinstance(raw_brand, dict) else raw_brand
    if not isinstance(brand, str) or not brand.strip() or brand.strip() == name or len(brand.strip()) > 60:
        match = re.match(r"^([A-Za-z][A-Za-z0-9.&'-]{1,39})\s+", name)
        brand = match.group(1) if match else None
    explicit = re.search(r"\bmodel\s+([A-Z0-9][A-Z0-9-]{1,24})\b", name, re.IGNORECASE)
    if explicit:
        return str(brand).strip() if brand else None, explicit.group(1).upper()
    tokens = re.findall(r"\b(?=[A-Z0-9-]*[A-Z])(?=[A-Z0-9-]*\d)[A-Z][A-Z0-9-]{1,24}\b", name.upper())
    excluded = {"GPD", "RO", "UV", "NSF", "ANSI", "3IN1", "2IN1"}
    model = next((token for token in tokens if token not in excluded), None)
    return str(brand).strip() if brand else None, model
