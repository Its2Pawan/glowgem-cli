# GlowGem — Python CLI + PHP web UI
# by Pawan Kumar (Its2Pawan) — Vibe Coder
#
# Build:  docker build -t ghcr.io/its2pawan/glowgem:latest .
# Run:    docker run --rm -p 8080:8080 -e GLOWGEM_API_KEY=... ghcr.io/its2pawan/glowgem:latest
#
# App code /opt/glowgem me hai (image me baked) taaki Pterodactyl ka
# /home/container volume mount code ko hide na kare. Config + workspace
# /home/container me rehte hain (persistent volume).

FROM python:3.12-slim-bookworm

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    HOME=/home/container \
    SERVER_IP=0.0.0.0 \
    SERVER_PORT=8080 \
    GLOWGEM_PROVIDER=inferway
# GLOWGEM_API_KEY / GLOWGEM_MODEL / GLOWGEM_BASE_URL jaan-bujh kar yahan
# nahi hain — koi secret/default image me hardcode nahi. Runtime env se do.

# PHP (built-in web server) + CLI agent ke kaam ke tools.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        php-cli \
        php-curl \
        php-mbstring \
        git \
        curl \
        ca-certificates \
        bash \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --create-home --home-dir /home/container --shell /bin/bash --uid 1000 container \
    && mkdir -p /opt/glowgem /home/container/.config/glowgem /home/container/workspace \
    && chown -R container:container /home/container

WORKDIR /opt/glowgem

# Poora source (web/ ho to woh bhi baked hoga; .dockerignore junk rokta hai).
COPY . /opt/glowgem

RUN pip install --no-cache-dir /opt/glowgem \
    && cp /opt/glowgem/entrypoint.sh /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh \
    && chown -R container:container /opt/glowgem /home/container

USER container
WORKDIR /home/container

# Asli port runtime par SERVER_PORT se aata hai (Pterodactyl allocation /
# compose). EXPOSE sirf default document karta hai.
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD python3 -c "import os,urllib.request; ip=os.environ.get('SERVER_IP','0.0.0.0'); host='127.0.0.1' if ip in ('0.0.0.0','::','') else ip; urllib.request.urlopen(f\"http://{host}:{os.environ.get('SERVER_PORT','8080')}/\", timeout=4)" || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
