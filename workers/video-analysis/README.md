# MAM video analysis worker

Measures a recorded performance and writes a few observations for the **teacher**. Never a
score, mark, band or grade — `mam_worker/schema.py` refuses one, and so does MAM.

Owner's setup guide (accounts, keys, agreements): **`docs/video-analysis.md`**. This file is for
whoever runs or changes the worker.

## Layout
```
mam_worker/client.py      signed HTTPS client (stdlib only) — the contract with api/routes/worker/video.php
mam_worker/audio.py       ffmpeg extraction; librosa + basic-pitch measurements, per 8-second window
mam_worker/observe.py     rules → draft observations; the local model may only reword them
mam_worker/transcribe.py  whisper.cpp (local, default) or Groq (only when MAM allows it)
mam_worker/schema.py      the result schema and the no-score rule
mam_worker/main.py        the loop (run) and a synthetic end-to-end check (selftest)
setup-oracle.sh           idempotent install on an Oracle Always Free A1 VM
Dockerfile                multi-arch image (arm64 / amd64)
deploy/                   systemd units, env example, container entrypoint
```

## Run it
```bash
sudo ./setup-oracle.sh                 # Ubuntu on Oracle A1; run again after editing /etc/mam-video-worker.env
journalctl -u mam-video-worker -f      # watch it
sudo systemctl start mam-video-selftest && journalctl -u mam-video-selftest -n 40
```
Container:
```bash
docker buildx build --platform linux/arm64,linux/amd64 -t mam-video-worker:1.0.0 .
docker run --env-file /etc/mam-video-worker.env -v /opt/mam-video-worker/models:/models:ro mam-video-worker:1.0.0
```

## The protocol
`POST /api/worker/video/{heartbeat,claim,result,fail}` with headers `X-MAM-Ts`, `X-MAM-Nonce`,
`X-MAM-Signature` = HMAC-SHA256(secret, `ts\nnonce\naction\nsha256(body)`). Five-minute window;
each nonce is accepted once. A claimed job carries a fetch URL that expires in ten minutes (a
presigned R2 GET, or MAM's own `/api/worker/video/fetch?…&t=` token bound to the job and this
worker). Jobs are leased for `timeout_min`; a crashed worker's job goes back to the queue when
the lease runs out. Failures back off 1, 2, 4 … minutes, then fail for good.

## Tests
```bash
python3 -m unittest tests.test_contract          # stdlib only: signing matches PHP, no-score rule, rules
python -m unittest tests.test_pipeline           # needs requirements*.txt + ffmpeg: synthetic audio with known notes
python -m mam_worker.main selftest 180           # 3-minute synthetic performance, prints resource use
```
Measured here (x86-64, 4 cores): 3 minutes of audio, measurements + basic-pitch: 36 s wall,
41 s CPU, 720 MB peak. Model and transcription figures: `docs/video-analysis.md`.

## Changing it
- An observation is only as good as its measurement. Add a measurement in `audio.py`, a rule in
  `observe.py`, and a test with synthetic audio that has the property built in.
- Never let the model add facts: `reword()` keeps the rules' times and count, or discards the
  model's output.
- Keep every dependency permissive and record it in `LICENSES.md`.
