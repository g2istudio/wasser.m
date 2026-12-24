"""Deterministic product extraction for common commerce platforms.

The parser deliberately uses only data printed by the official product page:
JSON-LD, OpenGraph metadata, specification tables/lists and visible text.  It
never calls a language model.  Unknown or ambiguous values remain empty so the
publication gate can hold the record for review.
"""

from __future__ import annotations

from crawler.politeness import polite_get

from dataclasses import dataclass
from datetime import datetime, timezone
import hashlib
from html import unescape
from io import BytesIO
import json
import logging
import re
from typing import Iterable
from urllib.parse import urljoin

from bs4 import BeautifulSoup
import requests

try:
    from pypdf import PdfReader
except ImportError:  # The agent remains fail-closed when optional PDF support is absent.
    PdfReader = None

logging.getLogger("pypdf").setLevel(logging.ERROR)

from crawler.page_collector import PageSnapshot, product_json_ld_documents
from extractor.category_rules import classify_installation, classify_technology
from models.product import Evidence, ProductImage, ProductSources, ProductValue, UnmappedAttribute, WaterFilterProduct


TODAY = datetime.now(timezone.utc).date().isoformat()
USER_AGENT = "WasserMarketAgent/1.0 (+https://wasser.market)"


@dataclass(frozen=True)
class CommercePage:
    platform: str
    soup: BeautifulSoup
    snapshot: PageSnapshot
    product: dict
    specs: dict[str, tuple[str, str]]


def _clean(value: object) -> str:
    return re.sub(r"\s+", " ", str(value or "")).strip()


def _key(value: object) -> str:
    text = _clean(value).casefold().rstrip(":")
    return text.replace("ä", "ae").replace("ö", "oe").replace("ü", "ue").replace("ß", "ss")


def _number(value: str | None) -> float | None:
    match = re.search(r"(?<!\d)(\d+(?:[.,]\d+)?)(?!\d)", value or "")
    return float(match.group(1).replace(",", ".")) if match else None


def _integer(value: str | None) -> int | None:
    parsed = _number(value)
    return int(parsed) if parsed is not None else None


def _single_integer(value: str | None) -> int | None:
    numbers = re.findall(r"(?<!\d)\d+(?!\d)", value or "")
    return int(numbers[0]) if len(set(numbers)) == 1 else None


def _boolean(value: str | None) -> bool | None:
    cleaned = _key(value)
    if cleaned in {"yes", "ja", "true", "included", "vorhanden"}:
        return True
    if cleaned in {"no", "nein", "false", "not included", "nicht vorhanden"}:
        return False
    return None


def _flex_quote(value: str | None, text: str) -> str:
    """The page's own spelling of a name built from the title or the address: "Dolce Acqua 20" for
    "DOLCE ACQUA 20", "Zetes 12 litres" for "Zetes 12L", "Tappwater" for "TAPP Water". "" if absent."""
    words = re.findall(r"[^\W_]+", value or "")
    if not words:
        return ""
    def part(word: str) -> str:
        size = re.fullmatch(r"(?i)(\d+(?:[.,]\d+)?)l", word)
        if size:
            return rf"{re.escape(size.group(1))}[\s-]*(?:l|lt|ltr|litres?|liters?|litri)\b"
        return re.escape(word)
    gap = r"[\W_]*(?:[^\W_]+[\W_]+){0,2}?"
    for chosen in (words, words[1:] if len(words) > 2 else []):
        if not chosen:
            continue
        match = re.search(r"(?<![^\W_])" + gap.join(part(w) for w in chosen) + r"(?![^\W_])", text, re.I)
        if match and len(match.group(0)) <= len(value) * 2 + 20:
            return match.group(0)
    # the longest distinctive word the page does write ("Dolce" for a model numbered only in the address)
    for word in sorted(words, key=len, reverse=True):
        if len(word) >= 4:
            match = re.search(rf"(?<![^\W_]){re.escape(word)}(?![^\W_])", text, re.I)
            if match:
                return match.group(0)
    return ""


def _evidence(value, quote: str, url: str, unit: str | None = None) -> ProductValue:
    evidence_type = "manual" if ".pdf" in url.casefold() else "manufacturer_page"
    return ProductValue(
        value=value,
        unit=unit,
        verification_status="official_specification",
        checked_at=TODAY,
        evidence=[Evidence(
            source_url=url,
            source_type=evidence_type,
            original_text=_clean(quote),
            confidence=0.98,
            verification_status="official_specification",
            checked_at=TODAY,
        )],
    )


def detect_platform(html: str, headers: dict[str, str] | None = None) -> str:
    text = html.casefold()
    powered = str((headers or {}).get("x-powered-by", "")).casefold()
    if "cdn.shopify.com" in text or "shopify.theme" in text or "shopify-section" in text:
        return "shopify"
    if "woocommerce" in text or "wp-content/plugins/woocommerce" in text:
        return "woocommerce"
    if "shopware" in text or "data-shopware" in text or "sw-product" in text:
        return "shopware"
    if "magento" in text or "mage-cache" in text:
        return "magento"
    if "prestashop" in text:
        return "prestashop"
    if "bigcommerce" in text or "stencil-utils" in text:
        return "bigcommerce"
    if "woocommerce" in powered:
        return "woocommerce"
    return "generic-jsonld"


def _main_text(soup: BeautifulSoup) -> str:
    """Page text without menus, header, footer and sidebars (a menu item "Enthärtungsanlage"
    must not set the technology of a reverse osmosis product)."""
    copy = BeautifulSoup(str(soup), "html.parser")
    for node in copy.select("nav, header, footer, aside, script, style, noscript, [role=navigation], "
                            ".menu, .navigation, .breadcrumb, .related, .upsells, .cross-sells"):
        node.decompose()
    main = copy.select_one("main, [role=main], article, .product, #content") or copy
    return re.sub(r"\s+", " ", main.get_text(" ")).strip()


def _alnum_key(value: str) -> str:
    return re.sub(r"[^a-z0-9]", "", (value or "").casefold())


def _walk_json(value: object) -> Iterable[dict]:
    if isinstance(value, dict):
        yield value
        for child in value.values():
            yield from _walk_json(child)
    elif isinstance(value, list):
        for child in value:
            yield from _walk_json(child)


def _json_documents(soup: BeautifulSoup) -> list[object]:
    result = []
    for node in soup.select('script[type="application/ld+json"]'):
        try:
            result.append(json.loads(node.get_text()))
        except (json.JSONDecodeError, TypeError):
            continue
    if not any(node.get("@type") == "Product" for doc in result for node in _walk_json(doc) if isinstance(node, dict)):
        from crawler.html_product import synthesize_product_jsonld
        synthetic = synthesize_product_jsonld(str(soup))
        if synthetic:
            result.append(json.loads(synthetic))
    return result


def _product_node(documents: list[object], model: str) -> dict:
    products = []
    for document in documents:
        for node in _walk_json(document):
            node_type = node.get("@type")
            if node_type == "Product" or isinstance(node_type, list) and "Product" in node_type:
                products.append(node)
    expected = _key(model)
    matching = [item for item in products if expected and expected in _key(item.get("name"))]
    return (matching or products or [{}])[0]


def _specs(soup: BeautifulSoup) -> dict[str, tuple[str, str]]:
    result: dict[str, tuple[str, str]] = {}
    review = re.compile(r"(?i)(^|[-_])(jdgm|reviews?|bewertungen|recensioni|testimonials?|comments?)([-_]|$)")

    def in_review(node) -> bool:  # "Wendy: refund …", "5 Sterne: 18 (82%)" are not data of the device
        return any(review.search(name) for parent in node.parents if parent.name not in {"body", "html", None}
                   for name in (parent.get("class") or []))

    def store(label: object, value: object) -> None:
        raw_label, raw_value = _clean(label), _clean(value)
        key = _key(raw_label)
        if key and raw_value and len(key) <= 120 and len(raw_value) <= 500:
            result.setdefault(key, (raw_value, raw_value))

    def add(label: object, value: object) -> None:
        raw_label, raw_value = _clean(label), _clean(value)
        store(raw_label, raw_value)
        # Commerce themes often put an entire specification list in one list
        # item, separated by bullets.  Index each labelled segment as well.
        combined = f"{raw_label}: {raw_value}"
        for segment in re.split(r"\s*[•·]\s*", combined):
            if ":" in segment:
                nested_label, nested_value = segment.split(":", 1)
                store(nested_label, nested_value)

    for row in soup.select("tr"):
        cells = [_clean(cell.get_text(" ", strip=True)) for cell in row.select("th,td")]
        if len(cells) >= 2:
            add(cells[0], cells[1])
    for term in soup.select("dt"):
        definition = term.find_next_sibling("dd")
        if definition:
            add(term.get_text(" ", strip=True), definition.get_text(" ", strip=True))
    for item in soup.select("li, p"):
        text = _clean(item.get_text(" ", strip=True))
        if ":" in text and not in_review(item):
            label, value = text.split(":", 1)
            add(label, value)
    return result


def _lookup(specs: dict[str, tuple[str, str]], *labels: str) -> tuple[str, str] | None:
    wanted = [_key(label) for label in labels]
    for label in wanted:
        if label in specs:
            return specs[label]
    for key, value in specs.items():
        if any(label in key for label in wanted if len(label) >= 5):
            return value
    return None


def _meta(soup: BeautifulSoup, *names: str) -> str:
    for name in names:
        node = soup.find("meta", attrs={"property": name}) or soup.find("meta", attrs={"name": name})
        if node and node.get("content"):
            return _clean(node.get("content"))
    return ""


def _absolute_image(value: object, url: str) -> str:
    if isinstance(value, list):
        value = value[0] if value else ""
    if isinstance(value, dict):
        value = value.get("url") or value.get("contentUrl") or ""
    candidate = urljoin(url, _clean(value))
    # WordPress thumbnails ("…-150x150.jpg"): the full-size file has the same name without the size
    candidate = re.sub(r"-\d{2,4}x\d{2,4}(?=\.(?:jpe?g|png|webp|gif|avif)(?:\?|$))", "", candidate, flags=re.I)
    # PrestaShop thumbnails (cart_default 125 px): the large picture of the same product
    candidate = re.sub(r"(?<=[-/])(cart|small|home|medium)_default(?=[/.])", "large_default", candidate)
    if not candidate.startswith("https://") or candidate.rstrip("/") == url.rstrip("/"):
        return ""
    path = candidate.split("?", 1)[0].casefold()
    image_markers = (".jpg", ".jpeg", ".png", ".webp", ".gif", ".avif", "/cdn/", "/media/", "/image/")
    return candidate if any(marker in path for marker in image_markers) else ""


def _model_image(soup: BeautifulSoup, url: str, model: str) -> str:
    """The image that names the model: zoom links and images whose alt or file name carries it
    (North Star "…-adoucisseur-nsc14l.png", CPED alt="BWT Next" next to "BWT Next Mini 2-en-1")."""
    key = re.sub(r"[^a-z0-9]", "", (model or "").casefold())
    if len(key) < 3:
        return ""

    def usable(src: str) -> bool:
        return bool(src) and not src.startswith("data:") and not re.search(r"(?i)\.(gif|svg)(\?|$)|logo|icon|sprite|loader|vide\.", src)

    def file_key(src: str) -> str:
        return re.sub(r"[^a-z0-9]", "", src.rsplit("/", 1)[-1].split("?", 1)[0].rsplit(".", 1)[0].casefold())

    # large version behind a zoom link first
    for link in soup.select("a[href]"):
        href = link.get("href") or ""
        if re.search(r"(?i)\.(jpe?g|png|webp)(\?|$)", href) and usable(href) and key in file_key(href):
            return _absolute_image(href, url)
    exact, partial = "", ""
    for img in soup.select("img"):
        src = img.get("src") or img.get("data-src") or img.get("data-lazy-src") or ""
        if not usable(src):
            continue
        alt = re.sub(r"[^a-z0-9]", "", (img.get("alt") or "").casefold())
        if alt == key or alt.endswith(key) and len(alt) - len(key) <= 12 and not exact:
            exact = exact or src
        elif key in file_key(src) and not partial:
            partial = src
    chosen = exact or partial
    return _absolute_image(chosen, url) if chosen else ""


def _primary_image(node: dict, soup: BeautifulSoup, url: str, model: str = "") -> str:
    image = _absolute_image(node.get("image"), url)
    if image:
        return image
    og = _absolute_image(_meta(soup, "og:image", "twitter:image"), url)
    # a theme's share picture (water-tech /themes/…/share-header.jpg) is not the product
    generic = r"(?i)/themes?/|share|partage|header|default|og-image|banner|placeholder|logo|ogp|teilen|menu_image|example\.com"
    if og and re.search(generic, og):
        og = ""  # the site's share picture or logo (AQMOS-MAIN-LOGO.png, teilen-standard.jpg) is not the product
    if og:
        return og
    image = _model_image(soup, url, model)
    if image:
        return image
    # an upload whose file name shares a word with the page address ("…/uploads/…/flipper.jpg" on /produit/flipper)
    slug_words = {w for w in re.findall(r"[a-z0-9]{4,}", url.rsplit("/", 2)[-2 if url.endswith("/") else -1].casefold())}
    for candidate in soup.select("img"):
        src = _clean(candidate.get("src") or candidate.get("data-src"))
        name = src.rsplit("/", 1)[-1].casefold()
        if "upload" in src.casefold() and slug_words & set(re.findall(r"[a-z0-9]{4,}", name)):
            found = _absolute_image(src, url)
            if found:
                return found
    # Some Shopify themes omit Product JSON-LD and OpenGraph images while the
    # product gallery is still present in the main content.
    for candidate in soup.select("main img, [id*=Product] img, [class*=product] img"):
        attrs = " ".join(
            (
                _clean(candidate.get("src")),
                _clean(candidate.get("data-src")),
                _clean(candidate.get("alt")),
                _clean(candidate.get("class")),
            )
        ).casefold()
        if any(marker in attrs for marker in ("logo", "icon", "payment", "rating")):
            continue
        image = _absolute_image(candidate.get("src") or candidate.get("data-src"), url)
        if image:
            return image
    return ""


NET_PRICE = re.compile(r"(?i)\d[\d .,]*\s*€\s*(?:HT|H\.T\.)\b|€\s*hors\s+taxes?|\bprix\s+HT\b|zzgl\.?\s*(?:MwSt|USt)|"
                       r"exkl\.?\s*(?:MwSt|USt|Steuern)|excl\.?\s*(?:taxes|tax)\b|excl\.?\s*(?:VAT|BTW|IVA)|\bsin\s+IVA\b|\bIVA\s+esclusa\b|\+\s*IVA\b")
GROSS_PRICE = re.compile(r"(?i)\d[\d .,]*\s*€\s*TTC\b|inkl\.?\s*(?:MwSt|USt|Steuern)|incl\.?\s*(?:VAT|BTW|IVA)|IVA\s+incluida")


SUBSCRIPTION = re.compile(r"(?i)subscription|\babo\b|abonnement|abonnier|sparabo|suscripci|abbonamento")


def _shopify_plain_price(source: str, html: str) -> tuple[float, str] | None:
    """NU Aqua: the Shopify page's only Offer is the cheaper "System With Subscription" variant, and the word is
    not in it. /products/<handle>.json lists the variants by name: the first one without a subscription wins."""
    match = re.match(r"(https?://[^/]+)/(?:[a-z]{2}(?:-[a-z]{2})?/)?products/([^/?#]+)", source or "")
    if not match or not re.search(r"cdn\.shopify\.com|Shopify\.shop", html or ""):
        return None
    try:
        response = polite_get(f"{match.group(1)}/products/{match.group(2)}.json", headers={"User-Agent": USER_AGENT}, timeout=20)
        response.raise_for_status()
        variants = (response.json().get("product") or {}).get("variants") or []
    except Exception:
        return None
    named = [(v, " ".join(str(v.get(k) or "") for k in ("title", "option1", "option2", "option3"))) for v in variants if isinstance(v, dict)]
    if not any(SUBSCRIPTION.search(text) for _, text in named):
        return None
    plain = [(v, text) for v, text in named if not SUBSCRIPTION.search(text) and _number(str(v.get("price") or ""))]
    plain.sort(key=lambda item: 0 if re.search(r"(?i)\bonly\b|\bnur\b|ohne", item[1]) else 1)
    if not plain:
        return None
    variant, text = plain[0]
    return _number(str(variant["price"])), f"{text.strip()} {variant['price']}".strip()


def _net_price_quote(offers: dict, text: str) -> str:
    """The shop shows the price without VAT ("1 290,00 € HT", priceSpecification valueAddedTaxIncluded false):
    the quote that says so, or "" when the price includes VAT or nothing says."""
    spec = offers.get("priceSpecification")
    specs = spec if isinstance(spec, list) else [spec]
    for item in specs:
        if isinstance(item, dict) and str(item.get("valueAddedTaxIncluded")).casefold() == "false":
            return "valueAddedTaxIncluded: false"
    net = NET_PRICE.search(text or "")
    if not net or GROSS_PRICE.search(text or ""):
        return ""
    return net.group(0).strip()


def _find_quote(text: str, *terms: str) -> str:
    for term in terms:
        match = re.search(re.escape(term), text, re.I)
        if match:
            return match.group(0)
    return ""


def _official_manuals(soup: BeautifulSoup, page_url: str, request_hook=None,
                      document_hook=None) -> list[tuple[str, str]]:
    """Read one product manual linked by the official product page, without AI."""
    if PdfReader is None:
        return []
    candidates: list[tuple[int, str]] = []
    seen = set()
    for anchor in soup.select("a[href]"):
        href = urljoin(page_url, _clean(anchor.get("href")))
        label = f"{anchor.get_text(' ', strip=True)} {href}".casefold()
        if not href.startswith("https://") or ".pdf" not in href.casefold():
            continue
        if not any(term in label for term in ("anleitung", "manual", "bedienung")):
            continue
        if href in seen:
            continue
        seen.add(href)
        priority = 0 if any(term in label for term in ("deutsch", "_de.", "german")) else 1
        candidates.append((priority, href))
    for _, href in sorted(candidates)[:3]:
        try:
            if request_hook:
                request_hook(href)
            response = polite_get(href, headers={"User-Agent": USER_AGENT}, timeout=40)
            response.raise_for_status()
            if len(response.content) > 20_000_000 or not response.content.startswith(b"%PDF"):
                continue
            reader = PdfReader(BytesIO(response.content))
            text = _clean("\n".join((pdf_page.extract_text() or "") for pdf_page in reader.pages))[:200_000]
            if text:
                if document_hook:
                    document_hook(href, text, {
                        "content_type": response.headers.get("Content-Type"),
                        "content_length": len(response.content),
                        "binary_sha256": hashlib.sha256(response.content).hexdigest(),
                    })
                return [(href, text)]
        except Exception:
            continue
    return []


def _manual_quote(manuals: list[tuple[str, str]], *terms: str) -> tuple[str, str] | None:
    for manual_url, text in manuals:
        quote = _find_quote(text, *terms)
        if quote:
            return quote, manual_url
    return None


def _dimension_signature(value: str) -> tuple[float, float, float] | None:
    match = re.search(
        r"(\d+(?:[.,]\d+)?)\s*[x×]\s*(\d+(?:[.,]\d+)?)\s*[x×]\s*"
        r"(\d+(?:[.,]\d+)?)\s*(cm|mm)\b",
        value,
        re.I,
    )
    if not match:
        return None
    factor = 10 if match.group(4).casefold() == "cm" else 1
    values = sorted(float(match.group(index).replace(",", ".")) * factor for index in range(1, 4))
    return tuple(values)


def _signatures_agree(left: tuple[float, ...], right: tuple[float, ...]) -> bool:
    return len(left) == len(right) and all(
        abs(a - b) <= max(5.0, 0.03 * max(a, b)) for a, b in zip(left, right)
    )


def _manual_power_facts(manuals: list[tuple[str, str]]) -> list[tuple[str, float, str]]:
    facts = []
    pattern = re.compile(
        r"(?:Nennleistung(?:\s*\([^)]*\))?|Leistungsaufnahme)\s*:?[ ]*"
        r"(\d+(?:[.,]\d+)?)\s*W\b",
        re.I,
    )
    for manual_url, text in manuals:
        found = [
            (manual_url, float(match.group(1).replace(",", ".")), match.group(0))
            for match in pattern.finditer(text)
        ]
        facts.extend(found)
        if not found:
            candidates = list(re.finditer(r"\b(\d{2,4}(?:[.,]\d+)?)\s*W\b", text, re.I))
            values = {float(match.group(1).replace(",", ".")) for match in candidates}
            if len(values) == 1 and candidates:
                match = candidates[0]
                facts.append((manual_url, next(iter(values)), match.group(0)))
    return facts


def _manual_match(manuals: list[tuple[str, str]], pattern: str) -> tuple[re.Match, str] | None:
    compiled = re.compile(pattern, re.I)
    for manual_url, text in manuals:
        match = compiled.search(text)
        if match:
            return match, manual_url
    return None


def _brand_logo(documents: list[object], soup: BeautifulSoup, url: str) -> str:
    for document in documents:
        for node in _walk_json(document):
            node_type = node.get("@type")
            if node_type in {"Organization", "Brand"}:
                logo = _absolute_image(node.get("logo"), url)
                if logo:
                    return logo
    for image in soup.select("header img, img.logo, .logo img, [class*=logo] img"):
        attrs = " ".join((_clean(image.get("src")), _clean(image.get("alt")), _clean(image.get("class"))))
        if "logo" in attrs.casefold():
            logo = _absolute_image(image.get("src") or image.get("data-src"), url)
            if logo:
                return logo
    return ""


def load_commerce_page(url: str, model: str, snapshot: PageSnapshot | None = None) -> CommercePage:
    headers: dict = {}
    if snapshot is not None and snapshot.raw_content:
        html = snapshot.raw_content
        final_url = snapshot.url
        headers = snapshot.http_metadata
    else:
        response = polite_get(url, headers={"User-Agent": USER_AGENT}, timeout=35)
        response.raise_for_status()
        if not response.encoding or response.encoding.casefold() in {"ascii", "iso-8859-1"}:
            response.encoding = response.apparent_encoding or "utf-8"
        if "�" in response.text and response.apparent_encoding:
            response.encoding = response.apparent_encoding
        html = response.text
        final_url = str(response.url)
        headers = dict(response.headers)
    soup = BeautifulSoup(html, "lxml")
    documents = _json_documents(soup)
    parsed_snapshot = PageSnapshot(
        url=final_url,
        title=_clean(soup.title.get_text(" ", strip=True) if soup.title else ""),
        visible_text=_clean(soup.get_text("\n", strip=True))[:100_000],
        json_ld=[json.dumps(item, ensure_ascii=False) for item in documents],
        raw_content=html,
        fetch_method=snapshot.fetch_method if snapshot else "http",
        http_metadata=headers,
    )
    return CommercePage(
        platform=detect_platform(html, headers),
        soup=soup,
        snapshot=parsed_snapshot,
        product=_product_node(documents, model),
        specs=_specs(soup),
    )


def _set_boolean(target, attr: str, item: tuple[str, str] | None, url: str, invert: bool = False) -> None:
    if not item:
        return
    parsed = _boolean(item[0])
    if parsed is not None:
        setattr(target, attr, _evidence(not parsed if invert else parsed, item[1], url))


def _set_number(target, attr: str, item: tuple[str, str] | None, url: str, unit: str) -> None:
    if item and _number(item[0]) is not None:
        setattr(target, attr, _evidence(_number(item[0]), item[1], url, unit))


def _set_weight(target, item: tuple[str, str] | None, url: str) -> None:
    """Weight in kg; values given in grams ("400 g") are converted."""
    if not item or _number(item[0]) is None:
        return
    value = _number(item[0])
    raw = str(item[0]).casefold()
    if re.search(r"\d\s*(g|gr|gramm|grams?)\b", raw) and not re.search(r"\bkg\b", raw):
        value = round(float(value) / 1000, 3)
    elif re.search(r"\b(lb|lbs|pounds?)\b", raw):
        value = round(float(value) * 0.4536, 2)
    setattr(target, "weight_kg", _evidence(value, item[1], url, "kg"))


def extract_commerce_product(url: str, brand: str, model: str,
                             snapshot: PageSnapshot | None = None,
                             request_hook=None, document_hook=None) -> tuple[WaterFilterProduct, PageSnapshot, str]:
    page = load_commerce_page(url, model, snapshot=snapshot)
    soup, node, specs = page.soup, page.product, page.specs
    source = page.snapshot.url
    page_visible_text = page.snapshot.visible_text
    manuals = _official_manuals(
        soup, source, request_hook=request_hook, document_hook=document_hook
    )
    if manuals:
        page.snapshot.visible_text += "\n" + "\n".join(text for _, text in manuals)
    structured_title = _clean(node.get("name"))
    document_title = _clean(soup.title.get_text(" ", strip=True) if soup.title else "")
    title = structured_title or _clean((soup.select_one("h1") or soup.title).get_text(" ", strip=True))
    if (
        structured_title
        and document_title
        and re.search(r"(?:\s/\s|\b(?:replacement|carbon|voc)\s+filter\b|\bcartridge\b)", structured_title, re.I)
        and re.search(r"\breverse\s+osmosis\b|\bRO\b", document_title, re.I)
    ):
        title = document_title
    # Shop titles carry slogans after "|" or "–" ("riva Multi SLIM – Der Duschfilter für …"): keep the product part.
    title = unescape(unescape(title or ""))
    if "%" in title:  # "Doulton%C2%AE …": an encoded name from the shop's data
        from urllib.parse import unquote
        title = unquote(title)
    title = re.sub(r"[®™]", "", title).strip()
    # "- 1/2" IG / Ja / Ja": variant choices, never part of the name
    title = re.sub(r'\s+-\s+[^-]{0,40}\s/\s.*$', "", title).strip()
    # "– Schlauchanschlussset: Ja": a variant attribute, never part of the name
    title = re.sub(r"\s+[–—-]\s+[^–—|:]{2,40}:\s*[^–—|]{1,40}$", "", title).strip()
    parts = re.split(r"\s+[|–—]\s+|\s+-\s+", title, maxsplit=1)
    head = parts[0].strip()
    tail = parts[1] if len(parts) > 1 else ""
    slogan = bool(re.search(r"(?i)\b(der|die|das|dein|ihr|ihre|für|jetzt|online|kaufen|shop|bestellen|günstig|"
                            r"versandkostenfrei|offizieller?|your|buy|official|store)\b", tail)) \
        or (brand and tail.strip().casefold() == brand.casefold())
    model_in_head = bool(model) and model.casefold() in head.casefold()
    # after " | " shops put a category or slogan; keep it only when the model is not in the head
    if tail and len(head) >= 3 and (model_in_head and " | " in title or slogan and (
            not model or model_in_head or model.casefold() not in title.casefold())):
        title = head
    # a slogan as headline ("Leistungsstark, flexibel. Wasseraufbereitung … mit den ASANA® Mobi-Connect-Anlagen")
    if model and len(title.split()) >= 8:
        title = f"{brand} {model}".strip() if brand else model
    # the page name is the site's name ("TRINK K LAR - OSMOSE Wasserfilter"): brand + model says more
    if model and model.casefold() not in title.casefold() and _alnum_key(model) not in _alnum_key(title):
        title = f"{brand} {model}".strip() if brand else model
    from crawler.candidate_worker import GENERIC_MODEL_WORDS
    words = re.findall(r"[\wäöüß]+", (title or "").casefold())
    if document_title and words and all(w in GENERIC_MODEL_WORDS for w in words):
        doc_head = re.split(r"\s+[|–—]\s+|\s+-\s+", document_title, maxsplit=1)[0].strip()
        if doc_head and (not model or model.casefold() in doc_head.casefold()):
            title = doc_head  # JSON-LD name "Duschfilter" says nothing; the page title names the product
    image = _primary_image(node, soup, source, model)
    documents = _json_documents(soup)
    logo = _brand_logo(documents, soup, source)

    product = WaterFilterProduct()
    # "ASANA®" on the page for brand "Asana": quote the page's own spelling
    brand_hit = re.search(re.escape(brand), page.snapshot.evidence_text, re.I) if brand else None
    if brand and not brand_hit:
        # "TAPP Water" written "Tappwater" or "TAPP-Water": the same words without spaces or case
        words = re.findall(r"[^\W_]+", brand)
        if words:
            brand_hit = re.search(r"(?<![^\W_])" + r"[\W_]*".join(map(re.escape, words)) + r"(?![^\W_])",
                                  page.snapshot.evidence_text, re.I)
        if not brand_hit and words and len(words[0]) >= 3:
            brand_hit = re.search(rf"(?<![^\W_]){re.escape(words[0])}(?![^\W_])", page.snapshot.evidence_text, re.I)  # "TAPP"
    brand_quote = brand_hit.group(0) if brand_hit else brand
    product.identity.brand = _evidence(brand, brand_quote, source)
    text = page.snapshot.evidence_text
    model_quote = model if model and model in text else (_flex_quote(model, text) or title)
    product.identity.model = _evidence(model, model_quote, source)
    name_quote = title if title in text else (_flex_quote(title, text) or model_quote)
    product.identity.product_name = _evidence(title, name_quote, source)
    product.identity.manufacturer_name = _evidence(brand, brand_quote, source)
    sku = _clean(node.get("mpn") or node.get("sku"))
    if sku:
        product.identity.sku_mpn = _evidence(sku, sku, source)
    product.identity.brand_logo = ProductImage(url=logo or None, source_url=source, alt_text=brand, role="brand_logo", product_model=model)
    product.image = ProductImage(url=image or None, source_url=source, alt_text=title, role="primary", product_model=model)
    product.images = [product.image] if image else []

    structured_description = _clean(node.get("description")) or _meta(soup, "description", "og:description")
    scoped_text = f"{title} {structured_description}"
    haystack = scoped_text.casefold()
    technology = classify_technology(
        source, scoped_text, page_visible_text, page.snapshot.evidence_text, specs,
        find_quote=_find_quote, lookup=_lookup,
        keyword_text=_main_text(soup),
    )
    technology_quote = technology[1] if technology and technology[0] == "Reverse Osmosis" else ""
    if technology:
        product.system.technology = _evidence(technology[0], technology[1], source)

    installation = classify_installation(
        source, scoped_text, page_visible_text, specs, manuals,
        find_quote=_find_quote, lookup=_lookup, manual_quote=_manual_quote,
    )
    if installation:
        product.system.installation_type = _evidence(installation[0], installation[1], installation[2])

    _set_boolean(product.system, "tankless", _lookup(specs, "tankless", "tanklos"), source)
    _set_boolean(product.system, "tankless", _lookup(specs, "tank available", "tank vorhanden"), source, invert=True)
    _set_boolean(product.system, "electricity_required", _lookup(specs, "power connection required", "stromanschluss erforderlich"), source)
    _set_boolean(product.system, "built_in_pump", _lookup(specs, "booster pump", "integrated pump", "pumpe"), source)

    stages = _lookup(specs, "filtration stages", "filter stages", "filterstufen", "anzahl filterstufen")
    stages_source = source
    if not stages:
        matches = list(re.finditer(r"\b(\d{1,2})[- ](?:stage|stufige|stufen)\b", scoped_text, re.I))
        values = {match.group(1) for match in matches}
        stages = (matches[0].group(1), matches[0].group(0)) if len(values) == 1 else None
    if not stages:
        for manual_url, manual_text in manuals:
            matches = list(re.finditer(r"\b(\d{1,2})[- ](?:stage|stufige|stufen)\b", manual_text, re.I))
            values = {match.group(1) for match in matches}
            if len(values) == 1:
                stages = (matches[0].group(1), matches[0].group(0))
                stages_source = manual_url
                break
    if stages and stages_source == source and stages[1] not in page_visible_text:
        stage_value = _single_integer(stages[0])
        exact_stage = re.search(
            rf"\b{stage_value}[- ](?:stage|stufige|stufen)\b",
            page_visible_text,
            re.I,
        ) if stage_value is not None else None
        if exact_stage:
            stages = (stages[0], exact_stage.group(0))
    if stages and _single_integer(stages[0]) is not None:
        stage_count = _single_integer(stages[0])
        product.filtration.advertised_stage_count = _evidence(stage_count, stages[1], stages_source)
    physical_filters = _lookup(specs, "physical filter count", "filter count", "anzahl filter")
    if physical_filters and _single_integer(physical_filters[0]) is not None:
        product.filtration.physical_filter_count = _evidence(
            _single_integer(physical_filters[0]), physical_filters[1], source
        )
    elif manuals:
        manual_stages = _manual_match(manuals, r"\b1st\s+stage\b.*?\b2nd\s+stage\b.*?\b3rd\s+stage\b")
        if manual_stages:
            product.filtration.physical_filter_count = _evidence(3, manual_stages[0].group(0), manual_stages[1])
    if technology_quote:
        product.filtration.membrane_type = _evidence("Reverse Osmosis", technology_quote, source)

    capacity = _lookup(specs, "ro membrane capacity", "membrane capacity", "membranleistung", "capacity gpd")
    capacity_source = source
    if not capacity:
        candidate = _lookup(specs, "durchflussrate", "flow rate")
        capacity = candidate if candidate and re.search(r"\bGPD\b", candidate[0], re.I) else None
    if not capacity:
        # Some shops label cartridges by name (for example "Filter PRO 100")
        # and put the actual membrane rating only in the value. Accept it only
        # when all specification values agree on one GPD number.
        spec_matches = []
        for value, quote in specs.values():
            match = re.search(r"\b(\d{2,4})\s*GPD\b", value, re.I)
            if match:
                spec_matches.append((match.group(1), quote))
        spec_values = {item[0] for item in spec_matches}
        capacity = spec_matches[0] if len(spec_values) == 1 else None
    if not capacity:
        matches = list(re.finditer(r"\b(\d{2,4})\s*GPD\b", scoped_text, re.I))
        values = {match.group(1) for match in matches}
        capacity = (matches[0].group(1), matches[0].group(0)) if len(values) == 1 else None
    if not capacity:
        for manual_url, manual_text in manuals:
            matches = list(re.finditer(r"\b(\d{2,4})\s*GPD\b", manual_text, re.I))
            values = {match.group(1) for match in matches}
            if len(values) == 1:
                capacity = (matches[0].group(1), matches[0].group(0))
                capacity_source = manual_url
                break
    if capacity and _integer(capacity[0]) is not None:
        gpd = _integer(capacity[0])
        product.filtration.membrane_capacity_gpd = _evidence(gpd, capacity[1], capacity_source, "GPD")
        product.performance.rated_capacity_gpd = _evidence(gpd, capacity[1], capacity_source, "GPD")

    flow = _lookup(
        specs,
        "durchflussrate kalt",
        "durchflussrate",
        "clear water flow rate",
        "purified water flow rate",
        "flow rate",
        "durchfluss",
        "wasserleistung",
        "prod acqua",
        "produzione acqua",
        "portata",
    )
    if flow and re.search(r"(?:l\s*/\s*(?:min|h)|liter.*(?:minute|hour|stunde)|litre.*(?:minute|hour))", flow[0], re.I):
        value = _number(flow[0])
        if value is not None:
            if re.search(r"(?:l/h|liter.*hour|litre.*hour)", flow[0], re.I):
                value = round(value / 60, 3)
            product.performance.dispensing_flow_lpm = _evidence(value, flow[1], source, "L/min")
    ratio = _lookup(specs, "pure water-to-drain ratio", "pure to drain ratio", "reinwasser-abwasser-verhaeltnis", "wastewater ratio")
    if ratio:
        product.performance.pure_to_drain_ratio = _evidence(ratio[0], ratio[1], source)

    dimensions = _lookup(specs, "dimensions product", "product dimensions", "dimensions", "abmessungen", "masse")
    dimensions_source = source
    if not dimensions:
        match = re.search(r"\b\d+(?:[.,]\d+)?\s*[x×]\s*\d+(?:[.,]\d+)?\s*[x×]\s*\d+(?:[.,]\d+)?\s*(?:cm|mm|in(?:ch(?:es)?)?)\b", page_visible_text, re.I)
        dimensions = (match.group(0), match.group(0)) if match else None
    if not dimensions:
        for manual_url, manual_text in manuals:
            match = re.search(r"\b\d+(?:[.,]\d+)?\s*[x×]\s*\d+(?:[.,]\d+)?\s*[x×]\s*\d+(?:[.,]\d+)?\s*(?:cm|mm|in(?:ch(?:es)?)?)\b", manual_text, re.I)
            if match:
                dimensions = (match.group(0), match.group(0))
                dimensions_source = manual_url
                break
    if dimensions and dimensions_source == source:
        page_signature = _dimension_signature(dimensions[0])
        manual_dimension_facts = []
        for manual_url, manual_text in manuals:
            match = re.search(
                r"\b\d+(?:[.,]\d+)?\s*[x×]\s*\d+(?:[.,]\d+)?\s*[x×]\s*"
                r"\d+(?:[.,]\d+)?\s*(?:cm|mm|in(?:ch(?:es)?)?)\b",
                manual_text,
                re.I,
            )
            if match and _dimension_signature(match.group(0)):
                manual_dimension_facts.append((manual_url, match.group(0), _dimension_signature(match.group(0))))
        manual_signatures = {item[2] for item in manual_dimension_facts}
        if page_signature and manual_signatures and not any(
            _signatures_agree(page_signature, signature) for signature in manual_signatures
        ):
            product.unmapped_attributes.append(UnmappedAttribute(
                original_name="conflict.physical.dimensions_raw.page",
                value=dimensions[0], source_url=source, evidence=dimensions[1],
                extraction_method="html", confidence=0.4,
                parser_version="2", schema_version=product.schema_version,
            ))
            for manual_url, manual_value, _ in manual_dimension_facts:
                product.unmapped_attributes.append(UnmappedAttribute(
                    original_name="conflict.physical.dimensions_raw.manual",
                    value=manual_value, source_url=manual_url, evidence=manual_value,
                    extraction_method="pdf", confidence=0.4,
                    parser_version="2", schema_version=product.schema_version,
                ))
            dimensions = None
    if dimensions:
        normalized_dimensions = re.sub(r"(?<=\d)\s*[^\w\s.,]\s*(?=\d)", " × ", dimensions[0])
        product.physical.dimensions_raw = _evidence(normalized_dimensions, dimensions[1], dimensions_source)
    _set_weight(product.physical, _lookup(specs, "net weight", "weight", "gewicht netto", "gewicht", "peso netto", "peso", "poids"), source)
    _set_boolean(product.water_output, "remineralization", _lookup(specs, "remineralization", "remineralisierung"), source)
    if product.water_output.remineralization.value is None:
        remineralization_quote = _find_quote(
            scoped_text, "remineralization", "remineralisation", "remineralisierung"
        )
        if remineralization_quote:
            product.water_output.remineralization = _evidence(
                True, remineralization_quote, source
            )
    _set_boolean(product.water_output, "hot_water", _lookup(specs, "hot water", "heisswasser"), source)
    _set_boolean(product.water_output, "cold_water", _lookup(specs, "active water cooling", "cold water", "kaltwasser"), source)
    _set_boolean(product.protection, "uv_disinfection", _lookup(specs, "uv disinfection", "uv sterilization", "uv-desinfektion"), source)
    _set_boolean(product.smart_features, "display", _lookup(specs, "display"), source)
    _set_boolean(product.smart_features, "filter_life_indicator", _lookup(specs, "filter replacement indicator", "filterstatusanzeige"), source)
    _set_boolean(product.smart_features, "outlet_tds_display", _lookup(specs, "tds display", "tds-anzeige"), source)

    if manuals:
        tankless = _manual_match(manuals, r"\btankless\s+(?:reverse osmosis|RO)\s+system\b")
        if product.system.tankless.value is None and tankless:
            product.system.tankless = _evidence(True, tankless[0].group(0), tankless[1])

        temperature = _manual_match(
            manuals,
            r"Min\.?\s*(\d+(?:[.,]\d+)?)\s*[º°]?\s*F\s*,?\s*Max\.?\s*(\d+(?:[.,]\d+)?)\s*[º°]?\s*F",
        )
        if temperature:
            quote, manual_url = temperature[0].group(0), temperature[1]
            product.performance.minimum_feed_temperature = _evidence(
                float(temperature[0].group(1).replace(",", ".")), quote, manual_url, "°F"
            )
            product.performance.maximum_feed_temperature = _evidence(
                float(temperature[0].group(2).replace(",", ".")), quote, manual_url, "°F"
            )

        pressure = _manual_match(
            manuals,
            r"Min\.?\s*(\d+(?:[.,]\d+)?)\s*psi\s*,?\s*Max\.?\s*(\d+(?:[.,]\d+)?)\s*psi",
        )
        if pressure:
            quote, manual_url = pressure[0].group(0), pressure[1]
            product.performance.minimum_inlet_pressure = _evidence(
                float(pressure[0].group(1).replace(",", ".")), quote, manual_url, "psi"
            )
            product.performance.maximum_inlet_pressure = _evidence(
                float(pressure[0].group(2).replace(",", ".")), quote, manual_url, "psi"
            )

        rated_flow = _manual_match(manuals, r"(?:Rated\s+flow\s*)?(\d+(?:[.,]\d+)?)\s*gallons?/m\b")
        if product.performance.dispensing_flow_lpm.value is None and rated_flow:
            gallons_per_minute = float(rated_flow[0].group(1).replace(",", "."))
            product.performance.dispensing_flow_lpm = _evidence(
                round(gallons_per_minute * 3.785411784, 3), rated_flow[0].group(0), rated_flow[1], "L/min"
            )

        voltage_manual = _manual_match(manuals, r"\b\d{2,3}\s*[-–]\s*\d{2,3}\s*VAC\b")
        if product.electrical.voltage.value is None and voltage_manual:
            product.electrical.voltage = _evidence(
                _clean(voltage_manual[0].group(0)), voltage_manual[0].group(0), voltage_manual[1]
            )
        frequency_manual = _manual_match(manuals, r"\b\d{2,3}\s*[-–]\s*\d{2,3}\s*HZ\b")
        if product.electrical.frequency_hz.value is None and frequency_manual:
            product.electrical.frequency_hz = _evidence(
                _clean(frequency_manual[0].group(0)).removesuffix("HZ").strip(),
                frequency_manual[0].group(0), frequency_manual[1], "Hz",
            )

        smart_faucet = _manual_match(manuals, r"\bSmart\s+RO\s+Faucet\b")
        if product.smart_features.smart_faucet.value is None and smart_faucet:
            product.smart_features.smart_faucet = _evidence(True, smart_faucet[0].group(0), smart_faucet[1])
        filter_indicator = _manual_match(manuals, r"\bFilter\s+[Ll]ife\s+[Ii]ndicator\b")
        if product.smart_features.filter_life_indicator.value is None and filter_indicator:
            product.smart_features.filter_life_indicator = _evidence(
                True, filter_indicator[0].group(0), filter_indicator[1]
            )
        tds_display = _manual_match(
            manuals,
            r"\btest(?:s|ing)?\s+the\s+TDS\b[^.?!]{0,160}\bdisplay(?:s|ed)?\s+(?:it\s+)?on\s+the\s+(?:faucet\s+)?screen\b",
        )
        if product.smart_features.outlet_tds_display.value is None and tds_display:
            product.smart_features.outlet_tds_display = _evidence(True, tds_display[0].group(0), tds_display[1])
        automatic_flush = _manual_match(manuals, r"\bautomatically\s+flush(?:ed)?\s+for\s+30\s+seconds\b")
        if product.protection.automatic_flush.value is None and automatic_flush:
            product.protection.automatic_flush = _evidence(
                True, automatic_flush[0].group(0), automatic_flush[1]
            )
        leak_detection = _manual_match(manuals, r"\bLeakage\s+detection\s+system\b")
        if product.protection.leak_detection.value is None and leak_detection:
            product.protection.leak_detection = _evidence(True, leak_detection[0].group(0), leak_detection[1])

        tds_reduction = _manual_match(
            manuals, r"TDS\s+removing\s+rate.*?about\s+(\d+(?:[.,]\d+)?)\s*[-–]\s*(\d+(?:[.,]\d+)?)%"
        )
        if product.performance.tds_reduction_percent.value is None and tds_reduction:
            product.performance.tds_reduction_percent = _evidence(
                f"{tds_reduction[0].group(1)}–{tds_reduction[0].group(2)}",
                tds_reduction[0].group(0), tds_reduction[1], "%",
            )
        warranty = _manual_match(manuals, r"\b(ONE|TWO|THREE|\d+)\s+YEAR\s+LIMITED.*?WARRANTY\b")
        if product.commercial.warranty_years.value is None and warranty:
            years = {"one": 1, "two": 2, "three": 3}.get(warranty[0].group(1).casefold())
            years = years if years is not None else int(warranty[0].group(1))
            product.commercial.warranty_years = _evidence(
                years, warranty[0].group(0), warranty[1], "years"
            )

    voltage = _lookup(specs, "mains voltage", "voltage", "spannung", "alimentazione elettrica", "tensione", "tension")
    if voltage:
        product.electrical.voltage = _evidence(voltage[0], voltage[1], source)
    power = _lookup(specs, "power watt", "rated power", "max power", "leistung", "massima potenza", "potenza", "puissance", "potencia")
    if power and not re.search(r"\b(?:W|Watt)\b", power[0], re.I):
        power = None
    page_power = _number(power[0]) if power else None
    manual_power_facts = _manual_power_facts(manuals)
    manual_power = {item[1] for item in manual_power_facts}
    if page_power is not None and manual_power and all(abs(page_power - value) > 1 for value in manual_power):
        product.unmapped_attributes.append(UnmappedAttribute(
            original_name="conflict.electrical.maximum_power_w.page",
            value=page_power, unit="W", source_url=source, evidence=power[1],
            extraction_method="html", confidence=0.4,
            parser_version="2", schema_version=product.schema_version,
        ))
        for manual_url, manual_value, manual_quote in manual_power_facts:
            product.unmapped_attributes.append(UnmappedAttribute(
                original_name="conflict.electrical.maximum_power_w.manual",
                value=manual_value, unit="W", source_url=manual_url, evidence=manual_quote,
                extraction_method="pdf", confidence=0.4,
                parser_version="2", schema_version=product.schema_version,
            ))
        power = None
    if page_power is None and len(manual_power) == 1 and manual_power_facts:
        manual_url, manual_value, manual_quote = manual_power_facts[0]
        product.electrical.maximum_power_w = _evidence(
            manual_value, manual_quote, manual_url, "W"
        )
    else:
        _set_number(product.electrical, "maximum_power_w", power, source, "W")

    offers = node.get("offers") or {}
    if isinstance(offers, list):
        # "System With Subscription" / "Abo" is a cheaper price bound to a filter plan: the plain price is the first other
        plain = [o for o in offers if isinstance(o, dict) and not SUBSCRIPTION.search(json.dumps(o, ensure_ascii=False))]
        offers = (plain or offers or [{}])[0]
    if isinstance(offers, dict):
        price = offers.get("price") or offers.get("lowPrice")
        currency = _clean(offers.get("priceCurrency"))
        if price is not None and _number(str(price)) is not None:
            product.commercial.current_price = _evidence(_number(str(price)), str(price), source, currency or None)
            plain = _shopify_plain_price(source, str(soup)[:400000])
            if plain:
                product.commercial.current_price = _evidence(plain[0], plain[1], source, currency or None)
            net = _net_price_quote(offers, page_visible_text)
            if net:
                product.commercial.price_excludes_vat = _evidence(True, net, source)
        if currency:
            product.commercial.currency = _evidence(currency, currency, source)
    product.sources = ProductSources(
        manufacturer_url=source,
        additional_urls=[manual_url for manual_url, _ in manuals],
    )
    mapped_labels = (
        "installation", "montage", "stage", "stufe", "filter count", "membrane",
        "capacity", "gpd", "durchfluss", "flow rate", "ratio", "abwasser",
        "dimension", "abmess", "masse", "weight", "gewicht", "remineral",
        "hot water", "heisswasser", "cold water", "kaltwasser", "uv ", "display",
        "filter replacement", "filterstatus", "tds", "voltage", "spannung",
        "power", "leistung", "peso", "poids", "potenza", "alimentazione elettrica", "price", "preis", "currency", "waehrung",
    )
    for label, (raw_value, evidence) in specs.items():
        if any(term in label for term in mapped_labels):
            continue
        if not raw_value or len(raw_value) > 500 or len(evidence) > 1000:
            continue
        product.unmapped_attributes.append(UnmappedAttribute(
            original_name=label,
            value=raw_value,
            source_url=source,
            evidence=evidence,
            extraction_method="html",
            confidence=0.75,
            parser_version="2",
            schema_version=product.schema_version,
        ))
    return product, page.snapshot, page.platform
