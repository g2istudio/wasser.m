from dataclasses import dataclass
import re
from html import unescape

from crawler.accessories import filter_offer, looks_like_replacement_filter
from crawler.politeness import RateLimited

from crawler.catalog_guard import find_existing_site_product, find_site_product_by_url, normalized_identity_part
from crawler.discovery import classify_snapshot, identify_snapshot
from crawler.http_collector import collect_page_http
from crawler.page_collector import PageSnapshot, product_json_ld_documents
from crawler.official_sites import load_official_registry, official_site_for_url
from database.repository import ProductRepository


@dataclass
class CandidateResult:
    url: str
    status: str
    brand: str | None
    model: str | None
    detail: str


OFFICIAL_PRODUCT_TERMS = (
    "reverse osmosis",
    "umkehrosmose",
    "osmosis water filter",
    "osmose water filter",
    "ro countertop water filter",
    "drinking water filter",
    "water filtration system",
    "wasserfiltersystem",
    "wasserhahnfilter",
    "untertischfilter",
    "whole house filter",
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

ACCESSORY_TITLE_URL_TERMS = (
    "replacement",
    "ersatz",
    "water pitcher",
    "ersatzfilter",
    "weiteres jahr",
    "additional year",
    "gutschein", "geschenkgutschein", "gift card", "voucher", "geschenk",
    "ersatzteil", "dichtung", "o ring", "o-ring", "wandhalter", "halterung", "montageset",
    "tankreiniger", "reiniger", "filterwechsel tool", " tool ", "herstellergarantie", "jahr garantie", "jahre garantie", "garantieverlängerung", "garantie verlängerung", "karton", "werkzeug", "schlüssel",
    "gobelet", "gobelets", "bonbonne", "bonbonnes", "becher", "trinkbecher", "cups", "bidon",
    "wassertest", "testkit", "test kit", "reagenz", "reagenzien", "chemikalien", "chemicals", "webinar", "webinare", "seminar", "schulung", "montageservice", "montage service",
    "installationsservice", "testomat", "messgerät", "testgerät", "teststreifen", "trinkflasche", "flasche", "bottle", "platine", "teflonband", "tankanschluss", "erweiterungs set", "erweiterungsset",
    "wechselpad", "wartungs set", "wartungsset", "austauschaktion", "anschluss set für", "anschlussset für", "travel anschluss", "wasserwirbler", "wirbler", "verwirbler", "reinigungsmittel", "aquastop", "wasserstop", "leckage", "eckventil", "t stück", "t stueck", "absperrventil", "kugelhahn", "adapter", "reduzierstück", "verschraubung",
    "nachfüllung", "nachfuellung", "nachfüllpack", "refill", "rechange", "ricambio", "ricambi", "recambio",
    "onthardingszout", "harscleaner", "condenshoes", "filterpatroon", "filter patron", "keukenkraan", "manómetro",
    "manometro", "kit acople", "siliphos", "regeneratiezout", "zoutblokken", "zouttabletten",
    "desinfektionslösung", "desinfektionsloesung", "mischbettharz", "ionenaustauscherharz", "regeneriersalz",
    "salztabletten", "calcite", "kg sack", "l sack", " sack ", "nachfüllharz", "filtermaterial", "filtermedium",
    "rohrschneider", "karaffe", "schottdurchführung", "schottdurchfuehrung", "erneuerungsset", "erneuerung",
    " rohr ", "pack promo",
    "versandkosten", "service paket", "servicepaket", "wartungsvertrag", "installation service",
)


WORD_ACCESSORY = re.compile(r"(?:schlauch|schläuche|(?<![\w])hoses?|anschluss ?set|anschlussset|schnellkupplung)(?![\w])", re.I)
SYSTEM_TITLE_WORDS = re.compile(r"(?i)trinkwasserfilter|wasserfilter|osmose|filtersystem|filteranlage|water filter|"
                                r"kalk ?filter|dusch ?filter|kombi ?filter|untertisch ?filter|osmoseur|adoucisseur|purificateur|filtre|waterontharder|"
                                r"waterfilter|depuratore|addolcitore|osmosi|ósmosis|osmosis")


# the same vocabulary as app/Services/PublishGate.php
PART_FIRST = re.compile(r"\W*(?:electrovannes?|réservoirs?|corps|capots?|crépines?|plaques?|porte-?\s?filtres?|bagues?|filter ?(?:sediment|block)|"
                        r"filtres?\W+(?:CTO|GAC|PP|TC|T33|UDF)|pompes?|connecteurs?|cartes?|vannes?|adapt[ae]teurs?|moteurs?|pistons?|recharges?|testeurs?|électrovannes?|clapets?|clips?|porta ?filtr[oi]|tubing|préfiltres?|flotteurs?|sacs?|clés?|écrans?|ecrans?|débitmètres?|transformateurs?|injecteurs?|by-?pass|renouvellement|charbon|tuyaux?|erneuerung|erneuerungsset|pumpe|platine|netzteil|schlauchanschluss|schlauchanschluss-set|pompa|valvola|elettrovalvola|scheda|bomba|válvula|electroválvula|pump|valve|bypass|mitigeurs?|rubinett[oi]|grifos?|faucets?|accessoires?|zubehör|accessori|accesorios|accessories|connettore)(?!\w)", re.I)
REFILL_KIT = re.compile(r"\W*(?:kits?|set|sets|jeu|lot|pack)\W+(?:\w+\W+){0,2}?(?:filtres|filtern|filters|filtri|filtros|cartouches?|cartucce|"
                        r"cartuchos|kartuschen|membranes?|joints|raccords|raccordement|rallonge|mécanique|condensateur|entretien|maintenance|wartung|remplacement|rechange|ricambio|recambio)(?!\w)", re.I)


def _looks_like_accessory(snapshot) -> bool:
    text = f"{snapshot.title} {snapshot.url}".casefold().replace("-", " ")
    segments = [part for part in re.split(r"[/]", re.sub(r"https?://[^/]+", "", snapshot.url).casefold()) if part]
    if any(part in {"zubehoer", "zubehör", "zubehor", "ersatzteile", "accessories", "spare-parts", "ersatzfilter"}
           for part in segments[:-1]):
        return True
    if any(term in text for term in ACCESSORY_TITLE_URL_TERMS):
        return True
    # a hose on its own is an accessory; "Trinkwasserfilter … mit Schlauchanschluss" is a system
    title = (snapshot.title or "").casefold().replace("-", " ")
    raw_title = (snapshot.title or "").casefold()
    if re.search(r"(?<![\w-])(kombi|ersatz|aktivkohle|sediment|kalkschutz)?-?(filterelement|filter-element|filtereinsatz|filter element)\b", raw_title):
        return True  # a replacement element, judged by the title only (alb ".../trinkwasserfilter-element-nano" is a system)
    bare_title = re.sub(r"\s*\([^)]*\)", "", re.sub(r"\s+[-–|].*$", "", (snapshot.title or ""))).casefold().strip()
    if re.search(r"(gehäuse|gehaeuse|housing)\b", bare_title) and not re.search(r"\b(mit|inkl|inklusive|with)\b", bare_title):
        return True  # an empty filter housing ("Doppel-Wasserfilter-Gehäuse")
    title_now = (snapshot.title or "").casefold()
    # services ("Einbau des Wasserfiltersystems inkl. Anfahrt")
    if re.match(r"\s*(einbau|installation|montage|wartung|service|inbetriebnahme|anfahrt|analyse|wasseranalyse|trinkwasseranalyse)\b", title_now):
        return True
    # "/en/spare-parts-and-consumables/…", "/recambios/…": the shop files it under parts
    if any(re.search(r"spare|consumable|consommable|accessoires|recambio|repuesto|pecas|ricambi|ersatzteil|verbrauch|onderdel|bac-a-sel", part)
           for part in segments[:-1]):
        return True
    # cleaning wipes (riva)
    if re.search(r"tuch\b|tücher|tuecher|wipes|lingettes", title_now):
        return True
    # "Zubehör" named in the title beats any system word ("Filteranlagen Zubehör Anschluss 1-Zoll")
    if re.search(r"zubehör|zubehoer", title_now) and not re.search(r"\b(mit|inkl|inklusive|with)\b[^|–-]*zubehör", title_now):
        return True
    # "Anschlussset 1\" für Wasserfilteranlagen": the thing before "für" decides, not the systems after it
    head_before_for = re.split(r"\b(für|fuer|for|passend)\b", title_now, maxsplit=1)[0]
    if head_before_for != title_now and WORD_ACCESSORY.search(head_before_for.replace("-", " ")) \
            and not SYSTEM_TITLE_WORDS.search(head_before_for):
        return True
    # replacement / pre-filter cartridges ("Kombifilter FX 17 Carbon/Keimsperre (Vorfilter)")
    if re.search(r"\b(vorfilter|nachfilter|keimsperre|ersatzkartusche|ersatzpatrone)\b", title_now) \
            and not re.search(r"\b(mit|inkl|inklusive|with)\b", title_now):
        return True
    # spare parts named first ("Bypass", "Cabinet", "Portafiltro 10\"", "Wash Ball"), not "Adoucisseur … avec by-pass"
    if re.match(r"\s*(robinet|mitigeur|membraan|membrane|membrana|voorfilter|nafilter|zout|entrada|by-?pass|cabinet|portafiltro|porta filtro|porte-?filtre|wash ?ball|vaso|bombola|cartuccia|"
                r"cartouche|valvola|vanne|tête de vanne|testata|resina|résine|resin|sale|sel|salt|tablet|pastiglie)\b",
                title_now) and not SYSTEM_TITLE_WORDS.search(title_now.split(" ", 1)[-1] if " " in title_now else ""):
        return True
    # a part named first and what it is for ("Pompe pour osmoseur", "Carte électronique", "Erneuerungsset"), refill kits
    if PART_FIRST.match(title_now) or REFILL_KIT.match(title_now):
        return True
    # a tap on its own is an accessory; "Umkehrosmose mit 3-Wege-Armatur" is a system
    if re.search(r"(wasserhahn|armatur|mischbatterie|faucet)", raw_title) and not SYSTEM_TITLE_WORDS.search(raw_title) \
            and not re.search(r"\b(mit|inkl|inklusive|with)\b", raw_title):
        return True
    # an insert "Für AS5000 & AS5000FF": the page lists the systems it fits
    if re.search(r"(?i)\b(für|passend für|geeignet für|kompatibel mit|for)\s+(?:die\s+|modelle?\s+)?[A-Z]{1,5}-?\d{3,}[A-Z]*"
                 r"(?:\s*(?:&|und|,|/|and)\s*[A-Z]{1,5}-?\d{3,}[A-Z]*)+", snapshot.visible_text or ""):
        return True
    included = re.search(r"\bmit\s+[\w ]{0,20}?(schlauch|anschluss|kupplung)", f"{title} {text}")
    if WORD_ACCESSORY.search(text) and not SYSTEM_TITLE_WORDS.search(title) and not included:
        return True
    title = snapshot.title.casefold()
    # "… Filter für G2 Serie", "Filter for G3 series", "Filterset", "Kartusche"
    return bool(re.search(r"\bfilter\w*\s+(für|fuer|for)\b|\b(serie|series)\b.*\bfilter|\bfilter\w*\b.*\b(serie|series)\b|filterset|kartusche|cartridge", title))


def _jsonld_types(snapshot) -> set[str]:
    types: set[str] = set()
    for raw in snapshot.json_ld or []:
        for t in re.findall(r'"@type"\s*:\s*"([^"]+)"', raw):
            types.add(t.casefold())
    return types


def _jsonld_product_name(snapshot) -> str | None:
    """name of the Product node itself, never of a nested Review/Offer/Brand ("Alles Bestens")."""
    import json as _json

    def walk(value):
        if isinstance(value, dict):
            yield value
            for key, child in value.items():
                if key in {"review", "reviews", "aggregateRating", "offers", "brand", "manufacturer", "author"}:
                    continue
                yield from walk(child)
        elif isinstance(value, list):
            for child in value:
                yield from walk(child)

    for raw in snapshot.json_ld or []:
        try:
            data = _json.loads(raw)
        except (ValueError, TypeError):
            continue
        for node in walk(data):
            types = node.get("@type")
            types = types if isinstance(types, list) else [types]
            if "Product" in types and isinstance(node.get("name"), str) and 2 <= len(node["name"].strip()) <= 120:
                return node["name"].strip()
    return None


ARTICLE_PATH = re.compile(r"/(legionell\w*|actualidad|noticias|actualites|actualités|notizie|novita|aktuelles|blog|blogs|news|magazin|magazine|ratgeber|wissen|glossar|lexikon|artikel|article|articles|journal|beitrag|beitraege|presse|faq|stories)(/|$)", re.I)


def _looks_like_article(snapshot) -> bool:
    """Blog posts, glossary entries and news: never products."""
    types = _jsonld_types(snapshot)
    if types & {"article", "blogposting", "newsarticle", "faqpage", "techarticle"} and "product" not in types:
        return True
    # WordPress marks a blog post in the body class (acqualife: 234 posts about water, recipes and cities, some with
    # the data sheet of a device that has its own page)
    datasheet = any('"_source": "datasheet"' in raw for raw in snapshot.json_ld or [])
    if ("product" not in types or datasheet) and re.search(r"<body\b[^>]*\bclass=[\"'][^\"']*\bsingle-post\b", snapshot.raw_content or "", re.I):
        # topaqua.at writes its devices as posts directly below the domain: "TopAqua Diamond Trinkwasserfilter"
        head = re.split(r"\s+[|–—-](?:\s+|$)", (snapshot.title or "").strip(), maxsplit=1)[0]
        path = re.sub(r"https?://[^/]+", "", snapshot.url).strip("/")
        return "/" in path or len(head.split()) > 4 or not DEVICE_WORD.search(head)
    # og:type=article alone is not enough: WordPress/Yoast sets it on ordinary product pages too.
    return bool(ARTICLE_PATH.search(re.sub(r"https?://[^/]+", "", snapshot.url))) and "product" not in types


SERVICE_PAGE_SEGMENTS = {
    "assistenza", "azienda", "chi-siamo", "chisiamo", "contatti", "contatto", "carrello", "categorie", "categoria",
    "grazie", "thank-you", "recensioni", "recensione", "opinioni", "offerta", "opportunita", "omaggio", "video",
    "newsletter", "newsletter-modulo", "installazioni", "condizioni", "spedizioni", "privacy", "index",
    "qui-sommes-nous", "contactez-nous", "over-ons", "klantenservice", "panier", "carrito", "contacto",
    "frequently", "work", "join", "technical-service", "trolley", "cart", "faq", "faqs",
    "gewinnspiel", "location", "produits-reconditionnes", "reconditionnes",
    "cerca", "diventa", "ricerca", "concessionario", "concessionari", "rivenditori", "distributori", "lavora-con-noi",
}


# section names that only count as the LAST segment ("/nuestros-productos/" is a section,
# "/nuestros-productos/descalcificadores/descalcificador-x" and "/portfolio/home-water-connect/" are products)
SECTION_LAST_SEGMENTS = {"servicios", "services", "nuestros-productos", "productos", "our-products", "prodotti", "produits",
                         "produkte", "inicio", "home", "servicewelt", "osmoseur-design", "osmoseur-industriel",
                         "fontaine-de-bureau", "dynamiseur", "analyse-d-eau", "analyse-eau", "wasseranalyse", "installationsvideos", "wartungsvideos",
                         "einbauservice", "das-system", "international", "gewerbeimmobilien", "projektloesung",
                         "projektloesungen", "referenzen", "videos"}


def _looks_like_service_page(snapshot) -> bool:
    """/azienda.php ("Chi Siamo"), /contatti.php, /assistenza-tecnica, /index.php: company pages, not products."""
    path = re.sub(r"https?://[^/]+", "", snapshot.url).split("?")[0].casefold()
    segments = [re.sub(r"\.(php|html?|aspx?)$", "", part) for part in path.split("/") if part]
    if any(seg in SERVICE_PAGE_SEGMENTS or seg.split("-")[0] in SERVICE_PAGE_SEGMENTS - {"index"} for seg in segments):
        return True
    if segments and segments[-1] in SECTION_LAST_SEGMENTS:
        return True
    # "/brand/14-midea": a shop's page for a manufacturer, not a product
    if len(segments) == 2 and segments[0] in {"brand", "brands", "marque", "marques", "marca", "marche", "hersteller", "marken"}:
        return True
    # "/legionellenfilter-einrichtungen/": a page for a sector (facilities, applications), not a product
    if segments and re.search(r"-(einrichtungen|anwendungen|branchen|bereiche|applications|secteurs|settori|sectores)$", segments[-1]):
        return True
    head = (snapshot.title or "").split("|", 1)[0].split(" - ", 1)[0].strip().casefold()
    return head in {"chi siamo", "contatti", "contattaci", "assistenza", "azienda", "qui sommes-nous", "contact",
                    "kontakt", "über uns", "about us", "impressum", "carrello", "warenkorb", "panier"}


CITY_LANDING = re.compile(r"(?i)^\s*(descalcificador(?:es)?|ósmosis inversa|osmosis inversa|adoucisseurs?|osmoseurs?|"
                          r"addolcitor[ei]|depurator[ei]|wasserenthärter|enthärtungsanlagen?|water softeners?|"
                          r"wasserfilter|osmoseanlagen?)\s+(en|in|à|a|a la|al|bei|für|for|per)\s+[A-ZÁÉÍÓÚÀÈÌÒÙÄÖÜ]")


MODEL_TOKEN = re.compile(r"\b(?=[A-Z0-9-]*[A-Z])[A-Z][A-Z0-9]*-[A-Z0-9]+\b|\b[A-Z]+\d+[A-Z0-9]*\b|(?i:\b\d+\s?(gpd|l/h|l|litres?)\b)")


def _names_a_model(snapshot) -> bool:
    """H1, Product JSON-LD name or title with a model code or size ("QUBE-R - Osmoseur Industriel 200 à 400 l/h",
    "Osmoseur 700 GPD à débit direct"): a product page, whatever its plural <title> or class-word address says."""
    texts = [(snapshot.title or "").split("|", 1)[0]]
    documents = product_json_ld_documents(snapshot)
    if documents:
        texts.append(str(documents[0].get("name") or ""))
    h1 = re.search(r"<h1\b[^>]*>(.*?)</h1>", snapshot.raw_content or "", re.I | re.S)
    if h1:
        texts.append(unescape(re.sub(r"<[^>]+>", " ", h1.group(1))))
    return any(MODEL_TOKEN.search(text) for text in texts)


def _looks_like_category(snapshot) -> bool:
    if _looks_like_service_page(snapshot):
        return True
    # ScaleBuster "Descalcificador en Marbella": a landing page per town, not a product
    if CITY_LANDING.match((snapshot.title or "").split("|", 1)[0]) and not re.search(r"\d", (snapshot.title or "").split("|", 1)[0]):
        return True
    path = re.sub(r"https?://[^/]+", "", snapshot.url).casefold()
    if re.search(r"/c/|/famille/|/categorie/|/rubrique/|-kosten(-|/|$)|/kosten|/(beratung|beratung-service|service|infopaket)(/|-|$)|/(collections?|kategorie|category|categories|c|shop|produkte|products)/?$|/collections/[^/]+/?$|/(anlagen|osmoseanlagen|wasserfilter)-mit-", path):
        return True
    types = _jsonld_types(snapshot)
    if types & {"collectionpage", "itemlist", "offercatalog"} and "product" not in types:
        return True
    last = path.rstrip("/").rsplit("/", 1)[-1]
    last = re.sub(r"_\d+(\.html?)?$|\.html?$", "", last)
    # "/osmoseur/", "/entsalzungsanlagen/", "adoucisseurs-residentiels_1012173.html": a product class, not a product
    named = _names_a_model(snapshot)
    klass = re.fullmatch(r"(osmoseur|osmoseurs|adoucisseur|adoucisseurs|purificateurs?|osmoseanlagen?|umkehrosmoseanlagen|"
                         r"entsalzungsanlagen?|wasserfilter|enthärtungsanlagen|enthaertungsanlagen|addolcitori|depuratori|"
                         r"osmosis|osmose|descalcificadores|ósmosis)"
                         r"(-[a-z]+)?", last)
    # "adoucisseurs-residentiels" is a class; "adoucisseur-ergo" names the product ERGO
    if klass and klass.group(2) and not (klass.group(2)[1:].endswith(("s", "x")) or klass.group(2)[1:] in GENERIC_MODEL_WORDS):
        klass = None
    if not named and klass and not re.search(r"\d", last):
        return True
    title = snapshot.title.split("|", 1)[0].casefold()
    # "Entsalzungsanlage kaufen": a shop's category headline
    if "product" not in types and re.search(r"\b(kaufen|günstig kaufen|online kaufen|acheter|comprar)\s*$", title.strip()) \
            and not re.search(r"\d", title):
        return True
    # Grünbeck "/kalkschutz" "Kalkschutz", "/automatikfilter" "Automatikfilter": a one-word class name as the
    # whole title and address is a section of the site, not a product
    one = re.sub(r"\s*[|–—-].*$", "", snapshot.title or "").strip().casefold()
    if not named and re.fullmatch(r"[a-zäöüß]{5,30}", one) and not re.search(r"\d", last) \
            and re.search(r"(filter|schutz|anlagen?|technik|ung|systeme)$", one) \
            and one.replace("ä", "ae").replace("ö", "oe").replace("ü", "ue") in {last, last.replace("-", "")}:
        return True
    # a plural class headline without any number ("Oxidationsfilteranlagen", "Addolcitori professionali serie
    # SVFD duplex", "Adoucisseurs résidentiels"): a section or series page, even with Product markup
    if not named and not re.search(r"\d", title) and re.match(r"^\s*([a-zäöüß]*anlagen|addolcitori|depuratori|osmoseurs|adoucisseurs|"
                                                r"purificateurs|filtri|filtres|waterontharders|descalcificadores)\b", title):
        return True
    # Plural headline without any product structured data: "Osmoseanlagen mit Leitungsanschluss"
    return "product" not in types and bool(re.match(r"^(osmoseanlagen|wasserfilter|umkehrosmoseanlagen|filteranlagen|wasserspender)\b", title))


_MODEL_CODE = re.compile(r"\b([A-Z]{1,5}(?:-?[A-Z0-9]+)*\d[A-Z0-9]*(?:-[A-Z0-9]+)*)\b")


def _model_code(snapshot) -> str | None:
    """Model codes such as G2P600 or WD-T3-T from the title or the URL."""
    def ok(code: str) -> bool:
        return 3 <= len(code) <= 20 and bool(re.search(r"[A-Z]", code)) and not re.fullmatch(
            r"\d+[A-Z]*|[A-Z]?\d+(GPD|L|W|MM|CM|KG)", code)

    for match in _MODEL_CODE.finditer(snapshot.title.split("|", 1)[0]):
        if ok(match.group(1)):
            return match.group(1)
    stop = {"RO", "UV", "DE", "EN", "MIT", "UND", "FOR", "THE", "EAU", "D", "L", "DU", "LA", "LE", "ET", "DI", "EL",
            "PER", "CON", "AVEC", "SANS"}  # "adoucisseur-d-eau-22l-thetis" is not model "EAU-22L"
    tokens = snapshot.url.rstrip("/").rsplit("/", 1)[-1].upper().replace("_", "-").split("-")
    for i, token in enumerate(tokens):
        if re.search(r"\d", token) and re.search(r"[A-Z]", token):
            first, last = i, i
            while first > 0 and tokens[first - 1].isalpha() and len(tokens[first - 1]) <= 3 and tokens[first - 1] not in stop:
                first -= 1
            while last + 1 < len(tokens) and len(tokens[last + 1]) <= 2 and tokens[last + 1] not in stop:
                last += 1
            code = "-".join(tokens[first:last + 1])
            if ok(code):
                return code
    return None


DEVICE_WORD = re.compile(r"(?i)filter|osmos|softener|enthärt|entkalk|adoucisseur|purificateur|filtre|waterontharder|"
                         r"depuratore\b|addolcitore\b|erogatore\b|purificatore\b|descalcificador\b|purificador\b|dispenser|wasserspender")
# pages every company has; checked on 270 pages of live devices, whose headlines contain none of these
COMPANY_PAGE = re.compile(
    r"(?i)\b(thank[ -]you|danke|merci|gracias|grazie|benvenut\w*|referen[zc]\w*|recension\w*|certificazion\w*|certificati|"
    r"diritto|recesso|garanzia|termini|condizioni|lavora|karriere|stellenangebot\w*|carriere|consiglia\w*|presentaci|famiglia|"
    r"progetto|notizie|recall|sms|calendario|eventi|fiere|offert[ae]|omaggio|opportunit[àa]|sessione|esito|buono|nel mondo|"
    r"made in|domande|glossario|informazioni|vantaggi|consigli|ricett[ae]|cos[’']?è|cosa|perch[éè]|importanza|sicurezza|"
    r"filiale|distributore dei|distributore di|contattaci|supervalutazione|gioco|giochi|missione|azienda|manutenzione|test acqua|"
    r"potabile di|bere acqua|assumere|conosciamo|controllo|video|gocciolina|scuole)\b")


def _official_page_system(snapshot) -> bool:
    """A page without Product data that still describes one system. The wording ("osmosi inversa") is on every page of
    a water company, so pages about the company, its offers and its advice are told apart by their headline and address."""
    title = (snapshot.title or "").strip()
    head = re.split(r"(?:^|\s+)[|–—-]\s+", title, maxsplit=1)[0]
    slug = re.sub(r"https?://[^/]+", "", snapshot.url).split("?")[0].rstrip("/").rsplit("/", 1)[-1].replace("-", " ")
    if title and not head or COMPANY_PAGE.search(head) or COMPANY_PAGE.search(slug):
        return False
    text = f"{snapshot.title}\n{snapshot.visible_text[:12000]}".casefold()
    return any(term in text for term in OFFICIAL_PRODUCT_TERMS)


def _model_from_visible_properties(snapshot) -> str | None:
    lines = [line.strip() for line in snapshot.visible_text.splitlines() if line.strip()]
    for index, line in enumerate(lines):
        match = re.match(r"(?i)^modell?\s*:\s*(.+)$", line)
        if match and len(match.group(1).strip()) <= 80:
            return match.group(1).strip()
        if re.fullmatch(r"(?i)modell?\s*:?", line) and index + 1 < len(lines):
            value = lines[index + 1]
            if len(value) <= 80:
                return value
    return None


def _model_from_official_title(snapshot, brand: str | None, property_model: str | None) -> str | None:
    title = snapshot.title.split("|", 1)[0].strip()
    if brand:
        title = re.sub(rf"(?i)^{re.escape(brand)}\s+", "", title).strip()
    before_dash = re.split(r"\s+[–—]\s+", title, maxsplit=1)[0].strip()

    if normalized_identity_part(brand or "") != "bem":
        # Prefer the leading identity printed in an official page title over a
        # later alphanumeric feature such as H2, UV-C or a percentage.
        ro_model = re.match(r"(?i)^(RO\s*\d+(?:\s+[A-Z][A-Z0-9.+-]*)?)\b", before_dash)
        if ro_model:
            return re.sub(r"\s+", " ", ro_model.group(1)).upper()
        # "Kit O'Pure", "Pack Pur'O 5": the leading sales word is skipped, the apostrophe stays in the name
        before_dash = re.sub(r"(?i)^((kit|pack|set|lot|bundle|combo|promo)\s+)+", "", before_dash).strip() or before_dash
        first = re.match(r"([A-Za-z0-9][A-Za-z0-9.+'’-]*[A-Za-z0-9]|[A-Za-z0-9])", before_dash)
        if first and first.group(1).casefold() not in {
            "reverse", "umkehrosmose", "umkehrosmoseanlage", "osmoseanlage", "wasserfilter", "erogatore", "purificatore", "impianto"
        }:
            return first.group(1)
        return property_model

    if before_dash != title and 1 <= len(before_dash.split()) <= 4:
        return before_dash
    if property_model and "/" not in property_model:
        if normalized_identity_part(property_model) == "unicora" and re.match(r"(?i)^Unicora\s+2\.0\b", title):
            return "Unicora 2.0"
        return property_model
    match = re.match(r"([A-Za-z0-9]+(?:\s+2\.0)?)\b", title)
    return match.group(1) if match else property_model


def _canonical_official_brand(url: str, extracted: str | None, registry: dict[str, dict]) -> str | None:
    site = official_site_for_url(url, registry)
    if site is None:
        return extracted
    return str(site["brand"]).split(" / ")[0].strip()



COMPANY_WORDS = {"gmbh", "made", "ag", "kg", "ltd", "inc", "co", "germany", "deutschland", "original", "eu", "de"}
GENERIC_MODEL_WORDS = {
    "trinkwasserfilter", "wasserfilter", "untertisch", "auftisch", "untertischfilter", "filter", "system", "anlage",
    "osmoseanlage", "umkehrosmoseanlage", "umkehrosmose", "osmose", "water", "filtration", "drinking", "under", "sink",
    "countertop", "reverse", "osmosis", "softener", "enthärtungsanlage", "wasserenthärter", "aktivkohle", "kohle",
    "für", "mit", "and", "und", "the", "for", "küche", "kitchen", "set", "komplett", "komplettset", "trinkwasser",
    "duschfilter", "dusche", "shower", "wohnmobil", "camping", "caravan", "boot", "zubehör", "accessories", "kalkfilter",
    "wasserfilter", "wohnwagen", "reise", "travel", "outdoor", "dosierung", "dosieranlage", "dosiertechnik",
    "filtertechnik", "wassertechnik", "produkte", "sortiment", "kategorie", "übersicht", "zubehoer",
    "wasseraufbereitung", "patronenentsalzung", "entsalzung", "schweiz", "österreich", "industrie", "pharma",
    "dienstleistung", "dienstleistungen", "service", "lösungen", "loesungen", "solutions",
    "adoucisseur", "adoucisseurs", "osmoseur", "purificateur", "eau", "d", "de", "du", "l", "la", "le",
    "erogatore", "erogatori", "purificatore", "purificatori", "frigogasatore", "refrigeratore", "impianto", "impianti",
    "domestico", "uso", "casa",
    "depuratore", "depuratori", "addolcitore", "addolcitori", "acqua", "filtro", "filtri", "osmosi", "inversa",
    "membrane", "membrana", "rechange", "ricambio", "waterfilter", "waterontharder",
    "filtre", "filtres", "fontaine", "fontaines", "carafe", "carafes", "purificateurs", "système", "systeme", "robinet",
    "douche", "cartouche", "appareil", "station", "pichet", "gourde", "kit", "pack", "lot", "bundle", "combo",
}
NAVIGATION_WORDS = {
    "start", "startseite", "home", "homepage", "partner", "shop", "produkte", "products", "product", "kontakt",
    "contact", "about", "service", "news", "blog", "menu", "menü", "account", "login", "anmelden", "suche", "search",
    "warenkorb", "cart", "angebote", "sale", "neu", "new", "accueil", "inicio", "home page", "willkommen", "welcome",
}


SPEC_TOKEN = re.compile(r"(?i)^(log|nsf|ansi|gpd|lpm|l/h|bar|psi|ppm|tds|uv|ro|ph|dn|iso|din|en)[\s-]?\d*$")


def _is_navigation_word(value: str | None) -> bool:
    """Menu items ("Start", "Partner") and spec tokens ("log6", "NSF 58") are never models."""
    if not value:
        return False
    v = value.strip()
    if v.casefold() in NAVIGATION_WORDS or v.casefold() in COMPANY_WORDS or SPEC_TOKEN.match(v):
        return True
    # the site's address ("www.depursistemitalia.it") is not a model
    if re.fullmatch(r"(?i)(https?://)?(www\.)?[\w-]+(\.[\w-]+)*\.[a-z]{2,6}/?", v):
        return True
    # page headings ("Get in Touch", "Know Your Water", "Compare Ionizers") are not models
    if re.match(r"(?i)^(get|know|compare|learn|discover|find|shop|contact|explore|why|how|what|our|your|about|meet)\b", v):
        return True
    words = re.findall(r"[\wäöüß]+", v.casefold())
    # only category words ("Trinkwasserfilter Untertisch"): not a model, would merge different products
    return bool(words) and all(w in GENERIC_MODEL_WORDS for w in words)


def _strip_brand_prefix(text: str, brand: str | None) -> str:
    text = re.sub(r"[®™©]", "", text)
    text = re.sub(r"(?i)^the\s+", "", text).strip()
    if brand:
        text = re.sub(rf"(?i)^{re.escape(brand)}\s*", "", text).strip()
    return re.split(r"\s+[|–—-]\s+|\s+\|", text, maxsplit=1)[0].strip()


def _extend_family_word(value: str, brand: str | None, snapshot) -> str:
    """A lone family word ("Multi", "ALVA") is extended by the words after it in the product name or
    the page title ("Multi SLIM", "ALVA MEXLife"), so different products of one family don't merge."""
    names = [_jsonld_product_name(snapshot) or "", (snapshot.title or "").split("|", 1)[0]]
    for raw in names:
        name = _strip_brand_prefix(raw, brand)
        match = re.search(rf"(?i)(?<![\w-]){re.escape(value)}((?:\s+[\w.+'’-]+){{1,4}})", name)
        if not match:
            continue
        tail = []
        for word in match.group(1).split():
            low = word.casefold()
            if low in GENERIC_MODEL_WORDS or low in COMPANY_WORDS or low in {"mit", "with", "für", "for"}:
                break
            tail.append(word)
        if tail:
            return " ".join([value, *tail[:3]])
    return value


def clean_model(model: str | None, brand: str | None, snapshot=None) -> str | None:
    """Normalize a model name: no trademark signs, no leading "The" or brand, code from parentheses,
    and a lone family word ("InterFlo") extended by the product name ("InterFlo QuadPro SST")."""
    if not model:
        return model
    from urllib.parse import unquote
    value = re.sub(r"\\u([0-9a-fA-F]{4})", lambda m: chr(int(m.group(1), 16)), unquote(model))
    for _ in range(4):  # "Skin &amp;amp;amp; Hair": entities escaped several times
        if "&" not in value or unescape(value) == value:
            break
        value = unescape(value)
    value = re.sub(r"[®™©]", "", value).strip()
    value = re.sub(r"(?i)\bc2ae\b|\be284a2\b", "", value).strip()
    # "Libertos à Osmoseur Fontaine 75GPD Mobile": what follows "à/pour/for" describes the product
    # "Ceramic Pilot 2.5. Descalcificador": the class word after the version is not the model
    value = re.sub(r"(\d)\.\s+[\wÀ-ÿ\s]+$", lambda m: m.group(1) if all(
        w in GENERIC_MODEL_WORDS or w in {"descalcificador", "descalcificadores", "osmosis", "inversa", "domestico", "doméstico"}
        for w in re.findall(r"[\wÀ-ÿ]+", m.group(0)[2:].casefold())) else m.group(0), value)
    split = re.match(r"^(.{3,}?)\s+(?:à|pour)\s+(.+)$", value)
    # only a name before "à" ("Libertos à eau osmosée"); never a class word ("Filtre à eau Pure 200") and never
    # when the rest carries a number or a name ("Osmoseur 700 GPD à débit direct" stays whole)
    if split and any(w not in GENERIC_MODEL_WORDS for w in re.findall(r"[\wäöüß]+", split.group(1).casefold())) \
            and not re.search(r"\d", value) and not re.search(r"\b[A-ZÀ-Ý]", split.group(2)):
        value = split.group(1).strip()
    value = re.sub(r"(?i)^the\s+", "", value)
    if brand:
        for _ in range(2):
            value = re.sub(rf"(?i)^{re.escape(brand)}\s*", "", value).strip()
    value = re.sub(r"(?i)^(gmbh|ag|kg|ltd|inc|made in \w+)\b[\s,.-]*", "", value).strip()
    code = re.search(r"\(([A-Z0-9][A-Z0-9./-]{2,24})\)", value)
    if code and re.search(r"\d|-", code.group(1)):
        return code.group(1)
    value = re.sub(r"\s+", " ", value).strip(" -–|,")
    value = re.sub(r"(?<=\w)\.$", "", value)  # "EUR 35." -> "EUR 35"
    value = re.sub(r"(?i)(^|\s)\.(eu|de|com|at|ch|net|org|shop)\b", " ", value).strip()  # "Evodrop .eu"
    value = re.sub(r"(?<=\d)\s+(EU|UK|US|INT|DE)$", "", value)  # regional variant of one model ("Osmo Pro 100 EU")
    # "BWT NEXT, Adoucisseur d'eau calcaire": the description after the comma is not the model
    value = re.split(r",\s+(?=[A-Za-zÀ-ÿ])", value, maxsplit=1)[0].strip()
    value = re.sub(r"\s+\w{1,2}['’]?$", "", value) if re.search(r"\s\w['’]$|\s(d|l|à|a|de|du|au)$", value) else value  # "Adoucisseurs d", "Libertos à"

    if snapshot is not None and value and " " not in value and not re.search(r"\d", value):
        value = _extend_family_word(value, brand, snapshot)
    # a marketing headline ("Moderne Enthärtungsanlage für Ein- und Mehrfamilienhäuser") is not a model
    words = re.findall(r"[\wäöüß]+", (value or "").casefold())
    if len(words) >= 4 and set(words) & {"für", "fuer", "und", "mit", "for", "and", "with", "moderne", "modern", "die", "der", "das"}:
        return None
    return value or None


def _slug_tokens(url: str) -> list[str]:
    slug = re.sub(r"https?://[^/]+", "", url or "").split("?")[0].rstrip("/").rsplit("/", 1)[-1]
    slug = re.sub(r"(_\d+)?\.(php|html?|aspx?)$", "", slug.casefold())
    slug = re.sub(r"^\d+-(?=[a-z])", "", slug)  # PrestaShop product id: 604-adoucisseur-apic-poseidon-26l
    slug = re.sub(r"(\d+)-(litres?|liters?|ltr|lt)\b", r"\1l", slug)  # zetes-12-litres -> zetes-12l
    return [t for t in re.split(r"[-_]+", slug) if t]


SLUG_STOP_WORDS = {"mise", "en", "service", "gratuite", "gratuit", "avec", "accessoires", "accessoire", "gros", "debit",
                   "filtrant", "mural", "offert", "offerte", "livraison", "promo", "neuf", "nouveau", "pack", "et", "sans",
                   "vanne", "valvola", "ventil", "valve", "complet", "complete", "completo", "komplett", "accessori", "a", "à", "au", "aux", "pour", "per", "con", "with", "mit", "für", "fur"}


def _format_token(token: str, upper: bool) -> str:
    if re.search(r"\d", token) or len(token) <= 3 and token.isalpha() and token not in {"eco", "pro", "max", "uno"}:
        return token.upper()
    return token.upper() if upper else token.capitalize()


def _model_from_slug(url: str, brand: str | None) -> str | None:
    """A model named only in the address: generic words and the brand dropped, a size or code kept."""
    brand_tokens = set(re.findall(r"[a-z0-9]+", (brand or "").casefold()))
    tokens = [t for t in _slug_tokens(url) if t not in GENERIC_MODEL_WORDS and t not in brand_tokens
              and t not in SLUG_STOP_WORDS
              and t not in COMPANY_WORDS and t not in NAVIGATION_WORDS and not re.fullmatch(r"\d{5,}", t)]
    size = next((t for t in tokens if re.fullmatch(r"\d+l", t)), None)
    if size and VALVE_PATTERN.search(" ".join(_slug_tokens(url))):
        return size.upper()  # "25L"; _add_variant_parts adds the valve and "Kit" in its own spelling
    if not tokens or len(tokens) > 4:
        return None
    if not any(re.search(r"[a-z]{3}", t) for t in tokens) and not re.fullmatch(r"\d+l", tokens[0]):
        return None  # a bare size ("25l") is kept: _add_variant_parts adds the valve
    model = " ".join(_format_token(t, False) for t in tokens)
    return None if _is_navigation_word(model) else model


def _extend_model_from_slug(model: str, url: str) -> str:
    """A model without a number ("DOLCE", "FRESH ACQUA OSMO") is extended by what follows it in the address
    (dolce-acqua-20, fresh-acqua-osmo-wg), so numbered variants of one family stay separate products."""
    words = re.findall(r"[a-z0-9]+", model.casefold())
    tokens = _slug_tokens(url)
    if not words:
        return model
    # "Frigogasatore FRESH" on fresh-acqua-osmo-wg: the model's last words are matched in the address
    for size in range(len(words), 0, -1):
        tail = words[-size:]
        if size < len(words) and len(tail[0]) < 4:
            continue
        for start in range(len(tokens) - size + 1):
            if tokens[start:start + size] == tail:
                extra = tokens[start + size:start + size + 4]
                for cut, token in enumerate(extra):
                    if token in SLUG_STOP_WORDS:
                        extra = extra[:cut]  # "libertos-a-osmoseur-fontaine-75gpd": nothing after "a" belongs to the name
                        break
                while extra and (extra[-1] in GENERIC_MODEL_WORDS or extra[-1] in SLUG_STOP_WORDS) and not re.search(r"\d", extra[-1]):
                    extra.pop()
                if extra and any(re.search(r"\d", t) or len(t) <= 3 for t in extra):
                    upper = tail[-1].upper() == model.split()[-1]
                    return " ".join([model, *(_format_token(t, upper) for t in extra)])
                return model
    return model


VALVE_PATTERN = re.compile(r"(?i)\b(fleck)[\s-]*(\d{4})(?:[\s-]*(sxt|xtr2?|sx|ecominder))?|\b(canature|clack|autotrol|runxin|pentair)\b")


def _add_variant_parts(model: str, snapshot) -> str:
    """Softeners sold with different control valves ("APIC 25L Fleck 5600 SXT", "APIC 25L Canature") or as a
    kit are different products: the valve and "Kit" join the model when the title or address names them."""
    if not re.fullmatch(r"(?i)[a-z]{0,6}\s?\d+([.,]\d+)?\s?(l|lt|ltr|litres?|liter)", model.strip()):
        return model  # only a bare size ("25L") needs the valve to name one product; known models stay as they are
    title = (snapshot.title or "").split("|", 1)[0]
    slug = " ".join(_slug_tokens(snapshot.url))
    text = f"{title} {slug}"
    parts = []
    valve = VALVE_PATTERN.search(text)
    if valve:
        if valve.group(1):
            name = f"Fleck {valve.group(2)}" + (f" {valve.group(3).upper()}" if valve.group(3) else "")
        else:
            name = valve.group(4).capitalize()
        if name.casefold().split()[0] not in model.casefold():
            parts.append(name)
    if re.search(r"(?i)\b(kit|complet|completo|komplettset)\b", text) and not re.search(r"(?i)\b(sans|senza|without|ohne)\s+(kit|le kit)", text) \
            and "kit" not in model.casefold():
        parts.append("Kit")
    return " ".join([model, *parts]) if parts else model


def resolve_identity(snapshot, registry) -> tuple[str | None, str | None]:
    """Brand and model from a product page; shared by preflight and extraction."""
    brand, model = identify_snapshot(snapshot)
    brand = _canonical_official_brand(snapshot.url, brand, registry)
    model = _model_from_visible_properties(snapshot) or model
    model = _model_from_official_title(snapshot, brand, model)
    if _is_navigation_word(model):
        model = None  # a menu item ("Start", "Partner"), not a model
    if not model or not re.search(r"\d", model):
        code = _model_code(snapshot)
        name = _jsonld_product_name(snapshot)
        if name and brand:
            name = re.sub(rf"(?i)^{re.escape(brand)}\s+", "", name)
        name = re.split(r"\s+[|–—-]\s+", name or "", maxsplit=1)[0].strip()
        if code:
            model = code
        elif name and len(name.split()) <= 6 and normalized_identity_part(name) != normalized_identity_part(brand or "") \
                and not _is_navigation_word(name):
            model = name
    model = clean_model(model, brand, snapshot)
    if _is_navigation_word(model):
        model = None
    if model and re.fullmatch(r"(?i)\d+(\.html?)?", model.strip()):
        model = None  # "1012173.HTML": a page id
    if model and re.match(r"(?i)^(d-eau|d|l|de|du|la|le)-", model):
        model = re.sub(r"(?i)^(d-eau|d|l|de|du|la|le)-", "", model)  # "D-EAU-NSC-14L" from adoucisseur-d-eau-nsc-14l
        model = re.sub(r"^([A-Z]+)-(\d)", r"\1 \2", model)
    if not model:
        # last resort: a distinctive one-word product slug (/products/evodescale)
        slug = re.sub(r"https?://[^/]+", "", snapshot.url).rstrip("/").rsplit("/", 1)[-1]
        if re.fullmatch(r"[a-z][a-z0-9]{4,24}", slug or "") and slug not in GENERIC_MODEL_WORDS \
                and not _is_navigation_word(slug) and normalized_identity_part(slug) != normalized_identity_part(brand or ""):
            model = slug.capitalize()
    if brand and model:
        # "Naturewater by WilTec" + "Naturewater 50801": the brand's own words are not the model
        for word in sorted({w for w in re.findall(r"[\wäöüß]+", brand) if len(w) >= 4}, key=len, reverse=True):
            model = re.sub(rf"(?i)^{re.escape(word)}\s+", "", model).strip() or model
    if model is None or re.fullmatch(r"\d{4,}", model or ""):
        h1 = re.search(r"<h1\b[^>]*>(.*?)</h1>", snapshot.raw_content or "", re.I | re.S)
        code = re.search(r"\b[A-Z]{2,}(?:-[A-Z0-9]+)*-[A-Z]*\d[A-Z0-9]*(?:-[A-Z0-9]+)*\b",
                         unescape(re.sub(r"<[^>]+>", " ", h1.group(1))) if h1 else "")
        if code:
            model = code.group(0)  # WilTec article 50801 -> H1 "SOFT-C1", "NW-RO50-NP35"
    code_in_model = re.search(r"\b([A-Z][a-z]{2,}-\d{1,3})\b", model or "")
    if code_in_model:
        rest = re.findall(r"[\wÀ-ÿ]+", (model or "").replace(code_in_model.group(1), " ").casefold())
        brand_words = set(re.findall(r"[\wÀ-ÿ]+", (brand or "").casefold()))
        if all(w in GENERIC_MODEL_WORDS or w in brand_words or w in {"descalcificador", "descalcificadores"} for w in rest):
            model = code_in_model.group(1)  # "Descalcificador Osiris-1 Bbagua" -> "Osiris-1"
    if not model:
        model = _model_from_slug(snapshot.url, brand)  # "adoucisseur-apic-zetes-22l" -> "Zetes 22L"
    if not model:
        # last: a name-number code written with its hyphen in the title ("Descalcificador Osiris-1 Bbagua");
        # never from the address alone ("pilot-2-5" is version 2.5, "eco-12" is Dolce Eco 12)
        tail = re.search(r"\b([A-Z][a-z]{2,}-\d{1,3})\b(?![.,]\d)", (snapshot.title or "").split("|", 1)[0])
        if tail:
            model = tail.group(1)
    elif not re.search(r"\d", model):
        model = _extend_model_from_slug(model, snapshot.url)  # "DOLCE" + dolce-acqua-20 -> "DOLCE ACQUA 20"
    if model:
        model = _add_variant_parts(model, snapshot)  # "25L" -> "25L Fleck 5600 SXT"
    # the brand's own name ("ALB", "ALB-FILTER" for Alb Filter) is not a model
    if model and brand:
        m, b = normalized_identity_part(model), normalized_identity_part(brand)
        if m and b and (m == b or b.startswith(m) or m.startswith(b) and len(m) - len(b) <= 7 and m[len(b):] in {"", "filter", "gmbh", "wasser", "water", "shop"}):
            model = None
    return brand, model


def _language_alternates(snapshot, with_lang: bool = False) -> list:
    """hreflang links: /umkehrosmose/fatro-a200 and /en/reverse-osmosis/fatro-a200 are one product."""
    raw = snapshot.raw_content or ""
    found = []
    for tag in re.findall(r"<link\b[^>]*>", raw, re.I):
        if re.search(r'rel=["\']alternate["\']', tag, re.I) and re.search(r"hreflang=", tag, re.I):
            href = re.search(r'href=["\']([^"\']+)', tag, re.I)
            lang = re.search(r'hreflang=["\']([^"\']+)', tag, re.I)
            if href and lang and lang.group(1).casefold() != "x-default":
                found.append((lang.group(1).casefold(), unescape(href.group(1))))
    return found if with_lang else [url for _, url in found]


def _page_language(snapshot) -> str:
    match = re.search(r'<html\b[^>]*\blang=["\']([a-zA-Z-]+)', snapshot.raw_content or "", re.I)
    if match:
        return match.group(1).casefold()
    path = re.sub(r"https?://[^/]+", "", snapshot.url)
    match = re.match(r"/([a-z]{2})(/|$)", path)
    return match.group(1) if match else ""


FOREIGN_BRANDS = ("BWT", "Kinetico", "Culligan", "Grünbeck", "Gruenbeck", "Judo", "Brita", "ELGA", "PURELAB", "Hidro-Water",
                  "Hidrowater", "IPS", "Swiss Aqua Technologies", "Pentair", "Aquaphor", "EcoWater", "Atlas Filtri", "Everpure",
                  "3M", "Waterdrop", "Vontron", "Filmtec", "Osmio", "Kalyxx", "Water Pik", "Philips", "Laica", "Hydropure",
                  "Robosoft", "CEASA", "Watermark", "Waterhome", "Aquatrol", "Cillit", "Ecosoft", "PWG", "AQV",
                  "Aqualine", "EWO", "Puretap", "Cintropur")
BRAND_OWNERS = {"Everpure": ("Pentair",), "PURELAB": ("ELGA", "Veolia"), "ELGA": ("Veolia",), "Kalyxx": ("IPS",),
                "Fleck": ("Pentair",), "Autotrol": ("Pentair",), "Filmtec": ("DuPont", "Dow")}
VALVE_BRANDS = ("Autotrol", "Fleck", "Clack", "Canature", "Runxin")  # foreign only as the first word ("Autotrol 255")


def _fold_accents(value: str) -> str:
    import unicodedata
    value = (value or "").replace("ü", "ue").replace("ö", "oe").replace("ä", "ae").replace("Ü", "Ue").replace("Ö", "Oe").replace("Ä", "Ae")
    return "".join(ch for ch in unicodedata.normalize("NFKD", value) if not unicodedata.combining(ch))


def _alnum(value: str) -> str:
    return re.sub(r"[^a-z0-9]", "", _fold_accents(value).casefold())


def foreign_brand(snapshot, brand: str | None) -> str | None:
    """Another maker's product on this company's site (a dealer: BWT, Kinetico on aquadux.es, ELGA PURELAB on
    rheno-purewater.ch). Returns that brand; the shop's name never replaces it."""
    own = _alnum(brand or "")
    host = _alnum(re.sub(r"^https?://(www\.)?([^/.]+).*$", r"\2", snapshot.url or ""))

    def is_own(name: str) -> bool:
        key = _alnum(name)
        return bool(key) and any(k and (key in k or k in key) for k in (own, host) if len(k) >= 3 or k == key)

    documents = product_json_ld_documents(snapshot)
    raw = documents[0].get("brand") if documents else None
    raw = raw.get("name") if isinstance(raw, dict) else raw
    if isinstance(raw, str) and raw.strip() and len(raw.strip()) <= 60 and not is_own(raw):
        words = re.findall(r"[\wäöüß]+", raw.casefold())
        if words and not all(w in GENERIC_MODEL_WORDS or w in COMPANY_WORDS for w in words):
            hit = next((b for b in FOREIGN_BRANDS + VALVE_BRANDS if _alnum(raw) == _alnum(b) or _alnum(b) in _alnum(raw)), None)
            if hit and not any(is_own(parent) for parent in BRAND_OWNERS.get(hit, ())):
                return raw.strip()
    title = re.sub(r"[®™©]", "", (snapshot.title or "").split("|", 1)[0])
    if brand:
        title = re.sub(rf"(?i)^\s*{re.escape(brand)}\s*", "", title)
    # the whole title ("Descalcificador doméstico volumétrico Ecowater ESM 11"), accents folded ("Kinético");
    # valve makers only as the first word ("Autotrol 255", never "APIC 25L Fleck 5600 SXT")
    head = _fold_accents(title).split()
    for name in FOREIGN_BRANDS + VALVE_BRANDS:
        if is_own(name) or any(is_own(parent) for parent in BRAND_OWNERS.get(name, ())):
            continue
        words = name.split()
        positions = range(1) if name in VALVE_BRANDS else range(max(0, len(head) - len(words) + 1))
        for i in positions:
            chunk = " ".join(head[i:i + len(words)])
            chunk = chunk.strip(",.;:()[]\"'")
            if (chunk == name if len(name) <= 5 and name.isupper() else chunk.casefold() == name.casefold()):
                return name
    return None


def _superseded_accessory(old_url: str | None, old_name: str | None, new_url: str) -> bool:
    """An earlier record from another page that by today's rules is an accessory or not a product."""
    if not old_url or ProductRepository.url_key(old_url) == ProductRepository.url_key(new_url):
        return False
    old = PageSnapshot(url=old_url, title=str(old_name or ""), visible_text="")
    return _looks_like_accessory(old) or _looks_like_service_page(old) or not ProductRepository.url_key(old_url)


def preflight_url(
    repository: ProductRepository,
    url: str,
    registry_path: str = "config/official_brand_domains.json",
) -> CandidateResult:
    try:
        registry = load_official_registry(registry_path)
        if official_site_for_url(url, registry) is None:
            detail = "Domain is not in the verified official-brand registry"
            repository.update_queue_status(url, "SKIPPED", detail)
            return CandidateResult(url, "SKIPPED", None, None, detail)

        path_only = re.sub(r"https?://[^/]+", "", url).split("?")[0].strip("/")
        if not path_only or re.fullmatch(r"[a-z]{2}(-[a-z]{2})?", path_only):
            detail = "Home page, not a product"
            repository.update_queue_status(url, "SKIPPED", detail)
            return CandidateResult(url, "SKIPPED", None, None, detail)
        snapshot = collect_page_http(url)
        if _looks_like_article(snapshot):
            detail = "Article, blog post or glossary entry, not a product"
            repository.classify_url(url, "SKIP", detail)
            return CandidateResult(url, "SKIPPED", None, None, detail)
        if _looks_like_category(snapshot):
            detail = "Category or listing page, not a single product"
            repository.classify_url(url, "SKIP", detail)
            return CandidateResult(url, "SKIPPED", None, None, detail)
        if _looks_like_accessory(snapshot):
            detail = "Accessory, replacement filter, vessel, or service add-on"
            if looks_like_replacement_filter(snapshot):
                offer = filter_offer(snapshot, _canonical_official_brand(snapshot.url, None, registry))
                if offer:
                    repository.save_filter_offer(offer)
                    detail = "Replacement filter: saved as filter offer for compatible systems"
            repository.classify_url(url, "SKIP", detail)
            return CandidateResult(url, "SKIPPED", None, None, detail)
        classification = classify_snapshot(snapshot)
        official_fallback = (
            classification.value == "SKIP" and _official_page_system(snapshot)
        )
        if classification.value == "SKIP" and not official_fallback:
            repository.classify_url(url, "SKIP", classification.reason)
            return CandidateResult(url, "SKIPPED", None, None, classification.reason)

        brand, model = resolve_identity(snapshot, registry)
        if brand and model:
            model = repository.model_spelling(brand, model) or model  # "NSC-17L" -> stored "NSC 17L"
        other = foreign_brand(snapshot, brand)
        if other:
            detail = f"Product of another brand ({other}) sold by this site: a dealer page, not the company's own product"
            repository.classify_url(url, "SKIP", detail)
            return CandidateResult(url, "SKIPPED", brand, model, detail)
        if not brand or not model:
            detail = "Identity unavailable without AI; held for manual identity review"
            repository.update_queue_status(url, "DRAFT", detail)
            return CandidateResult(url, "DRAFT", brand, model, detail)

        same_page = find_site_product_by_url(snapshot.url) or find_site_product_by_url(url)
        if same_page is not None:
            detail = (
                f"Source page already used by Wasser.Market product "
                f"{same_page.get('brand', '')} {same_page.get('name', '')} (site id={same_page.get('id', 'unknown')})"
            )
            repository.update_queue_status(url, "SKIPPED", detail)
            return CandidateResult(url, "SKIPPED", brand, model, detail)

        own_lang = _page_language(snapshot)
        for lang, alternate in _language_alternates(snapshot, with_lang=True):
            if alternate.rstrip("/") == snapshot.url.rstrip("/"):
                continue
            used = find_site_product_by_url(alternate)
            status = repository.queue_status(alternate)
            if used is not None or status in {"SAVED", "PUBLISHED", "EXTRACTING"}:
                detail = f"Language version of an already processed page: {alternate}"
                repository.update_queue_status(url, "SKIPPED", detail)
                return CandidateResult(url, "SKIPPED", brand, model, detail)
            # of a pair still waiting, the German page is taken (German-language catalogue)
            if lang.startswith("de") and not own_lang.startswith("de") and status in {"QUEUED", "IDENTIFIED", None}:
                if status is None:
                    repository.enqueue_urls([alternate], snapshot.url)
                detail = f"Other language version; German page preferred: {alternate}"
                repository.update_queue_status(url, "SKIPPED", detail)
                return CandidateResult(url, "SKIPPED", brand, model, detail)

        existing_site = find_existing_site_product(brand, model)
        if existing_site is not None and _superseded_accessory(existing_site.get("source") or existing_site.get("source_url"),
                                                               existing_site.get("name"), snapshot.url):
            existing_site = None  # card 411 "Membrane de rechange" took the model of the Luxis system: the import replaces it
        if existing_site is not None:
            detail = (
                f"Already exists on Wasser.Market: {brand} {model} "
                f"(site id={existing_site.get('id', 'unknown')})"
            )
            repository.classify_url(url, "SYSTEM", detail)
            repository.update_queue_status(url, "SKIPPED", detail)
            return CandidateResult(url, "SKIPPED", brand, model, detail)

        previous = repository.get(brand, model)
        if previous is not None and _superseded_accessory(previous.sources.manufacturer_url,
                                                          previous.identity.product_name.value, snapshot.url):
            previous = None  # the save overwrites the accessory record with the system
        if previous is not None:
            detail = f"Already exists in agent database: {brand} {model}"
            repository.classify_url(url, "SYSTEM", detail)
            repository.update_queue_status(url, "SKIPPED", detail)
            return CandidateResult(url, "SKIPPED", brand, model, detail)

        detail = f"New parsing candidate: {brand} {model}; official domain verified; site duplicate absent"
        repository.classify_url(url, "SYSTEM", detail)
        return CandidateResult(url, "IDENTIFIED", brand, model, detail)
    except Exception as error:
        detail = f"{type(error).__name__}: {error}"
        if isinstance(error, RateLimited) or "429" in detail:
            repository.update_queue_status(url, "QUEUED", f"deferred: {detail}"[:1000])
            return CandidateResult(url, "DEFERRED", None, None, detail)
        repository.update_queue_status(url, "ERROR", detail[:1000])
        return CandidateResult(url, "ERROR", None, None, detail)
