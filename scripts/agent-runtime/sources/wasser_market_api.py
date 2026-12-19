"""Authenticated, idempotent Wasser.Market import client."""

from __future__ import annotations

import hashlib
import hmac
import json
import os
import time
import uuid
from urllib.error import HTTPError, URLError
from urllib.request import Request, urlopen


VOLATILE_KEYS = {"checked_at", "fetched_at", "extracted_at", "retrieved_at", "generated_at",
                 "updated_at", "created_at", "imported_at", "last_seen_at", "observed_at"}


def _stable(value):
    if isinstance(value, dict):
        return {k: _stable(v) for k, v in sorted(value.items()) if k not in VOLATILE_KEYS}
    if isinstance(value, list):
        return [_stable(v) for v in value]
    return value


def content_hash(payload: dict) -> str:
    """Hash of the card without check dates: same data = same key (replay), new data = new import."""
    import hashlib
    blob = json.dumps(_stable(payload), ensure_ascii=False, sort_keys=True, separators=(",", ":"))
    return hashlib.sha256(blob.encode("utf-8")).hexdigest()[:16]


class WasserMarketApiClient:
    def __init__(self, base_url: str | None = None, api_key: str | None = None,
                 api_secret: str | None = None):
        self.base_url = (base_url or os.getenv("WASSER_MARKET_API_URL") or "").rstrip("/")
        self.api_key = api_key or os.getenv("WASSER_MARKET_API_KEY")
        self.api_secret = api_secret or os.getenv("WASSER_MARKET_API_SECRET")
        local = self.base_url.startswith(("http://127.0.0.1", "http://localhost"))
        if not (self.base_url.startswith("https://") or local):
            raise RuntimeError("WASSER_MARKET_API_URL must use HTTPS (plain HTTP only for localhost)")
        if not self.api_key or not self.api_secret:
            raise RuntimeError("Wasser.Market API credentials are not configured")

    def signed_headers(self, body: bytes, idempotency_key: str, timestamp: str | None = None,
                       nonce: str | None = None) -> dict[str, str]:
        timestamp = timestamp or str(int(time.time()))
        nonce = nonce or str(uuid.uuid4())
        digest = hashlib.sha256(body).hexdigest()
        signing_input = f"{timestamp}\n{nonce}\n{idempotency_key}\n{digest}".encode()
        signature = hmac.new(self.api_secret.encode(), signing_input, hashlib.sha256).hexdigest()
        return {
            "Content-Type": "application/json",
            "Accept": "application/json",
            "Authorization": f"Bearer {self.api_key}",
            "Idempotency-Key": idempotency_key,
            "X-Wasser-Timestamp": timestamp,
            "X-Wasser-Nonce": nonce,
            "X-Wasser-Signature": f"sha256={signature}",
            "User-Agent": "WasserMarketAgent/0.2",
        }

    # the site restarts during a deploy: connection refused/reset for a minute or two
    NETWORK_WAITS = (5, 10, 20, 40, 60, 60, 60, 60)

    def _send(self, path: str, body: bytes, idempotency_key: str, timeout: int = 60, attempts: int = 4) -> dict:
        """POST with a fresh signature per attempt; on 429/503 wait for Retry-After and try again; on a refused or
        reset connection (502/504 from the proxy too) keep trying for about five minutes with the same idempotency key."""
        attempt, network_failures = 0, 0
        while True:
            request = Request(f"{self.base_url}/{path.lstrip('/')}", data=body, method="POST",
                              headers=self.signed_headers(body, idempotency_key))
            try:
                with urlopen(request, timeout=timeout) as response:
                    result = json.load(response)
                break
            except HTTPError as error:
                if error.code in (502, 504) and network_failures < len(self.NETWORK_WAITS):
                    time.sleep(self.NETWORK_WAITS[network_failures])
                    network_failures += 1
                    continue
                attempt += 1
                if error.code not in (429, 503) or attempt >= attempts:
                    raise
                retry_after = error.headers.get("Retry-After") if error.headers else None
                try:
                    wait = min(90, max(1, int(retry_after)))
                except (TypeError, ValueError):
                    wait = 15 * attempt
                time.sleep(wait)
            except (URLError, ConnectionError, TimeoutError) as error:
                if network_failures >= len(self.NETWORK_WAITS):
                    raise
                time.sleep(self.NETWORK_WAITS[network_failures])
                network_failures += 1
        if not isinstance(result, dict):
            raise RuntimeError("Wasser.Market API returned a non-object response")
        return result

    def post_json(self, path: str, payload: dict, idempotency_key: str | None = None,
                  timeout: int = 60) -> dict:
        body = json.dumps(payload, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
        return self._send(path, body, idempotency_key or str(uuid.uuid4()), timeout)

    def import_product(self, payload: dict, canonical_product_id: str, card_version: str) -> dict:
        body = json.dumps(payload, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
        key = f"{canonical_product_id}:{card_version}:{content_hash(payload)}"
        return self._send("imports/products", body, key)
