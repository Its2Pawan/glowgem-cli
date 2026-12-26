import json, time
from pathlib import Path
def session_dir():
    d = Path.home() / ".config/glowgem/sessions"; d.mkdir(parents=True, exist_ok=True); return d
def save_session(name, messages, usage):
    p = session_dir() / f"{name}.json"
    p.write_text(json.dumps({"saved": time.time(), "messages": messages, "usage": usage}, indent=2))
    return p
def load_session(name):
    return json.loads((session_dir() / f"{name}.json").read_text())
def list_sessions():
    return sorted(p.stem for p in session_dir().glob("*.json"))
