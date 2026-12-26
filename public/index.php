<?php
declare(strict_types=1);

/**
 * GlowGem Web — single-file PHP chat/agent UI + OpenAI-compatible proxy.
 * Author: Pawan Kumar (Its2Pawan) — Vibe Coder
 *
 * Run (local):  php -S 127.0.0.1:8080 -t public
 * Env:          GLOWGEM_PROVIDER, GLOWGEM_BASE_URL, GLOWGEM_MODEL,
 *               GLOWGEM_API_KEY (or per-provider *_API_KEY, see $PRESETS)
 *               GLOWGEM_ALLOW_PRIVATE_BASE_URL=1  (allow LAN/private base URLs)
 *
 * The API key lives only in the server environment or the PHP session.
 * It is never rendered into HTML, never returned by any endpoint.
 */

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'path'     => '/',
]);
session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; "
     . "style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; "
     . "base-uri 'none'; form-action 'self'; frame-ancestors 'none'");

/* ---------------------------------------------------------------- presets */

$PRESETS = [
    'openai'     => ['label' => 'OpenAI',     'base_url' => 'https://api.openai.com/v1',                                  'model' => 'gpt-4o-mini',              'env' => 'OPENAI_API_KEY'],
    'openrouter' => ['label' => 'OpenRouter', 'base_url' => 'https://openrouter.ai/api/v1',                               'model' => 'openai/gpt-4o-mini',       'env' => 'OPENROUTER_API_KEY'],
    'groq'       => ['label' => 'Groq',       'base_url' => 'https://api.groq.com/openai/v1',                             'model' => 'llama-3.3-70b-versatile',  'env' => 'GROQ_API_KEY'],
    'gemini'     => ['label' => 'Gemini',     'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',    'model' => 'gemini-2.0-flash',         'env' => 'GEMINI_API_KEY'],
    'ollama'     => ['label' => 'Ollama (local)', 'base_url' => 'http://127.0.0.1:11434/v1',                              'model' => 'llama3.1',                 'env' => 'OLLAMA_API_KEY'],
    'custom'     => ['label' => 'Custom',     'base_url' => '',                                                           'model' => '',                         'env' => 'GLOWGEM_API_KEY'],
];

/* ---------------------------------------------------------------- helpers */

function envv(string $name): string
{
    $v = getenv($name);
    return ($v === false) ? '' : trim((string) $v);
}

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function jsonOut(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfOk(): bool
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    return is_string($sent) && $sent !== '' && hash_equals(csrfToken(), $sent);
}

/** Basic per-IP sliding-window rate limit (temp file, flock-guarded). */
function rateLimit(string $bucket, int $max, int $windowSec): bool
{
    $ip   = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $file = sys_get_temp_dir() . '/glowgem_rl_' . hash('sha256', $bucket . '|' . $ip) . '.json';
    $now  = time();
    $hits = [];

    $fh = @fopen($file, 'c+');
    if ($fh === false) {           // temp dir unwritable: fall back to session
        $key  = 'rl_' . $bucket;
        $hits = array_values(array_filter((array) ($_SESSION[$key] ?? []),
            static fn ($t) => is_int($t) && $t > $now - $windowSec));
        if (count($hits) >= $max) { $_SESSION[$key] = $hits; return false; }
        $hits[] = $now;
        $_SESSION[$key] = $hits;
        return true;
    }
    flock($fh, LOCK_EX);
    $raw  = stream_get_contents($fh);
    $hits = is_string($raw) && $raw !== '' ? (array) json_decode($raw, true) : [];
    $hits = array_values(array_filter($hits,
        static fn ($t) => is_int($t) && $t > $now - $windowSec));
    $ok = count($hits) < $max;
    if ($ok) { $hits[] = $now; }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, (string) json_encode($hits));
    flock($fh, LOCK_UN);
    fclose($fh);
    return $ok;
}

/** Validate a base URL. Blocks credentials, non-http(s), and (by default)
 *  private/reserved targets so the proxy cannot be used for SSRF.
 *  Loopback stays allowed for local providers like Ollama. */
function validBaseUrl(string $url, ?string &$error = null): bool
{
    $error = null;
    if ($url === '' || strlen($url) > 500) { $error = 'Base URL is required (max 500 chars).'; return false; }
    $p = parse_url($url);
    if ($p === false || empty($p['scheme']) || empty($p['host'])) { $error = 'Base URL is not a valid URL.'; return false; }
    if (!in_array(strtolower($p['scheme']), ['http', 'https'], true)) { $error = 'Base URL must start with http:// or https://.'; return false; }
    if (isset($p['user']) || isset($p['pass'])) { $error = 'Base URL must not contain credentials.'; return false; }

    $host = trim(strtolower($p['host']), '[]');
    if ($host === 'localhost' || $host === '127.0.0.1' || $host === '::1') {
        return true; // local provider (Ollama etc.)
    }
    if (envv('GLOWGEM_ALLOW_PRIVATE_BASE_URL') === '1') {
        return true;
    }
    $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
    foreach ($ips as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            $error = 'Base URL points to a private/reserved address. '
                   . 'Set GLOWGEM_ALLOW_PRIVATE_BASE_URL=1 on the server to allow it.';
            return false;
        }
    }
    return true;
}

/** Effective config: session override > GLOWGEM_* env > provider preset. */
function currentConfig(array $presets): array
{
    $provider = (string) ($_SESSION['cfg']['provider'] ?? '');
    if (!isset($presets[$provider])) {
        $provider = strtolower(envv('GLOWGEM_PROVIDER'));
    }
    if (!isset($presets[$provider])) {
        $provider = 'openai';
    }
    $preset = $presets[$provider];

    $baseUrl = (string) ($_SESSION['cfg']['base_url'] ?? '');
    if ($baseUrl === '') { $baseUrl = envv('GLOWGEM_BASE_URL'); }
    if ($baseUrl === '') { $baseUrl = $preset['base_url']; }

    $model = (string) ($_SESSION['cfg']['model'] ?? '');
    if ($model === '') { $model = envv('GLOWGEM_MODEL'); }
    if ($model === '') { $model = $preset['model']; }

    // Key: session first, then generic env, then per-provider env. Never echoed.
    $key = (string) ($_SESSION['cfg']['api_key'] ?? '');
    $keySource = $key !== '' ? 'session' : '';
    if ($key === '') { $key = envv('GLOWGEM_API_KEY'); $keySource = $key !== '' ? 'env' : ''; }
    if ($key === '') { $key = envv($preset['env']);   $keySource = $key !== '' ? 'env' : ''; }

    return [
        'provider'   => $provider,
        'base_url'   => rtrim($baseUrl, '/'),
        'model'      => $model,
        'api_key'    => $key,
        'key_source' => $keySource,
        'configured' => $baseUrl !== '' && $model !== '' && ($key !== '' || $provider === 'ollama'),
    ];
}

/* ----------------------------------------------------------------- routes */

$action = (string) ($_GET['action'] ?? '');
$cfg    = currentConfig($PRESETS);

/* ---- health ---------------------------------------------------------- */
if ($action === 'health') {
    jsonOut([
        'ok'         => true,
        'service'    => 'glowgem-web',
        'curl'       => function_exists('curl_init'),
        'configured' => $cfg['configured'],
        'provider'   => $cfg['provider'],
        'model'      => $cfg['model'],
        'key_source' => $cfg['key_source'] !== '' ? $cfg['key_source'] : null,
        'time'       => gmdate('c'),
    ]);
}

/* ---- save / clear config (POST form, PRG redirect) ------------------- */
if ($action === 'config' || $action === 'clear') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonOut(['ok' => false, 'error' => 'Method not allowed.'], 405);
    }
    if (!csrfOk()) {
        jsonOut(['ok' => false, 'error' => 'Invalid CSRF token. Reload the page and retry.'], 403);
    }
    if (!rateLimit('config', 20, 60)) {
        jsonOut(['ok' => false, 'error' => 'Too many config changes. Wait a minute.'], 429);
    }

    if ($action === 'clear') {
        unset($_SESSION['cfg']);
        header('Location: ./');
        exit;
    }

    $provider = strtolower(trim((string) ($_POST['provider'] ?? 'custom')));
    if (!isset($PRESETS[$provider])) { $provider = 'custom'; }
    $baseUrl = rtrim(trim((string) ($_POST['base_url'] ?? '')), '/');
    $model   = trim((string) ($_POST['model'] ?? ''));
    $apiKey  = trim((string) ($_POST['api_key'] ?? ''));

    $err = null;
    if (!validBaseUrl($baseUrl, $err)) {
        $_SESSION['flash'] = $err;
        header('Location: ./');
        exit;
    }
    if ($model === '' || strlen($model) > 200) {
        $_SESSION['flash'] = 'Model is required (max 200 chars).';
        header('Location: ./');
        exit;
    }
    if (strlen($apiKey) > 500) {
        $_SESSION['flash'] = 'API key is too long.';
        header('Location: ./');
        exit;
    }

    $_SESSION['cfg'] = [
        'provider' => $provider,
        'base_url' => $baseUrl,
        'model'    => $model,
        // Blank key field = keep the previously saved session key.
        'api_key'  => $apiKey !== '' ? $apiKey : (string) ($_SESSION['cfg']['api_key'] ?? ''),
    ];
    $_SESSION['flash'] = 'Configuration saved for this session.';
    header('Location: ./');
    exit;
}

/* ---- chat proxy ------------------------------------------------------- */
if ($action === 'chat') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonOut(['ok' => false, 'error' => 'Method not allowed.'], 405);
    }
    if (!csrfOk()) {
        jsonOut(['ok' => false, 'error' => 'Invalid CSRF token. Reload the page and retry.'], 403);
    }
    if (!rateLimit('chat', 30, 60)) {
        jsonOut(['ok' => false, 'error' => 'Rate limit: max 30 messages per minute.'], 429);
    }
    if (!function_exists('curl_init')) {
        jsonOut(['ok' => false, 'error' => 'PHP cURL extension is not installed on the server.'], 500);
    }
    if (!$cfg['configured']) {
        jsonOut(['ok' => false, 'error' => 'Not configured. Set provider, base URL, model and API key first.'], 400);
    }
    $err = null;
    if (!validBaseUrl($cfg['base_url'], $err)) {
        jsonOut(['ok' => false, 'error' => $err], 400);
    }

    $raw = file_get_contents('php://input');
    if ($raw === false || strlen($raw) > 200000) {
        jsonOut(['ok' => false, 'error' => 'Request body missing or too large.'], 400);
    }
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        jsonOut(['ok' => false, 'error' => 'Body must be JSON.'], 400);
    }

    // Accept {messages:[...]} or a single {message:"..."}.
    $in = $body['messages'] ?? null;
    if (!is_array($in) && isset($body['message']) && is_string($body['message'])) {
        $in = [['role' => 'user', 'content' => $body['message']]];
    }
    if (!is_array($in) || $in === [] || count($in) > 50) {
        jsonOut(['ok' => false, 'error' => 'Send 1-50 messages.'], 400);
    }

    $messages = [];
    $total    = 0;
    foreach ($in as $m) {
        if (!is_array($m)) {
            jsonOut(['ok' => false, 'error' => 'Each message must be an object.'], 400);
        }
        $role    = (string) ($m['role'] ?? '');
        $content = $m['content'] ?? null;
        if (!in_array($role, ['system', 'user', 'assistant'], true)
            || !is_string($content) || trim($content) === '' || strlen($content) > 16000) {
            jsonOut(['ok' => false, 'error' => 'Invalid message: role must be system/user/assistant, content 1-16000 chars.'], 400);
        }
        $total += strlen($content);
        if ($total > 100000) {
            jsonOut(['ok' => false, 'error' => 'Conversation too long (100k chars max). Clear the chat.'], 400);
        }
        $messages[] = ['role' => $role, 'content' => $content];
    }

    $temperature = $body['temperature'] ?? 0.7;
    if (!is_int($temperature) && !is_float($temperature)) { $temperature = 0.7; }
    $temperature = max(0.0, min(2.0, (float) $temperature));

    $payload = json_encode([
        'model'       => $cfg['model'],
        'messages'    => $messages,
        'temperature' => $temperature,
        'stream'      => false,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($cfg['api_key'] !== '') {
        $headers[] = 'Authorization: Bearer ' . $cfg['api_key'];
    }

    $ch = curl_init($cfg['base_url'] . '/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $resp   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($resp === false) {
        jsonOut(['ok' => false, 'error' => 'Could not reach provider: ' . $curlErr], 502);
    }

    $data = json_decode((string) $resp, true);
    if ($status < 200 || $status >= 300 || !is_array($data)) {
        $msg = 'Provider returned HTTP ' . $status . '.';
        if (is_array($data) && isset($data['error']['message']) && is_string($data['error']['message'])) {
            $upstream = $data['error']['message'];
            if ($cfg['api_key'] !== '') {
                $upstream = str_replace($cfg['api_key'], '[redacted]', $upstream);
            }
            $msg .= ' ' . substr($upstream, 0, 300);
        }
        jsonOut(['ok' => false, 'error' => $msg], $status >= 400 && $status < 600 ? $status : 502);
    }

    $reply = $data['choices'][0]['message']['content'] ?? null;
    if (!is_string($reply) || $reply === '') {
        jsonOut(['ok' => false, 'error' => 'Provider response had no reply text.'], 502);
    }

    jsonOut([
        'ok'       => true,
        'reply'    => $reply,
        'model'    => is_string($data['model'] ?? null) ? $data['model'] : $cfg['model'],
        'provider' => $cfg['provider'],
        'usage'    => is_array($data['usage'] ?? null) ? $data['usage'] : null,
    ]);
}

if ($action !== '') {
    jsonOut(['ok' => false, 'error' => 'Unknown action.'], 404);
}

/* -------------------------------------------------------------------- UI */

$flash = (string) ($_SESSION['flash'] ?? '');
unset($_SESSION['flash']);
$csrf = csrfToken();
$keyHint = $cfg['key_source'] === 'session' ? 'Saved in session — leave blank to keep'
         : ($cfg['key_source'] === 'env' ? 'Set via server environment — leave blank to use it'
         : 'Paste API key (stored in session only)');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>GlowGem — Chat</title>
<meta name="description" content="GlowGem web chat: a single-file PHP agent UI with an OpenAI-compatible provider proxy.">
<meta name="author" content="Pawan Kumar (Its2Pawan)">
<style>
  :root{
    --bg:#050505; --panel:#0a0a0a; --panel2:#0e0e0e;
    --line:#262626; --line2:#333;
    --text:#f5f5f5; --muted:#a3a3a3; --dim:#737373;
    --radius:14px;
    --font:"Avenir Next","Segoe UI",system-ui,-apple-system,sans-serif;
    --mono:ui-monospace,"SF Mono","Cascadia Code",Consolas,monospace;
  }
  *{box-sizing:border-box;margin:0;padding:0}
  html,body{height:100%}
  body{background:var(--bg);color:var(--text);font-family:var(--font);
       font-size:15px;line-height:1.55;-webkit-font-smoothing:antialiased}
  a{color:var(--text)}
  ::selection{background:#f5f5f5;color:#050505}

  .topbar{display:flex;align-items:center;gap:16px;flex-wrap:wrap;
    padding:14px 22px;border-bottom:1px solid var(--line)}
  .brand{display:flex;align-items:center;gap:12px;text-decoration:none}
  .mark{width:34px;height:34px;border:1px solid var(--line2);border-radius:9px;
    display:grid;place-items:center;font-family:var(--mono);font-size:15px;background:var(--panel)}
  .brand b{font-size:17px;letter-spacing:.02em;display:block;line-height:1.15}
  .brand span{font-size:11px;color:var(--dim);letter-spacing:.14em;text-transform:uppercase}
  .topbar .spacer{flex:1}
  .pill{display:inline-flex;align-items:center;gap:8px;border:1px solid var(--line);
    border-radius:999px;padding:6px 12px;font-size:12px;color:var(--muted);
    font-family:var(--mono);background:var(--panel);max-width:100%}
  .dot{width:7px;height:7px;border-radius:50%;background:#525252;flex:none}
  .dot.on{background:#f5f5f5}
  .pill .model{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

  .layout{display:grid;grid-template-columns:340px minmax(0,1fr);
    min-height:calc(100dvh - 63px)}

  /* config column */
  .side{border-right:1px solid var(--line);padding:22px;background:var(--panel)}
  .side h2{font-size:11px;letter-spacing:.18em;text-transform:uppercase;
    color:var(--dim);font-weight:600;margin-bottom:6px}
  .side .lede{color:var(--muted);font-size:13.5px;margin-bottom:20px}
  .field{margin-bottom:14px}
  label{display:block;font-size:12px;color:var(--muted);margin-bottom:6px;
    letter-spacing:.04em}
  input,select,textarea{width:100%;background:var(--bg);color:var(--text);
    border:1px solid var(--line);border-radius:10px;padding:11px 12px;
    font:inherit;font-size:14px;outline:none;transition:border-color .15s}
  input:focus,select:focus,textarea:focus{border-color:#737373}
  input::placeholder,textarea::placeholder{color:#525252}
  .mono{font-family:var(--mono);font-size:13px}
  .hint{font-size:12px;color:var(--dim);margin-top:6px}
  .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;
    min-height:44px;padding:10px 18px;border-radius:10px;border:1px solid var(--line2);
    background:var(--panel2);color:var(--text);font:inherit;font-size:14px;
    cursor:pointer;transition:border-color .15s,background .15s}
  .btn:hover{border-color:#737373}
  .btn.primary{background:#f5f5f5;color:#050505;border-color:#f5f5f5;font-weight:600}
  .btn.primary:hover{background:#d4d4d4}
  .btn:disabled{opacity:.45;cursor:not-allowed}
  .btn.block{width:100%}
  .btn.ghost{background:transparent}
  .row{display:flex;gap:10px}
  .row>*{flex:1}
  .flash{border:1px solid var(--line2);border-radius:10px;padding:11px 13px;
    font-size:13.5px;color:var(--text);background:var(--panel2);margin-bottom:18px}
  .meta{border-top:1px solid var(--line);margin-top:22px;padding-top:16px;
    font-size:12.5px;color:var(--dim);display:grid;gap:7px}
  .meta code{font-family:var(--mono);color:var(--muted);word-break:break-all}

  /* chat column */
  .chat{display:flex;flex-direction:column;min-width:0;min-height:0}
  .chat-head{display:flex;align-items:center;gap:12px;flex-wrap:wrap;
    padding:14px 22px;border-bottom:1px solid var(--line)}
  .chat-head h1{font-size:15px;font-weight:600;letter-spacing:.01em}
  .chat-head p{font-size:12.5px;color:var(--dim)}
  .chat-head .spacer{flex:1}
  .messages{flex:1;overflow-y:auto;padding:26px 22px;display:flex;
    flex-direction:column;gap:18px;min-height:320px}
  .empty{margin:auto;text-align:center;max-width:460px;padding:30px 10px}
  .empty .big{font-size:clamp(26px,4vw,38px);font-weight:650;letter-spacing:-.02em;
    line-height:1.12;margin-bottom:12px}
  .empty p{color:var(--muted);font-size:14px}
  .chips{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin-top:20px}
  .chip{border:1px solid var(--line);background:var(--panel);color:var(--muted);
    border-radius:999px;padding:8px 14px;font:inherit;font-size:13px;cursor:pointer;
    min-height:38px}
  .chip:hover{border-color:#737373;color:var(--text)}
  .msg{display:flex;gap:12px;max-width:820px;width:100%;margin:0 auto}
  .avatar{width:30px;height:30px;flex:none;border:1px solid var(--line2);
    border-radius:8px;display:grid;place-items:center;font-family:var(--mono);
    font-size:11px;color:var(--muted);background:var(--panel)}
  .msg.user .avatar{background:#f5f5f5;color:#050505;border-color:#f5f5f5}
  .bubble{min-width:0;flex:1}
  .who{font-size:11px;letter-spacing:.14em;text-transform:uppercase;color:var(--dim);
    margin-bottom:4px}
  .text{white-space:pre-wrap;word-break:break-word;font-size:14.5px;color:var(--text)}
  .msg.error .text{color:var(--muted);border:1px solid var(--line2);
    border-radius:10px;padding:10px 12px;background:var(--panel)}
  .typing{display:inline-flex;gap:5px;padding:8px 0}
  .typing i{width:6px;height:6px;border-radius:50%;background:#737373;
    animation:blink 1.1s infinite}
  .typing i:nth-child(2){animation-delay:.18s}.typing i:nth-child(3){animation-delay:.36s}
  @keyframes blink{0%,80%,100%{opacity:.25}40%{opacity:1}}

  .composer{border-top:1px solid var(--line);padding:16px 22px 20px;background:var(--panel)}
  .composer-in{max-width:820px;margin:0 auto}
  .composer textarea{resize:none;min-height:52px;max-height:180px;border-radius:12px;
    padding:13px 14px;background:var(--bg)}
  .composer-bar{display:flex;align-items:center;gap:12px;margin-top:10px;flex-wrap:wrap}
  .composer-bar .note{font-size:12px;color:var(--dim)}
  .composer-bar .spacer{flex:1}
  .foot{padding:12px 22px;border-top:1px solid var(--line);font-size:12px;
    color:var(--dim);display:flex;gap:14px;flex-wrap:wrap}
  .foot .spacer{flex:1}
  .foot code{font-family:var(--mono)}

  @media (max-width:900px){
    .layout{grid-template-columns:1fr;min-height:0}
    .side{border-right:none;border-bottom:1px solid var(--line);order:2}
    .chat{order:1;min-height:calc(100dvh - 63px)}
    .messages{padding:20px 16px}
    .composer{padding:14px 16px 18px}
    .topbar,.chat-head{padding-left:16px;padding-right:16px}
  }
  @media (prefers-reduced-motion:reduce){.typing i{animation:none}}
</style>
</head>
<body>

<header class="topbar">
  <a class="brand" href="./" aria-label="GlowGem home">
    <span class="mark" aria-hidden="true">G</span>
    <span><b>GlowGem</b><span>Web Agent</span></span>
  </a>
  <div class="spacer"></div>
  <span class="pill" id="statusPill" title="Server status">
    <span class="dot<?= $cfg['configured'] ? ' on' : '' ?>" id="statusDot"></span>
    <span id="statusText"><?= $cfg['configured'] ? 'Configured' : 'Not configured' ?></span>
    <span class="model"><?= e($cfg['provider']) ?> / <?= e($cfg['model'] !== '' ? $cfg['model'] : 'no model') ?></span>
  </span>
</header>

<div class="layout">

  <aside class="side" aria-label="Provider configuration">
    <h2>Provider</h2>
    <p class="lede">Any OpenAI-compatible endpoint. Settings are kept in your
      server-side session; the API key is never shown back in the page.</p>

    <?php if ($flash !== ''): ?>
      <div class="flash" role="status"><?= e($flash) ?></div>
    <?php endif; ?>

    <form method="post" action="?action=config" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

      <div class="field">
        <label for="provider">Provider</label>
        <select id="provider" name="provider">
          <?php foreach ($PRESETS as $id => $p): ?>
            <option value="<?= e($id) ?>"<?= $cfg['provider'] === $id ? ' selected' : '' ?>
              data-base="<?= e($p['base_url']) ?>" data-model="<?= e($p['model']) ?>">
              <?= e($p['label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="base_url">Base URL</label>
        <input class="mono" id="base_url" name="base_url" type="url" required
               value="<?= e($cfg['base_url']) ?>" placeholder="https://api.example.com/v1"
               spellcheck="false">
        <p class="hint">Chat calls go to <span class="mono">&lt;base_url&gt;/chat/completions</span>.</p>
      </div>

      <div class="field">
        <label for="model">Model</label>
        <input class="mono" id="model" name="model" type="text" required
               value="<?= e($cfg['model']) ?>" placeholder="model-name" spellcheck="false">
      </div>

      <div class="field">
        <label for="api_key">API key</label>
        <input class="mono" id="api_key" name="api_key" type="password"
               value="" placeholder="<?= e($keyHint) ?>"
               autocomplete="new-password" spellcheck="false">
        <p class="hint">Server-side only (session or environment). Never echoed,
          never sent to the browser. Ollama usually needs no key.</p>
      </div>

      <button class="btn primary block" type="submit">Save configuration</button>
    </form>

    <form method="post" action="?action=clear" style="margin-top:10px">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <button class="btn ghost block" type="submit">Clear session config</button>
    </form>

    <div class="meta">
      <span>Provider <code><?= e($cfg['provider']) ?></code></span>
      <span>Model <code><?= e($cfg['model'] !== '' ? $cfg['model'] : '—') ?></code></span>
      <span>Key <code><?= $cfg['key_source'] !== '' ? 'set (' . e($cfg['key_source']) . ')' : 'not set' ?></code></span>
      <span>Health <code>GET ?action=health</code></span>
      <span>Chat <code>POST ?action=chat</code></span>
    </div>
  </aside>

  <main class="chat" aria-label="Chat">
    <div class="chat-head">
      <div>
        <h1>Agent chat</h1>
        <p>History stays in this tab; only messages are sent to your provider.</p>
      </div>
      <div class="spacer"></div>
      <button class="btn ghost" id="clearChat" type="button">Clear chat</button>
    </div>

    <div class="messages" id="messages" aria-live="polite">
      <div class="empty" id="empty">
        <div class="big">Ask GlowGem anything.</div>
        <p><?= $cfg['configured']
              ? 'Provider is configured. Type below to start.'
              : 'Add a provider, model and API key on the left, then type below.' ?></p>
        <div class="chips">
          <button class="chip" type="button">Explain this repo structure</button>
          <button class="chip" type="button">Write a PHP health-check endpoint</button>
          <button class="chip" type="button">Review my code for bugs</button>
        </div>
      </div>
    </div>

    <div class="composer">
      <div class="composer-in">
        <label for="input" style="position:absolute;left:-9999px">Message</label>
        <textarea id="input" rows="2" maxlength="16000"
          placeholder="Message GlowGem…  (Enter to send, Shift+Enter for a new line)"></textarea>
        <div class="composer-bar">
          <span class="note" id="count">0 / 16000</span>
          <span class="note">Rate limit 30/min</span>
          <div class="spacer"></div>
          <button class="btn primary" id="send" type="button">Send</button>
        </div>
      </div>
    </div>
  </main>
</div>

<footer class="foot">
  <span>GlowGem — Pawan Kumar (Its2Pawan) — Vibe Coder</span>
  <div class="spacer"></div>
  <span>Single-file PHP · <code>public/index.php</code></span>
</footer>

<script>
(function () {
  "use strict";
  var CSRF = <?= json_encode($csrf) ?>;
  var history = [];               // [{role, content}] — tab memory only
  var busy = false;

  var box    = document.getElementById("messages");
  var empty  = document.getElementById("empty");
  var input  = document.getElementById("input");
  var send   = document.getElementById("send");
  var count  = document.getElementById("count");

  // Provider preset fills base URL / model (still editable).
  var provider = document.getElementById("provider");
  provider.addEventListener("change", function () {
    var opt = provider.options[provider.selectedIndex];
    if (opt.dataset.base)  document.getElementById("base_url").value = opt.dataset.base;
    if (opt.dataset.model) document.getElementById("model").value = opt.dataset.model;
  });

  function addMsg(role, text, isError) {
    if (empty) { empty.remove(); empty = null; }
    var wrap = document.createElement("div");
    wrap.className = "msg " + role + (isError ? " error" : "");
    var av = document.createElement("div");
    av.className = "avatar";
    av.textContent = role === "user" ? "You" : "G";
    var bubble = document.createElement("div");
    bubble.className = "bubble";
    var who = document.createElement("div");
    who.className = "who";
    who.textContent = role === "user" ? "You" : (isError ? "Error" : "GlowGem");
    var body = document.createElement("div");
    body.className = "text";
    body.textContent = text;              // textContent: no HTML injection
    bubble.appendChild(who);
    bubble.appendChild(body);
    wrap.appendChild(av);
    wrap.appendChild(bubble);
    box.appendChild(wrap);
    box.scrollTop = box.scrollHeight;
    return body;
  }

  function setBusy(on) {
    busy = on;
    send.disabled = on;
    send.textContent = on ? "Sending…" : "Send";
  }

  function submit(text) {
    text = (text || "").trim();
    if (!text || busy) return;
    addMsg("user", text);
    history.push({ role: "user", content: text });
    input.value = "";
    count.textContent = "0 / 16000";
    setBusy(true);

    var body = addMsg("assistant", "");
    body.innerHTML = '<span class="typing"><i></i><i></i><i></i></span>';

    fetch("?action=chat", {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": CSRF },
      body: JSON.stringify({ messages: history.slice(-50) })
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: "Bad server response (HTTP " + r.status + ")." }; });
    }).then(function (data) {
      if (data && data.ok && typeof data.reply === "string") {
        body.textContent = data.reply;
        history.push({ role: "assistant", content: data.reply });
      } else {
        body.parentElement.parentElement.classList.add("error");
        body.parentElement.querySelector(".who").textContent = "Error";
        body.textContent = (data && data.error) ? data.error : "Request failed.";
        history.pop();                    // failed turn: allow clean retry
      }
    }).catch(function () {
      body.parentElement.parentElement.classList.add("error");
      body.parentElement.querySelector(".who").textContent = "Error";
      body.textContent = "Network error. Is the PHP server still running?";
      history.pop();
    }).finally(function () {
      setBusy(false);
      box.scrollTop = box.scrollHeight;
      input.focus();
    });
  }

  send.addEventListener("click", function () { submit(input.value); });
  input.addEventListener("keydown", function (ev) {
    if (ev.key === "Enter" && !ev.shiftKey) { ev.preventDefault(); submit(input.value); }
  });
  input.addEventListener("input", function () {
    count.textContent = input.value.length + " / 16000";
    input.style.height = "auto";
    input.style.height = Math.min(input.scrollHeight, 180) + "px";
  });

  document.getElementById("clearChat").addEventListener("click", function () {
    history = [];
    box.innerHTML = "";
    addMsg("assistant", "Chat cleared. Ask me something new.");
  });
  Array.prototype.forEach.call(document.querySelectorAll(".chip"), function (chip) {
    chip.addEventListener("click", function () { submit(chip.textContent); });
  });

  // Live status from the health endpoint (no key ever leaves the server).
  fetch("?action=health").then(function (r) { return r.json(); }).then(function (h) {
    document.getElementById("statusDot").classList.toggle("on", !!(h && h.configured));
    document.getElementById("statusText").textContent =
      h && h.ok ? (h.configured ? "Configured" : "Not configured") : "Offline";
  }).catch(function () {
    document.getElementById("statusText").textContent = "Offline";
  });
})();
</script>
</body>
</html>
