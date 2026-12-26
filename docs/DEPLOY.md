# GlowGem — Deployment Guide

GlowGem — autonomous coding CLI by **Pawan Kumar (Its2Pawan) — Vibe Coder**.
Package name: `glowgem` · Commands: `GlowGem`, `glowgem`, `gg` ·
Python ≥ 3.9, standard library only (no runtime dependencies).

> **Status note (2026-12-26):** `pyproject.toml`, `install.sh` and
> `requirements.txt` are in the repo. `Dockerfile`, the Pterodactyl egg
> JSON and the PHP file are being added in parallel — before running the
> Docker / Pterodactyl / PHP steps below, confirm those files exist and
> re-run the tests (`python -m unittest discover -s tests -v`); the
> packaging tests skip missing files and validate them once they land.
> Also sync the version before release: `pyproject.toml` says `1.1.0`
> while `glowgem_cli/__init__.py` says `1.0.0` — pick one and bump both.

## 0. Pre-flight (every release)

```bash
cd glowgem-cli
python -m unittest discover -s tests -v   # all green, note any skips
python -m pip install --upgrade build twine
```

- Bump `version` in `pyproject.toml` **and** `glowgem_cli/__init__.py`.
- Never commit secrets: no API keys, tokens or passwords in code, the
  Dockerfile, the egg JSON or the PHP file. Keys come from environment
  variables only (see `.env.example`).
- Do not add binary/key files to the GitHub repo (`.exe`, `.apk`,
  `.pem`, `.key`, `.zip`-style archives of builds, etc. are blocked by
  the repo security policy).

## 1. GitHub

Repo owner: **Its2Pawan** (second account ALLAY-XD-20 stays linked in
the README/profile — do not remove either account's links).

```bash
git init                      # first time only
git add .
git commit -m "GlowGem vX.Y.Z"
git branch -M main
git remote add origin https://github.com/Its2Pawan/glowgem-cli.git
git push -u origin main
git tag vX.Y.Z && git push origin vX.Y.Z
```

Then on github.com: create a **Release** from the tag, attach the
`dist/*.whl` + `dist/*.tar.gz` built in step 2, and paste the changelog.
Normal code pushes go direct; publishing a release is a deliberate step.

**Credentials needed:** GitHub login for Its2Pawan (Secure Vault /
browser session — never paste a password or token in chat). For CI,
use the built-in `GITHUB_TOKEN`; no personal access token needed for
the steps here.

## 2. PyPI

Preferred: **Trusted Publishing (OIDC)** — no long-lived API token.

1. One-time: on pypi.org → project `glowgem` → Publishing → add a
   GitHub publisher (owner `Its2Pawan`, repo `glowgem-cli`, workflow
   file, environment `pypi`). For the very first upload, add a
   *pending publisher* the same way before the project exists.
2. Add `.github/workflows/publish.yml` using
   `pypa/gh-action-pypi-publish@release/v1` with
   `permissions: id-token: write`, triggered on tag `v*`.
3. Push a tag (step 1) → the workflow builds and uploads.

Manual fallback (local machine):

```bash
python -m build               # creates dist/*.whl and dist/*.tar.gz
python -m twine check dist/*
python -m twine upload --repository testpypi dist/*   # dry run first
python -m twine upload dist/*                          # real PyPI
```

Verify after upload:

```bash
pipx install glowgem          # or: pip install glowgem
gg doctor
```

**Credentials needed:** PyPI account (2FA on). With Trusted Publishing:
none stored. Manual route: a PyPI API token scoped to the `glowgem`
project, entered only at the twine prompt / keyring — never committed,
never shared in chat. TestPyPI token is separate if you dry-run there.

## 3. Docker

Requires the `Dockerfile` (see status note). Image name suggestion:
`ghcr.io/its2pawan/glowgem` (GitHub Container Registry, reuses the
GitHub login) or Docker Hub `its2pawan/glowgem`.

```bash
docker build -t glowgem:X.Y.Z .
docker run --rm -e INFERWAY_API_KEY="$INFERWAY_API_KEY" glowgem:X.Y.Z doctor

# Publish to GHCR
echo "$GHCR_TOKEN" | docker login ghcr.io -u Its2Pawan --password-stdin
docker tag glowgem:X.Y.Z ghcr.io/its2pawan/glowgem:X.Y.Z
docker tag glowgem:X.Y.Z ghcr.io/its2pawan/glowgem:latest
docker push ghcr.io/its2pawan/glowgem:X.Y.Z
docker push ghcr.io/its2pawan/glowgem:latest
```

Rules: pass API keys with `-e` at run time only — never `ENV`/`ARG`
a real key into the image, never bake `.env` into a layer. Keep a
`.dockerignore` with `.git`, `build/`, `dist/`, `*.egg-info`,
`__pycache__/`, `.env`.

**Credentials needed:** GHCR — GitHub token with `write:packages`
(or the Actions `GITHUB_TOKEN` if CI builds it). Docker Hub route —
Docker Hub account + access token. Plus the provider API key at
run time (below).

## 4. Pterodactyl (egg)

Requires the egg JSON (see status note) and a published Docker image
(step 3) for the egg's `docker_images` to point at.

1. Panel → Admin → Nests → pick/create a nest → **Import Egg** →
   upload the egg JSON.
2. Check the egg: name, `docker_images` points at the published image
   tag, `startup` runs GlowGem (e.g. `gg doctor` or the agent command),
   and variables exist for the provider settings.
3. Create a server from the egg and set variables per server:
   `GLOWGEM_PROVIDER=inferway`,
   `GLOWGEM_BASE_URL=https://api.inferway.ai/v1`,
   `GLOWGEM_MODEL=qwen4-35b-a3b-uncensored`, and the API key variable
   (`INFERWAY_API_KEY` or the chosen provider's key) as a
   **user-hidden / not-viewable** variable where the panel allows.
4. Start the server and read the console: wizard/doctor output should
   appear with no key printed in logs.

**Credentials needed:** Pterodactyl admin login for the panel
(e.g. RozHost panel) to import the egg; per-server provider API key
entered in the panel variables — never hardcode a key inside the egg
JSON itself, since the egg file gets shared/committed.

## 5. PHP file (web host)

Requires the PHP file (see status note). It is PHP-only — no `.html`
files ship with it.

1. Upload the `.php` file to the PHP host's web root (or the intended
   subdirectory) over the host's file manager / SFTP.
2. Set the same provider environment variables in the host panel
   (or a server-side config outside the web root) — never write a real
   API key into the PHP source.
3. Open the page and confirm it loads with no PHP warnings and no key
   visible in page source.

**Credentials needed:** hosting panel / SFTP login for that host;
provider API key in server config only.

## 6. Credentials checklist (complete list)

| Credential | Needed for | Where it lives |
|---|---|---|
| GitHub login (Its2Pawan) | Push, release, GHCR | Secure Vault / browser session |
| GitHub token `write:packages` (or Actions `GITHUB_TOKEN`) | Push Docker image to GHCR | CI secret / local docker login |
| PyPI account + 2FA | Publish package | pypi.org; OIDC trusted publishing preferred |
| PyPI API token (project-scoped) | Manual `twine upload` only | Keyring / prompt — never in repo |
| TestPyPI token (optional) | Dry-run upload | Keyring / prompt |
| Docker Hub token (only if not using GHCR) | Push image | Local docker login |
| Pterodactyl admin login | Import egg, create server | Panel account |
| Hosting panel / SFTP login | Upload PHP file | Host account |
| Provider API key — one of `INFERWAY_API_KEY` (default), `GEMINI_API_KEY`, `GROQ_API_KEY`, `OPENROUTER_API_KEY`, `OPENAI_API_KEY`, `OLLAMA_API_KEY`, `GLOWGEM_API_KEY` (custom) | Running GlowGem anywhere | Environment variable / panel variable only — never committed, never in chat, never baked into image/egg/PHP |

No credential value belongs in this repo, in a release note, or in
chat. If a key is ever exposed, rotate it at the provider first, then
update the environment/panel variable everywhere it was used.
