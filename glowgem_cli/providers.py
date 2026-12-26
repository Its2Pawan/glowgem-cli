"""Provider presets. Clean-room, public API docs se.

Inferway is the easy default: first in the wizard, first in `providers`.
"""
DEFAULT_PROVIDER = "inferway"

PROVIDERS = {
    "inferway": {"base_url": "https://api.inferway.ai/v1", "env": "INFERWAY_API_KEY", "model": "qwen4-35b-a3b-uncensored"},
    "gemini": {"base_url": "https://generativelanguage.googleapis.com/v1beta/openai/", "env": "GEMINI_API_KEY", "model": "gemini-2.5-flash"},
    "groq": {"base_url": "https://api.groq.com/openai/v1", "env": "GROQ_API_KEY", "model": "llama-3.3-70b-versatile"},
    "openrouter": {"base_url": "https://openrouter.ai/api/v1", "env": "OPENROUTER_API_KEY", "model": "openrouter/free"},
    "openai": {"base_url": "https://api.openai.com/v1", "env": "OPENAI_API_KEY", "model": "gpt-4o-mini"},
    "ollama": {"base_url": "http://127.0.0.1:11434/v1", "env": "OLLAMA_API_KEY", "model": "llama3.1"},
    "custom": {"base_url": "", "env": "GLOWGEM_API_KEY", "model": ""},
}
