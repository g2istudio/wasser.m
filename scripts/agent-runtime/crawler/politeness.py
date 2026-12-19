"""Polite crawling: a pause between requests to the same host and Retry-After on 429."""

from __future__ import annotations

import os
import time
from urllib.parse import urlsplit

import requests

_last: dict[str, float] = {}


class RateLimited(RuntimeError):
    """The site keeps answering 429; try the URL again in a later run."""


def _delay(host: str = "") -> float:
    """WASSER_HOST_DELAY (default 6 s); per host: WASSER_HOST_DELAYS="waterdropfilter.de=60,example.com=20"."""
    for item in os.getenv("WASSER_HOST_DELAYS", "").split(","):
        name, _, value = item.partition("=")
        name = name.strip().lower()
        if name and value and (host == name or host.endswith("." + name)):
            return float(value)
    return float(os.getenv("WASSER_HOST_DELAY", "6"))


def wait_for_host(url: str) -> None:
    host = (urlsplit(url).hostname or "").lower()
    if not host:
        return
    wait = _last.get(host, 0.0) + _delay(host) - time.monotonic()
    if wait > 0:
        time.sleep(wait)
    _last[host] = time.monotonic()


def _retry_after(response: requests.Response, attempt: int) -> float:
    value = response.headers.get("Retry-After", "")
    try:
        seconds = float(value)
    except ValueError:
        seconds = 30.0 * (attempt + 1)
    return min(max(seconds, 5.0), float(os.getenv("WASSER_MAX_RETRY_AFTER", "120")))


def _dns_failure(error: Exception) -> bool:
    text = repr(error).casefold()
    return any(marker in text for marker in ("name or service not known", "nodename nor servname", "name resolution",
                                              "getaddrinfo failed", "no address associated", "nameresolutionerror"))


def polite_get(url: str, retries: int = 2, **kwargs) -> requests.Response:
    for attempt in range(retries + 1):
        wait_for_host(url)
        try:
            response = requests.get(url, **kwargs)
        except (requests.Timeout, requests.ConnectionError) as error:
            if _dns_failure(error):
                raise  # the name doesn't resolve (tappwater.at): another try won't help
            # slow shops (sws.swiss) sometimes don't answer for 30 s: one more try after a pause
            if attempt < retries:
                time.sleep(10 * (attempt + 1))
                continue
            raise
        if response.status_code not in {429, 502, 503, 504}:
            return response
        if attempt < retries:
            time.sleep(_retry_after(response, attempt))
    if response.status_code != 429:
        return response
    raise RateLimited(f"429 Too Many Requests from {urlsplit(url).hostname} after {retries + 1} attempts")
