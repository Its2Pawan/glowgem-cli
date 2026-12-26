# Contributing to GlowGem

Thanks for helping improve **GlowGem** by Pawan Kumar (Its2Pawan) — Vibe Coder.
Bug reports, docs fixes and small, focused pull requests are welcome.

## Ground rules

- **Never commit secrets.** API keys, tokens and passwords belong in
  environment variables only (see `.env.example`). If a key ever lands in a
  commit or issue, rotate it immediately and tell the maintainer.
- Keep the core **standard-library only** unless a dependency is discussed in
  an issue first — zero runtime dependencies is a feature of this CLI.
- Clean-room code only: do not paste code from GPL-licensed or otherwise
  incompatible projects.
- One change per pull request. Describe *what* changed and *why*.

## Development setup

```bash
git clone https://github.com/Its2Pawan/glowgem-cli.git
cd glowgem-cli
python3 -m venv .venv
source .venv/bin/activate        # Windows: .venv\Scripts\activate
pip install -e .
export INFERWAY_API_KEY="your-api-key-here"   # or another provider key
gg doctor
```

Requires Python 3.9 or newer.

## Running tests

```bash
python -m unittest discover -s tests -v
python -m compileall -q glowgem_cli tests
```

All tests must pass before you open a pull request; CI runs the same suite on
Python 3.9–3.13.

## Making changes

1. Fork the repo and create a branch: `git checkout -b fix/short-description`
2. Make your change, add or update tests in `tests/` for any behaviour change.
3. Update `README.md` if commands, providers or config change.
4. Run the full test suite (above) and make sure `gg doctor` still works.
5. Open a pull request against `main` with a clear title and a short summary
   of the change, plus how you tested it.

## Reporting bugs

Open a GitHub issue with:

- GlowGem version (`gg --version` if available, or the release/tag),
- Python version and operating system,
- the exact command you ran (with API keys removed),
- expected vs. actual behaviour, and the full error output if any.

## Suggesting features / providers

Open an issue first describing the use case. New providers should follow the
existing pattern in `glowgem_cli/providers.py` (base URL + env-var name, key
read from the environment only, never saved to config).

## Releases (maintainer)

Releases are published to PyPI via Trusted Publishing (OIDC) — no API token
is stored in this repo. Bump `version` in `pyproject.toml`, commit, then push
a matching tag:

```bash
git tag v1.2.0
git push origin v1.2.0
```

The `publish-pypi` workflow builds the sdist/wheel and uploads them.

## License

By contributing, you agree that your contributions are licensed under the
[MIT License](LICENSE).
