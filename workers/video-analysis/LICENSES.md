# Licences — MAM video analysis worker

Every dependency is open source and, with the two exceptions explained at the end,
permissive. Python package licences were read from each package's installed metadata
on 2026-12-02; model licences from the model's Hugging Face page on the same day.

## Code

| Component | Version | Licence | How it is used |
|---|---|---|---|
| numpy | 2.1.3 | BSD-3-Clause | library |
| scipy | 1.18.1 | BSD-3-Clause | library |
| librosa | 0.10.2.post1 | ISC | beat, onset, loudness and pYIN pitch measurement |
| numba | 0.68.1 | BSD-2-Clause | librosa's compiler |
| llvmlite | 0.50.0 | BSD-2-Clause AND Apache-2.0 WITH LLVM-exception | numba's backend |
| soundfile | 0.12.1 | BSD-3-Clause | reading WAV |
| soxr | 1.2.0 | **LGPL-2.1-or-later** | librosa's resampler (see note 1) |
| audioread | 3.1.0 | MIT | librosa fallback decoder |
| scikit-learn | 1.5.2 | BSD-3-Clause | librosa / basic-pitch helper |
| joblib, threadpoolctl, lazy-loader, pooch | 1.6.0, 3.8.0, 0.6, 1.9.0 | BSD-3-Clause | support |
| msgpack | 1.2.4 | Apache-2.0 | support |
| decorator | 5.3.2 | BSD-2-Clause | support |
| typing_extensions | 4.16.0 | PSF-2.0 | support |
| platformdirs | 4.14.9 | MIT | support |
| packaging | 26.4 | Apache-2.0 OR BSD-2-Clause | support |
| requests | 2.34.2 | Apache-2.0 | pooch's dependency (the worker itself uses only urllib) |
| onnxruntime | 1.20.1 | MIT | runs basic-pitch's model |
| basic-pitch (Spotify) | 0.4.0 | Apache-2.0 (code and model) | note transcription |
| resampy | 0.4.2 | ISC | basic-pitch helper |
| pretty_midi, mido, six, mir_eval | 0.2.10, 1.3.3, 1.17.0, 0.7 | MIT | basic-pitch helpers |
| setuptools | 75.8.0 | MIT | provides pkg_resources for pretty_midi |
| llama.cpp | b7311 (d9e03db) | MIT | local model server, loopback only |
| whisper.cpp | v1.9.6 (96ec4d9) | MIT | local speech transcription |
| ffmpeg | distribution package | **LGPL-2.1+ / GPL-2.0+** (Debian/Ubuntu builds are GPL) | a separate program (note 2) |
| Python | 3.12 / 3.13 | PSF-2.0 | runtime |

## Models

| Model | Licence | Source |
|---|---|---|
| Qwen2.5-1.5B-Instruct, Q4_K_M GGUF (default) | Apache-2.0 | huggingface.co/Qwen/Qwen2.5-1.5B-Instruct-GGUF |
| Phi-3.5-mini-instruct, Q4_K_M GGUF (optional, larger) | MIT | huggingface.co/bartowski/Phi-3.5-mini-instruct-GGUF (Microsoft's model) |
| Whisper base.en (ggml) | MIT | huggingface.co/ggerganov/whisper.cpp (OpenAI's weights) |
| basic-pitch ICASSP 2022 model (ONNX, bundled in the wheel) | Apache-2.0 | Spotify |

**Not used, deliberately:** Qwen2.5-**3B**-Instruct, which the original plan named. Its
Hugging Face licence is "other" (the Qwen Research Licence), not Apache-2.0 like the
1.5B and 7B models, and it restricts commercial use. MAM charges fees, so it is out.

## The two non-permissive pieces

1. **soxr (LGPL-2.1-or-later)** is a dynamically linked library pulled in by librosa,
   used unmodified. The LGPL allows that in software under any licence; the only
   duty is to let a user replace the library, which a pip install does by nature.
2. **ffmpeg** on Debian/Ubuntu is built with GPL components. The worker runs it as a
   separate program (`subprocess`), never links it, and does not distribute it — the
   setup script installs the distribution's own package. That is ordinary use and
   puts no licence duty on the worker's code. The container image does ship ffmpeg
   from Debian; anyone *distributing* that image must offer ffmpeg's source as GPL
   requires (Debian's source packages satisfy this).
