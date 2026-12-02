# Video analysis — observations for teachers, never a score

MAM can listen to a student's recorded performance and give the **teacher** a few written
observations: where the tempo pushes or drags, where pitch sits sharp or flat, whether notes
land ahead of the beat, how wide the dynamics are. Each one names a time range the teacher can
play from. **It never gives a mark, band, grade or rating**, and the academy's code refuses any
result that tries to (`api/modules/learning/lib/video-analysis.php`).

The heavy work runs on a **free machine outside the shared host**. The host only queues jobs,
hands out ten-minute links and stores the results.

```
 student's phone ──(compressed, measured on the phone)──▶ storage (Cloudflare R2, or this host)
                                                              │ 10-minute link
 MAM (shared host) ◀── signed HTTPS: claim / result / heartbeat ── worker (Oracle Cloud Always Free VM)
        │                                                      ffmpeg → librosa + basic-pitch →
        ▼                                                      rules → a small local model rewords
 teacher's marking sheet: "Analysis (observations, not a mark)"
```

The worker **pulls**. Nothing connects to it, so it needs no open port, and nothing connects
out from the shared host.

## What the owner sets up (about an hour, once)

### 1. Cloudflare R2 — where recordings are stored (optional but recommended)
MAM already supports R2 (System health → File storage). Without a bucket, recordings stay on the
host and the worker fetches them through a signed ten-minute link from this site.
1. Create a Cloudflare account → R2 → create a bucket (private; do not enable public access).
2. Create an R2 API token with read and write on that bucket.
3. In MAM: System health → File storage → endpoint, bucket, keys → Save → Test. Add the CORS rule
   the screen shows.
4. Free tier, from Cloudflare's pricing page as summarised by secondary sources (not checked from
   this environment): 10 GB stored, 1 million writes and 10 million reads a month, **no download
   fees**. At ~17 MB a minute of compressed video, 10 GB is about 600 minutes of recordings.

### 2. Oracle Cloud — the worker
1. Sign up for Oracle Cloud Free Tier (needs a card for identity; Always Free resources are not
   charged). Choose a home region close to Lagos if offered — the home region cannot be changed.
2. Create an instance: shape **VM.Standard.A1.Flex** (Ampere, aarch64), **4 OCPUs, 24 GB RAM**
   (the Always Free allowance, per Oracle's docs as summarised by secondary sources), image
   **Ubuntu 24.04**. Keep the default security list: **open no ingress port** apart from SSH.
3. SSH in, then:
   ```bash
   git clone https://github.com/appadmin-oss/mam-academy && cd mam-academy/workers/video-analysis
   sudo ./setup-oracle.sh
   ```
   The first run installs ffmpeg and Python packages, builds llama.cpp and whisper.cpp from pinned
   commits, downloads the two model files and **checks each against its published SHA-256**, and
   writes `/etc/mam-video-worker.env`.
4. In MAM: **Settings → Video analysis → Make the worker secret**. Copy it (shown once) into
   `/etc/mam-video-worker.env` as `MAM_WORKER_SECRET=`, then run `sudo ./setup-oracle.sh` again.
   It starts the worker, the local model and a six-hourly self-test.
5. In MAM: **System health → Video analysis worker** should say **Up** within a minute.

**Idle reclaim.** Oracle says it may reclaim an Always Free instance that is idle — by the
commonly quoted rule, over seven days the 95th-percentile CPU, network and (on A1) memory use
are all under 20%. A worker with few jobs can look idle. Two remedies:
- **Recommended:** upgrade the account to Pay As You Go. Always Free resources stay free, and
  Oracle exempts PAYG accounts from idle reclaim (per Oracle's FAQ as quoted by secondary
  sources). Set a budget alert of $1 so any accidental charge is visible.
- The shipped `mam-video-selftest.timer` runs a 3-minute synthetic performance through the whole
  pipeline every six hours. It is a genuine health check, but it **will not** keep CPU above 20%
  by itself, and deliberately burning CPU to dodge the policy is not recommended. Treat it as
  monitoring, not as protection.

**Alternative: Google Cloud Run.** `docker buildx build --platform linux/amd64 -t … .` and run the
image with the same environment variables, minimum instances 1 (the worker is a loop, not a
request handler — Cloud Run's free tier does not cover an always-on instance, so this route is
likely to cost a little; Oracle is the free one). Choose "Google Cloud Run" in Settings.

### 3. The data-protection register
Governance → Data protection → Processors now lists **Cloudflare R2**, **Oracle Cloud**,
**Google Cloud Run** and **Groq**. Each shows **live** when MAM is configured to use it, and a
**gap** while no agreement is on file.
- Record Oracle's (and Cloudflare's) data processing agreement — both publish standard DPAs that
  apply to their customers. **Until Oracle's is recorded, no recording of a child is sent to the
  worker** (the job is skipped and says why).
- Groq (optional, hosted speech-to-text) is **off by default**; the worker transcribes on the VM
  with whisper.cpp instead. Groq is used only if chosen in Settings **and** its DPA is recorded.
- The ROPA gains the purpose "Performance video analysis for teaching feedback"; observations are
  kept 365 days (retention schedule `video_analysis`).

### 4. Switch it on
Settings → Video analysis → **Analyse performance recordings** → Save. Then for each child,
**media consent must be a recorded yes** — without it, nothing is analysed and nothing leaves.

## What happens to one recording
1. The student uploads a recording to an assignment. The phone makes it smaller (720p, about
   2.3 Mbps) and measures it with the notation page's pitch detector — numbers only.
2. MAM queues a job **only if** analysis is on, a worker secret exists, media consent is yes, and
   (for a child) the worker host's agreement is on file. Otherwise the job is `skipped` with the
   reason, visible to the teacher.
3. The worker claims it (consent is checked **again** at that moment), fetches the file through a
   link that dies in ten minutes, deletes it as soon as the audio is extracted, measures, writes
   observations, and posts them back. It is told nothing about the child but the recording.
4. If speech was transcribed and reads as a child at risk, MAM sends it to the safeguarding
   officer and keeps **no observation text** for that recording. Transcripts are never stored.
5. The teacher sees the panel on the marking sheet. The student and guardian do not, unless the
   academy turns that on.

## Resource use (measured)
On the development machine (x86-64, 4 cores, 16 GB) a **3-minute** clip took:

| Stage | Wall time | CPU time | Peak RAM |
|---|---|---|---|
| ffmpeg + librosa (beats, onsets, loudness, pYIN pitch) + basic-pitch (ONNX) | 36 s | 41 s | 720 MB |
| whisper.cpp v1.9.6, base.en, 4 threads | 11 s | — | 300 MB |
| Local model rewording (Qwen2.5-1.5B-Instruct Q4_K_M, llama.cpp b7311, 4 threads): 516-token prompt + 151 tokens out | 11 s (4.1 s read at 126 tok/s, 7.2 s write at 21 tok/s) | — | 1.9 GB resident (the server, always loaded) |
| **Whole job, end to end** | **about 60 s** | | **about 3 GB at peak, model included** |

The model and whisper numbers are from real runs of the pinned builds and the checksummed model
files; whisper was timed on a 3-minute tone, so its time on speech will be similar but its output
was not meaningful.

The Ampere A1 is slower per core than this machine; expect roughly 1.5–2× the time. With 24 GB
RAM there is ample room; the systemd units cap the worker at 6 GB and the model at 4 GB.

## Limits and honest caveats
- Free-tier numbers above come from secondary sources, not from the providers' pages read here.
- Bar numbers are estimated from the beat grid assuming 4/4 and are labelled "about".
- The measurements are reliable for a single melodic line (voice, violin, flute, trumpet);
  piano chords and drum kits give useful tempo and timing figures but little meaningful pitch.
- Upload is one compressed file per presigned PUT (no resumable multipart yet): a dropped
  connection restarts the upload. A 3-minute 720p clip is ~50 MB.
