"""Packaging tests for GlowGem.

Tolerant by design: Dockerfile, Pterodactyl egg JSON and the PHP file are
being created by other minions in parallel, so those tests SKIP (with a
clear reason) while the files are missing, and validate strictly once
they land. pyproject.toml already exists, so it is checked strictly.

Run: python -m unittest discover -s tests -v
"""
import json
import os
import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SKIP_DIRS = {"build", "dist", "__pycache__", ".git", ".venv", "venv", "node_modules"}


def _walk(suffix):
    """All files under ROOT with `suffix`, skipping build/venv noise."""
    out = []
    for dirpath, dirnames, filenames in os.walk(ROOT):
        dirnames[:] = [d for d in dirnames if d not in SKIP_DIRS
                       and not d.endswith(".egg-info")]
        for name in filenames:
            if name.lower().endswith(suffix):
                out.append(Path(dirpath) / name)
    return sorted(out)


def _find_dockerfile():
    for cand in (ROOT / "Dockerfile", ROOT / "docker" / "Dockerfile",
                 ROOT / "Dockerfile.txt"):
        if cand.is_file():
            return cand
    hits = [p for p in _walk("dockerfile")]
    return hits[0] if hits else None


def _find_egg_json():
    """Pterodactyl egg: egg-*.json / *.egg.json / pterodactyl/*.json,
    else any JSON that looks like an egg (has docker_images + startup)."""
    named = [p for p in _walk(".json")
             if p.name.lower().startswith("egg")
             or p.name.lower().endswith(".egg.json")
             or "pterodactyl" in p.parts or "egg" in p.parts]
    if named:
        return named
    looks_like = []
    for p in _walk(".json"):
        try:
            data = json.loads(p.read_text(encoding="utf-8"))
        except Exception:
            continue
        if isinstance(data, dict) and "docker_images" in data and "startup" in data:
            looks_like.append(p)
    return looks_like


class TestPyproject(unittest.TestCase):
    """pyproject.toml exists already -> strict checks."""

    @classmethod
    def setUpClass(cls):
        cls.path = ROOT / "pyproject.toml"
        assert cls.path.is_file(), "pyproject.toml missing"
        cls.text = cls.path.read_text(encoding="utf-8")
        try:
            import tomllib
            cls.data = tomllib.loads(cls.text)
        except ModuleNotFoundError:  # Python < 3.11: fall back to text checks
            cls.data = None

    def test_valid_toml_and_identity(self):
        if self.data is None:
            self.assertIn('name = "glowgem"', self.text)
            return
        project = self.data["project"]
        self.assertEqual(project["name"], "glowgem")
        self.assertRegex(project["version"], r"^\d+\.\d+\.\d+")
        self.assertIn("requires-python", project)
        self.assertIn("build-system", self.data)

    def test_entry_points(self):
        for cmd in ("GlowGem", "glowgem", "gg"):
            if self.data is not None:
                self.assertEqual(
                    self.data["project"]["scripts"][cmd],
                    "glowgem_cli.cli:main", cmd)
            else:
                self.assertIn(f'{cmd} = "glowgem_cli.cli:main"', self.text)

    def test_package_dir_exists(self):
        self.assertTrue((ROOT / "glowgem_cli" / "__init__.py").is_file())
        self.assertTrue((ROOT / "glowgem_cli" / "cli.py").is_file())


class TestDockerfile(unittest.TestCase):
    """Skip until the Dockerfile minion lands the file, then strict."""

    def test_dockerfile(self):
        path = _find_dockerfile()
        if path is None:
            self.skipTest("Dockerfile not created yet (other minion) — "
                          "re-run tests after it lands")
        text = path.read_text(encoding="utf-8", errors="replace")
        self.assertRegex(text, r"(?im)^\s*FROM\s+\S*python", 
                         "Dockerfile should base on a Python image")
        self.assertRegex(text, r"(?im)^\s*(COPY|ADD)\s+",
                         "Dockerfile should COPY the source in")
        self.assertRegex(text, r"(?im)^\s*(CMD|ENTRYPOINT)\b.*"
                               r"(glowgem|GlowGem|\bgg\b|python)",
                         "CMD/ENTRYPOINT should run GlowGem")
        # No baked-in secrets in the image.
        self.assertNotRegex(
            text, r"(?i)(api[_-]?key|token|secret|password)\s*=\s*[\"']?[A-Za-z0-9_\-]{16,}",
            "hardcoded credential-looking value in Dockerfile")


class TestEggJson(unittest.TestCase):
    """Skip until the Pterodactyl egg minion lands the JSON, then strict."""

    def test_egg_json_valid(self):
        eggs = _find_egg_json()
        if not eggs:
            self.skipTest("Pterodactyl egg JSON not created yet "
                          "(other minion) — re-run tests after it lands")
        for path in eggs:
            with self.subTest(egg=str(path.relative_to(ROOT))):
                data = json.loads(path.read_text(encoding="utf-8"))  # valid JSON
                self.assertIsInstance(data, dict)
                self.assertTrue(data.get("name"), "egg needs a name")
                self.assertTrue(
                    data.get("docker_images") or data.get("images"),
                    "egg needs docker_images")
                self.assertTrue(data.get("startup"),
                                "egg needs a startup command")
                if "variables" in data:
                    self.assertIsInstance(data["variables"], list)
                    for var in data["variables"]:
                        self.assertIn("env_variable", var)
                # No real API key baked into the egg.
                raw = path.read_text(encoding="utf-8")
                self.assertNotRegex(
                    raw, r"(?i)(api[_-]?key|token|secret)\"\s*:\s*\"[A-Za-z0-9_\-]{20,}\"")


class TestPhpNoHtml(unittest.TestCase):
    """Skip until the PHP minion lands the file, then: PHP exists, no HTML."""

    def test_php_exists_and_no_html(self):
        php_files = _walk(".php")
        if not php_files:
            self.skipTest("PHP file not created yet (other minion) — "
                          "re-run tests after it lands")
        for path in php_files:
            with self.subTest(php=str(path.relative_to(ROOT))):
                text = path.read_text(encoding="utf-8", errors="replace")
                self.assertIn("<?php", text, "PHP file must contain <?php")
                # PHP page HTML render karega, requirement sirf .html FILE nahi hai
        html_files = _walk(".html") + _walk(".htm")
        self.assertEqual(html_files, [],
                         f"no .html files expected, found: {html_files}")


if __name__ == "__main__":
    unittest.main()
