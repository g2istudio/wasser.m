import asyncio
import gzip
import re
import xml.etree.ElementTree as ET
from urllib.parse import urldefrag, urljoin, urlparse
from urllib.request import Request, urlopen

from crawler.discovery import _canonical_product_url, prioritize_urls, url_priority


SITEMAP_HINTS = ("product", "produkt", "shop", "produit", "prodotto", "producto")
# sitemaps of form entries and users (newsletter, intervention, register, quotation …) are never read
PRIVATE_SITEMAP = re.compile(r"(?i)newsletter|intervention|register|quotation|quote|devis|preventivo|presupuesto|"
                             r"order|user|author|submission|entr(y|ies)|lead|formulaire|flamingo|inscription|candidat")
FALLBACK_SITEMAPS = ("/sitemap.xml", "/sitemap_index.xml", "/wp-sitemap.xml")


def _host(url: str) -> str:
    return (urlparse(url).hostname or "").lower().removeprefix("www.")


def _download(url: str) -> tuple[bytes, str]:
    request = Request(url, headers={"User-Agent": "WasserMarketAgent/0.1"})
    with urlopen(request, timeout=30) as response:
        data = response.read(10_000_000)
        content_type = response.headers.get("Content-Type", "")
    if url.lower().endswith(".gz") or "gzip" in content_type:
        data = gzip.decompress(data)
    return data, content_type


def _xml_locations(data: bytes) -> tuple[str, list[str]]:
    root = ET.fromstring(data)
    kind = root.tag.rsplit("}", 1)[-1].lower()
    # Only direct <loc> children represent pages/sitemaps. Image sitemap
    # extensions contain their own <image:loc> and must not enter the queue.
    locations = []
    for entry in list(root):
        for node in list(entry):
            if node.tag.rsplit("}", 1)[-1].lower() == "loc" and (node.text or "").strip():
                locations.append((node.text or "").strip())
                break
    return kind, locations


def _urlset_records(data: bytes) -> list[tuple[str, bool]]:
    root = ET.fromstring(data)
    records = []
    for entry in list(root):
        page_url = ""
        has_image = False
        for node in list(entry):
            local_name = node.tag.rsplit("}", 1)[-1].lower()
            namespace = node.tag.split("}", 1)[0].lstrip("{") if "}" in node.tag else ""
            if local_name == "loc" and not page_url:
                page_url = (node.text or "").strip()
            elif local_name == "image" or "sitemap-image" in namespace:
                has_image = True
        if page_url:
            records.append((page_url, has_image))
    return records


def _robots_sitemaps(home_url: str) -> list[str]:
    robots_url = urljoin(home_url, "/robots.txt")
    try:
        data, _ = _download(robots_url)
    except Exception:
        return []
    text = data.decode("utf-8", errors="ignore")
    # "Sitemap: https://https://www.eurofontanilla.es/sitemap_index.xml"
    return [re.sub(r"^(https?://)+(?=https?://)|^(https?://)(https?://)", r"\2", match.strip())
            for match in re.findall(r"(?im)^sitemap:\s*(\S+)", text)]


def discover_sitemap_product_urls_sync(home_url: str, max_sitemaps: int = 30, pages_fallback: bool = False) -> list[str]:
    """Read sitemap indexes recursively and return canonical product pages."""
    parsed = urlparse(home_url)
    origin = f"{parsed.scheme or 'https'}://{parsed.netloc}"
    host = _host(home_url)  # www.depurchem.it and depurchem.it are one site
    robots = _robots_sitemaps(origin)
    pending = robots + [urljoin(origin, path) for path in FALLBACK_SITEMAPS]
    seen: set[str] = set()
    products: set[str] = set()
    pages: set[str] = set()  # water-related pages of a site without product URLs (eurofontanilla, aquasain)
    read_any = False

    while pending and len(seen) < max_sitemaps:
        sitemap_url = pending.pop(0)
        if sitemap_url in seen or PRIVATE_SITEMAP.search(urlparse(sitemap_url).path):
            continue
        if read_any and sitemap_url.endswith(FALLBACK_SITEMAPS) and sitemap_url not in robots:
            continue  # the fallbacks only when nothing could be read
        seen.add(sitemap_url)
        try:
            data, _ = _download(sitemap_url)
            kind, locations = _xml_locations(data)
        except Exception:
            continue
        read_any = True
        if kind == "sitemapindex":
            locations = [url for url in locations if not PRIVATE_SITEMAP.search(urlparse(url).path)]
            preferred = [url for url in locations if any(hint in url.lower() for hint in SITEMAP_HINTS)]
            pages_maps = [url for url in locations if re.search(r"(?i)page", url)]
            pending.extend(preferred + pages_maps if preferred else locations)
            continue
        for url, has_product_image in _urlset_records(data):
            if _host(url) != host:
                continue
            priority = url_priority(urldefrag(url)[0])
            if priority in {0, 1}:
                pages.add(urlparse(urldefrag(url)[0])._replace(query="").geturl().rstrip("/"))
            canonical = _canonical_product_url(url)
            # Some commerce engines use SEO slugs directly below the domain.
            # An image sitemap entry is a strong deterministic product-page
            # signal and lets us support those stores without domain rules.
            if not canonical and has_product_image:
                clean = urldefrag(url)[0]
                canonical = urlparse(clean)._replace(query="").geturl().rstrip("/")
            if canonical and url_priority(canonical) is not None:
                products.add(canonical)
    if pages_fallback and not products and pages:
        # no product URLs at all: water-related pages are opened and judged by their content (Product JSON-LD,
        # system wording); class pages are rejected there
        return prioritize_urls(sorted(pages))[:40]
    return prioritize_urls(sorted(products))


async def discover_sitemap_product_urls(home_url: str, max_sitemaps: int = 30) -> list[str]:
    return await asyncio.to_thread(discover_sitemap_product_urls_sync, home_url, max_sitemaps)


async def discover_sitemap_pages(home_url: str, max_sitemaps: int = 30) -> list[str]:
    """Water-related pages from the sitemap; used only when neither product URLs nor the catalogue found anything."""
    return await asyncio.to_thread(discover_sitemap_product_urls_sync, home_url, max_sitemaps, True)
