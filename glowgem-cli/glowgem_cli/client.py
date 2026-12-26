import json, urllib.request, urllib.error

class APIError(Exception): pass

class Client:
    def __init__(self, cfg, opener=None):
        self.cfg = cfg; self.opener = opener or urllib.request.urlopen
        self.usage = {"prompt_tokens": 0, "completion_tokens": 0, "total_tokens": 0, "calls": 0}
    def _post(self, path, payload):
        url = self.cfg["base_url"].rstrip("/") + path
        req = urllib.request.Request(url, data=json.dumps(payload).encode(),
            headers={"Content-Type": "application/json",
                     "Authorization": f"Bearer {self.cfg.get('api_key','')}"})
        try:
            with self.opener(req, timeout=self.cfg.get("timeout", 120)) as r:
                return json.loads(r.read().decode())
        except urllib.error.HTTPError as e:
            raise APIError(f"HTTP {e.code}: {e.read().decode(errors='replace')[:500]}")
        except Exception as e:
            raise APIError(str(e))
    def _get(self, path):
        url = self.cfg["base_url"].rstrip("/") + path
        req = urllib.request.Request(url, headers={"Authorization": f"Bearer {self.cfg.get('api_key','')}"})
        try:
            with self.opener(req, timeout=30) as r: return json.loads(r.read().decode())
        except Exception as e: raise APIError(str(e))
    def models(self):
        data = self._get("/models")
        return [m.get("id", "") for m in data.get("data", [])]
    def chat(self, messages, tools=None):
        payload = {"model": self.cfg["model"], "messages": messages,
                   "temperature": self.cfg.get("temperature", 0.2),
                   "max_tokens": self.cfg.get("max_tokens", 4096)}
        if tools: payload["tools"] = tools
        data = self._post("/chat/completions", payload)
        u = data.get("usage") or {}
        for k in ("prompt_tokens", "completion_tokens", "total_tokens"):
            self.usage[k] += int(u.get(k) or 0)
        self.usage["calls"] += 1
        return data["choices"][0]["message"]
