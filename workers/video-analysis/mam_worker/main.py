"""The worker loop: heartbeat, claim, measure, observe, report. Pulls only —
it opens no port and MAM never connects to it.

    python -m mam_worker.main run        # the service (systemd / container)
    python -m mam_worker.main selftest   # a synthetic clip through the whole pipeline, no network

Configuration is environment only (see deploy/mam-video-worker.env.example).
"""
from __future__ import annotations

import json
import os
import random
import resource
import shutil
import signal
import socket
import sys
import tempfile
import time
import traceback

from . import __version__
from . import audio, observe, transcribe
from .client import ApiError, MamClient, download
from .schema import validate_result

HEARTBEAT_S = 60
RUNNING = True


class JobTimeout(Exception):
    pass


def _env(k: str, d: str = "") -> str:
    return os.environ.get(k, d).strip()


def _stop(*_):
    global RUNNING
    RUNNING = False


def process(job: dict, cfg: dict) -> dict:
    """One job, start to finish. Raises on failure; the caller reports it."""
    limits = job.get("limits", {})
    work = tempfile.mkdtemp(prefix="mamva-", dir=cfg["work_dir"])
    try:
        src = os.path.join(work, "input")
        download(job["fetch"]["url"], src, int(limits.get("max_mb", 300)) * 1024 * 1024)
        ex = audio.extract(src, work, int(limits.get("max_minutes", 15)) * 60)
        os.remove(src)                                            # the recording is gone the moment it is read
        m = audio.analyse(ex["wav"], use_basic_pitch=cfg["basic_pitch"])
        bright = audio.frame_brightness(ex["keyframes"])
        if bright is not None:
            m["video_brightness"] = bright
        m["has_video"] = ex["has_video"]
        if job.get("browser_measurements"):
            bm = job["browser_measurements"]
            if bm.get("tempo_bpm") and m.get("tempo_bpm"):
                m["tempo_bpm_browser"] = bm["tempo_bpm"]          # recorded beside ours, for the teacher's tools line
        text = None
        mode = job.get("transcribe", "local")
        if mode == "local":
            text = transcribe.local(ex["wav"], cfg["whisper_bin"], cfg["whisper_model"], cfg["threads"])
        elif mode == "groq":
            text = transcribe.groq(ex["wav"], cfg["groq_key"])
        drafts = observe.draft(m, bright)
        obs, who = observe.reword(drafts, m, cfg["llama_server"])
        tools = audio.tool_versions()
        tools.update({"worker": __version__, "observations_by": who})
        if who == "model" and cfg["llama_model_name"]:
            tools["model"] = cfg["llama_model_name"]
        if text is not None:
            tools["transcription"] = mode
        result = {"measurements": m, "observations": obs, "tool_versions": tools, "duration_s": m.get("duration_s")}
        if text:
            result["transcript"] = text                           # screened by MAM, then dropped; never stored
        validate_result(result)
        if len(json.dumps(result)) > 480 * 1024:                  # the API refuses bodies over 512 KB
            result["measurements"].pop("notes", None)
        return result
    finally:
        shutil.rmtree(work, ignore_errors=True)


def config() -> dict:
    return {
        "base": _env("MAM_BASE_URL"), "secret": _env("MAM_WORKER_SECRET"),
        "worker": _env("MAM_WORKER_ID") or socket.gethostname()[:60].replace(" ", "-"),
        "work_dir": _env("WORK_DIR", tempfile.gettempdir()),
        "llama_server": _env("LLAMA_SERVER", "http://127.0.0.1:8081"), "llama_model_name": _env("LLAMA_MODEL_NAME"),
        "whisper_bin": _env("WHISPER_BIN"), "whisper_model": _env("WHISPER_MODEL"), "groq_key": _env("GROQ_API_KEY"),
        "threads": int(_env("THREADS", str(os.cpu_count() or 2))), "basic_pitch": _env("BASIC_PITCH", "1") == "1",
    }


def run() -> int:
    cfg = config()
    api = MamClient(cfg["base"], cfg["secret"], cfg["worker"])
    signal.signal(signal.SIGTERM, _stop)
    signal.signal(signal.SIGINT, _stop)
    tools = audio.tool_versions()
    last_hb, poll, backoff, last_err = 0.0, 30, 5, None
    while RUNNING:
        try:
            if time.time() - last_hb > HEARTBEAT_S:
                poll = int(api.heartbeat(__version__, tools, last_err).get("poll_s", 30))
                last_hb = time.time()
            job = api.claim(__version__)
            backoff = 5
        except (ApiError, OSError) as e:
            last_err = f"api: {e}"
            print(f"[mam-worker] cannot reach MAM ({e}); retrying in {backoff}s", flush=True)
            time.sleep(backoff)
            backoff = min(300, backoff * 2)
            continue
        if not job:
            time.sleep(poll + random.uniform(0, 3))
            continue
        jid = int(job["job_id"])
        limit = max(60, int(job.get("limits", {}).get("timeout_min", 20)) * 60 - 60)
        signal.signal(signal.SIGALRM, lambda *_: (_ for _ in ()).throw(JobTimeout(f"job took longer than {limit}s")))
        signal.alarm(limit)
        try:
            t0 = time.time()
            result = process(job, cfg)
            signal.alarm(0)
            api.result(jid, result)
            print(f"[mam-worker] job {jid} done in {time.time() - t0:.0f}s, {len(result['observations'])} observations", flush=True)
            last_err = None
        except Exception as e:
            signal.alarm(0)
            last_err = f"job {jid}: {type(e).__name__}: {e}"[:300]
            print(f"[mam-worker] {last_err}", flush=True)
            traceback.print_exc()
            try:
                api.fail(jid, last_err)
            except Exception:
                pass
    return 0


def selftest(seconds: float = 180.0) -> int:
    """A synthetic performance (a scale at 100 bpm, drifting sharp and speeding up in the last third)
    through extract → analyse → observe. Prints the observations and the resources used."""
    import numpy as np
    import soundfile as sf
    import subprocess

    cfg = config()
    sr = audio.SR
    work = tempfile.mkdtemp(prefix="mamva-self-", dir=cfg["work_dir"])
    try:
        notes = [60, 62, 64, 65, 67, 69, 71, 72]
        t, y, i = 0.0, [], 0
        while t < seconds:
            late = t > seconds * 2 / 3
            beat = 60.0 / (112.0 if late else 100.0)
            f = 440.0 * 2 ** ((notes[i % 8] - 69 + (0.3 if late else 0.0)) / 12)
            n = int(beat * 0.85 * sr)
            tt = np.arange(n) / sr
            tone = 0.3 * np.sin(2 * np.pi * f * tt) * np.minimum(1, tt * 40) * np.exp(-tt * 1.5)
            y.append(tone)
            y.append(np.zeros(int(beat * 0.15 * sr)))
            t += beat
            i += 1
        sig = np.concatenate(y).astype(np.float32)
        wav0 = os.path.join(work, "synthetic.wav")
        sf.write(wav0, sig, sr)
        mp4 = os.path.join(work, "synthetic.mp4")
        subprocess.run(["ffmpeg", "-nostdin", "-loglevel", "error", "-y", "-f", "lavfi", "-i", f"color=c=gray:s=640x360:d={seconds}",
                        "-i", wav0, "-shortest", "-c:v", "libx264", "-preset", "ultrafast", "-c:a", "aac", mp4], check=True)
        t0, c0 = time.time(), resource.getrusage(resource.RUSAGE_SELF)
        ex = audio.extract(mp4, work, 900)
        m = audio.analyse(ex["wav"], use_basic_pitch=cfg["basic_pitch"])
        bright = audio.frame_brightness(ex["keyframes"])
        obs, who = observe.reword(observe.draft(m, bright), m, cfg["llama_server"] if _env("SELFTEST_MODEL") == "1" else None)
        c1 = resource.getrusage(resource.RUSAGE_SELF)
        validate_result({"measurements": m, "observations": obs})
        print(json.dumps({"seconds_of_audio": seconds, "wall_s": round(time.time() - t0, 1),
                          "cpu_s": round((c1.ru_utime - c0.ru_utime) + (c1.ru_stime - c0.ru_stime), 1),
                          "peak_rss_mb": round(c1.ru_maxrss / 1024, 0), "tempo_bpm": m.get("tempo_bpm"),
                          "notes_count": m.get("notes_count"), "observations_by": who,
                          "observations": [o["observation"] + " [" + o["where"] + "]" for o in obs]}, indent=2))
        return 0
    finally:
        shutil.rmtree(work, ignore_errors=True)


if __name__ == "__main__":
    cmd = sys.argv[1] if len(sys.argv) > 1 else "run"
    if cmd == "selftest":
        sys.exit(selftest(float(sys.argv[2]) if len(sys.argv) > 2 else 180.0))
    sys.exit(run())
