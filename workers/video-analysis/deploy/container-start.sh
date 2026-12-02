#!/bin/sh
# Start the local model (if its file is mounted) on loopback only, then the worker.
# Nothing listens on a public interface.
set -e
if [ -f "$LLAMA_MODEL" ]; then
  llama-server -m "$LLAMA_MODEL" --host 127.0.0.1 --port 8081 -c 4096 -t "${THREADS:-2}" >/tmp/llama.log 2>&1 &
  i=0; until python -c "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8081/health', timeout=2)" >/dev/null 2>&1 || [ $i -ge 60 ]; do i=$((i+1)); sleep 2; done
else
  export LLAMA_SERVER=""
fi
exec python -m mam_worker.main run
