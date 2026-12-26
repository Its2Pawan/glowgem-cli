import json, os, sys, tempfile, unittest
sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))
from glowgem_cli.providers import PROVIDERS, DEFAULT_PROVIDER
from glowgem_cli.config import load_config
from glowgem_cli.tools import Tools
from glowgem_cli.client import Client
from glowgem_cli.agent import run_agent

class T(unittest.TestCase):
    def test_providers(self):
        for k in ("openai","gemini","groq","openrouter","inferway"):
            self.assertTrue(PROVIDERS[k]["base_url"].startswith("http"))
    def test_config_env(self):
        os.environ["GLOWGEM_PROVIDER"]="groq"; os.environ["GROQ_API_KEY"]="x"
        cfg=load_config(); self.assertEqual(cfg["provider"],"groq"); self.assertEqual(cfg["api_key"],"x")
    def test_tools_sandbox(self):
        with tempfile.TemporaryDirectory() as d:
            t=Tools(d, approve_shell=False)
            t.write_file("a.txt","hello"); self.assertEqual(t.read_file("a.txt"),"hello")
            t.edit_file("a.txt","hello","hi"); self.assertEqual(t.read_file("a.txt"),"hi")
            with self.assertRaises(Exception): t.read_file("../etc/passwd")
            self.assertIn("BLOCKED", t.run_shell("rm -rf /"))
            self.assertIn("exit 0", t.run_shell("echo ok"))
    def test_client_usage_and_agent(self):
        calls=[]
        class FakeResp:
            def __enter__(self): return self
            def __exit__(self,*a): pass
            def read(self):
                if len(calls)==1:
                    body={"choices":[{"message":{"role":"assistant","content":None,"tool_calls":[{"id":"1","function":{"name":"list_files","arguments":"{}"}}]}}],"usage":{"prompt_tokens":5,"completion_tokens":2,"total_tokens":7}}
                else:
                    body={"choices":[{"message":{"role":"assistant","content":"done"}}],"usage":{"total_tokens":3}}
                return json.dumps(body).encode()
        def opener(req, timeout=0):
            calls.append(req); return FakeResp()
        cfg={"base_url":"https://example.com/v1","model":"m","api_key":"k","timeout":5}
        client=Client(cfg, opener=opener)
        with tempfile.TemporaryDirectory() as d:
            result,_=run_agent(client, Tools(d), "list", log=lambda *a:None)
        self.assertEqual(result,"done"); self.assertEqual(client.usage["total_tokens"],10)
if __name__=="__main__": unittest.main()

class GlowGemRename(unittest.TestCase):
    def test_inferway_easy_default_first(self):
        self.assertEqual(DEFAULT_PROVIDER, "inferway")
        self.assertEqual(next(iter(PROVIDERS)), "inferway")
        self.assertEqual(PROVIDERS["inferway"]["base_url"], "https://api.inferway.ai/v1")
        for k in ("GLOWGEM_PROVIDER","GLOWGEM_BASE_URL","GLOWGEM_MODEL","ANTIGRAVITY_PROVIDER"):
            os.environ.pop(k, None)
        import glowgem_cli.config as c
        old = c.config_path
        c.config_path = lambda: __import__("pathlib").Path("/nonexistent-glowgem/config.json")
        try:
            cfg = c.load_config()
        finally:
            c.config_path = old
        self.assertEqual(cfg["provider"], "inferway")
        self.assertEqual(cfg["base_url"], "https://api.inferway.ai/v1")
        self.assertEqual(cfg["model"], PROVIDERS["inferway"]["model"])
    def test_entry_points_and_installer(self):
        root = os.path.join(os.path.dirname(__file__), "..")
        toml = open(os.path.join(root, "pyproject.toml")).read()
        for cmd in ("GlowGem", "glowgem", "gg"):
            self.assertIn(f'{cmd} = "glowgem_cli.cli:main"', toml)
        sh = open(os.path.join(root, "install.sh")).read()
        self.assertIn("requirements.txt", sh)
        for cmd in ("GlowGem", "glowgem", "gg"):
            self.assertIn(cmd, sh)
        self.assertTrue(os.access(os.path.join(root, "install.sh"), os.X_OK))
