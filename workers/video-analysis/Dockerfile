# MAM video analysis worker — multi-arch (linux/arm64 for Oracle Ampere A1,
# linux/amd64 for Cloud Run). Build:
#   docker buildx build --platform linux/arm64,linux/amd64 -t mam-video-worker:1.0.0 .
# whisper.cpp and llama.cpp are built from pinned commits; model files are NOT
# baked in (mount /models; setup-oracle.sh fetches them with checksums).
FROM python:3.12-slim-bookworm AS build
ARG LLAMA_TAG=b7311
ARG LLAMA_COMMIT=d9e03db1e701e34ed0b764615025110041729864
ARG WHISPER_TAG=v1.9.6
ARG WHISPER_COMMIT=96ec4d9823e9d0211944172da35f9f29134af990
RUN apt-get update && apt-get install -y --no-install-recommends git cmake build-essential ca-certificates && rm -rf /var/lib/apt/lists/*
RUN git clone --depth 1 --branch ${LLAMA_TAG} https://github.com/ggml-org/llama.cpp /src/llama.cpp \
 && test "$(git -C /src/llama.cpp rev-parse HEAD)" = "${LLAMA_COMMIT}" \
 && cmake -S /src/llama.cpp -B /src/llama.cpp/build -DCMAKE_BUILD_TYPE=Release -DLLAMA_CURL=OFF -DBUILD_SHARED_LIBS=OFF \
 && cmake --build /src/llama.cpp/build --target llama-server -j
RUN git clone --depth 1 --branch ${WHISPER_TAG} https://github.com/ggml-org/whisper.cpp /src/whisper.cpp \
 && test "$(git -C /src/whisper.cpp rev-parse HEAD)" = "${WHISPER_COMMIT}" \
 && cmake -S /src/whisper.cpp -B /src/whisper.cpp/build -DCMAKE_BUILD_TYPE=Release -DBUILD_SHARED_LIBS=OFF \
 && cmake --build /src/whisper.cpp/build --target whisper-cli -j
COPY requirements.txt requirements-nodeps.txt /app/
RUN python -m venv /venv && /venv/bin/pip install --no-cache-dir -r /app/requirements.txt \
 && /venv/bin/pip install --no-cache-dir --no-deps -r /app/requirements-nodeps.txt

FROM python:3.12-slim-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends ffmpeg libsndfile1 ca-certificates tini && rm -rf /var/lib/apt/lists/* \
 && useradd --system --home /app --shell /usr/sbin/nologin mamva
COPY --from=build /venv /venv
COPY --from=build /src/llama.cpp/build/bin/llama-server /usr/local/bin/llama-server
COPY --from=build /src/whisper.cpp/build/bin/whisper-cli /usr/local/bin/whisper-cli
COPY mam_worker /app/mam_worker
COPY deploy/container-start.sh /app/start.sh
ENV PATH=/venv/bin:$PATH PYTHONUNBUFFERED=1 WORK_DIR=/tmp WHISPER_BIN=/usr/local/bin/whisper-cli \
    WHISPER_MODEL=/models/ggml-base.en.bin LLAMA_MODEL=/models/qwen2.5-1.5b-instruct-q4_k_m.gguf \
    LLAMA_MODEL_NAME=Qwen2.5-1.5B-Instruct-Q4_K_M LLAMA_SERVER=http://127.0.0.1:8081
WORKDIR /app
USER mamva
ENTRYPOINT ["/usr/bin/tini", "--", "/app/start.sh"]
