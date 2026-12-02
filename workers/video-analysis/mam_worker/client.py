"""The signed HTTPS client for MAM's worker API (api/routes/worker/video.php).

Every request is signed exactly as video-analysis.php verifies it:
HMAC-SHA256 over "<ts>\\n<nonce>\\n<action>\\n<sha256(body)>" with the shared
secret, sent as X-MAM-Ts / X-MAM-Nonce / X-MAM-Signature. The nonce is fresh
for every request, so a captured request cannot be replayed.

Only the standard library: nothing to install, nothing to audit.
"""
from __future__ import annotations

import hashlib
import hmac
import json
import secrets
import time
import urllib.error
import urllib.request


def sign(ts: int, nonce: str, action: str, body: bytes, secret: str) -> str:
    msg = f"{ts}\n{nonce}\n{action}\n{hashlib.sha256(body).hexdigest()}".encode()
    return hmac.new(secret.encode(), msg, hashlib.sha256).hexdigest()


class ApiError(Exception):
    def __init__(self, status: int, error: str):
        super().__init__(f"{status} {error}")
        self.status = status
        self.error = error


class MamClient:
    def __init__(self, base_url: str, secret: str, worker_id: str, timeout: int = 30):
        if not base_url.startswith("https://") and not base_url.startswith("http://127.0.0.1"):
            raise ValueError("MAM_BASE_URL must be https://")
        if len(secret) < 32:
            raise ValueError("MAM_WORKER_SECRET must be at least 32 characters")
        self.base = base_url.rstrip("/")
        self.secret = secret
        self.worker = worker_id
        self.timeout = timeout

    def call(self, action: str, payload: dict) -> dict:
        body = json.dumps({"worker": self.worker, **payload}, separators=(",", ":")).encode()
        ts = int(time.time())
        nonce = secrets.token_hex(16)
        req = urllib.request.Request(
            f"{self.base}/api/worker/video/{action}", data=body, method="POST",
            headers={"Content-Type": "application/json", "X-MAM-Ts": str(ts), "X-MAM-Nonce": nonce,
                     "X-MAM-Signature": sign(ts, nonce, action, body, self.secret),
                     "User-Agent": "mam-video-worker"})
        try:
            with urllib.request.urlopen(req, timeout=self.timeout) as r:
                data = json.loads(r.read().decode() or "{}")
        except urllib.error.HTTPError as e:
            try:
                err = json.loads(e.read().decode()).get("error", "http_error")
            except Exception:
                err = "http_error"
            raise ApiError(e.code, err) from None
        if not data.get("ok"):
            raise ApiError(200, str(data.get("error", "not_ok")))
        return data

    def heartbeat(self, version: str, tools: dict, last_error: str | None = None) -> dict:
        return self.call("heartbeat", {"version": version, "tools": tools, "last_error": last_error})

    def claim(self, version: str) -> dict | None:
        return self.call("claim", {"version": version}).get("job")

    def result(self, job_id: int, result: dict) -> dict:
        return self.call("result", {"job_id": job_id, "result": result})

    def fail(self, job_id: int, error: str) -> dict:
        return self.call("fail", {"job_id": job_id, "error": error[:300]})


def download(url: str, dest: str, max_bytes: int, timeout: int = 120) -> int:
    """Fetch the recording through its ten-minute link, refusing past max_bytes."""
    req = urllib.request.Request(url, headers={"User-Agent": "mam-video-worker"})
    n = 0
    with urllib.request.urlopen(req, timeout=timeout) as r, open(dest, "wb") as out:
        while True:
            chunk = r.read(1 << 20)
            if not chunk:
                break
            n += len(chunk)
            if n > max_bytes:
                raise ValueError("recording larger than the limit")
            out.write(chunk)
    return n
