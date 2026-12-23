"""Manufacturers' PDF documents: brochures, data sheets, manuals and test reports.

Finds the PDF links of an official product page, reads the text of the documents that belong to
the device and extracts single, unambiguous values. Never calls a language model. A brochure often
covers several models: a value is used only when the document states exactly one for its field.
"""

from __future__ import annotations

import re
from io import BytesIO
from urllib.parse import unquote, urljoin, urlsplit

from bs4 import BeautifulSoup

from crawler.politeness import polite_get

try:
    from pypdf import PdfReader
except ImportError:
    PdfReader = None

USER_AGENT = "WasserMarketAgent/1.0 (+https://wasser.market)"
MAX_BYTES = 20_000_000
MAX_PAGES = 80
MAX_FACT_PAGES = 120  # longer books (a membrane maker's technical manual) are not about one device
MAX_READ = 8
MAX_LINKS = 8

# Shop and legal papers, price lists and whole catalogues: never about one device.
FOREIGN = re.compile(
    r"\bagb\b|widerruf|datenschutz|privacy|cookie|impressum|terms|conditions? (?:g[eé]n[eé]rales|of)|\bcgv\b|"
    r"condizioni|condiciones|voorwaarden|politi(?:que|ca|k)\b|policy|c[oó]d(?:igo|ice)[ _-]?[eé]tic|\bsepa\b|"
    r"zubeh[oö]r|accessor|\babo\b|case[ _-]story|r[uü]cksend|retour(?:e|formular|nieren)|return[ _-]?form|formular|formulaire|modulo|"
    r"katalog|catalog(?:ue|o)?\b|cat[aá]logo|catalogus|preisliste|price[ _-]?list|tarif|listino|lista[ _-]de[ _-]precios|"
    r"info[ _-]legali|informa(?:tions?|zioni|ci[oó]n)[ _-]l[eé]ga|consenso|gew[aä]hrleistung|legal[ _-]guarantee|garantiebeding|"
    r"warranty[ _-](?:info|terms|card)|supplier|homologaci[oó]n[ _-]?proveedor|homologacionproveedor|iso[ _-]?(?:9001|14001|22000|45001)|"
    r"quality[ _-]policy|checkliste?|abonnement|vertrag|"
    r"energielabel|energy[ _-]?label|batteri|weee|elektrog|karriere|jobs|newsletter|gutschein|sponsor|"
    r"jahresbericht|annual[ _-]report|gesch[aä]ftsbericht|sicherheitsdatenblatt|safety[ _-]data|\bsds\b|\bmsds\b", re.I)

# Order matters: "Technisches Datenblatt Anleitung" is a data sheet, a lab report is never a brochure.
TYPES = (
    ("lab_report", re.compile(
        r"pr[uü]fbericht|laborbericht|laborpr|testbericht|test[ _-]?report|lab[ _-]?(?:report|test)|wasseranalyse|"
        r"analysebericht|rapport[ _-]d.?(?:analyse|essai)|analisi|rapporto[ _-]di[ _-]prova|informe[ _-]de[ _-](?:ensayo|lab)|"
        r"an[aá]lisis|performance[ _-]data|reduction|testrapport", re.I)),
    ("certificate", re.compile(
        r"zertifi|certifi|konformit|conformit|conformidad|declaration[ _-]of|d[eé]claration|dichiarazione|declaraci[oó]n|"
        r"zulassung|gutachten", re.I)),
    ("datasheet", re.compile(
        r"datenbl[aä]tt|data[ _-]?sheet|spec(?:ification)?s?[ _-]?sheet|\bspecs\b|\bft[ _-]|technical[ _-](?:sheet|data)|tech(?:nische)?[ _-]daten|"
        r"produktblatt|fiche[ _-](?:technique|produit)|scheda[ _-](?:tecnica|prodotto)|ficha[ _-](?:t[eé]cnica|de[ _-]producto)|"
        r"technische[ _-]fiche|productblad|\btds\b(?!.*meter)", re.I)),
    ("manual", re.compile(
        r"anleitung|manual|bedienung|handbuch|handleiding|gebruiksaanwijzing|notice|mode[ _-]d.?emploi|istruzioni|"
        r"instruc|instruction|user[ _-]?guide|installation|montage|manuel|passport|quick[ _-]?(?:start|guide)|guide[ _-]d|guida|gu[ií]a", re.I)),
    ("brochure", re.compile(
        r"brosch[uü]re|broschuere|brochure|prospekt|prospe[ck]t|flyer|leaflet|folder|depliant|d[eé]pliant|plaquette|"
        r"folleto|sell[ _-]?sheet|opuscolo|produktinfo|product[ _-]?info|presentation|pr[aä]sentation", re.I)),
)
READ_ORDER = {"datasheet": 0, "brochure": 1, "manual": 2, "document": 3}
GENERIC_LABEL = re.compile(
    r"^(?:pdf|download|herunterladen|t[eé]l[eé]charger|scarica(?:re)?|descargar|downloaden|hier|here|ici|qui|aqu[ií]|"
    r"mehr|more|open|[oö]ffnen|anzeigen|ansehen|view|preview|get|link|datei|file|document|dokument|documento|jetzt|now|\W|\d+(?:[.,]\d+)?\s*[km]b)*$", re.I)
SITE_CHROME = {"footer", "nav", "header"}
OTHER_PRODUCTS = re.compile(r"related|upsell|cross-?sell|recommend|zubeh|accessor|similar|footer|cookie", re.I)
EMPTY_WORDS = {"filter", "wasserfilter", "system", "systeme", "anlage", "water", "wasser", "the", "der", "die", "das", "und",
               "and", "mit", "with", "pour", "per", "para", "eau", "acqua", "agua", "osmose", "osmosis", "umkehrosmose",
               "reverse", "inverse", "inversa", "osmosi", "purifier", "sprudler", "wassersprudler", "wasserspender", "connect", "home",
               "smart", "stufen", "stufig", "stufige", "stage", "umkehrosmoseanlage", "osmoseanlage", "untertisch", "trinkwasser",
               "trinkwasserfilter", "wasserfilteranlage", "filteranlage", "osmoseur", "sous", "evier", "undersink", "countertop",
               "sink", "drinking", "purificateur", "osmosée", "osmosee", "osmosé", "adoucie", "filtrée", "osmotizzata", "osmotizada", "fontaine", "dispenser", "depuratore", "tankless", "tankloser"}


def _clean(value: object) -> str:
    return re.sub(r"\s+", " ", str(value or "")).strip()


def _squash(value: str) -> str:
    return re.sub(r"[\W_]+", "", value.casefold())


def file_name(url: str) -> str:
    return unquote(urlsplit(url).path.rsplit("/", 1)[-1])


def is_pdf(url: str) -> bool:
    parts = urlsplit(url)
    return parts.scheme in {"http", "https"} and bool(parts.hostname) and ".pdf" in unquote(f"{parts.path}?{parts.query}").casefold()


def belongs_to(model: str, *texts: str) -> bool:
    """The document names this model; a shop's long title ("X8 Tankloser Untertisch … mit F3") counts by its start."""
    text = " ".join(texts).casefold()
    head = re.split(r"\s+[|–—-]\s+|,|\(", model)[0].strip()
    # up to the third telling word: "Reverse osmosis Fatro Duo" must not shrink to the range name "Fatro"
    kept, telling = [], 0
    for word in head.split():
        kept.append(word)
        telling += _squash(word) not in EMPTY_WORDS and len(_squash(word)) >= 2
        if telling == 3:
            break
    short = " ".join(kept)
    if any(_names(name, text) for name in dict.fromkeys((model, head, short)) if name):
        return True
    # a type code in the first words ("X8", "G3P800", "RO44DF"): letters and digits, not "3er" or "800gpd"
    start = " ".join(head.split()[:3])
    codes = [w for w in re.findall(r"[^\W_]+", start.casefold()) if re.search(r"[a-z]", w) and re.search(r"\d", w)
             and not re.fullmatch(r"\d+(?:er|l|gpd|w|v|in|x|stufig\w*|fach|m|h)", w)]
    # "BW30 PRO-400" is not the BW30 PRO-365
    codes += re.findall(r"(?<![^\W_])\d{2,}(?![^\W_])", start) if codes else []
    return bool(codes) and all(re.search(rf"(?<![^\W_]){re.escape(c)}(?![^\W_])", text) for c in codes)


def _names(model: str, text: str) -> bool:
    """The whole name, or every number of it plus one of its words."""
    squashed = _squash(model)
    words = re.findall(r"[^\W_]+", model.casefold())
    # "Connect" or "3 Stufen" describe any device; a whole generic title still counts when it stands there word for word
    distinctive = any(w not in EMPTY_WORDS and len(w) >= 3 for w in words)
    if len(squashed) >= 4 and (distinctive or (len(words) > 1 and len(squashed) >= 14)):
        # "PX500-A" = "PX 500 A", but "500" is not part of "5000"
        pattern = r"[\W_]*".join(map(re.escape, squashed))
        before = "[0-9]" if squashed[0].isdigit() else r"[^\W_]"
        after = "[0-9]" if squashed[-1].isdigit() else "[a-z]{4}"
        if re.search(rf"(?<!{before}){pattern}(?!{after})", text):
            return True
    numbered = [w for w in words if re.search(r"\d", w)]
    plain = [w for w in words if len(w) >= 3 and w not in numbered and w not in EMPTY_WORDS]

    def present(word: str) -> bool:
        return bool(re.search(rf"(?<![^\W_]){re.escape(word)}(?![^\W_])", text))

    if numbered and not plain and not any(len(w) >= 3 for w in numbered):
        return False
    if numbered:
        return all(present(w) for w in numbered) and (not plain or any(present(w) for w in plain))
    return bool(plain) and all(present(w) for w in plain)


def _label(node) -> str:
    """What the page calls the document; an icon or "Download" takes the words next to it."""
    own = _clean(node.get_text(" ", strip=True))
    own = re.sub(r"^(.{4,})\s+\1$", r"\1", own)  # text for the eye and once more for screen readers
    if own and not GENERIC_LABEL.match(own):
        return own[:160]
    for name in ("title", "aria-label", "download"):
        value = _clean(node.get(name))
        if value and value.casefold() != "true" and not GENERIC_LABEL.match(value):
            return value[:160]
    image = node.find("img", alt=True)
    if image and not GENERIC_LABEL.match(_clean(image["alt"])):
        return _clean(image["alt"])[:160]
    parent = node.parent
    for _ in range(3):
        if parent is None or parent.name in {"body", "main", "article", "section"}:
            break
        text = _clean(parent.get_text(" ", strip=True))
        if len(text) > 120:
            break
        if text and not GENERIC_LABEL.match(text):
            return text
        parent = parent.parent
    return ""


def _site_wide(node) -> bool:
    for parent in node.parents:
        if parent.name in SITE_CHROME:
            return True
        if parent.name in {"body", "html", "main"}:
            return False
        names = " ".join(parent.get("class") or []) + " " + str(parent.get("id") or "")
        if OTHER_PRODUCTS.search(names):
            return True
    return False


def document_type(label: str, url: str) -> str:
    text = f"{label} {file_name(url)}".replace("_", " ").replace("%20", " ")
    for name, pattern in TYPES:
        if pattern.search(text):
            return name
    return "document"


def find_documents(html: str, page_url: str, model: str) -> list[dict]:
    """The device's PDF links on its official page, best sources first."""
    soup = BeautifulSoup(html, "lxml")
    found: dict[str, dict] = {}

    def add(href: str, label: str, needs_model: bool = False) -> None:
        url = urljoin(page_url, _clean(href).replace("\\/", "/").replace(" ", "%20"))
        if not is_pdf(url):
            return
        name = file_name(url).casefold()
        text = f"{label} {name}"
        if FOREIGN.search(text.replace("_", " ")):
            return
        named = belongs_to(model, label, file_name(url).replace("-", " ").replace("_", " "))
        kind = document_type(label, url)
        if needs_model and not named:
            return
        known = found.get(name)
        if known:
            if label and not known["label"]:
                known.update(label=label, type=kind)
            return
        found[name] = {"url": url.split("#")[0][:2000], "label": label, "type": kind, "named": named}

    for node in soup.select("a[href]"):
        if ".pdf" in unquote(node["href"]).casefold() and not _site_wide(node):
            add(node["href"], _label(node))
    for node in soup.select("iframe[src], embed[src], object[data], [data-href], [data-url], [data-file], [data-pdf], [data-src]"):
        for name in ("src", "data", "data-href", "data-url", "data-file", "data-pdf", "data-src"):
            value = node.get(name)
            if isinstance(value, str) and ".pdf" in value.casefold() and not _site_wide(node):
                add(value, _label(node))
    # tabs filled by scripts: the address stands only in JSON, the file name has to name the model
    for script in soup.find_all("script"):
        for match in re.findall(r"https?:(?:\\?/){2}[^\s\"'<>]{4,400}?\.pdf", script.string or "", re.I):
            add(match, "", needs_model=True)

    documents = [d for d in found.values() if d["type"] != "document" or d["named"] or d["label"]]
    documents.sort(key=lambda d: (READ_ORDER.get(d["type"], 9), not d["named"]))
    return documents


LANGUAGE_WORDS = {
    "de": r"\b(?:und|der|die|das|nicht|wird|mit|für)\b", "en": r"\b(?:the|and|with|not|for|is|of)\b",
    "fr": r"\b(?:les|des|une|pour|avec|est|dans)\b", "it": r"\b(?:il|della|per|con|non|del|gli)\b",
    "es": r"\b(?:el|los|para|con|una|del|las)\b", "nl": r"\b(?:het|een|niet|voor|met|van|wordt)\b",
}


def language(text: str) -> str | None:
    counts = {code: len(re.findall(words, text[:40_000], re.I)) for code, words in LANGUAGE_WORDS.items()}
    ranked = sorted(counts.items(), key=lambda item: -item[1])
    if ranked[0][1] < 8:
        return None
    return "multi" if ranked[1][1] > ranked[0][1] * 0.6 and ranked[1][1] >= 20 else ranked[0][0]


def read_pdf(url: str) -> dict | None:
    """Text of a PDF with its lines; None when it is no PDF, too large or unreadable."""
    if PdfReader is None:
        return None
    response = polite_get(url, retries=1, headers={"User-Agent": USER_AGENT}, timeout=40, stream=True)
    try:
        response.raise_for_status()
        data = bytearray()
        for chunk in response.iter_content(65_536):
            data += chunk
            if len(data) > MAX_BYTES:
                return None
    finally:
        response.close()
    if not bytes(data[:1024]).lstrip().startswith(b"%PDF"):
        return None
    try:
        reader = PdfReader(BytesIO(bytes(data)))
        pages = len(reader.pages)
        parts = []
        for number in range(min(pages, MAX_PAGES)):
            try:
                parts.append(reader.pages[number].extract_text() or "")
            except Exception:  # LimitReachedError on a drawing: the other pages are still readable
                continue
        text = "\n".join(parts)
    except Exception:  # a broken file still opens in the visitor's browser
        return {"pages": None, "text": "", "bytes": len(data)}
    text = text.replace("ﬁ", "fi").replace("ﬂ", "fl").replace("\u00ad", "").replace("\u00a0", " ")
    text = re.sub(r"[\x00-\x08\x0b-\x1f\x7f-\x9f\ufffd\ud800-\udfff]", " ", text)
    text = "\n".join(_clean(line) for line in text.splitlines() if line.strip())[:300_000]
    return {"pages": pages, "text": text, "bytes": len(data)}


# ---------------------------------------------------------------------------------------------
# Facts
# ---------------------------------------------------------------------------------------------

N = r"(?:\d+(?:[.,]\d+)?|(?<![\w.,])[.,]\d+)"
RANGE = rf"(?P<a>{N})(?:\s*(?P<ua>UNIT))?(?:\s*(?:-|–|—|÷|~|/|bis|to|à|a|tot|max\.?|hasta)\s*(?:max\w*\.?\s*)?(?P<b>{N}))?\s*(?P<u>UNIT)"


def _range(unit: str) -> str:
    return RANGE.replace("UNIT", unit)


FLOW_UNIT = r"(?:l|lt|ltr|liter|litres?|liters?|litri|litros?|m³|m3)\s*(?:/|pro|per|par|al|por)\s*(?:min(?:ute|uto|uut)?|h|hr|std|stunde|hour|heure|ora|hora|uur)\b\.?|lpm\b|gpm\b"
DAY_UNIT = r"(?:l|lt|ltr|liter|litres?|liters?|litri|litros?)\s*(?:/|pro|per|par|al|por)\s*(?:tag|day|jour|giorno|d[ií]a|dag|24\s*(?:h|std|stunden|hours|heures|ore|horas|uur)|d)\b|gpd\b"
YEAR = r"(?:jahre?n?|years?|yrs?|ans?|ann[ie]|a[nñ]os?|jaar)\b"
MONTH = r"(?:monate?n?|months?|mois|mes[ie]s?|maand(?:en)?)\b"
EVERY = r"(?:alle|every|tous les|toutes les|ogni|cada|elke|iedere|nach|after|apr[eè]s|dopo|spätestens)"
MEMBRANE = r"membran\w*"
FILTER = r"(?:vor|aktivkohle|sediment|ersatz|nach)?(?:filter|kartusche|cartridge|cartouche|cartucc|cartuch|patro|filtr)\w*"

# field, words that name it, value pattern (groups a, b, u), lowest and highest plausible value
RULES: tuple[tuple[str, str, str, float, float], ...] = (
    ("flow", r"durchfluss\w*|volumenstrom|entnahmeleistung|flow(?: rate)?|d[eé]bit|portata|caudal|debiet|doorstroom\w*",
     _range(FLOW_UNIT), 0.01, 20_000),
    ("daily_output", r"leistung|tagesleistung|produktion\w*|production|capacity|capacit[eé]|produzione|producci[oó]n|kapazit[aä]t|"
                     r"membran\w*|capaciteit|output", _range(DAY_UNIT), 5, 50_000),
    ("pressure", r"(?:betriebs|wasser|eingangs|leitungs|arbeits|zulauf|flie(?:ß|ss))?druck\w*|(?:operating|inlet|water|working|feed)?\s*pressure|"
                 r"pression\w*|pressione|presi[oó]n|(?:werk|water)druk", _range(r"bars?\b|mpa\b|psi\b"), 0.05, 400),
    ("water_temperature", r"(?:wasser|betriebs|eingangs|zulauf)?temperatur\w*|temperature|temp[eé]rature|temperatura|temperatuur",
     _range(r"°\s*C\b|º\s*C\b"), 0, 100),
    ("tank_volume", r"(?:druck|speicher|wasser|vorrats|rein\w*)?(?:tank|beh[aä]lter|speicher)\w*|r[eé]servoir|serbatoio|dep[oó]sito|tanque",
     rf"(?P<a>{N})\s*(?P<u>l|lt|ltr|liter|litres?|liters?|litri|litros?)\b(?!\s*/)", 0.3, 1000),
    ("weight", r"(?:netto|leer|eigen)?gewicht\w*|(?:net )?weight|poids|peso", rf"(?P<a>{N})\s*(?P<u>kg|kgs)\b(?!\s*/)", 0.05, 2000),
    ("power", r"(?:nenn|anschluss|heiz|k[uü]hl)?leistung(?:saufnahme)?|stromverbrauch|(?:rated |max\.? )?power(?: consumption)?|puissance|potenza|potencia|vermogen",
     rf"(?P<a>{N})\s*(?P<u>k?W|Watt)\b(?!\s*h)", 1, 6000),
    ("noise", r"ger[aä]usch\w*|schall\w*|lautst[aä]rke|noise\w*|bruit|niveau sonore|rumorosit[aà]|ruido|geluid\w*",
     r"(?P<a>\d{1,3}(?:[.,]\d+)?)\s*(?P<u>dB(?:\s*\(?A\)?)?)", 10, 90),
    ("filter_capacity", rf"(?:filter)?kapazit[aä]t|(?:filter |cartridge )?capacity|capacit[eé]|capacit[aà]|capacidad|capaciteit|reichweite",
     r"(?P<a>\d{1,3}(?:[.,\s]\d{3})+|\d{2,6})\s*(?P<u>l|lt|ltr|liter|litres?|liters?|litri|litros?)\b(?!\s*/)", 50, 1_000_000),
    ("recovery", r"(?:wasser)?ausbeute|r[uü]ckgewinnung\w*|recovery(?: rate)?|taux de (?:r[eé]cup[eé]ration|conversion)|recupero|recuperaci[oó]n",
     rf"(?P<a>{N})\s*(?P<u>%)", 5, 100),
    ("max_tds", r"(?:max\w*\.?\s*)?tds\b[^\d\n]{0,20}(?:max\w*|eingang|inlet|<|≤|bis|up to)|max\w*\.?\s*tds",
     rf"(?P<a>{N})\s*(?P<u>ppm|mg\s*/\s*l)\b", 50, 50_000),
    ("max_hardness", r"(?:max\w*\.?\s*)?(?:wasser|gesamt)?h[aä]rte|hardness|duret[eé]|durezza|dureza|hardheid",
     rf"(?P<a>{N})\s*(?P<u>°\s*(?:dH|fH|f\b))", 1, 150),
    ("filter_fineness", r"filterfeinheit|porengr[oö](?:ß|ss)e|porenweite|pore size|micron rating|finesse|seuil de filtration|porosit[eé]|grado di filtrazione|grado de filtraci[oó]n",
     rf"(?P<a>{N})\s*(?P<u>µm|μm|micron\w*|mikron\w*)", 0.0001, 500),
    ("warranty", r"garantie\w*|warranty|garanzia|garant[ií]a", rf"(?P<a>\d{{1,2}})\s*(?P<u>{YEAR})", 1, 30),
    ("stages", r"", r"(?P<a>\d{1,2})[\s-]*(?P<u>stufig\w*|filterstufen|filtrationsstufen|stage\w*|[eé]tapes|stadi\b|etapas|traps)", 1, 12),
)
UNIT_FIRST = {
    name: re.compile(rf"[^\d\n]{{0,25}}?[\s(\[](?P<u>{unit})[)\]]?\s*:?\s*(?P<a>{N})(?:\s*(?:-|–|—|÷|/|bis|to|à|a)\s*(?P<b>{N}))?(?!\s*(?:{unit}))", re.I)
    for name, unit in (("pressure", r"bar|psi|mpa"), ("water_temperature", r"°\s*C|º\s*C"), ("weight", r"kg"))
}
WORD = {name: re.compile(rf"(?<![^\W\d_])(?:{words})(?![^\W\d_])", re.I) for name, words, *_ in RULES if words}
VALUE = {name: re.compile(value, re.I) for name, _, value, *_ in RULES}
STAGE_LINE = re.compile(r"filt|osmos|purif|system", re.I)
# lines whose number is about something else: a test, a drop, a warning, the room, the hot water tap
NOT_OPERATING = {
    "pressure": re.compile(r"boiler|pump|pompe|r[eé]gl|einstell|drop|vessel|per element|loss|verlust|perdit|perte|p[eé]rdida|test|pr[uü]f|burst|berst|\bif\b|\bwenn\b|\bfalls\b|\bsi (?:la|el|votre)\b|"
                           r"\bse la\b|less than|unter\b|co2|co₂|flasche|sollte|should|empf[eo]hl|recommend|recommand|consigliat|cylinder|zylinder|@", re.I),
    "water_temperature": re.compile(r"test|pr[uü]f|raum|umgebung|ambient|hei(?:ß|ss)|\bhot\b|chaude|calda|caliente|ausgabe|einstellbar|koch|boil|"
                                    r"suitable|lager|storage|cool|k[uü]hl|kalt|cold", re.I),
    "weight": re.compile(r"trocken|nass|\bdry\b|\bwet\b|charg[eé]|gef[uü]llt|filled|betriebsgewicht|\bsec\b", re.I),
    "flow": re.compile(r"test|r[uü]cksp[uü]l|backwash|sp[uü]lung", re.I),
    "daily_output": re.compile(r"\b[2-9]\s+(?:[^\W\d]+[\s-]+){0,3}membran", re.I),
    "filter_fineness": re.compile(r"kartuschentyp|cartridge type|\|", re.I),
    "recovery": re.compile(r"test|condition", re.I),
}
PACKAGING = re.compile(r"verpackung|karton|brutto|gross|packag|packing|imball|embal|colis|carton|lord[oa]|bruto|versand|shipping|\blbs?\.?\s*\(\s*kg", re.I)
DIMENSION_WORD = re.compile(r"abmessung|ma(?:ß|ss)e\b|gr[oö](?:ß|ss)e\b|dimension|\bsize\b|\bmisure\b|medidas|afmeting|\b[HBT]\s*[x×]\s*[HBT]", re.I)
DIMENSION = re.compile(rf"(?<![\d.,])({N})\s*(?:mm|cm)?\s*[x×*]\s*({N})\s*(?:mm|cm)?\s*[x×*]\s*({N})\s*(mm|cm)\b", re.I)
CONNECTION_WORD = re.compile(r"anschl(?:u|ü)(?:ss|ß)\w*|connection|connector|raccord\w*|attacc\w*|conexi[oó]n\w*|aansluiting", re.I)
CONNECTION = re.compile(r"(?<![\d/])((?:\d\s+)?\d{1,2}/\d{1,2}|1|2)\s*(?:\"|”|″|''|zoll\b|inch\b|pouces?\b|pollici\b|pulgadas?\b)|\bDN\s?\d{2,3}\b", re.I)
VOLTAGE = re.compile(r"(?<!\d)(\d{2,3}(?:\s*(?:[-–/]|à|bis|to)\s*\d{2,3})?)\s*V(?:\s*AC|~|\s*~)?(?![\w])", re.I)
RATIO_WORD = re.compile(r"abwasser|reinwasser|waste|drain|rejet|scarico|rechazo|afvalwater|pure", re.I)
RATIO = re.compile(r"(?<![\d:.,])(\d(?:[.,]\d+)?)\s*:\s*(\d(?:[.,]\d+)?)(?![\d:])")
CHANGE_WORD = re.compile(r"wechsel|austausch|tausch|ersetz|replac|chang|remplac|sostitu|sustitu|vervang|lebensdauer|standzeit|"
                         r"nutzungsdauer|lifetime|lifespan|service life|dur[eé]e de vie|durata|vida [uú]til|levensduur", re.I)
INTERVAL = re.compile(rf"(?<![\d/])(?P<a>\d{{1,2}})(?:\s*(?:-|–|/|bis|to|à|a|tot)\s*(?P<b>\d{{1,2}}))?\s*(?P<u>{MONTH}|{YEAR})", re.I)
STANDARD_CONTEXT = re.compile(r"zertifi|certifi|gepr[uü]ft|tested|test[eé]|pr[uü]fzeichen|konform|conform|approved|zugelassen|zulassung|"
                              r"attest|testat|homologad|omologat|gecertificeerd|goedgekeurd|nach|gem[aä][sß]", re.I)
MEDIUM = re.compile(r"filtermedi(?:um|en)|filter media\b|materialnachweis|filtermaterial", re.I)
MATERIAL = re.compile(r"filtermedi|\bmedi(?:um|a)\b|granulat|material|dichtung|seal\b|aktivkohle|activated carbon|\bAWWA\b|zulassungen|\bGB/T|intern|component|bauteil|nachweis|stecker|schlauch|\bhose\b|fitting|armatur", re.I)
STANDARDS = (
    ("NSF/ANSI {}", re.compile(r"NSF\s*/?\s*(?:ANSI)?(?:\s*/\s*CAN)?\s*(?:standards?\s*)?-?(\d{2,3}(?:\s*(?:,|&|/|\+|and|und|et|e)\s*\d{2,3})*)\b", re.I)),
    ("DVGW", re.compile(r"\bDVGW\b")), ("KTW", re.compile(r"\bKTW\b")), ("WRAS", re.compile(r"\bWRAS\b")),
    ("ACS", re.compile(r"\bACS\b")), ("KIWA", re.compile(r"\bKIWA\b", re.I)), ("SVGW", re.compile(r"\bSVGW\b")),
    ("DM 25/2012", re.compile(r"\bD\.?\s*M\.?\s*(?:n\.?\s*)?25\s*/\s*(?:20)?12\b", re.I)),
)
UNITS = {"lpm": "l/min", "gpm": "gpm", "gpd": "GPD", "psi": "psi", "mpa": "MPa", "bar": "bar", "bars": "bar"}


def _float(value: str) -> float:
    value = re.sub(r"\s", "", value)
    if re.fullmatch(r"\d{1,3}(?:[.,]\d{3})+", value):
        return float(re.sub(r"[.,]", "", value))
    return float(value.replace(",", "."))


def _text(value: float) -> str:
    return f"{value:.4f}".rstrip("0").rstrip(".").replace(".", ",")


def _unit(field: str, raw: str) -> str:
    unit = re.sub(r"\s+", " ", raw).strip().casefold()
    if field == "flow" and unit not in UNITS:
        volume = "m³" if unit.startswith("m") else "l"
        return f"{volume}/min" if re.search(r"min", unit) else f"{volume}/h"
    if field == "daily_output" and unit != "gpd":
        return "l/Tag"
    fixed = {"water_temperature": "°C", "tank_volume": "l", "weight": "kg", "noise": "dB", "filter_capacity": "l",
             "recovery": "%", "max_tds": "mg/l", "filter_fineness": "µm", "warranty": "Jahre", "stages": ""}
    if field in fixed:
        return fixed[field]
    if field == "power":
        return "kW" if unit == "kw" else "W"
    if field == "max_hardness":
        return "°dH" if "dh" in unit else "°fH"
    return UNITS.get(unit, unit)


def _more_values(line: str, end: int, following: str) -> bool:
    """A column for another model follows: "8,5 kg 10 kg", "8 / 10 / 12 kg", or a second bare value below."""
    return bool(re.match(rf"\s*(?:[/|;,]|or\b|oder\b|ou\b|of\b)?\s*(?:{N})(?![\d/]*\s*(?:v|hz|bar|°|psi)\b)", line[end:], re.I)
                or re.fullmatch(rf"{N}\s*[^\W\d]{{0,5}}(?:\s*/\s*[^\W\d]{{1,6}})?", following.strip()))


NEGATION = re.compile(r"\b(?:not|never|nicht|niemals|kein\w*|non|no|ne|pas|jamais|nunca|niet|geen)\b|darunter|dar[uü]ber|or (?:below|less|above|more)|"
                      r"ou (?:moins|plus|dessous)|o inferior", re.I)
CHOICE = re.compile(r"option|opzional|opcional|wahlweise|gegen aufpreis|beispiel|\bz\.\s?b\.|\be\.g\.|\bexample|\bpar ex|\bad es\.|\bp\.\s?ej|\bif\b|\bwenn\b|\bfalls\b|lorsque|\bquando\b", re.I)
CONVERSION = re.compile(rf"\s*\(\s*(?:ca\.?\s*)?{N}(?:\s*(?:-|–|to|bis)\s*{N})?\s*(?:psi|°\s*F|º\s*F|lbs?|gpm|gallons?|MPa|kPa)\s*\)", re.I)
MAX_MIN = re.compile(rf"max\w*\.?\s*:?\s*({N})\s*(bars?|psi|MPa|[°º]\s*C)\s*[,;/–-]?\s*min\w*\.?\s*:?\s*({N})\s*(?:bars?|psi|MPa|[°º]\s*C)", re.I)
MIN_MAX = re.compile(rf"({N})\s*(?:bars?|psi|MPa|[°º]\s*C)\s*min\w*\.?\s*[,;/–-]?\s*({N})\s*(bars?|psi|MPa|[°º]\s*C)\s*m[aá]x", re.I)
BETWEEN = re.compile(rf"\b(?:between|zwischen|entre|compris\w* entre|tra|fra|tussen|from|von|de)\s+({N}\s*[^\W\d]{{0,4}}(?:\s*°?\s*C)?)\s+(?:and|und|et|e|y|en|to|bis|à|a)\s+(?={N})", re.I)


def document_facts(text: str) -> dict[str, tuple[str, str]]:
    """field -> (value, quote); only fields for which the document states exactly one value."""
    lines = [BETWEEN.sub(r" \1 - ", line) for line in (_clean(line) for line in text.splitlines()) if line]
    # "1,4 bar (20 psi) bis Maximum 5,5 bar (80 psi)": the conversions in brackets hide the range
    lines = [MIN_MAX.sub(r"\1 - \2 \3", line) for line in lines]
    lines = [MAX_MIN.sub(r"\3 - \1 \2", CONVERSION.sub("", re.sub(r"(?:\s?[._]){4,}", " ", line))) for line in lines]
    seen: dict[str, dict[str, str]] = {}
    unclear: set[str] = set()

    def add(field: str, value: str, quote: str) -> None:
        seen.setdefault(field, {}).setdefault(value, quote[:240])

    for index, line in enumerate(lines):
        if len(line) > 1500 or line.endswith("?") or NEGATION.search(line) or CHOICE.search(line):
            continue
        following = lines[index + 1] if index + 1 < len(lines) else ""
        for field, words, _, low, high in RULES:
            if field in {"weight", "tank_volume"} and PACKAGING.search(line):
                continue
            if field in NOT_OPERATING and NOT_OPERATING[field].search(line):
                continue
            if field == "max_hardness" and not re.search(r"max|bis\b|up to|jusqu|<|≤", line, re.I):
                continue
            if field == "warranty" and re.search(r"legal|gesetzl|wettelijk|condition|prolong|extended|verl[aä]nger|l[eé]gale|gew[aä]hrleistung", line, re.I):
                continue
            if field == "tank_volume" and re.search(r"\bplein|\bfull\b|\bvoll|rempli", line, re.I):
                continue
            if field == "stages" and not STAGE_LINE.search(line):  # "L'installation comporte 7 étapes"
                continue
            starts = [m.end() for m in WORD[field].finditer(line)] if words else [0]
            for start in starts:
                # the value stands right after its name; a table may put it on the next line
                window, whole, base = line[start:start + 60], line, start
                match = VALUE[field].search(window)
                if field in UNIT_FIRST and (table := UNIT_FIRST[field].match(window)):
                    match = table  # "Pressione operativa bar 1,4 - 8,6"
                if words and match and re.search(r"\d", re.sub(r"\([^)]*\)", "", window[:match.start()])):
                    match = None
                if not match and words and start >= len(line) - 25 and re.match(rf"\D{{0,12}}{N}", following):
                    match, whole, base = VALUE[field].match(following), following, 0
                if not match:
                    continue
                groups = match.groupdict()
                first = _float(groups["a"])
                second = _float(groups["b"]) if groups.get("b") else None
                if not low <= first <= high or (second is not None and not low <= second <= high):
                    continue
                if second is not None and second < first:
                    first, second = second, first
                after = lines[index + 2] if whole is following and index + 2 < len(lines) else (following if whole is line else "")
                if words and _more_values(whole, base + match.end(), after):
                    unclear.add(field)
                    continue
                unit = _unit(field, groups["u"])
                if field in {"daily_output", "flow", "weight", "power"} and whole is line:
                    # "2,000–8,000 GPD … 6,000 GPD": a series and one of its members
                    others = {(m.group("a"), m.groupdict().get("b")) for m in VALUE[field].finditer(line) if _unit(field, m.group("u")) == unit}
                    if len(others) > 1:
                        unclear.add(field)
                        continue
                value = f"{_text(first)}–{_text(second)}" if second is not None and second != first else _text(first)
                quote = line if whole is line else f"{line} {following}"
                before = whole[:base + match.start()][-14:]
                if second is None and field in {"pressure", "water_temperature"}:
                    if re.search(r"max|bis|<|≤|up to|jusqu", before, re.I):
                        value = f"max. {value}"
                    elif re.search(r"min|ab |>|≥", before, re.I):
                        value = f"min. {value}"
                    elif near := re.match(r"\s*\(?(max|min)", whole[base + match.end():], re.I):
                        value = f"{near.group(1).lower()}. {value}"
                    else:
                        continue  # "at 25 °C", "bei 3 bar": a test condition, not the operating range
                add(field, f"{value} {unit}".strip(), quote)
        if not re.search(r"bracket|halter|winkel|wandhalterung", line, re.I) and DIMENSION_WORD.search(f"{lines[index - 1] if index else ''} {line}") and not PACKAGING.search(line):
            for match in DIMENSION.finditer(line):
                factor = 0.1 if match.group(4).casefold() == "mm" else 1
                sizes = [round(_float(match.group(i)) * factor, 1) for i in (1, 2, 3)]
                if all(1 <= size <= 300 for size in sizes):
                    add("dimensions", " × ".join(_text(s) for s in sizes) + " cm", line)
        if CONNECTION_WORD.search(line) and not re.search(r"adapter|tub(?:e|ing)|schlauch|hose|flexible|afvoer|drain|abfluss|vidange|scarico|screw|schraub|ersatzteil", line, re.I):
            for match in CONNECTION.finditer(line):
                size = match.group(1)
                add("connection", f"{_clean(size)}″" if size else _clean(match.group(0)).upper(), line)
        for match in VOLTAGE.finditer(line):
            levels = [int(v) for v in re.findall(r"\d+", match.group(1))]
            if max(levels) > 2.5 * min(levels) or re.search(r"\d\s*V?\s*(?:or|oder|ou|of|/)\s*$", line[:match.start()], re.I) \
                    or re.match(r"\s*(?:(?:or|oder|ou|of)\s*\d|/\s*\d+\s*V)", line[match.end():], re.I):
                unclear.add("voltage")  # "230/12V" is a transformer, "110V or 220" a choice
                continue
            if re.search(r"spannung|strom|netz|volt|tension|alimenta|voeding|power|hz|adapter", line, re.I):
                add("voltage", "–".join(str(v) for v in sorted(set(levels))) + " V", line)
        if RATIO_WORD.search(line):
            for match in RATIO.finditer(line):
                add("waste_ratio", f"{match.group(1)}:{match.group(2)}", line)
        # "Membran" and "Filter" have their own intervals; a line that names both is unclear
        if CHANGE_WORD.search(line) and not re.search(r"more often|more than|plus de|mehr als|[uü]ber\b|h[aä]ufiger als|usually indicates|garantie|warrant", line, re.I):
            membrane, cartridge = re.search(MEMBRANE, line, re.I), re.search(FILTER, line, re.I)
            intervals = list(INTERVAL.finditer(line))
            if len(intervals) == 1 and bool(membrane) != bool(cartridge):
                hit = intervals[0]
                months = 12 if re.fullmatch(YEAR, hit.group("u"), re.I) else 1
                low, high = int(hit.group("a")) * months, int(hit.group("b") or hit.group("a")) * months
                if 1 <= low <= high <= 120:
                    add("membrane_change" if membrane else "filter_change",
                        f"{low}–{high} Monate" if high != low else f"{low} Monate", line)

    facts = {field: next(iter(values.items())) for field, values in seen.items() if len(values) == 1 and field not in unclear}
    standards: dict[str, str] = {}
    for index, line in enumerate(lines):
        around = " ".join(lines[max(0, index - 1):index + 2])
        # a denial, or the certificate of a filter medium or a seal instead of the device
        if NEGATION.search(line) or MATERIAL.search(around) or not STANDARD_CONTEXT.search(around):
            continue
        for name, pattern in STANDARDS:
            for match in pattern.finditer(line):
                for number in re.findall(r"\d{2,3}", match.group(1)) if "{}" in name else [""]:
                    standards.setdefault(name.format(number), line[:240])
    if standards:
        facts["standards"] = (", ".join(sorted(standards, key=lambda n: (n[:4], int(re.sub(r"\D", "", n) or 0)))), " | ".join(dict.fromkeys(standards.values()))[:240])
    return facts


def _title(document: dict) -> str:
    label = document["label"]
    if not label:
        label = re.sub(r"(?i)\.pdf.*$", "", file_name(document["url"]))
        label = _clean(re.sub(r"[_\-+]+", " ", label))
    label = re.sub(r"(?i)[\s(\[]*(?:pdf|\d+(?:[.,]\d+)?\s*[km]b)[)\]]*\s*$", "", label).strip(" -–|:.,")
    return (label or "PDF")[:160]


def collect_documents(html: str, page_url: str, model: str, brand: str = "", reader=read_pdf, request_hook=None) -> list[dict]:
    """The device's documents with the facts read from them, ready for the site."""
    # "OJA Libertos": the brand stands in every paper of the maker and is not part of the name to look for
    model = re.sub(rf"^\s*{re.escape(brand)}\b[\s:–-]*", "", model, flags=re.I).strip() or model if brand else model
    result = []
    reads = 0
    found = find_documents(html, page_url, model)
    for document in found:
        if len(result) >= MAX_LINKS:
            break
        content = None
        if reads < MAX_READ:
            reads += 1
            try:
                if request_hook:
                    request_hook(document["url"])
                content = reader(document["url"])
            except Exception as error:
                if type(error).__name__ == "BudgetExceeded":
                    raise
                continue  # a dead link never gets onto the site
            if content is None:
                continue
        text = (content or {}).get("text") or ""
        own = document["named"] or belongs_to(model, text)
        if not own:
            continue  # shops link papers of other models too: a paper that does not name this device is not shown
        top = f"{document['label']} {file_name(document['url'])} {text[:400]}"
        if MEDIUM.search(top) and not re.search(r"filter-?system|anlage|system\b", top, re.I):
            continue  # the paper of a filter medium inside the device
        # a brochure of the whole range mentions the device but its values belong to any of them
        useful = document["type"] in READ_ORDER and (document["type"] != "brochure" or document["named"])
        facts = document_facts(text) if text and useful and ((content or {}).get("pages") or 0) <= MAX_FACT_PAGES else {}
        result.append({
            "url": document["url"], "title": _title(document), "type": document["type"],
            "language": language(text) if text else None, "pages": (content or {}).get("pages"),
            "facts": [{"field": field, "value": value, "quote": quote} for field, (value, quote) in facts.items()],
        })
    # two documents that disagree on a value: neither is shown
    values: dict[str, set[str]] = {}
    for item in result:
        for fact in item["facts"]:
            values.setdefault(fact["field"], set()).add(fact["value"])
    for item in result:
        item["facts"] = [f for f in item["facts"] if f["field"] == "standards" or len(values[f["field"]]) == 1]
    return result
