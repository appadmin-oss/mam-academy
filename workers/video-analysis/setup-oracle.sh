#!/usr/bin/env bash
# Set up (or update) the MAM video analysis worker on an Oracle Cloud Always
# Free Ampere A1 VM (aarch64, Ubuntu 22.04 or 24.04). Idempotent: safe to run
# again — it skips what is already in place and re-checks every checksum.
#
#   sudo ./setup-oracle.sh            # install / update
#   sudo ./setup-oracle.sh --phi      # also fetch the larger Phi-3.5-mini model
#
# It opens NO port: the worker only makes outgoing HTTPS requests to MAM.
set -euo pipefail

PREFIX=/opt/mam-video-worker
DATA=/var/lib/mam-video-worker
ENVF=/etc/mam-video-worker.env
SRC="$(cd "$(dirname "$0")" && pwd)"

LLAMA_TAG=b7311;   LLAMA_COMMIT=d9e03db1e701e34ed0b764615025110041729864
WHISPER_TAG=v1.9.6; WHISPER_COMMIT=96ec4d9823e9d0211944172da35f9f29134af990

# Model files, with the SHA-256 Hugging Face publishes for each (the LFS oid,
# read from the HF API on 2026-12-02). A download that does not match is deleted.
QWEN_URL=https://huggingface.co/Qwen/Qwen2.5-1.5B-Instruct-GGUF/resolve/main/qwen2.5-1.5b-instruct-q4_k_m.gguf
QWEN_SHA=6a1a2eb6d15622bf3c96857206351ba97e1af16c30d7a74ee38970e434e9407e
WHISPER_URL=https://huggingface.co/ggerganov/whisper.cpp/resolve/main/ggml-base.en.bin
WHISPER_SHA=a03779c86df3323075f5e796cb2ce5029f00ec8869eee3fdfb897afe36c6d002
PHI_URL=https://huggingface.co/bartowski/Phi-3.5-mini-instruct-GGUF/resolve/main/Phi-3.5-mini-instruct-Q4_K_M.gguf
PHI_SHA=e4165e3a71af97f1b4820da61079826d8752a2088e313af0c7d346796c38eff5

[ "$(id -u)" -eq 0 ] || { echo "Run with sudo."; exit 1; }
[ "$(uname -m)" = "aarch64" ] || echo "Note: this is $(uname -m), not aarch64 — it will still work, just not on the A1 shape."

echo "== packages"
apt-get update -qq
DEBIAN_FRONTEND=noninteractive apt-get install -y -qq ffmpeg libsndfile1 python3 python3-venv python3-dev git cmake build-essential curl ca-certificates

echo "== user and folders"
id mamva >/dev/null 2>&1 || useradd --system --home "$DATA" --shell /usr/sbin/nologin mamva
install -d -o mamva -g mamva -m 750 "$DATA"
install -d -m 755 "$PREFIX" "$PREFIX/bin" "$PREFIX/models" "$PREFIX/src"

echo "== worker code"
rm -rf "$PREFIX/mam_worker"; cp -r "$SRC/mam_worker" "$PREFIX/"
[ -d "$PREFIX/venv" ] || python3 -m venv "$PREFIX/venv"
"$PREFIX/venv/bin/pip" install -q --upgrade pip
"$PREFIX/venv/bin/pip" install -q -r "$SRC/requirements.txt"
"$PREFIX/venv/bin/pip" install -q --no-deps -r "$SRC/requirements-nodeps.txt"

build() {  # name tag commit target
  local d="$PREFIX/src/$1"
  if [ ! -d "$d/.git" ] || [ "$(git -C "$d" rev-parse HEAD)" != "$3" ]; then
    rm -rf "$d"; git clone -q --depth 1 --branch "$2" "https://github.com/ggml-org/$1" "$d"
    [ "$(git -C "$d" rev-parse HEAD)" = "$3" ] || { echo "$1: tag $2 is not commit $3 — refusing to build."; exit 1; }
  fi
  if [ ! -x "$PREFIX/bin/$4" ]; then
    cmake -S "$d" -B "$d/build" -DCMAKE_BUILD_TYPE=Release -DBUILD_SHARED_LIBS=OFF -DLLAMA_CURL=OFF >/dev/null
    cmake --build "$d/build" --target "$4" -j "$(nproc)" >/dev/null
    install -m 755 "$d/build/bin/$4" "$PREFIX/bin/$4"
  fi
}
echo "== llama.cpp $LLAMA_TAG and whisper.cpp $WHISPER_TAG (built from pinned commits)"
build llama.cpp "$LLAMA_TAG" "$LLAMA_COMMIT" llama-server
build whisper.cpp "$WHISPER_TAG" "$WHISPER_COMMIT" whisper-cli

fetch() {  # url sha dest
  if [ -f "$3" ] && echo "$2  $3" | sha256sum -c --status; then echo "   $(basename "$3"): present, checksum ok"; return; fi
  echo "   downloading $(basename "$3")"
  curl -fL --retry 3 -o "$3.part" "$1"
  if echo "$2  $3.part" | sha256sum -c --status; then mv "$3.part" "$3"; else rm -f "$3.part"; echo "   CHECKSUM MISMATCH for $(basename "$3") — deleted."; exit 1; fi
}
echo "== model files (checksummed)"
fetch "$QWEN_URL" "$QWEN_SHA" "$PREFIX/models/qwen2.5-1.5b-instruct-q4_k_m.gguf"
fetch "$WHISPER_URL" "$WHISPER_SHA" "$PREFIX/models/ggml-base.en.bin"
if [ "${1:-}" = "--phi" ]; then fetch "$PHI_URL" "$PHI_SHA" "$PREFIX/models/Phi-3.5-mini-instruct-Q4_K_M.gguf"; fi

echo "== configuration"
if [ ! -f "$ENVF" ]; then
  install -m 600 "$SRC/deploy/mam-video-worker.env.example" "$ENVF"
  sed -i "s/^THREADS=.*/THREADS=$(nproc)/" "$ENVF"
  echo "   Wrote $ENVF — put the worker secret from MAM in it, then run this script again."
fi
for u in mam-video-worker.service mam-llama.service mam-video-selftest.service mam-video-selftest.timer; do
  install -m 644 "$SRC/deploy/$u" "/etc/systemd/system/$u"
done
systemctl daemon-reload

if grep -q '^MAM_WORKER_SECRET=.\{32,\}' "$ENVF"; then
  systemctl enable --now mam-llama.service mam-video-worker.service mam-video-selftest.timer
  systemctl restart mam-llama.service mam-video-worker.service
  echo "== running. Check: journalctl -u mam-video-worker -f   and MAM → System health → Video analysis worker"
else
  echo "== not started: MAM_WORKER_SECRET is not set in $ENVF yet."
fi
