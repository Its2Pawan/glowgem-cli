import os, re, subprocess
from pathlib import Path

DENY = [r"\brm\s+-rf\s+/", r"\bsudo\b", r"\bmkfs\b", r"\bdd\s+if=", r":\(\)\{",
        r"\bshutdown\b", r"\breboot\b", r">\s*/dev/sd", r"\bchmod\s+-R\s+777\s+/"]

class Tools:
    def __init__(self, root=".", approve_shell=True, approve_write=False, ask=input):
        self.root = Path(root).resolve(); self.approve_shell = approve_shell
        self.approve_write = approve_write; self.ask = ask
    def _path(self, p):
        path = (self.root / p).resolve()
        if self.root not in path.parents and path != self.root:
            raise ValueError("Path workspace ke bahar hai")
        return path
    def read_file(self, path):
        return self._path(path).read_text(errors="replace")[:50000]
    def list_files(self, path="."):
        base = self._path(path)
        return "\n".join(str(p.relative_to(self.root)) for p in sorted(base.rglob("*"))
                         if p.is_file() and ".git" not in p.parts)[:20000]
    def search(self, query, path="."):
        hits = []
        for p in self._path(path).rglob("*"):
            if p.is_file() and p.stat().st_size < 500000:
                try:
                    for i, line in enumerate(p.read_text(errors="ignore").splitlines(), 1):
                        if query in line: hits.append(f"{p.relative_to(self.root)}:{i}:{line.strip()}")
                except OSError: pass
            if len(hits) > 100: break
        return "\n".join(hits[:100]) or "No matches"
    def write_file(self, path, content):
        if self.approve_write and self.ask(f"Write {path}? [y/N] ").lower() != "y":
            return "DENIED by user"
        p = self._path(path); p.parent.mkdir(parents=True, exist_ok=True)
        p.write_text(content); return f"Wrote {path} ({len(content)} chars)"
    def edit_file(self, path, old, new):
        p = self._path(path); text = p.read_text()
        if old not in text: return "ERROR: old text not found"
        return self.write_file(path, text.replace(old, new, 1))
    def run_shell(self, command):
        for pat in DENY:
            if re.search(pat, command): return "BLOCKED: dangerous command"
        if self.approve_shell and self.ask(f"Run: {command}\n[y/N] ").lower() != "y":
            return "DENIED by user"
        r = subprocess.run(command, shell=True, cwd=self.root, capture_output=True,
                           text=True, timeout=120)
        return (r.stdout + r.stderr)[-10000:] + f"\n[exit {r.returncode}]"
    def dispatch(self, name, args):
        fn = getattr(self, name, None)
        if name not in ("read_file","list_files","search","write_file","edit_file","run_shell"):
            return f"ERROR: unknown tool {name}"
        try: return str(fn(**args))
        except Exception as e: return f"ERROR: {e}"

TOOL_DEFS = [{"type": "function", "function": {"name": n, "description": d,
    "parameters": {"type": "object", "properties": props, "required": req}}}
    for n, d, props, req in [
        ("read_file", "Read file", {"path": {"type": "string"}}, ["path"]),
        ("list_files", "List files", {"path": {"type": "string"}}, []),
        ("search", "Search text", {"query": {"type": "string"}, "path": {"type": "string"}}, ["query"]),
        ("write_file", "Write file", {"path": {"type": "string"}, "content": {"type": "string"}}, ["path", "content"]),
        ("edit_file", "Replace text", {"path": {"type": "string"}, "old": {"type": "string"}, "new": {"type": "string"}}, ["path", "old", "new"]),
        ("run_shell", "Run shell (approval)", {"command": {"type": "string"}}, ["command"]),
    ]]
