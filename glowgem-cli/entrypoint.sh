#!/usr/bin/env bash
# GlowGem entrypoint — by Pawan Kumar (Its2Pawan) — Vibe Coder
# 1) Env se config banata hai (API key config file me KABHI nahi likhta)
# 2) PHP built-in server $SERVER_IP:$SERVER_PORT par chalata hai
# Pterodactyl (Wings) SERVER_IP / SERVER_PORT allocation se deta hai;
# docker-compose / plain docker me defaults 0.0.0.0:8080 hain.
set -euo pipefail

export HOME="${HOME:-/home/container}"
export SERVER_IP="${SERVER_IP:-0.0.0.0}"
export SERVER_PORT="${SERVER_PORT:-8080}"
export GLOWGEM_PROVIDER="${GLOWGEM_PROVIDER:-inferway}"
# GLOWGEM_MODEL / GLOWGEM_BASE_URL khaali chhodo to provider preset lagega
# (glowgem_cli/config.py + providers.py). Isliye yahan default force nahi karte.
export GLOWGEM_MODEL="${GLOWGEM_MODEL:-}"
export GLOWGEM_BASE_URL="${GLOWGEM_BASE_URL:-}"
export GLOWGEM_CONFIG="${GLOWGEM_CONFIG:-$HOME/.config/glowgem/config.json}"

# --- port validate -----------------------------------------------------------
case "$SERVER_PORT" in
  ''|*[!0-9]*)
    echo "[glowgem] ERROR: SERVER_PORT numeric hona chahiye, mila: '$SERVER_PORT'" >&2
    exit 1
    ;;
esac
if [ "$SERVER_PORT" -lt 1 ] || [ "$SERVER_PORT" -gt 65535 ]; then
  echo "[glowgem] ERROR: SERVER_PORT 1-65535 ke beech hona chahiye, mila: $SERVER_PORT" >&2
  exit 1
fi

mkdir -p "$HOME/.config/glowgem" "$HOME/workspace" "$(dirname "$GLOWGEM_CONFIG")"

# --- config env se banao (bina API key ke) -----------------------------------
python3 - <<'PY'
import json
import os
from pathlib import Path

cfg = {}
for env_name, key in (
    ("GLOWGEM_PROVIDER", "provider"),
    ("GLOWGEM_BASE_URL", "base_url"),
    ("GLOWGEM_MODEL", "model"),
):
    value = os.environ.get(env_name, "").strip()
    if value:
        cfg[key] = value

path = Path(os.environ["GLOWGEM_CONFIG"])
path.parent.mkdir(parents=True, exist_ok=True)
# NOTE: api_key jaan-bujh kar nahi likhte — woh sirf env me rehti hai.
path.write_text(json.dumps(cfg, indent=2) + "\n", encoding="utf-8")
try:
    path.chmod(0o600)
except OSError:
    pass
print(f"[glowgem] config likha: {path} (provider={cfg.get('provider', 'default')})")
PY

# --- API key sirf warning, server phir bhi chalega (UI setup dikha sakta hai) -
if [ -z "${GLOWGEM_API_KEY:-}" ] && [ -z "${INFERWAY_API_KEY:-}" ] \
   && [ -z "${GEMINI_API_KEY:-}" ] && [ -z "${GROQ_API_KEY:-}" ] \
   && [ -z "${OPENROUTER_API_KEY:-}" ] && [ -z "${OPENAI_API_KEY:-}" ] \
   && [ -z "${OLLAMA_API_KEY:-}" ]; then
  echo "[glowgem] WARNING: koi API key env set nahi hai (GLOWGEM_API_KEY / provider key). Web UI chalega, chat/agent ke liye key panel/compose env me do." >&2
fi

# --- explicit command diya ho to wahi chalao (docker run image gg doctor) ----
if [ "$#" -gt 0 ]; then
  exec "$@"
fi

# --- Pterodactyl custom startup (panel me startup badla ho to) ---------------
# Egg ka default startup khud entrypoint hai, use dobara chalane se loop hoga,
# isliye use skip karke seedha PHP server chalate hain.
if [ -n "${STARTUP:-}" ]; then
  case "$STARTUP" in
    *entrypoint.sh*)
      : # default egg startup — neeche PHP server chalega
      ;;
    *)
      MODIFIED_STARTUP="$(printf '%s' "$STARTUP" | sed -e 's/{{/${/g' -e 's/}}/}/g')"
      echo "[glowgem] custom startup: $MODIFIED_STARTUP"
      # shellcheck disable=SC2086
      exec bash -c "$MODIFIED_STARTUP"
      ;;
  esac
fi

# --- web root dhundo ----------------------------------------------------------
# Order: explicit WEB_ROOT > mounted volume (/home/container/web) > image me
# baked web (/opt/glowgem/web). public/ subfolder ho to wahi docroot hai.
resolve_web_root() {
  local candidate
  for candidate in \
    "${WEB_ROOT:-}" \
    "$HOME/public" \
    "$HOME/web/public" \
    "$HOME/web" \
    "/opt/glowgem/public" \
    "/opt/glowgem/web/public" \
    "/opt/glowgem/web"; do
    if [ -n "$candidate" ] && [ -f "$candidate/index.php" ]; then
      printf '%s' "$candidate"
      return 0
    fi
  done
  return 1
}

if ! WEB_ROOT_RESOLVED="$(resolve_web_root)"; then
  # Koi web UI baked/mounted nahi — minimal status page banao taaki server
  # hamesha start ho aur health-check pass kare. Koi secret render nahi hota.
  # $HOME/web me mat likho — warna ye fallback page volume me persist hokar
  # baad me aane wale asli (baked/mounted) web UI ko shadow kar dega.
  WEB_ROOT_RESOLVED="$HOME/.glowgem-fallback-web"
  mkdir -p "$WEB_ROOT_RESOLVED"
  cat > "$WEB_ROOT_RESOLVED/index.php" <<'PHP'
<?php
// GlowGem minimal status page (entrypoint-generated fallback).
header('Content-Type: text/html; charset=utf-8');
$provider = htmlspecialchars(getenv('GLOWGEM_PROVIDER') ?: 'inferway', ENT_QUOTES, 'UTF-8');
$model = htmlspecialchars(getenv('GLOWGEM_MODEL') ?: '(provider default)', ENT_QUOTES, 'UTF-8');
$hasKey = (bool) (getenv('GLOWGEM_API_KEY') || getenv('INFERWAY_API_KEY')
    || getenv('GEMINI_API_KEY') || getenv('GROQ_API_KEY')
    || getenv('OPENROUTER_API_KEY') || getenv('OPENAI_API_KEY'));
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>GlowGem</title></head>
<body>
<h1>GlowGem</h1>
<p>Web server chal raha hai. Full web UI abhi mounted/baked nahi hai.</p>
<ul>
  <li>Provider: <?= $provider ?></li>
  <li>Model: <?= $model ?></li>
  <li>API key configured: <?= $hasKey ? 'yes' : 'no' ?></li>
</ul>
<p>CLI: <code>gg doctor</code> &middot; <code>gg chat "hello"</code></p>
</body>
</html>
PHP
  echo "[glowgem] web UI nahi mila, fallback status page banaya: $WEB_ROOT_RESOLVED/index.php"
fi

# Router file ho (SPA / pretty URLs) to use karo.
ROUTER_ARGS=()
for router in "$WEB_ROOT_RESOLVED/router.php" "$(dirname "$WEB_ROOT_RESOLVED")/router.php"; do
  if [ -f "$router" ]; then
    ROUTER_ARGS=("$router")
    break
  fi
done

cd "$HOME/workspace" 2>/dev/null || cd "$HOME"

# Ye exact line Pterodactyl egg ke "done" detection se match karti hai.
echo "GlowGem web server listening on http://${SERVER_IP}:${SERVER_PORT} (docroot: ${WEB_ROOT_RESOLVED})"
exec php -S "${SERVER_IP}:${SERVER_PORT}" -t "$WEB_ROOT_RESOLVED" "${ROUTER_ARGS[@]}"
