import json, os
from pathlib import Path
from .providers import PROVIDERS, DEFAULT_PROVIDER

DEFAULTS = {"provider": DEFAULT_PROVIDER, "base_url": "", "model": "", "temperature": 0.2,
            "max_tokens": 4096, "max_steps": 25, "approve_shell": True,
            "approve_write": False, "timeout": 120}

def config_path():
    if os.environ.get("GLOWGEM_CONFIG"): return Path(os.environ["GLOWGEM_CONFIG"])
    new = Path.home() / ".config/glowgem/config.json"
    legacy = Path.home() / ".config/antigravity-cli/config.json"
    return legacy if not new.exists() and legacy.exists() else new

def load_config():
    cfg = dict(DEFAULTS)
    p = config_path()
    if p.exists():
        cfg.update(json.loads(p.read_text()))
    # env overrides
    if (os.environ.get("GLOWGEM_PROVIDER") or os.environ.get("ANTIGRAVITY_PROVIDER")): cfg["provider"] = os.environ.get("GLOWGEM_PROVIDER") or os.environ["ANTIGRAVITY_PROVIDER"]
    if (os.environ.get("GLOWGEM_BASE_URL") or os.environ.get("ANTIGRAVITY_BASE_URL")): cfg["base_url"] = os.environ.get("GLOWGEM_BASE_URL") or os.environ["ANTIGRAVITY_BASE_URL"]
    if (os.environ.get("GLOWGEM_MODEL") or os.environ.get("ANTIGRAVITY_MODEL")): cfg["model"] = os.environ.get("GLOWGEM_MODEL") or os.environ["ANTIGRAVITY_MODEL"]
    preset = PROVIDERS.get(cfg["provider"], PROVIDERS["custom"])
    if not cfg["base_url"]: cfg["base_url"] = preset["base_url"]
    if not cfg["model"]: cfg["model"] = preset["model"]
    cfg["api_key"] = ((os.environ.get("GLOWGEM_API_KEY") or os.environ.get("ANTIGRAVITY_API_KEY")) or os.environ.get(preset["env"], ""))
    cfg["_env_name"] = preset["env"]
    return cfg

def save_config(cfg):
    p = config_path(); p.parent.mkdir(parents=True, exist_ok=True)
    data = {k: v for k, v in cfg.items() if not k.startswith("_") and k != "api_key"}
    p.write_text(json.dumps(data, indent=2))
    try: p.chmod(0o600)
    except OSError: pass
    return p
