"""Product data for shops without Product JSON-LD: schema.org microdata, Open Graph product tags,
or a plain shop page (h1 + price + add-to-cart button). The result is a synthetic Product JSON-LD
string, so the rest of the pipeline works unchanged."""
from __future__ import annotations

import json
import re
from html import unescape

CART_WORDS = re.compile(r"(?i)in den warenkorb|warenkorb legen|add to cart|ajouter au panier|aggiungi al carrello|"
                        r"añadir al carrito|in winkelwagen|jetzt kaufen|buy now|kaufen</")
_NUM = r"(?<![\d.,])(\d{1,3}(?:[.,'’ \u00a0]\d{3})+(?:[.,]\d{2}|\.–|,-)?(?![\d])|\d+(?:[.,]\d{2}|\.–|,-)?(?![\d.,]\d))"
_CUR = r"(€|EUR|CHF|Fr\.)"
# currency first ("CHF 1,095.00"), then number first with at most one space and no line break ("1.095,00 €")
PRICE_CURRENCY_FIRST = re.compile(_CUR + r"[ \u00a0]?" + _NUM)
PRICE_NUMBER_FIRST = re.compile(r"(?<![\w-])" + _NUM + r"[ \u00a0]?" + _CUR)


class _Match:
    def __init__(self, amount: str, currency: str):
        self.amount, self.currency = amount, currency


def _find_price(text: str):
    first = PRICE_CURRENCY_FIRST.search(text)
    second = PRICE_NUMBER_FIRST.search(text)
    if first and (not second or first.start() <= second.start()):
        return _Match(first.group(2), first.group(1))
    if second:
        return _Match(second.group(1), second.group(2))
    return None


def _price_from_elements(html: str):
    """Price inside the product's own price element (.price, .woocommerce-Price-amount, .product-price)."""
    try:
        from bs4 import BeautifulSoup
    except ImportError:
        return None
    soup = BeautifulSoup(_without_side_blocks(html), "html.parser")
    for node in soup.select(".woocommerce-Price-amount, .product-detail-price, .product-price, [class*=price]"):
        found = _find_price(re.sub(r"\s+", " ", node.get_text(" ")))
        if found:
            return found
    return None


def _meta(html: str, prop: str) -> str | None:
    for pattern in (rf'<meta[^>]+(?:property|name)=["\']{re.escape(prop)}["\'][^>]+content=["\']([^"\']+)',
                    rf'<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\']{re.escape(prop)}["\']'):
        match = re.search(pattern, html, re.I)
        if match:
            return unescape(match.group(1)).strip()
    return None


def _itemprop(html: str, prop: str) -> str | None:
    match = re.search(rf'itemprop=["\']{prop}["\'][^>]*content=["\']([^"\']+)', html, re.I) or \
        re.search(rf'content=["\']([^"\']+)["\'][^>]*itemprop=["\']{prop}["\']', html, re.I) or \
        re.search(rf'itemprop=["\']{prop}["\'][^>]*>([^<]{{1,200}})<', html, re.I)
    if match:
        return unescape(match.group(1)).strip()
    if prop == "image":
        img = re.search(r'<img[^>]+itemprop=["\']image["\'][^>]+src=["\']([^"\']+)', html, re.I)
        return img.group(1) if img else None
    return None


def _price_number(text: str | None) -> float | None:
    """1,095.00 / 1'095.00 / 1.095,00 / 1 095,00 / 895.00 / 49.– → number."""
    if not text:
        return None
    value = re.sub(r"[\s'’\u00a0]", "", text.strip()).replace(".–", "").replace(",-", "")
    value = re.sub(r"[^\d.,]", "", value)
    if not value:
        return None
    # "1928.1", "2699.0" (itemprop price) have one decimal digit: a thousands group always has three
    decimal = re.search(r"[.,](\d{1,2})$", value)
    if decimal:
        whole = re.sub(r"[.,]", "", value[:decimal.start()])
        value = f"{whole}.{decimal.group(1)}"
    else:
        value = re.sub(r"[.,]", "", value)
    try:
        return float(value)
    except ValueError:
        return None


def has_product_jsonld(json_ld: list[str]) -> bool:
    return any(re.search(r'"@type"\s*:\s*(?:\[[^\]]*)?"Product"', raw or "") for raw in json_ld)


def _without_side_blocks(html: str) -> str:
    """Markup without menus, footer and "related / similar / recommended products" blocks, whose own
    cart buttons say nothing about whether this page is a single product."""
    try:
        from bs4 import BeautifulSoup
    except ImportError:
        return html
    soup = BeautifulSoup(html, "html.parser")
    selector = ("nav, header, footer, aside, script, style, [class*=related], [class*=upsell], [class*=cross-sell], "
                "[class*=crosssell], [class*=similar], [class*=recommend], [class*=slider], [class*=carousel], "
                "[class*=swiper], [id*=related], [class*=minicart], [class*=mini-cart], [class*=offcanvas]")
    for node in soup.select(selector):
        node.decompose()
    return str(soup)


def _product_scope(html: str) -> str:
    """The Product itemscope with nested itemscopes removed: a review's itemprop=name
    ("guter Preis, tolle Anlage") must not become the product name."""
    try:
        from bs4 import BeautifulSoup
    except ImportError:
        return html
    soup = BeautifulSoup(html, "html.parser")
    product = soup.find(attrs={"itemtype": re.compile(r"schema\.org/Product", re.I)})
    if product is None:
        return html
    for nested in product.find_all(attrs={"itemscope": True}):
        nested.decompose()
    return str(product)


TECHNICAL_HEADING = re.compile(
    r"(?i)^\s*(?:technische\s+(?:daten|details|angaben)|technical\s+(?:data|specifications?|details)|specifications?|"
    r"dati\s+tecnici|scheda\s+tecnica|caratteristiche\s+tecniche|specifiche\s+tecniche|"
    r"(?:caractéristiques|donn[ée]es|fiche)\s+techniques?|(?:datos|ficha|caracter[íi]sticas)\s+t[ée]cnic[oa]s?|"
    r"technische\s+(?:gegevens|specificaties))\b[\s:–—-]*")
# what a data sheet of a water device lists; a comparison or an impurity table has none of these labels
TECHNICAL_LABEL = re.compile(
    r"(?i)druck|pressure|pressione|pression|presi[óo]n|durchfluss|flow|portata|d[ée]bit|caudal|leistung|power|potenza|"
    r"puissance|potencia|spannung|voltage|alimentazione|alimentation|alimentaci[óo]n|gewicht|weight|peso|poids|"
    r"abmessung|ma[ßs]e\b|dimension|temperatur|anschluss|connection|attacco|raccord|conexi[óo]n|membran|kapazit[äa]t|"
    r"capacity|capacit[àé]|capacidad|harz|resin|r[ée]sine|prod\.? ?acqua|pompa|pump|pr[ée]-?\s?filt|filterfeinheit")
_NOT_IN_NAME = re.compile(r"(?i)^(?:(?:dell[’']|dell[ao]|del|dei|degli|der|des|die|das|vom|von|für|of|the|for|du|de|la|le|l[’']|d[’']|"
                          r"nostro|impianto|modello|modell|model|modèle|modelo|gerät|system|sistema|erogatore|depuratore)\s*)+(?=\S)")


def technical_sheet(html: str) -> tuple[list[str], int]:
    """(device names printed in the headings of the data sheets, number of different technical rows).

    A manufacturer without a shop marks nothing up as a product, but prints a data sheet: "Dati tecnici
    dell'impianto Gold Evolution 130" above a table of pressure, power, membrane and weight."""
    try:
        from bs4 import BeautifulSoup
    except ImportError:
        return [], 0
    soup = BeautifulSoup(_without_side_blocks(html), "html.parser")
    labels: set[str] = set()
    for row in soup.select("tr"):
        cells = [re.sub(r"\s+", " ", cell.get_text(" ")).strip() for cell in row.select("th, td")]
        if len(cells) == 2 and cells[1] and len(cells[0]) <= 70 and TECHNICAL_LABEL.search(cells[0]):
            labels.add(cells[0].casefold())
    for term in soup.select("dt"):
        label = re.sub(r"\s+", " ", term.get_text(" ")).strip()
        if term.find_next_sibling("dd") and len(label) <= 70 and TECHNICAL_LABEL.search(label):
            labels.add(label.casefold())
    names = []
    for heading in soup.select("h1, h2, h3, h4"):
        text = re.sub(r"\s+", " ", heading.get_text(" ")).strip()
        match = TECHNICAL_HEADING.match(text)
        if match:
            name = _NOT_IN_NAME.sub("", text[match.end():]).strip(" :–—-")
            # a name starts with a capital or a digit; "per la casa" does not
            if 2 <= len(name) <= 50 and len(name.split()) <= 5 and re.match(r"[A-ZÄÖÜ0-9]", name) and name not in names:
                names.append(name)
    return names, len(labels)


def _sheet_name(names: list[str], h1: str) -> str | None:
    """The one device a page describes: the heading's name, or the family name when the page lists its sizes
    ("Gold Evolution 130" and "Gold Evolution 150" are the sizes of "Gold Evolution")."""
    if len(names) > 1:
        common = []
        for words in zip(*(name.split() for name in names)):
            if len({word.casefold() for word in words}) > 1:
                break
            common.append(words[0])
        return " ".join(common) or None  # different devices on one page: no single product
    if names:
        return names[0]
    # without a named data sheet the headline itself must carry a model code
    code = re.search(r"\b[A-ZÄÖÜ][\w-]*[ -]?\d+\b", h1)
    if not code or len(h1.split()) > 9:
        return None
    # "Erogatore acqua domestico a osmosi inversa GoldSlim 90": the code at the end of a descriptive headline
    return code.group(0) if len(h1.split()) > 5 and h1.endswith(code.group(0)) else h1


def _currency(token: str | None) -> str | None:
    if not token:
        return None
    return "EUR" if token in {"€", "EUR"} else "CHF"


def synthesize_product_jsonld(html: str, url: str | None = None) -> str | None:
    if not html:
        return None
    microdata = re.search(r'itemtype=["\']https?://schema\.org/Product["\']', html, re.I)
    og_product = (_meta(html, "og:type") or "").casefold().startswith("product")
    h1 = re.search(r"<h1[^>]*>(.*?)</h1>", html, re.I | re.S)
    h1_text = unescape(re.sub(r"<[^>]+>", " ", h1.group(1))).strip() if h1 else ""
    h1_text = re.sub(r"\s+", " ", h1_text)
    # one product page has one or two cart buttons; a category page or a big "related" block has many
    cart_count = len(CART_WORDS.findall(_without_side_blocks(html)))
    cart = 1 <= cart_count <= 3
    title_name = _meta(html, "og:title")
    if not title_name:
        t = re.search(r"<title[^>]*>(.*?)</title>", html, re.I | re.S)
        title_name = unescape(t.group(1)).strip() if t else ""
    title_name = re.split(r"\s+[|–—-]\s+", title_name or "", maxsplit=1)[0].strip()
    sheet_name = None
    if not (microdata or og_product or (cart and (h1_text or title_name))):
        names, rows = technical_sheet(html)
        sheet_name = _sheet_name(names, h1_text) if rows >= 3 else None
        if not sheet_name:
            return None

    own = _product_scope(html) if microdata else html  # without nested Review/Offer/Brand/Person scopes
    name = (_itemprop(own, "name") if microdata else None) or (_meta(html, "og:title") if og_product else None) \
        or sheet_name or h1_text or title_name
    price = _price_number(_itemprop(html, "price") or _meta(html, "product:price:amount") or _meta(html, "og:price:amount"))
    currency = _itemprop(html, "priceCurrency") or _meta(html, "product:price:currency")
    if price is None and (cart or og_product):
        match = _price_from_elements(html)
        if match is None:
            body = re.sub(r"<(script|style)\b[^>]*>.*?</\1>", " ", _without_side_blocks(html), flags=re.I | re.S)
            match = _find_price(unescape(re.sub(r"<[^>]+>", " ", body)))
        if match:
            price = _price_number(match.amount)
            currency = currency or _currency(match.currency)
    if price is not None and not currency:
        # a Shopify currency switcher lists "CHF" on a .de shop: only a .ch address or CHF prices without euro prices
        host_ch = bool(url and re.search(r"\.ch(/|$|:)", url.split("?")[0]))
        text = unescape(re.sub(r"<[^>]+>", " ", html))
        chf_prices = re.search(r"\bCHF[ \u00a0]?\d|\d[ \u00a0]?CHF\b", text)
        euro_prices = re.search(r"€|\bEUR[ \u00a0]?\d|\d[ \u00a0]?EUR\b", text)
        currency = "CHF" if host_ch or (chf_prices and not euro_prices) else "EUR"
    image = (_itemprop(own, "image") if microdata else None) or _meta(html, "og:image")
    sku = _itemprop(html, "sku") or _itemprop(html, "mpn")
    brand = _itemprop(html, "brand") or _meta(html, "product:brand")
    description = (_itemprop(own, "description") if microdata else None) or _meta(html, "og:description") or _meta(html, "description")
    if not name:
        return None
    node = {"@context": "https://schema.org", "@type": "Product", "name": name[:200],
            "_source": "microdata" if microdata else ("opengraph" if og_product else ("datasheet" if sheet_name else "html"))}
    if image:
        node["image"] = image
    if description:
        node["description"] = description[:1000]
    if sku:
        node["sku"] = sku[:80]
    if brand:
        node["brand"] = {"@type": "Brand", "name": brand[:80]}
    if price is not None:
        node["offers"] = {"@type": "Offer", "price": price, "priceCurrency": currency}
    return json.dumps(node, ensure_ascii=False)
