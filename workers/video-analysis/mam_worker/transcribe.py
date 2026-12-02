"""Speech transcription — used ONLY so MAM can screen a teach-back for words
that read as a child at risk. MAM screens the text and then drops it; it is
never stored there, and the worker keeps no copy.

  · 'local' (default): whisper.cpp's CLI on this machine. Nothing leaves it.
  · 'groq': Groq's hosted Whisper API. MAM only asks for it when the academy
    chose it AND Groq's data-processing agreement is on file.
  · 'off': nothing.
"""
from __future__ import annotations

import json
import os
import subprocess
import urllib.request
import uuid


def local(wav: str, binary: str, model: str, threads: int = 4, timeout: int = 900) -> str | None:
    if not (binary and model and os.path.exists(binary) and os.path.exists(model)):
        return None
    base = wav + ".txt"
    r = subprocess.run([binary, "-m", model, "-f", wav, "-t", str(threads), "-otxt", "-of", wav, "-np"],
                       capture_output=True, text=True, timeout=timeout)
    if r.returncode != 0 or not os.path.exists(base):
        return None
    with open(base, encoding="utf-8", errors="replace") as f:
        text = f.read().strip()
    os.remove(base)
    return text[:20000]


def groq(wav: str, api_key: str, model: str = "whisper-large-v3-turbo", timeout: int = 300) -> str | None:
    if not api_key:
        return None
    boundary = uuid.uuid4().hex
    with open(wav, "rb") as f:
        audio = f.read()
    parts = [
        f'--{boundary}\r\nContent-Disposition: form-data; name="model"\r\n\r\n{model}\r\n'.encode(),
        f'--{boundary}\r\nContent-Disposition: form-data; name="response_format"\r\n\r\njson\r\n'.encode(),
        f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="audio.wav"\r\nContent-Type: audio/wav\r\n\r\n'.encode(),
        audio, f"\r\n--{boundary}--\r\n".encode(),
    ]
    req = urllib.request.Request("https://api.groq.com/openai/v1/audio/transcriptions", data=b"".join(parts), method="POST",
                                 headers={"Authorization": f"Bearer {api_key}", "Content-Type": f"multipart/form-data; boundary={boundary}"})
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return str(json.loads(r.read().decode()).get("text", "")).strip()[:20000]
