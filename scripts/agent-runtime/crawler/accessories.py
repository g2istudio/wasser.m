"""Replacement-filter pages: read name, code, price and the text that names compatible systems.

The site links an offer to a system when the system's model name appears on the filter page.
"""
from __future__ import annotations

import json
import re


def _first_product_jsonld(snapshot) -> dict:
    for raw in snapshot.json_ld or []:
        try:
            data = json.loads(raw)
        except (ValueError, TypeError):
            continue
        stack = [data]
        while stack:
            node = stack.pop()
            if isinstance(node, dict):
                kind = node.get("@type")
                if kind == "Product" or (isinstance(kind, list) and "Product" in kind):
                    return node
                stack.extend(node.values())
            elif isinstance(node, list):
                stack.extend(node)
    return {}


def looks_like_replacement_filter(snapshot) -> bool:
    text = f"{snapshot.title} {snapshot.url}".casefold().replace("-", " ")
    return any(term in text for term in (
        "ersatzfilter", "filterpatrone", "filterkartusche", "kartusche", "replacement filter", "cartridge",
        "filter set", "filterset", "membran", "membrane", "cartouche", "cartuccia", "recambio", "filtro de repuesto",
        "wkład", "vervangingsfilter", "ersatzmembran", "sediment", "aktivkohle", "carbon block",
    ))


COMPAT_WORDS = re.compile(
    r"(?i)passend|kompatibel|geeignet|für (?:das |die |den )?(?:modell|system|anlage)|compatible|fits|suitable for|"
    r"for use with|replacement for|pour |adapté|compatibile|per il|para |compatible con|geschikt voor|pasuje")


def compatibility_text(snapshot, product: dict) -> str:
    """Only the sentences that say which systems the filter fits (not menus or related products)."""
    parts = []
    description = product.get("description") if isinstance(product, dict) else None
    if isinstance(description, str):
        parts.append(description)
    for line in re.split(r"(?<=[.!?])\s+|\n+", snapshot.visible_text):
        line = line.strip()
        if 8 <= len(line) <= 300 and COMPAT_WORDS.search(line):
            parts.append(line)
    return "\n".join(dict.fromkeys(parts))[:4000]


def filter_offer(snapshot, brand: str | None) -> dict | None:
    if not brand:
        return None
    product = _first_product_jsonld(snapshot)
    offers = product.get("offers") if isinstance(product, dict) else None
    if isinstance(offers, list):
        offers = offers[0] if offers else {}
    offers = offers if isinstance(offers, dict) else {}
    price = offers.get("price") or offers.get("lowPrice")
    try:
        price = float(str(price).replace(",", ".")) if price not in (None, "") else None
    except ValueError:
        price = None
    image = product.get("image")
    if isinstance(image, list):
        image = image[0] if image else None
    if isinstance(image, dict):
        image = image.get("url")
    name = (product.get("name") or snapshot.title.split("|")[0]).strip()
    lifetime = None
    match = re.search(r"(\d{1,2})\s*(?:monat|months?|mths?|mois|mesi|meses|miesi)", snapshot.visible_text, re.I)
    if match and 1 <= int(match.group(1)) <= 60:
        lifetime = int(match.group(1))
    return {
        "brand": brand,
        "name": name[:250],
        "url": snapshot.url,
        "model_number": str(product.get("sku") or product.get("mpn") or "").strip()[:250] or None,
        "price": price,
        "currency": offers.get("priceCurrency") or "EUR",
        "lifetime_months": lifetime,
        "image": image if isinstance(image, str) else None,
        "text": compatibility_text(snapshot, product),
    }
