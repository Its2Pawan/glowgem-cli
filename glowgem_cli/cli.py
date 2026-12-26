import argparse, getpass, json, os, sys
from .config import load_config, save_config, config_path
from .providers import PROVIDERS, DEFAULT_PROVIDER
from .client import Client, APIError
from .tools import Tools
from .agent import run_agent
from . import session as sess

def wizard():
    print("GlowGem setup\nProviders (Enter = Inferway, easy default):")
    for i, name in enumerate(PROVIDERS, 1):
        mark = "  <- default" if name == DEFAULT_PROVIDER else ""
        print(f"  {i}. {name}{mark}")
    choice = input(f"Provider [{DEFAULT_PROVIDER}]: ").strip() or DEFAULT_PROVIDER
    provider = list(PROVIDERS)[int(choice) - 1] if choice.isdigit() and 1 <= int(choice) <= len(PROVIDERS) else choice.lower()
    preset = PROVIDERS.get(provider, PROVIDERS["custom"])
    base = input(f"Base URL [{preset['base_url']}]: ").strip() or preset["base_url"]
    model = input(f"Model [{preset['model']}]: ").strip() or preset["model"]
    cfg = load_config(); cfg.update(provider=provider, base_url=base, model=model)
    p = save_config(cfg)
    print(f"Saved {p}\nAPI key env me set karo: export {preset['env']}='your-key'")
    if input("Key abhi is session ke liye dalna hai? [y/N] ").lower() == "y":
        os.environ[preset["env"]] = getpass.getpass("API key: ")
    return cfg

def main(argv=None):
    ap = argparse.ArgumentParser(description="GlowGem — autonomous coding CLI (GlowGem / glowgem / gg)")
    sub = ap.add_subparsers(dest="cmd")
    sub.add_parser("init"); sub.add_parser("config"); sub.add_parser("models")
    sub.add_parser("doctor"); sub.add_parser("providers"); sub.add_parser("sessions")
    for name in ("chat", "code", "agent"):
        s = sub.add_parser(name); s.add_argument("task", nargs="*")
        s.add_argument("--yes", action="store_true", help="shell approval skip")
        s.add_argument("--session", default="")
    args = ap.parse_args(argv)
    if args.cmd in (None, "init"): wizard(); return 0
    cfg = load_config()
    if args.cmd == "providers":
        for k, v in PROVIDERS.items(): print(k, v["base_url"], v["model"], "env:", v["env"])
        return 0
    if args.cmd == "config":
        safe = {k: v for k, v in cfg.items() if k != "api_key"}
        safe["api_key"] = "SET" if cfg["api_key"] else "MISSING"
        print(json.dumps(safe, indent=2)); print("file:", config_path()); return 0
    if args.cmd == "sessions": print("\n".join(sess.list_sessions()) or "none"); return 0
    client = Client(cfg)
    try:
        if args.cmd == "doctor":
            print("provider", cfg["provider"], "\nbase_url", cfg["base_url"], "\nmodel", cfg["model"],
                  "\napi_key", "SET" if cfg["api_key"] else f"MISSING (export {cfg['_env_name']}=...)")
            if cfg["api_key"]: print("models ok:", len(client.models()))
            return 0
        if args.cmd == "models": print("\n".join(client.models())); return 0
        task = " ".join(args.task) or input("Task: ")
        if args.cmd == "chat":
            msg = client.chat([{"role": "user", "content": task}])
            print(msg.get("content")); print("usage", client.usage); return 0
        tools = Tools(".", approve_shell=not args.yes and cfg["approve_shell"],
                      approve_write=cfg["approve_write"])
        result, messages = run_agent(client, tools, task, cfg["max_steps"])
        print("\n" + result); print("usage", client.usage)
        if args.session: print("saved", sess.save_session(args.session, messages, client.usage))
        return 0
    except APIError as e:
        print("API error:", e, file=sys.stderr); return 1

if __name__ == "__main__": raise SystemExit(main())
