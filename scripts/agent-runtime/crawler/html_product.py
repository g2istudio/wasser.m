"""Product data for shops without Product JSON-LD: schema.org microdata, Open Graph product tags,
or a plain shop page (h1 + price + add-to-cart button). The result is a synthetic Product JSON-LD
string, so the rest of the pipeline works unchanged."""
from __future__ import annotations

import json
import re
from html import unescape

CART_WORDS = re.compile(r"(?i)in den warenkorb|warenkorb legen|add to cart|ajouter au panier|aggiungi al carrello|"
                        r"añadir al carrito|in winkelwagen|jetzt kaufen|buy now|kaufen</")
PRICE = re.compile(r"(\d{1,3}(?:[.\s]\d{3})*(?:,\d{2})|\d+(?:\.\d{2}))\s*(?:€|EUR)|(?:€|EUR)\s*(\d{1,3}(?:[.\s]\d{3})*(?:,\d{2})|\d+(?:\.\d{2}))")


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
    if not text:
        return None
    value = text.strip().replace("\xa0", " ")
    if re.fullmatch(r"\d+(?:\.\d+)?", value):
        return float(value)
    value = value.replace(" ", "").replace(".", "").replace(",", ".")
    try:
        return float(re.sub(r"[^\d.]", "", value))
    except ValueError:
        return None


def has_product_jsonld(json_ld: list[str]) -> bool:
    return any(re.search(r'"@type"\s*:\s*\[?[^\]]*"Product"', raw or "") for raw in json_ld)


def synthesize_product_jsonld(html: str) -> str | None:
    if not html:
        return None
    microdata = re.search(r'itemtype=["\']https?://schema\.org/Product["\']', html, re.I)
    og_product = (_meta(html, "og:type") or "").casefold().startswith("product")
    h1 = re.search(r"<h1[^>]*>(.*?)</h1>", html, re.I | re.S)
    h1_text = unescape(re.sub(r"<[^>]+>", " ", h1.group(1))).strip() if h1 else ""
    h1_text = re.sub(r"\s+", " ", h1_text)
    cart = bool(CART_WORDS.search(html))
    if not (microdata or og_product or (cart and h1_text)):
        return None

    name = (_itemprop(html, "name") if microdata else None) or _meta(html, "og:title") or h1_text
    price = _price_number(_itemprop(html, "price") or _meta(html, "product:price:amount") or _meta(html, "og:price:amount"))
    if price is None and (cart or og_product):
        body = re.sub(r"<(script|style)\b[^>]*>.*?</\1>", " ", html, flags=re.I | re.S)
        match = PRICE.search(unescape(re.sub(r"<[^>]+>", " ", body)))
        price = _price_number(match.group(1) or match.group(2)) if match else None
    currency = _itemprop(html, "priceCurrency") or _meta(html, "product:price:currency") or ("EUR" if price else None)
    image = (_itemprop(html, "image") if microdata else None) or _meta(html, "og:image")
    sku = _itemprop(html, "sku") or _itemprop(html, "mpn")
    brand = _itemprop(html, "brand") or _meta(html, "product:brand")
    description = (_itemprop(html, "description") if microdata else None) or _meta(html, "og:description") or _meta(html, "description")
    if not name:
        return None
    node = {"@context": "https://schema.org", "@type": "Product", "name": name[:200],
            "_source": "microdata" if microdata else ("opengraph" if og_product else "html")}
    if image:
        node["image"] = image
    if description:
        node["description"] = description[:1000]
    if sku:
        node["sku"] = sku[:80]
    if brand:
        node["brand"] = {"@type": "Brand", "name": brand[:80]}
    if price is not None:
        node["offers"] = {"@type": "Offer", "price": price, "priceCurrency": currency or "EUR"}
    return json.dumps(node, ensure_ascii=False)
