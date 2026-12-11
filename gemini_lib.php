<?php
// Outils communs aux appels Gemini (Ambiance, plan de scène).
// À inclure après auth.php et settings_db.php.

if (!function_exists('env_value')) {
    function env_value($key, $default = '') {
        $v = getenv($key);
        if ($v !== false && $v !== '') return $v;
        static $env = null;
        if ($env === null) {
            $env = [];
            $f = __DIR__ . '/.env';
            if (is_file($f)) foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
                if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $l, $m)) $env[$m[1]] = trim($m[2], " \t\"'");
            }
        }
        return $env[$key] ?? $default;
    }
}

// Clé du compte (Mon compte), sinon celle du serveur (.env)
if (!function_exists('gemini_key')) {
    function gemini_key() {
        static $k = null;
        return $k ??= (account_setting('gemini_api_key') ?: env_value('GEMINI_API_KEY'));
    }
}

function gemini_model() { return env_value('GEMINI_MODEL', 'gemini-3.8-flash'); }

// JSON du modèle, même entouré de ```json … ``` ou de texte
function gemini_json($s) {
    $s = trim((string)$s);
    $d = json_decode($s, true);
    if (is_array($d)) return $d;
    $i = strpos($s, '{'); $j = strrpos($s, '}');
    return ($i !== false && $j > $i) ? json_decode(substr($s, $i, $j - $i + 1), true) : null;
}

// Appel generateContent avec réponse JSON. $parts : parts Gemini (texte, inline_data…).
// Si le modèle refuse une option (HTTP 400), on retire d'abord le réglage de réflexion, puis le schéma.
function gemini_generate_json($system, array $parts, $schema, $timeout = 30, $temperature = 0.3) {
    $key = gemini_key();
    if ($key === '') throw new Exception('aucune clé (Mon compte → Clé Gemini)');
    $url = rtrim(env_value('GEMINI_URL', 'https://generativelanguage.googleapis.com/v1beta'), '/')
         . '/models/' . rawurlencode(gemini_model()) . ':generateContent';
    $base = ['responseMimeType' => 'application/json', 'temperature' => $temperature, 'maxOutputTokens' => 8192];
    $tries = [
        $base + ['responseJsonSchema' => $schema, 'thinkingConfig' => ['thinkingLevel' => 'low']],
        $base + ['responseJsonSchema' => $schema, 'thinkingConfig' => ['thinkingBudget' => 1024]],
        $base + ['responseJsonSchema' => $schema],
        $base,
    ];
    foreach ($tries as $config) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_POSTFIELDS => json_encode([
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => $parts]],
                'generationConfig' => $config,
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $res = curl_exec($ch);
        if ($res === false) { $e = curl_error($ch); curl_close($ch); throw new Exception($e); }
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode($res, true);
        if ($code !== 400) break;
    }
    if ($code !== 200) throw new Exception("HTTP $code" . (isset($data['error']['message']) ? ' : ' . mb_substr($data['error']['message'], 0, 120) : ''));
    $cand = $data['candidates'][0] ?? [];
    $content = '';
    foreach ($cand['content']['parts'] ?? [] as $part) {
        if (empty($part['thought'])) $content .= $part['text'] ?? '';
    }
    $d = gemini_json($content);
    if (!is_array($d)) {
        $why = $cand['finishReason'] ?? ($data['promptFeedback']['blockReason'] ?? 'vide');
        throw new Exception('réponse illisible (' . ($why === 'MAX_TOKENS' ? 'coupée' : $why) . ')');
    }
    return $d;
}
