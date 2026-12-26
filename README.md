![GlowGem](assets/preview.png)

# GlowGem

[![CI](https://github.com/Its2Pawan/glowgem-cli/actions/workflows/ci.yml/badge.svg)](https://github.com/Its2Pawan/glowgem-cli/actions/workflows/ci.yml)
[![PyPI version](https://img.shields.io/pypi/v/glowgem.svg)](https://pypi.org/project/glowgem/)
[![PyPI downloads](https://img.shields.io/pypi/dm/glowgem.svg)](https://pypi.org/project/glowgem/)
[![Python versions](https://img.shields.io/pypi/pyversions/glowgem.svg)](https://pypi.org/project/glowgem/)
[![Docker](https://img.shields.io/badge/Docker-ghcr.io%2Fits2pawan%2Fglowgem-blue?logo=docker&logoColor=white)](#docker)
[![Pterodactyl](https://img.shields.io/badge/Pterodactyl-egg%20included-0e7490)](#pterodactyl-panel)
[![PHP web](https://img.shields.io/badge/PHP-web%20UI-777bb4?logo=php&logoColor=white)](#php-web-ui)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)

Autonomous Python coding CLI by **Pawan Kumar (Its2Pawan) — Vibe Coder**.
Clean-room implementation; no GPL code copied. Python 3.9+, standard library
only — zero runtime dependencies. API keys are read from environment
variables only and are never saved to config or committed to this repo.

## Install from PyPI

```bash
pip install glowgem
```

Then run `GlowGem`, `glowgem`, or `gg`.

## Install (auto, from source)
```bash
./install.sh
```
Requirements aur CLI khud install ho jayenge (venv, no sudo). Teeno commands
ban jayenge:

```bash
GlowGem
glowgem
gg
```

Manual install chahiye to: `pip install .` — entry points wahi teeno hain.

## Quick start — Inferway default
Pehli baar `GlowGem` chalao, wizard khulega. **Enter dabao** — Inferway
easy default set ho jayega:

- Base URL: `https://api.inferway.ai/v1`
- Model: `qwen4-35b-a3b-uncensored`
- Key env: `INFERWAY_API_KEY`

```bash
export INFERWAY_API_KEY='your-key'
gg doctor
gg agent "is repo me README improve karo aur tests chalao"
```

## Config
Wizard provider, base URL aur model save karta hai
(`~/.config/glowgem/config.json`). API key config me kabhi save nahi hoti,
sirf environment variable se aati hai.

| Provider | Base URL | Env |
|---|---|---|
| **Inferway (default)** | https://api.inferway.ai/v1 | INFERWAY_API_KEY |
| Gemini | https://generativelanguage.googleapis.com/v1beta/openai/ | GEMINI_API_KEY |
| Groq | https://api.groq.com/openai/v1 | GROQ_API_KEY |
| OpenRouter | https://openrouter.ai/api/v1 | OPENROUTER_API_KEY |
| OpenAI | https://api.openai.com/v1 | OPENAI_API_KEY |
| Ollama | http://127.0.0.1:11434/v1 | OLLAMA_API_KEY |
| Custom | apna base URL | GLOWGEM_API_KEY |

Overrides: `GLOWGEM_PROVIDER`, `GLOWGEM_BASE_URL`, `GLOWGEM_MODEL`,
`GLOWGEM_CONFIG`. Purane `ANTIGRAVITY_*` env aur purani config file bhi
fallback me chalti hai.

## Use
```bash
GlowGem init
glowgem providers
gg doctor
gg models
gg chat "hello"
gg agent "bug fix karo" --session work1
gg code "tests chalao"
gg sessions
```

Agent tools: read/list/search/write/edit file (workspace sandbox), shell with
approval + dangerous-command blocklist. Token usage har run ke end me dikhta hai.

## Docker

Run GlowGem in a container — your API key is passed at runtime via
environment variable, never baked into the image:

```bash
docker run --rm -it \
  -e INFERWAY_API_KEY="your-api-key-here" \
  -v "$PWD:/workspace" \
  ghcr.io/its2pawan/glowgem:latest gg doctor
```

Or build it yourself from this repo:

```bash
docker build -t glowgem .
docker run --rm -it -e INFERWAY_API_KEY="your-api-key-here" \
  -v "$PWD:/workspace" glowgem gg agent "tests chalao aur bug fix karo"
```

Mount the project you want GlowGem to work on at `/workspace`; the agent's
file tools stay sandboxed inside it.

## Pterodactyl panel

GlowGem ships a Pterodactyl egg so it can run as a server on any
Pterodactyl / Pelican panel (e.g. RozHost):

1. In the panel admin area go to **Nests → Import Egg** and upload the egg
   JSON from this repo (`pterodactyl/` folder, or the egg file in the repo
   root if present).
2. Create a server from the **GlowGem** egg and set the startup variables:
   provider, model, and your API key variable (e.g. `INFERWAY_API_KEY`).
   Keys live in the panel's server variables — never commit them.
3. Start the server and use the console like a terminal:

```bash
gg doctor
gg agent "is project me README improve karo"
```

## PHP web UI

A lightweight PHP web front-end is included under `public/` (single `public/index.php`, no HTML files) for browser access
(shared hosting friendly, no build step):

```bash
# Local preview with PHP's built-in server:
php -S localhost:8000 -t public
# then open http://localhost:8000
```

On shared hosting, point your domain/subdomain document root at the `public/`
folder (or upload its contents to `public_html`). Configure the provider and
API key through server environment variables / the web UI's settings — do
not hard-code keys into PHP files, and keep any local `.env` out of git
(it is already covered by `.gitignore`).

## Tests
```bash
python -m unittest discover -s tests -v
```

CI runs the same suite on Python 3.9–3.13 for every push and pull request.
Releases are published to PyPI automatically (Trusted Publishing / OIDC, no
stored token) when a `v*` tag matching the `pyproject.toml` version is pushed.

## Contributing

Pull requests welcome — see [CONTRIBUTING.md](CONTRIBUTING.md). Short version:
keep the core stdlib-only, add tests for behaviour changes, and never commit
secrets.

## License

[MIT](LICENSE) © 2026 Pawan Kumar (Its2Pawan)
