"""Deterministic category and installation rules for official product pages.

These rules return normalized values plus the exact source quote. Brand-specific
adapters may enrich them, but the baseline remains platform and brand neutral.
"""

from __future__ import annotations

import re
from collections.abc import Callable


QuoteFinder = Callable[..., str]
Lookup = Callable[..., tuple[str, str] | None]
ManualQuote = Callable[..., tuple[str, str] | None]


def classify_technology(
    source_url: str,
    scoped_text: str,
    visible_text: str,
    evidence_text: str,
    specs: dict[str, tuple[str, str]],
    *,
    find_quote: QuoteFinder,
    lookup: Lookup,
    keyword_text: str | None = None,
) -> tuple[str, str] | None:
    # the product's own address names a softener or ultrafiltration unit: menu text about
    # "osmosi inversa" elsewhere on the page must not turn it into reverse osmosis
    slug = re.sub(r"https?://[^/]+", "", source_url or "").casefold()
    if not re.search(r"osmos|osmoseur", slug):
        if re.search(r"addolcitor|adoucisseur|enthaert|enthärt|softener|descalcificador|waterontharder", slug):
            soft = find_quote(scoped_text, "addolcitore", "adoucisseur", "Enthärtungsanlage", "Enthärter",
                              "water softener", "softener", "descalcificador", "waterontharder") \
                or find_quote(visible_text, "addolcitore", "adoucisseur", "Enthärter", "softener", "descalcificador")
            if soft:
                return "Ion Exchange Water Softening", soft
        if re.search(r"ultrafiltra|(^|[/_-])uf($|[/_.-])", slug) or re.search(r"(?<![\w-])UF(?![\w-])", scoped_text[:200]) \
                and not re.search(r"(?i)osmos", scoped_text[:200]):
            bare_uf = re.search(r"(?<![\w-])UF(?![\w-])", scoped_text)
            uf = find_quote(scoped_text, "ultrafiltrazione", "Ultrafiltration", "ultrafiltración") \
                or find_quote(visible_text, "ultrafiltrazione", "Ultrafiltration", "ultrafiltración") \
                or (bare_uf.group(0) if bare_uf else "")
            if uf:
                return "Ultrafiltration", uf
    quote = find_quote(
        scoped_text, "reverse osmosis", "umkehrosmose", "osmoseanlage", "RO membrane", "RO filtration"
    )
    if quote and quote not in visible_text:
        quote = find_quote(
            visible_text, "reverse osmosis", "umkehrosmose", "osmoseanlage", "RO membrane", "RO filtration"
        )
    if not quote:
        membrane = lookup(specs, "ro membrane", "reverse osmosis membrane", "umkehrosmosemembran")
        if membrane and str(membrane[0]).strip().casefold() in {"yes", "ja", "true", "included", "vorhanden"}:
            quote = find_quote(evidence_text, "RO membrane", "reverse osmosis membrane", "Umkehrosmosemembran")
    if quote:
        return "Reverse Osmosis", quote

    url = source_url.casefold()
    candidates: tuple[str, tuple[str, ...], str] | None = None
    if "/reverse-osmosis/" in url:
        candidates = ("Reverse Osmosis", ("Reverse Osmosis",), "Reverse Osmosis")
    elif "/softener/" in url:
        candidates = ("Ion Exchange Water Softening", ("ion exchange process", "water softener"), "Ion Exchange Water Softening")
    elif any(marker in url for marker in ("/water-dispenser/", "/plumbed-in-water-dispenser/")):
        quote = find_quote(visible_text, "Water Dispenser", "drinking water filter system", "water filtration system")
        if quote:
            return ("Water Dispenser" if "dispenser" in quote.casefold() else "Water Filtration"), quote
    elif "/under-the-sink-solutions/" in url:
        candidates = (
            "Water Filtration",
            ("drinking water filtration system", "drinking water filter system", "under sink water filter system"),
            "Water Filtration",
        )
    if candidates:
        value, terms, _ = candidates
        quote = find_quote(visible_text, *terms)
        if quote:
            return value, quote

    # Generic technologies only from the product's own title/description: an article that merely
    # mentions "Aktivkohle" in its text must not become a product.
    ro_terms = ("Umkehrosmose", "Osmoseanlage", "Osmose-Anlage", "Osmose Wasserfilter", "Osmose-Wasserfilter",
                "Osmosefilter", "osmose inverse", "osmoseur", "omgekeerde osmose", "osmosi inversa", "ósmosis inversa",
                "Osmose", "reverse osmosis")
    # "UV-Anlage für Osmoseanlagen": the UV unit, not a reverse osmosis system
    uv = find_quote(scoped_text, "UV-Wasserfilter", "UV Wasserfilter", "UV-Filter", "UV-Anlage", "UV-Entkeimung", "UV-C", "UV-Desinfektion", "UV disinfection", "UV-Lampe", "UV-Strahler", "UV Sterilisator")
    if not uv and re.search(r"(?i)(^|[/-])uv-(wasserfilter|anlage|filter|entkeimung|sterilisator)|-uv-wasserfilter", source_url or ""):
        uv = "UV"
        if find_quote(scoped_text, "UV"):
            uv = find_quote(scoped_text, "UV")
        return "UV Disinfection", uv
    if uv:
        low = scoped_text.casefold()
        uv_at = low.find(uv.casefold())
        ro_at = min([i for i in (low.find(t.casefold()) for t in ro_terms) if i >= 0], default=-1)
        added = re.search(r"(?i)\b(mit|inkl\.?|inklusive|with|\+|und)\s+[\w-]*\s*$", scoped_text[:uv_at])
        if ro_at < 0 or (uv_at < ro_at and not added):
            return "UV Disinfection", uv
    quote = find_quote(scoped_text, *ro_terms)
    if quote:
        return "Reverse Osmosis", quote
    specific = [item for item in KEYWORD_TECHNOLOGIES if item[0] != "Water Filtration"]
    generic = [item for item in KEYWORD_TECHNOLOGIES if item[0] == "Water Filtration"]
    for value, terms in specific:
        quote = find_quote(scoped_text, *terms)
        if quote:
            return value, quote
    # Pages with real product structured data (articles are already rejected) may name the
    # technology only in the body text; "Wasserfilter" in the title must not hide "Umkehrosmose" there.
    if keyword_text:
        # "Do I need reverse osmosis?", "im Gegensatz zur Umkehrosmose": a comparison, not this device's technology
        # (PJURE sells a carbon filter and explains the difference in its FAQ); one such sentence is enough, because the
        # answer below the question names reverse osmosis again without any comparing word
        compared = any(RO_COMPARISON.search(sentence) for sentence in re.split(r"(?<=[.!?])\s+", keyword_text))
        quote = "" if compared else find_quote(keyword_text, *ro_terms[:-2], "reverse osmosis")
        if quote:
            return "Reverse Osmosis", quote
    for value, terms in generic:
        quote = find_quote(scoped_text, *terms)
        if quote:
            return value, quote
    if keyword_text:
        for value, terms in KEYWORD_TECHNOLOGIES:
            quote = find_quote(keyword_text, *terms)
            if quote:
                return value, quote
    return None


RO_COMPARISON = re.compile(
    r"(?is)(?=.*osmos)(?:.*\?|.*\b(?:vs\.?|versus|gegensatz|anders als|vergleich\w*|unlike|instead of|compared|rather than|"
    r"a differenza|contrairement|a diferencia)(?!\w)|"
    r".*\b(?:keine?|ohne|nicht|statt|anstelle|without|not|no|senza|non|sans|pas|sin)\s+(?:\w+\s+){0,2}\S*osmos)")


KEYWORD_TECHNOLOGIES = (
    ("Ion Exchange Water Softening", ("Enthärtungsanlage", "Wasserenthärter", "Enthärter", "Ionenaustausch",
                                      "water softener", "ion exchange", "adoucisseur", "addolcitore", "descalcificador", "waterontharder")),
    ("Ultrafiltration", ("Ultrafiltration", "Hohlfasermembran", "hollow fiber", "hollow fibre")),
    # the shop names only a "Molekularmembran": membrane filtration, not claimed as reverse osmosis
    ("Membrane Filtration", ("Molekularmembran", "Membranfilter", "membrane filtration")),
    ("UV Disinfection", ("UV-Entkeimung", "UV-C", "UV-Desinfektion", "UV disinfection", "UV steriliz")),
    ("Activated Carbon Filtration", ("Aktivkohleblock", "Aktivkohle", "Kohleblock", "activated carbon", "carbon block",
                                     "charbon actif", "carbone attivo", "carbón activado")),
    ("Water Filtration", ("Trinkwasserfilter", "Wasserfilter", "Filtersystem", "water filter", "filtration system",
                          "filtre à eau", "filtro acqua", "filtro de agua", "waterfilter", "purificateur", "fontaine", "depuratore")),
)


def classify_installation(
    source_url: str,
    scoped_text: str,
    visible_text: str,
    specs: dict[str, tuple[str, str]],
    manuals: list[tuple[str, str]],
    *,
    find_quote: QuoteFinder,
    lookup: Lookup,
    manual_quote: ManualQuote,
) -> tuple[str, str, str] | None:
    explicit = lookup(specs, "installation type", "installation", "installationsart", "montageart")
    # "Installation: in 1-2-3" from a review or a guide is no installation type
    if explicit and len(explicit[0]) <= 80 and re.search(r"[^\W\d_]{4,}", explicit[0]):
        return explicit[0], explicit[1], source_url
    for terms, normalized in (
        (("countertop", "auftisch", "tischgeraet", "tischgerät", "tischwasserspender"), "Tabletop"),
        (("under sink", "under-sink", "undersink", "untertisch"), "Under-counter"),
    ):
        quote = find_quote(scoped_text, *terms)
        if quote:
            return normalized, quote, source_url

    combined = manual_quote(manuals, "unter der Spüle oder auf der Arbeitsfläche")
    under_counter = manual_quote(manuals, "Installationsdiagramm unter der Spüle", "Untertischeinbau")
    if combined:
        return "Under-counter / countertop", combined[0], combined[1]
    if under_counter:
        return "Under-counter", under_counter[0], under_counter[1]

    url = source_url.casefold()
    if any(marker in url for marker in ("/reverse-osmosis/", "/water-dispenser/", "/under-the-sink-solutions/")):
        quote = find_quote(
            visible_text,
            "fitted under the sink",
            "Under the sink drinking water filter system",
            "under sink water filter system",
            "under the sink solution",
        )
        if quote:
            return "Under-counter", quote, source_url
    return None
