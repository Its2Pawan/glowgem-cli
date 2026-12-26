import json, hashlib
from .tools import TOOL_DEFS

SYSTEM = """You are GlowGem, an autonomous coding agent.
Plan briefly, use tools to read before editing, verify with tests, then finish with a summary.
Never invent file contents. Keep changes minimal."""

def run_agent(client, tools, task, max_steps=25, log=print):
    messages = [{"role": "system", "content": SYSTEM}, {"role": "user", "content": task}]
    seen = {}
    for step in range(1, max_steps + 1):
        msg = client.chat(messages, tools=TOOL_DEFS)
        messages.append(msg)
        calls = msg.get("tool_calls") or []
        if not calls:
            return msg.get("content") or "", messages
        for call in calls:
            fn = call["function"]; name = fn["name"]
            try: args = json.loads(fn.get("arguments") or "{}")
            except json.JSONDecodeError: args = {}
            key = hashlib.sha256((name + json.dumps(args, sort_keys=True)).encode()).hexdigest()
            seen[key] = seen.get(key, 0) + 1
            log(f"[{step}] {name} {str(args)[:120]}")
            result = "ERROR: loop detected, change strategy" if seen[key] > 3 else tools.dispatch(name, args)
            messages.append({"role": "tool", "tool_call_id": call.get("id", name), "content": result[:20000]})
    return "Max steps reached. Partial progress in history.", messages
