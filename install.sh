#!/usr/bin/env bash
# GlowGem auto-installer — requirements + CLI, no sudo.
# Usage: ./install.sh   (ya: bash install.sh)
set -euo pipefail
cd "$(dirname "$0")"

PY="$(command -v python3 || command -v python || true)"
if [ -z "$PY" ]; then echo "Python 3.9+ chahiye. Install karke dobara chalao." >&2; exit 1; fi
"$PY" - <<'EOF' || { echo "Python 3.9+ chahiye." >&2; exit 1; }
import sys; raise SystemExit(0 if sys.version_info >= (3, 9) else 1)
EOF

VENV="${GLOWGEM_HOME:-$HOME/.local/share/glowgem}/venv"
BIN_DIR="$HOME/.local/bin"
mkdir -p "$BIN_DIR" "$(dirname "$VENV")"

if [ ! -x "$VENV/bin/python" ]; then
  echo "GlowGem venv bana raha hu: $VENV"
  "$PY" -m venv "$VENV" || { echo "venv fail — python3-venv install karo, ya pipx try karo: pipx install ." >&2; exit 1; }
fi

echo "Requirements auto-install ho rahe hain..."
"$VENV/bin/python" -m pip install --upgrade pip >/dev/null
"$VENV/bin/python" -m pip install -r requirements.txt
"$VENV/bin/python" -m pip install .

for cmd in GlowGem glowgem gg; do
  ln -sf "$VENV/bin/$cmd" "$BIN_DIR/$cmd"
done

echo
echo "GlowGem install ho gaya."
case ":$PATH:" in
  *":$BIN_DIR:"*) ;;
  *) echo "PATH me add karo:  export PATH=\"\$HOME/.local/bin:\$PATH\"" ;;
esac
echo "Start karo:  GlowGem      (ya: glowgem / gg)"
echo "Pehli baar wizard khulega — Enter dabao, Inferway default set ho jayega."
echo "Phir key set karo:  export INFERWAY_API_KEY='your-key'"
