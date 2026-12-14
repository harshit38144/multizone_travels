<?php
/**
 * AI configuration for CRM features (itinerary suggest, etc.).
 *
 * Option 1 — create ai_config.local.php in this folder:
 *   <?php return ['gemini_api_key' => 'YOUR_KEY_HERE'];
 *
 * Option 2 — set environment variable CRM_GEMINI_API_KEY
 *
 * Get a free key: https://aistudio.google.com/apikey
 */

function crmAiGeminiApiKey(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $cached = '';
    $cfg = crmAiSettings();
    if (!empty($cfg['gemini_api_key'])) {
        $cached = trim((string) $cfg['gemini_api_key']);
    }

    if ($cached === '') {
        $env = getenv('CRM_GEMINI_API_KEY');
        if ($env !== false && $env !== '') {
            $cached = trim((string) $env);
        }
    }

    return $cached;
}

function crmAiSettings(): array
{
    static $settings = null;
    if ($settings !== null) {
        return $settings;
    }

    $settings = [
        'gemini_api_key' => '',
        'use_gemini_ai' => false,
        'instant_mode' => true,
    ];

    $localFile = __DIR__ . '/ai_config.local.php';
    if (is_file($localFile)) {
        $cfg = include $localFile;
        if (is_array($cfg)) {
            $settings = array_merge($settings, $cfg);
        }
    }

    $settings['use_gemini_ai'] = !empty($settings['use_gemini_ai']);
    $settings['instant_mode'] = array_key_exists('instant_mode', $settings)
        ? !empty($settings['instant_mode'])
        : !$settings['use_gemini_ai'];

    return $settings;
}

function crmAiUseGemini(): bool
{
    $cfg = crmAiSettings();
    return !empty($cfg['use_gemini_ai']) && crmAiGeminiApiKey() !== '';
}

function crmAiJsonResponse(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Preferred Gemini models (tried in order on overload / unavailability).
 * Keep IDs aligned with current Google AI Studio availability for new API keys.
 *
 * @return list<string>
 */
function crmAiGeminiModels(): array
{
    // Prefer the most reliable free-tier lite model first; keep fuller flash as fallbacks.
    return [
        'gemini-3.5-flash-lite',
        'gemini-3.1-flash-lite',
        'gemini-3.8-flash',
        'gemini-3.5-flash',
        'gemini-flash-latest',
    ];
}

/**
 * Short model queue for full itinerary generation (speed over exhaustive fallback).
 *
 * @return list<string>
 */
function crmAiGeminiItineraryModels(): array
{
    return [
        'gemini-3.5-flash-lite',
        'gemini-3.1-flash-lite',
    ];
}

/**
 * Multimodal / document models (prefer working lite, then fuller flash with retry).
 *
 * @return list<string>
 */
function crmAiGeminiDocumentModels(): array
{
    return [
        'gemini-3.5-flash-lite',
        'gemini-3.1-flash-lite',
        'gemini-3.8-flash',
        'gemini-3.5-flash',
    ];
}

/**
 * True only for real overload / rate-limit responses (not model-not-found).
 */
function crmAiIsBusyOverloadError(string $error): bool
{
    $error = strtolower($error);
    $needles = [
        'high demand',
        'try again later',
        'temporarily',
        'overloaded',
        'resource exhausted',
        'rate limit',
        'rate-limit',
        'quota',
        '429',
        '503',
    ];
    // Model retirement / not-found must NOT be treated as "busy".
    if (strpos($error, 'no longer available') !== false
        || strpos($error, 'not found') !== false
        || strpos($error, 'update your code') !== false
    ) {
        return false;
    }
    foreach ($needles as $needle) {
        if (strpos($error, $needle) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * Lightweight AI debug logger (response times / errors).
 */
function crmAiLog(string $event, array $context = []): void
{
    $line = '[crm-ai] ' . $event;
    if ($context) {
        $encoded = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($encoded) && $encoded !== '') {
            $line .= ' ' . $encoded;
        }
    }
    error_log($line);
}

function crmAiIsTransientGeminiError(string $error): bool
{
    $error = strtolower($error);
    $needles = [
        'high demand',
        'try again later',
        'temporarily',
        'unavailable',
        'overloaded',
        'resource exhausted',
        'rate limit',
        'rate-limit',
        'quota',
        '503',
        '429',
        'no longer available',
        'not found',
    ];
    foreach ($needles as $needle) {
        if (strpos($error, $needle) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * POST JSON to a URL. Uses cURL when available; otherwise file_get_contents
 * (needed on some XAMPP Apache builds where ext-curl fails to load).
 *
 * @param array<int, string> $headers
 * @return array{ok:bool, raw:?string, http_code:int, error:string}
 */
function crmAiHttpPostJson(string $url, string $body, array $headers, int $timeoutSeconds = 12): array
{
    $timeoutSeconds = max(5, $timeoutSeconds);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_TIMEOUT => $timeoutSeconds,
        ]);
        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'raw' => null, 'http_code' => $httpCode, 'error' => ($curlErr ?: 'cURL request failed.')];
        }

        return ['ok' => true, 'raw' => (string) $raw, 'http_code' => $httpCode, 'error' => ''];
    }

    if (!ini_get('allow_url_fopen')) {
        return [
            'ok' => false,
            'raw' => null,
            'http_code' => 0,
            'error' => 'PHP cURL extension is missing and allow_url_fopen is off. Enable extension=curl in php.ini and restart Apache.',
        ];
    }

    $headerLines = '';
    foreach ($headers as $h) {
        $headerLines .= $h . "\r\n";
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => $headerLines,
            'content' => $body,
            'timeout' => $timeoutSeconds,
            'ignore_errors' => true,
        ],
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
        ],
    ]);

    $raw = @file_get_contents($url, false, $ctx);
    $httpCode = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $line) {
            if (preg_match('/^HTTP\/\S+\s+(\d+)/', (string) $line, $m)) {
                $httpCode = (int) $m[1];
                break;
            }
        }
    }

    if ($raw === false) {
        return [
            'ok' => false,
            'raw' => null,
            'http_code' => $httpCode,
            'error' => 'HTTP request failed (cURL unavailable; file_get_contents fallback failed). Enable extension=curl in php.ini and restart Apache.',
        ];
    }

    return ['ok' => true, 'raw' => (string) $raw, 'http_code' => $httpCode, 'error' => ''];
}

/**
 * Single-model request (no fallbacks).
 *
 * @param array<string, mixed> $generationConfig
 */
function crmAiCallGeminiOnce(string $prompt, string $model, int $timeoutSeconds = 12, array $generationConfig = []): array
{
    $apiKey = crmAiGeminiApiKey();
    if ($apiKey === '') {
        return ['ok' => false, 'error' => 'Gemini API key is not configured.'];
    }

    $genConfig = array_merge([
        'temperature' => 0.65,
        'responseMimeType' => 'application/json',
    ], $generationConfig);

    // Prefer header auth (works for classic AIza… keys and newer AI Studio keys).
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';
    $body = json_encode([
        'contents' => [
            ['parts' => [['text' => $prompt]]],
        ],
        'generationConfig' => $genConfig,
    ], JSON_UNESCAPED_UNICODE);

    $started = microtime(true);
    $transport = crmAiHttpPostJson(
        $url,
        $body,
        [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey,
        ],
        $timeoutSeconds
    );
    $raw = $transport['raw'];
    $httpCode = (int) ($transport['http_code'] ?? 0);
    $transportErr = (string) ($transport['error'] ?? '');

    // Fallback: retry with ?key= only when auth clearly failed (avoid doubling every request).
    if ($raw === null || $httpCode === 401 || $httpCode === 403) {
        $urlQs = $url . '?key=' . urlencode($apiKey);
        $transport = crmAiHttpPostJson(
            $urlQs,
            $body,
            ['Content-Type: application/json'],
            $timeoutSeconds
        );
        $raw = $transport['raw'];
        $httpCode = (int) ($transport['http_code'] ?? 0);
        $transportErr = (string) ($transport['error'] ?? $transportErr);
    }

    $elapsedMs = (int) round((microtime(true) - $started) * 1000);

    if ($raw === null || $httpCode !== 200) {
        $msg = $transportErr !== '' ? $transportErr : ('Gemini request failed (HTTP ' . $httpCode . ')');
        if ($raw) {
            $errData = json_decode($raw, true);
            if (!empty($errData['error']['message'])) {
                $msg = (string) $errData['error']['message'];
            }
        }
        crmAiLog('gemini_once_fail', [
            'model' => $model,
            'http_code' => $httpCode,
            'ms' => $elapsedMs,
            'error' => $msg,
        ]);
        return ['ok' => false, 'error' => $msg, 'http_code' => $httpCode, 'elapsed_ms' => $elapsedMs];
    }

    $data = json_decode($raw, true);
    $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if ($text === '') {
        crmAiLog('gemini_once_empty', ['model' => $model, 'ms' => $elapsedMs]);
        return ['ok' => false, 'error' => 'Empty response from AI.', 'elapsed_ms' => $elapsedMs];
    }

    $parsed = json_decode($text, true);
    if (!is_array($parsed)) {
        // Some responses wrap JSON in fences or prose — extract first object/array.
        if (preg_match('/\{[\s\S]*\}|\[[\s\S]*\]/', $text, $m)) {
            $parsed = json_decode($m[0], true);
        }
    }
    if (!is_array($parsed)) {
        crmAiLog('gemini_once_parse_fail', ['model' => $model, 'ms' => $elapsedMs]);
        return ['ok' => false, 'error' => 'Could not parse AI response.', 'elapsed_ms' => $elapsedMs];
    }

    crmAiLog('gemini_once_ok', ['model' => $model, 'ms' => $elapsedMs]);
    return ['ok' => true, 'data' => $parsed, 'model' => $model, 'elapsed_ms' => $elapsedMs];
}

/**
 * Call Gemini with automatic model fallbacks + short retries on overload.
 *
 * @param list<string>|null $models
 * @param array<string, mixed> $options max_attempts_per_model, sleep_us, generation_config
 */
function crmAiCallGemini(string $prompt, string $model = 'gemini-3.5-flash-lite', int $timeoutSeconds = 12, ?array $models = null, array $options = []): array
{
    $queue = [];
    if (is_array($models) && $models) {
        foreach ($models as $m) {
            $m = trim((string) $m);
            if ($m !== '') {
                $queue[] = $m;
            }
        }
    } else {
        $queue = crmAiGeminiModels();
        $preferred = trim($model);
        if ($preferred !== '') {
            array_unshift($queue, $preferred);
        }
    }

    $seen = [];
    $unique = [];
    foreach ($queue as $m) {
        if (isset($seen[$m])) {
            continue;
        }
        $seen[$m] = true;
        $unique[] = $m;
    }

    $maxAttempts = max(1, (int) ($options['max_attempts_per_model'] ?? 2));
    $sleepUs = max(0, (int) ($options['sleep_us'] ?? 450000));
    $generationConfig = is_array($options['generation_config'] ?? null)
        ? $options['generation_config']
        : [];

    $lastError = 'Gemini request failed.';
    $totalMs = 0;
    foreach ($unique as $tryModel) {
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $result = crmAiCallGeminiOnce($prompt, $tryModel, $timeoutSeconds, $generationConfig);
            $totalMs += (int) ($result['elapsed_ms'] ?? 0);
            if (!empty($result['ok'])) {
                $result['elapsed_ms'] = $totalMs;
                return $result;
            }
            $lastError = (string) ($result['error'] ?? $lastError);
            $httpCode = (int) ($result['http_code'] ?? 0);
            $transient = crmAiIsTransientGeminiError($lastError)
                || in_array($httpCode, [429, 503, 404], true);
            if (!$transient) {
                // Auth / hard failure — no point hopping models forever.
                if (in_array($httpCode, [401, 403], true)) {
                    return ['ok' => false, 'error' => $lastError, 'elapsed_ms' => $totalMs];
                }
                break;
            }
            // Only sleep on rate-limit/overload — skip delay for model-not-found.
            if ($attempt < $maxAttempts && in_array($httpCode, [429, 503], true) && $sleepUs > 0) {
                usleep($sleepUs);
            }
        }
    }

    return ['ok' => false, 'error' => $lastError, 'elapsed_ms' => $totalMs];
}

/**
 * Fast Gemini call for full itinerary: lite models, one attempt each, capped output.
 *
 * @param list<string>|null $models
 */
function crmAiCallGeminiItinerary(string $prompt, int $totalDays = 5, int $timeoutSeconds = 20, ?array $models = null): array
{
    $totalDays = max(1, min(21, $totalDays));
    // ~120–180 tokens/day for a 40–45 word HTML description + title.
    $maxTokens = min(4096, max(900, $totalDays * 180));

    return crmAiCallGemini(
        $prompt,
        'gemini-3.5-flash-lite',
        $timeoutSeconds,
        $models ?: crmAiGeminiItineraryModels(),
        [
            'max_attempts_per_model' => 1,
            'sleep_us' => 0,
            'generation_config' => [
                'temperature' => 0.4,
                'maxOutputTokens' => $maxTokens,
                'responseMimeType' => 'application/json',
            ],
        ]
    );
}

/**
 * Shared itinerary-day writing rules for AI Suggest and document extract/rephrase.
 */
function crmAiItineraryParagraphRules(): string
{
    return 'Each day description must be ONE plain paragraph of 60–65 words in simple, clear, professional language. '
        . 'No bullet points, numbered lists, subheadings, or extra formatting besides optional <strong> on key place names. '
        . 'Preserve essential transfers, sightseeing, meals, and overnight stay details. '
        . 'Do not invent unverified facts, prices, or hotel brand names. Keep a consistent style across days.';
}

/**
 * Join activity lines into a single customer-facing paragraph.
 *
 * @param list<string> $lines
 */
function crmAiLinesToParagraphHtml(array $lines, bool $escape = true): string
{
    $sentences = [];
    foreach ($lines as $line) {
        $line = trim(preg_replace('/\s+/', ' ', (string) $line) ?? '');
        if ($line === '') {
            continue;
        }
        if ($escape) {
            $line = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
        }
        $plain = trim(html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($plain === '') {
            continue;
        }
        if (!preg_match('/[.!?]$/u', $plain)) {
            $line .= '.';
        }
        $sentences[] = $line;
    }
    if (!$sentences) {
        return '';
    }

    return '<p>' . implode(' ', $sentences) . '</p>';
}

/**
 * Soft-cap a paragraph near 65 words without cutting mid-sentence when possible.
 */
function crmAiTrimParagraphWordCount(string $html, int $maxWords = 70): string
{
    $inner = trim(strip_tags($html, '<strong><em><b><i>'));
    $inner = trim(preg_replace('/\s+/', ' ', $inner) ?? $inner);
    if ($inner === '') {
        return '';
    }

    $plain = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $words = preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($words) <= $maxWords) {
        return '<p>' . $inner . '</p>';
    }

    // Over limit: trim on plain text so inline tags are never split mid-attribute.
    $slice = array_slice($words, 0, $maxWords);
    $trimmed = implode(' ', $slice);
    if (preg_match('/^(.*[.!?])\s+\S*$/u', $trimmed, $m) && str_word_count($m[1]) >= 45) {
        $trimmed = $m[1];
    } else {
        $trimmed = rtrim($trimmed, '.,;:') . '.';
    }

    return '<p>' . htmlspecialchars($trimmed, ENT_QUOTES, 'UTF-8') . '</p>';
}

/**
 * Normalize any AI/instant description into a single paragraph (no lists/headings).
 */
function crmAiNormalizeItineraryDescriptionHtml(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    // Markdown bold leftovers → strong.
    $html = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $html) ?? $html;

    // Convert list items into paragraph sentences.
    if (preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $html, $m) && !empty($m[1])) {
        $parts = [];
        foreach ($m[1] as $li) {
            $part = trim(strip_tags((string) $li, '<strong><em><b><i>'));
            $part = trim(preg_replace('/\s+/', ' ', $part) ?? $part);
            if ($part !== '') {
                $parts[] = $part;
            }
        }
        if ($parts) {
            return crmAiTrimParagraphWordCount(crmAiLinesToParagraphHtml($parts, false));
        }
    }

    // Strip disallowed structure; keep light inline emphasis only.
    $html = strip_tags($html, '<p><br><strong><em><b><i>');
    $html = preg_replace('/<\s*br\s*\/?\s*>/i', ' ', $html) ?? $html;
    $html = preg_replace('/<\/\s*p\s*>/i', ' ', $html) ?? $html;
    $html = preg_replace('/<\s*p\b[^>]*>/i', ' ', $html) ?? $html;
    $html = trim(preg_replace('/\s+/', ' ', $html) ?? $html);
    if ($html === '') {
        return '';
    }

    return crmAiTrimParagraphWordCount('<p>' . $html . '</p>');
}

function crmAiSanitizeItineraryHtml(string $html): string
{
    return crmAiNormalizeItineraryDescriptionHtml($html);
}

/**
 * Keep full-itinerary descriptions as HTML paragraphs, with bold place names
 * and a 40–45 word cap across the day.
 */
function crmAiNormalizeFullItineraryDescriptionHtml(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    $html = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $html) ?? $html;
    $html = preg_replace('/__([^_]+)__/', '<strong>$1</strong>', $html) ?? $html;
    $html = preg_replace('/<\s*b\b[^>]*>/i', '<strong>', $html) ?? $html;
    $html = preg_replace('/<\s*\/\s*b\s*>/i', '</strong>', $html) ?? $html;
    $html = preg_replace('/<strong>\s*<\/strong>/i', '', $html) ?? $html;

    if (preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $html, $listMatch) && !empty($listMatch[1])) {
        $items = [];
        foreach ($listMatch[1] as $li) {
            $part = trim(strip_tags((string) $li, '<strong><em><b><i>'));
            $part = trim(preg_replace('/\s+/', ' ', $part) ?? $part);
            if ($part !== '') {
                $items[] = $part;
            }
        }
        if ($items) {
            $html = count($items) > 1
                ? '<p>' . implode('</p><p>', array_slice($items, 0, 2)) . '</p>'
                : '<p>' . $items[0] . '</p>';
        }
    }

    $html = strip_tags($html, '<p><br><strong><em><b><i>');
    $html = preg_replace('/<\s*br\s*\/?\s*>\s*<\s*br\s*\/?\s*>/i', '</p><p>', $html) ?? $html;
    $html = preg_replace('/<\s*br\s*\/?\s*>/i', ' ', $html) ?? $html;

    $paragraphs = [];
    if (preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', $html, $paraMatch) && !empty($paraMatch[1])) {
        foreach ($paraMatch[1] as $para) {
            $paragraphs[] = (string) $para;
        }
    } else {
        $paragraphs[] = $html;
    }

    $clean = [];
    foreach ($paragraphs as $para) {
        $para = trim(preg_replace('/\s+/', ' ', $para) ?? $para);
        $plain = trim(html_entity_decode(strip_tags($para), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($plain === '') {
            continue;
        }
        $clean[] = $para;
        if (count($clean) >= 2) {
            break;
        }
    }
    if (!$clean) {
        return '';
    }

    return crmAiTrimFullItineraryParagraphs($clean, 45);
}

/**
 * @param list<string> $paragraphs
 */
function crmAiTrimFullItineraryParagraphs(array $paragraphs, int $maxWords = 45): string
{
    $maxWords = max(1, $maxWords);
    $parts = [];
    foreach ($paragraphs as $para) {
        $plain = trim(html_entity_decode(strip_tags((string) $para), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $words = preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $parts[] = [
            'html' => (string) $para,
            'plain' => $plain,
            'words' => $words,
        ];
    }

    $total = 0;
    foreach ($parts as $part) {
        $total += count($part['words']);
    }

    if ($total > $maxWords) {
        $guard = 0;
        while ($total > $maxWords && $guard < 80) {
            $guard++;
            $longest = 0;
            foreach ($parts as $idx => $part) {
                if (count($part['words']) > count($parts[$longest]['words'])) {
                    $longest = $idx;
                }
            }
            if (count($parts[$longest]['words']) <= 8) {
                break;
            }
            array_pop($parts[$longest]['words']);
            $parts[$longest]['plain'] = rtrim(implode(' ', $parts[$longest]['words']), '.,;:');
            if ($parts[$longest]['plain'] !== '' && !preg_match('/[.!?]$/u', $parts[$longest]['plain'])) {
                $parts[$longest]['plain'] .= '.';
            }
            $keptPhrases = [];
            if (preg_match_all('/<strong>(.*?)<\/strong>/i', (string) $parts[$longest]['html'], $strongMatch)) {
                $keptPhrases = $strongMatch[1];
            }
            $parts[$longest]['html'] = crmAiBoldItineraryPhrases($parts[$longest]['plain'], $keptPhrases);
            $total--;
        }
    }

    $html = '';
    foreach ($parts as $part) {
        $inner = trim((string) $part['html']);
        if ($inner === '') {
            continue;
        }
        $html .= '<p>' . $inner . '</p>';
    }

    return $html;
}

function crmAiBoldItineraryPhrases(string $text, array $phrases): string
{
    $safe = htmlspecialchars(trim($text), ENT_QUOTES, 'UTF-8');
    $phrases = array_values(array_unique(array_filter(array_map(static function ($phrase) {
        $phrase = trim(preg_replace('/\s+/', ' ', (string) $phrase) ?? '');
        return strlen($phrase) >= 3 ? $phrase : '';
    }, $phrases))));
    usort($phrases, static function ($a, $b) {
        return strlen($b) <=> strlen($a);
    });
    foreach ($phrases as $phrase) {
        $quoted = preg_quote(htmlspecialchars($phrase, ENT_QUOTES, 'UTF-8'), '/');
        $safe = preg_replace('/(?<![\w>])(' . $quoted . ')(?![\w<])/iu', '<strong>$1</strong>', $safe) ?? $safe;
    }

    return $safe;
}

/**
 * Detect itinerary length from pasted or extracted day-wise content.
 * Explicit day numbers and "N days" win over the quotation's current nights.
 */
function crmAiDetectItineraryDayCount(string $text): int
{
    $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
    if ($text === '') {
        return 0;
    }

    $maxDay = 0;
    if (preg_match_all('/\b(?:day|d)\s*0*(\d{1,2})\b/i', $text, $dayMatch)) {
        foreach ($dayMatch[1] as $dayNo) {
            $maxDay = max($maxDay, (int) $dayNo);
        }
    }

    $explicitDays = 0;
    if (preg_match('/\b(\d{1,2})\s*(?:days?|d)\b/i', $text, $daysMatch)) {
        $explicitDays = (int) $daysMatch[1];
    } elseif (preg_match('/\b(\d{1,2})\s*nights?\b/i', $text, $nightsMatch)) {
        $explicitDays = ((int) $nightsMatch[1]) + 1;
    }

    $count = max($maxDay, $explicitDays);
    if ($count < 1) {
        return 0;
    }

    return min(21, $count);
}

function crmAiHeadingFromDayBlock(string $block, string $fallback): string
{
    $lines = preg_split('/\r\n|\n|\r/', $block) ?: [];
    $line = '';
    foreach ($lines as $candidate) {
        $candidate = trim((string) $candidate);
        if ($candidate !== '') {
            $line = $candidate;
            break;
        }
    }
    $line = preg_replace('/^[|:\-\s]+/', '', $line) ?? $line;
    $line = preg_replace('/^\d{1,2}\s+[A-Za-z]{3,9}(?:\s+\d{2,4})?\s*[|:\-–—]\s*/u', '', $line) ?? $line;
    $line = trim($line, " \t|:-–—");
    if ($line === '') {
        return $fallback;
    }
    if (function_exists('mb_strtoupper') && $line === mb_strtoupper($line, 'UTF-8') && preg_match('/\p{L}/u', $line)) {
        $line = mb_convert_case(mb_strtolower($line, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }
    if (strlen($line) > 55) {
        $cut = substr($line, 0, 55);
        $space = strrpos($cut, ' ');
        $line = rtrim($space !== false ? substr($cut, 0, $space) : $cut, '.,;:|-');
    }

    return $line !== '' ? $line : $fallback;
}

/**
 * @return list<string>
 */
function crmAiSplitItineraryNotesByDay(string $notes, int $totalDays): array
{
    $notes = trim($notes);
    $buckets = array_fill(0, max(1, $totalDays), '');
    if ($notes === '' || $totalDays < 1) {
        return $buckets;
    }

    if (!preg_match_all('/(?:^|\n)\s*(?:day|d)\s*0*(\d{1,2})\b[^\n]*/i', $notes, $matches, PREG_OFFSET_CAPTURE)) {
        return $buckets;
    }

    $hits = [];
    foreach ($matches[0] as $idx => $match) {
        $dayNo = (int) ($matches[1][$idx][0] ?? 0);
        if ($dayNo < 1 || $dayNo > $totalDays) {
            continue;
        }
        $hits[] = [
            'day' => $dayNo,
            'offset' => (int) $match[1],
        ];
    }
    if (count($hits) < 1) {
        return $buckets;
    }

    usort($hits, static function ($a, $b) {
        return $a['offset'] <=> $b['offset'];
    });

    $count = count($hits);
    for ($i = 0; $i < $count; $i++) {
        $start = $hits[$i]['offset'];
        $end = ($i + 1 < $count) ? $hits[$i + 1]['offset'] : strlen($notes);
        $chunk = trim(substr($notes, $start, max(0, $end - $start)));
        $chunk = trim(preg_replace('/^\s*(?:day|d)\s*0*' . $hits[$i]['day'] . '\b[:.\-\s]*/i', '', $chunk) ?? $chunk);
        if ($chunk !== '') {
            $buckets[$hits[$i]['day'] - 1] = $chunk;
        }
    }

    return $buckets;
}

/**
 * @param list<string> $dayHeadings
 * @return list<array{title:string,description:string,image:string}>
 */
function crmAiItineraryFromUserNotes(string $destination, int $totalDays, string $notes, array $dayHeadings): array
{
    $destShort = trim(explode(',', $destination)[0]);
    if ($destShort === '') {
        $destShort = $destination !== '' ? $destination : 'the destination';
    }
    $byDay = crmAiSplitItineraryNotesByDay($notes, $totalDays);
    $hasDayBlocks = false;
    foreach ($byDay as $block) {
        if (trim((string) $block) !== '') {
            $hasDayBlocks = true;
            break;
        }
    }

    $days = [];
    for ($i = 0; $i < $totalDays; $i++) {
        $heading = trim((string) ($dayHeadings[$i] ?? ''));
        $source = trim((string) ($byDay[$i] ?? ''));
        if ($source === '' && !$hasDayBlocks) {
            $source = trim($notes);
        }
        if ($source === '') {
            $source = $heading !== '' ? $heading : ('Leisure time in ' . $destShort);
        }

        $chunks = preg_split('/(?:\r\n|\n|\r)+|(?<=[.!?])\s+(?=[A-Z])/', $source) ?: [];
        $chunks = array_values(array_filter(array_map(static function ($chunk) {
            return trim(preg_replace('/\s+/', ' ', (string) $chunk) ?? '');
        }, $chunks), static function ($chunk) {
            return $chunk !== '';
        }));
        if (!$chunks) {
            $chunks = [$source];
        }
        if (count($chunks) > 2) {
            $chunks = [implode(' ', array_slice($chunks, 0, (int) ceil(count($chunks) / 2))), implode(' ', array_slice($chunks, (int) ceil(count($chunks) / 2)))];
        }

        $phrases = [];
        if (preg_match_all('/\b([A-Z][\p{L}\']+(?:\s+[A-Z][\p{L}\']+){0,4})\b/u', $heading . ' ' . $source, $nameMatch)) {
            $phrases = $nameMatch[1];
        }
        $paragraphs = [];
        foreach ($chunks as $chunk) {
            $paragraphs[] = crmAiBoldItineraryPhrases($chunk, $phrases);
        }

        $title = $heading;
        if ($title === '') {
            $fallback = $i === 0 ? ('Arrival in ' . $destShort) : (($i === $totalDays - 1 && $totalDays > 1) ? ('Departure from ' . $destShort) : ('Day ' . ($i + 1) . ' in ' . $destShort));
            $title = $hasDayBlocks ? crmAiHeadingFromDayBlock($source, $fallback) : $fallback;
        }

        $days[] = [
            'title' => $title,
            'description' => crmAiNormalizeFullItineraryDescriptionHtml(implode('', array_map(static function ($para) {
                return '<p>' . $para . '</p>';
            }, $paragraphs))),
            'image' => '',
        ];
    }

    return $days;
}

function crmAiNormalizeItineraryDays(array $days, int $expectedDays, bool $preserveImages = false, bool $richDescriptions = false): array
{
    $out = [];
    foreach ($days as $i => $day) {
        if (!is_array($day)) {
            continue;
        }
        $title = trim((string) ($day['title'] ?? ''));
        $rawDesc = (string) ($day['description'] ?? '');
        $desc = $richDescriptions
            ? crmAiNormalizeFullItineraryDescriptionHtml($rawDesc)
            : crmAiNormalizeItineraryDescriptionHtml($rawDesc);
        if ($title === '' && $desc === '') {
            continue;
        }
        $image = '';
        if ($preserveImages) {
            $image = trim((string) ($day['image'] ?? ''));
        }
        $out[] = [
            'title' => $title !== '' ? $title : ('Day ' . (count($out) + 1)),
            'description' => $desc,
            'image' => $image,
        ];
        if (count($out) >= $expectedDays) {
            break;
        }
    }

    while (count($out) < $expectedDays) {
        $n = count($out) + 1;
        $out[] = [
            'title' => 'Day ' . $n,
            'description' => crmAiLinesToParagraphHtml([
                'Enjoy free time and leisure at the destination',
                'Explore nearby attractions at your own pace',
                'Overnight stay as per the package plan',
            ]),
            'image' => '',
        ];
    }

    return $out;
}

/**
 * @param list<string> $dayHeadings Optional fixed titles from the AI Suggest modal.
 */
function crmAiBuildItineraryPrompt(
    string $destination,
    int $totalDays,
    int $nights,
    int $adults,
    int $children,
    string $startDate,
    string $notes,
    string $contextBrief = '',
    array $dayHeadings = []
): string {
    $travelers = $adults . 'A' . ($children > 0 ? ('/' . $children . 'C') : '');
    $notes = trim(str_replace(["\r\n", "\r"], "\n", $notes));
    $notes = preg_replace("/[ \t]+/", ' ', $notes) ?? $notes;
    $notes = preg_replace("/\n{3,}/", "\n\n", $notes) ?? $notes;
    if (strlen($notes) > 12000) {
        $cut = substr($notes, 0, 12000);
        $breakAt = strrpos($cut, "\n");
        $notes = ($breakAt !== false && $breakAt > 8000 ? substr($cut, 0, $breakAt) : $cut) . "\n…";
    }
    $contextBrief = trim($contextBrief);
    if (strlen($contextBrief) > 1600) {
        $contextBrief = substr($contextBrief, 0, 1600) . '…';
    }

    // Compact prompt = lower latency / fewer output tokens.
    $prompt = "Travel agency itinerary writer. Return ONLY JSON.\n";
    $prompt .= "Dest: {$destination} | {$totalDays}D/{$nights}N | Pax: {$travelers}";
    if ($startDate !== '') {
        $prompt .= " | Start: {$startDate}";
    }
    $prompt .= "\n";
    if ($contextBrief !== '') {
        $prompt .= "Context: {$contextBrief}\n";
    }
    $hasNotes = $notes !== '';
    if ($hasNotes) {
        $prompt .= "EXTRA INSTRUCTIONS (primary itinerary source — read every line, do not ignore):\n{$notes}\n";
        $prompt .= "Use these instructions as the main reference. Preserve meaning, activity order, and important details. "
            . "If the instructions contain day-wise content (Day 1, Day 2, dated blocks, or separate sightseeing lists), map each block to that same day. "
            . "Do not move activities to another day and do not invent unrelated sightseeing.\n";
    }

    $hasHeadings = false;
    $missingHeadings = false;
    foreach ($dayHeadings as $heading) {
        if (trim((string) $heading) !== '') {
            $hasHeadings = true;
        } else {
            $missingHeadings = true;
        }
    }
    if ($hasHeadings || $missingHeadings) {
        $prompt .= "Day headings are optional. A provided heading must be used EXACTLY as that day's title. An empty heading must be replaced with a short suitable title.\n";
        for ($i = 0; $i < $totalDays; $i++) {
            $heading = trim((string) ($dayHeadings[$i] ?? ''));
            if ($heading !== '' && strlen($heading) > 80) {
                $heading = substr($heading, 0, 80) . '…';
            }
            if ($heading !== '') {
                $prompt .= 'Day ' . ($i + 1) . ' heading (keep exactly): ' . $heading . "\n";
            } else {
                $prompt .= 'Day ' . ($i + 1) . " heading: empty — generate a suitable title"
                    . ($hasNotes ? ' from that day\'s extra-instruction content' : ' from destination, duration, flights, hotels, and context')
                    . ".\n";
            }
        }
    }
    $prompt .= "Schema: {\"days\":[{\"title\":\"day title\",\"description\":\"<p>...</p>\"}]}\n";
    $prompt .= "Rules: exactly {$totalDays} days; titles under 55 characters; descriptions unique and relevant to {$destination}; no prices/brand hotels; no duplicate activities.\n";
    if ($hasNotes) {
        $prompt .= "The extra instructions define the itinerary duration. Generate exactly {$totalDays} days. Do not keep the quotation's previous day count if the instructions contain a different number of days.\n";
    }
    if (!$hasHeadings && !$hasNotes) {
        $prompt .= "No headings or extra instructions were provided. Build a complete itinerary from the destination, {$totalDays}-day duration, passenger count, flights, hotels, and quotation context. Day 1 is arrival and check-in. The last day is checkout and departure. Middle days use distinct sightseeing for {$destination}.\n";
    } elseif ($hasNotes && $missingHeadings) {
        $prompt .= "Where a heading is empty, extract the day title from the matching extra-instruction block, including lines such as DAY 01 | date – title. Keep activities from that same day block.\n";
    } elseif ($hasHeadings && !$hasNotes) {
        $prompt .= "Write each day's description from its heading, destination, duration, flights, hotels, and context.\n";
    } elseif ($hasNotes) {
        $prompt .= "Write each day from its heading when provided, and from the matching extra-instruction content for that day.\n";
    }
    $prompt .= "Writing rules: each day description must total 40-45 words across the whole day. "
        . "Use professional, natural, engaging travel language. "
        . "Wrap every sightseeing place, tourist attraction, and activity name in <strong> tags. Never output Markdown such as **bold**. "
        . "If a day has two activities, write two separate <p> paragraphs in the same description, one activity per paragraph, and keep the combined word count at 40-45. "
        . "If a day has one activity, use one <p> paragraph. "
        . "Preserve the original meaning, activity sequence, and important information. "
        . "No bullet points, numbered lists, subheadings, repetitive wording, or unnecessary introductions. "
        . "Do not add unsupported sightseeing. Do not invent prices or hotel brand names.\n";

    return $prompt;
}

/**
 * Force itinerary day titles to the user-provided headings (preserve exactly).
 *
 * @param list<array<string,mixed>> $itinerary
 * @param list<string> $dayHeadings
 * @return list<array<string,mixed>>
 */
function crmAiApplyDayHeadings(array $itinerary, array $dayHeadings): array
{
    if ($dayHeadings === []) {
        return $itinerary;
    }
    foreach ($itinerary as $i => $day) {
        if (!is_array($day)) {
            continue;
        }
        $heading = trim((string) ($dayHeadings[$i] ?? ''));
        if ($heading !== '') {
            $itinerary[$i]['title'] = $heading;
        }
    }

    return $itinerary;
}

function crmAiIsQuotaOrRateError(string $error): bool
{
    // Only real overload / quota — never map "model not found" to the busy UX message.
    return crmAiIsBusyOverloadError($error);
}

function crmAiDestinationProfile(string $destination): array
{
    $destLower = strtolower($destination);
    $city = trim(explode(',', $destination)[0]);
    $cityLower = strtolower($city);

    $profiles = [
        'ajmer' => [
            'highlights' => [
                'Visit Ajmer Sharif Dargah — one of India\'s most revered Sufi shrines',
                'Explore Ana Sagar Lake and Baradari pavilions',
                'See Adhai Din Ka Jhonpra — historic mosque & architectural marvel',
                'Visit Nasiyan Jain Temple (Red Temple) and local bazaars',
                'Optional day trip to Pushkar (Brahma Temple & ghats)',
                'Try local Rajasthani thali and famous Ajmer sweets',
            ],
            'titles' => ['Arrival in Ajmer', 'Ajmer Sharif & Old City', 'Heritage & Pushkar Excursion', 'Local Culture & Markets', 'Departure'],
        ],
        'jaipur' => [
            'highlights' => [
                'Amber Fort with elephant/jeep ride and panoramic views',
                'City Palace, Jantar Mantar & Hawa Mahal in the Pink City',
                'Jal Mahal photo stop and Nahargarh sunset point',
                'Shopping at Johari / Bapu Bazaar for handicrafts & textiles',
                'Chokhi Dhani or local Rajasthani cultural dinner experience',
                'Optional visit to Albert Hall Museum or Birla Temple',
            ],
            'titles' => ['Arrival in Jaipur', 'Amber Fort & Old Jaipur', 'City Palace & Hawa Mahal', 'Markets & Culture', 'Departure'],
        ],
        'delhi' => [
            'highlights' => [
                'Red Fort, Jama Masjid & Chandni Chowk rickshaw ride',
                'India Gate, Rashtrapati Bhavan drive & Rajpath',
                'Qutub Minar and Humayun\'s Tomb heritage circuit',
                'Lotus Temple or Akshardham (time permitting)',
                'Local street food tour — parathas, chaat & kulfi',
                'Optional day trip to Agra (Taj Mahal) if schedule allows',
            ],
            'titles' => ['Arrival in Delhi', 'Old Delhi Heritage', 'New Delhi Landmarks', 'Monuments & Culture', 'Departure'],
        ],
        'goa' => [
            'highlights' => [
                'North Goa beaches — Calangute / Baga / Anjuna',
                'Old Goa churches — Basilica of Bom Jesus & Se Cathedral',
                'Fort Aguada lighthouse and scenic coastal views',
                'South Goa — Palolem or Colva for relaxed beach time',
                'Water sports / dolphin spotting cruise (optional)',
                'Seafood dinner at a beach shack',
            ],
            'titles' => ['Arrival in Goa', 'North Goa Beaches', 'Heritage & Forts', 'South Goa Leisure', 'Departure'],
        ],
        'manali' => [
            'highlights' => [
                'Hadimba Devi Temple and Manu Temple in Old Manali',
                'Solang Valley — adventure activities / snow views (seasonal)',
                'Rohtang Pass / Atal Tunnel viewpoint excursion',
                'Mall Road shopping and riverside café time',
                'Vashisht hot water springs',
                'Naggar Castle or local apple orchard visit',
            ],
            'titles' => ['Arrival in Manali', 'Manali Local Sightseeing', 'Solang Valley Day', 'Rohtang Excursion', 'Departure'],
        ],
        'bangkok' => [
            'highlights' => [
                'Grand Palace & Wat Phra Kaew (Emerald Buddha)',
                'Wat Arun (Temple of Dawn) and Chao Phraya river views',
                'Wat Pho — Reclining Buddha',
                'Floating market or Chatuchak / local market visit',
                'Evening street food tour — pad thai, mango sticky rice',
                'Optional Ayutthaya day trip or MBK / Siam shopping',
            ],
            'titles' => ['Arrival in Bangkok', 'Royal Temples Tour', 'Bangkok Culture & Markets', 'Leisure & Food Trail', 'Departure'],
        ],
        'dubai' => [
            'highlights' => [
                'Burj Khalifa observation deck & Dubai Mall fountain show',
                'Desert safari with dune bashing, BBQ & cultural show',
                'Dubai Marina, JBR Walk & Palm Jumeirah photo stops',
                'Gold Souk & Spice Souk in Deira / old Dubai creek abra ride',
                'Miracle Garden or Museum of the Future (seasonal)',
                'Global Village or Ain Dubai (optional evening activity)',
            ],
            'titles' => ['Arrival in Dubai', 'Modern Dubai Icons', 'Desert Safari Adventure', 'Old Dubai & Souks', 'Departure'],
        ],
    ];

    foreach ($profiles as $key => $profile) {
        if (strpos($cityLower, $key) !== false || strpos($destLower, $key) !== false) {
            return $profile;
        }
    }

    return [
        'highlights' => [
            'Arrive and transfer to hotel — check in and rest',
            'Explore major landmarks and famous viewpoints of ' . $city,
            'Visit popular cultural / heritage attractions',
            'Local market visit, cuisine tasting & leisure time',
            'Optional nearby excursion or free day for personal interests',
            'Shopping and last-minute sightseeing',
        ],
        'titles' => ['Arrival & Welcome', 'City Highlights', 'Local Experiences', 'Excursion Day', 'Culture & Leisure', 'Departure'],
    ];
}

function crmAiBulletsToHtml(array $lines): string
{
    // Legacy name kept for callers — itinerary days are single paragraphs now.
    return crmAiLinesToParagraphHtml($lines, true);
}

function crmAiSmartItinerary(string $destination, int $totalDays, string $notes = ''): array
{
    $destShort = trim(explode(',', $destination)[0]);
    if ($destShort === '') {
        $destShort = $destination;
    }
    $profile = crmAiDestinationProfile($destination);
    $highlights = $profile['highlights'];
    $titles = $profile['titles'];

    if ($notes !== '') {
        $highlights[] = 'As per your preference: ' . $notes;
    }

    $days = [];
    for ($i = 0; $i < $totalDays; $i++) {
        if ($i === 0) {
            $title = 'Arrival in ' . $destShort;
            $lines = [
                'Arrive at ' . $destShort . ' and enjoy a warm meet and greet at the airport or railway station',
                'Continue with a private transfer to your hotel for smooth check-in and time to rest after the journey',
            ];
            if (!empty($highlights[0])) {
                $lines[] = 'In the evening, enjoy leisure time with an optional light visit such as '
                    . preg_replace('/^Visit |^Explore /i', '', (string) $highlights[0]);
            } else {
                $lines[] = 'In the evening, enjoy leisure time around the hotel and nearby local area at a relaxed pace';
            }
            $lines[] = 'Dinner arrangements follow your chosen meal plan, with overnight stay in ' . $destShort;
        } elseif ($i === $totalDays - 1 && $totalDays > 1) {
            $title = 'Departure from ' . $destShort;
            $lines = [
                'Begin the day with breakfast at the hotel and complete check-out formalities comfortably on time',
                'Depending on your departure schedule, keep a short buffer for packing or a quick local stop if time allows',
                'Transfer to the airport or railway station with assistance for your onward journey',
                'The tour concludes with warm memories of your stay in ' . $destShort,
            ];
        } else {
            $midIndex = $i - 1;
            $title = $titles[min($midIndex + 1, count($titles) - 2)] ?? ('Explore ' . $destShort);
            $h1 = $highlights[($midIndex * 2) % count($highlights)];
            $h2 = $highlights[($midIndex * 2 + 1) % count($highlights)];
            $lines = [
                'After breakfast at the hotel, set out for a well-paced day of sightseeing in and around ' . $destShort,
                (string) $h1,
            ];
            if ($h2 !== $h1) {
                $lines[] = (string) $h2;
            }
            $lines[] = 'Enjoy free time for photos, local snacks, or shopping before returning to the hotel';
            $lines[] = 'Overnight stay in ' . $destShort . ' as per the package plan';
        }

        $days[] = [
            'title' => $title,
            'description' => crmAiNormalizeItineraryDescriptionHtml(crmAiLinesToParagraphHtml($lines)),
            'image' => '',
        ];
    }

    return $days;
}

function crmAiInstantItinerary(string $destination, int $totalDays, string $notes = ''): array
{
    return [
        'ok' => true,
        'source' => 'instant',
        'message' => '',
        'itinerary' => crmAiSmartItinerary($destination, $totalDays, $notes),
    ];
}

/**
 * @param list<string> $dayHeadings Optional fixed titles from the AI Suggest modal.
 */
function crmAiSuggestItinerary(
    string $destination,
    int $nights,
    int $adults,
    int $children,
    string $startDate,
    string $notes,
    string $contextBrief = '',
    array $dayHeadings = []
): array {
    $destination = trim($destination);
    if ($destination === '') {
        return ['ok' => false, 'error' => 'Please enter a destination on Guest & Tour step.'];
    }

    $nights = max(0, $nights);
    $notes = trim(str_replace(["\r\n", "\r"], "\n", $notes));
    $detectedDays = crmAiDetectItineraryDayCount($notes);
    $totalDays = $detectedDays > 0 ? $detectedDays : ($nights + 1);
    if ($detectedDays > 0) {
        $nights = max(0, $totalDays - 1);
    }
    if ($totalDays < 2 && $nights < 1) {
        return ['ok' => false, 'error' => 'Set No of Nights (at least 1) on Guest & Tour step to generate days.'];
    }
    if ($totalDays > 21) {
        return ['ok' => false, 'error' => 'Itinerary suggest supports up to 21 days (20 nights).'];
    }

    $cleanHeadings = [];
    for ($i = 0; $i < $totalDays; $i++) {
        $cleanHeadings[] = trim((string) ($dayHeadings[$i] ?? ''));
    }

    // Instant mode — no external API call (default for immediate results)
    if (!crmAiUseGemini()) {
        if ($notes !== '') {
            return [
                'ok' => true,
                'source' => 'instant',
                'message' => '',
                'nights' => $nights,
                'days' => $totalDays,
                'itinerary' => crmAiItineraryFromUserNotes($destination, $totalDays, $notes, $cleanHeadings),
            ];
        }
        $instant = crmAiInstantItinerary($destination, $totalDays, $notes);
        $instant['itinerary'] = crmAiApplyDayHeadings(
            is_array($instant['itinerary'] ?? null) ? $instant['itinerary'] : [],
            $cleanHeadings
        );
        $instant['nights'] = $nights;
        $instant['days'] = $totalDays;

        return $instant;
    }

    $started = microtime(true);
    $prompt = crmAiBuildItineraryPrompt(
        $destination,
        $totalDays,
        $nights,
        $adults,
        $children,
        $startDate,
        $notes,
        $contextBrief,
        $cleanHeadings
    );
    // Single optimized request for all days (lite model, capped tokens, no retry spam).
    $timeout = min(36, max(14, 10 + ($totalDays * 2) + ($notes !== '' ? 6 : 0)));
    $result = crmAiCallGeminiItinerary($prompt, $totalDays, $timeout);
    $elapsedMs = (int) round((microtime(true) - $started) * 1000);

    if (!$result['ok']) {
        crmAiLog('itinerary_fail', [
            'destination' => $destination,
            'days' => $totalDays,
            'ms' => $elapsedMs,
            'error' => (string) ($result['error'] ?? ''),
        ]);
        if (crmAiIsQuotaOrRateError($result['error'] ?? '')) {
            if ($notes !== '') {
                return [
                    'ok' => true,
                    'source' => 'instant',
                    'message' => 'Gemini quota reached — itinerary prepared from your extra instructions.',
                    'elapsed_ms' => $elapsedMs,
                    'nights' => $nights,
                    'days' => $totalDays,
                    'itinerary' => crmAiItineraryFromUserNotes($destination, $totalDays, $notes, $cleanHeadings),
                ];
            }
            $instant = crmAiInstantItinerary($destination, $totalDays, $notes);
            $instant['itinerary'] = crmAiApplyDayHeadings(
                is_array($instant['itinerary'] ?? null) ? $instant['itinerary'] : [],
                $cleanHeadings
            );
            $instant['message'] = 'Gemini quota reached — instant destination itinerary applied.';
            $instant['elapsed_ms'] = $elapsedMs;
            $instant['nights'] = $nights;
            $instant['days'] = $totalDays;
            return $instant;
        }
        $result['elapsed_ms'] = $elapsedMs;
        return $result;
    }

    $daysRaw = $result['data']['days'] ?? $result['data']['itinerary'] ?? [];
    if (!is_array($daysRaw) || !$daysRaw) {
        crmAiLog('itinerary_invalid_payload', [
            'destination' => $destination,
            'days' => $totalDays,
            'ms' => $elapsedMs,
            'model' => (string) ($result['model'] ?? ''),
        ]);
        if ($notes !== '') {
            return [
                'ok' => true,
                'source' => 'instant',
                'message' => 'AI response invalid — itinerary prepared from your extra instructions.',
                'elapsed_ms' => $elapsedMs,
                'nights' => $nights,
                'days' => $totalDays,
                'itinerary' => crmAiItineraryFromUserNotes($destination, $totalDays, $notes, $cleanHeadings),
            ];
        }
        $instant = crmAiInstantItinerary($destination, $totalDays, $notes);
        $instant['itinerary'] = crmAiApplyDayHeadings(
            is_array($instant['itinerary'] ?? null) ? $instant['itinerary'] : [],
            $cleanHeadings
        );
        $instant['message'] = 'AI response invalid — instant destination itinerary applied.';
        $instant['elapsed_ms'] = $elapsedMs;
        $instant['nights'] = $nights;
        $instant['days'] = $totalDays;
        return $instant;
    }

    crmAiLog('itinerary_ok', [
        'destination' => $destination,
        'days' => $totalDays,
        'ms' => $elapsedMs,
        'model' => (string) ($result['model'] ?? ''),
    ]);

    $normalized = crmAiNormalizeItineraryDays($daysRaw, $totalDays, false, true);
    $normalized = crmAiApplyDayHeadings($normalized, $cleanHeadings);

    return [
        'ok' => true,
        'source' => 'ai',
        'model' => (string) ($result['model'] ?? ''),
        'elapsed_ms' => $elapsedMs,
        'nights' => $nights,
        'days' => $totalDays,
        'itinerary' => $normalized,
    ];
}

function crmAiBuildSingleDayPrompt(
    string $destination,
    int $dayNumber,
    int $totalDays,
    int $nights,
    int $adults,
    int $children,
    string $notes,
    string $existingTitle = ''
): string {
    $travelers = $adults . ' adult' . ($adults !== 1 ? 's' : '');
    if ($children > 0) {
        $travelers .= ', ' . $children . ' child' . ($children !== 1 ? 'ren' : '');
    }

    $role = 'middle sightseeing day';
    if ($dayNumber === 1) {
        $role = 'arrival day (meet & greet, transfer, check-in, light evening activity)';
    } elseif ($dayNumber === $totalDays && $totalDays > 1) {
        $role = 'departure day (breakfast, check-out, transfer to airport/station)';
    }

    $prompt = "You are a professional travel itinerary writer for an Indian travel agency (Multizone Travels).\n";
    $prompt .= "Create content for ONE day only of a multi-day tour.\n\n";
    $prompt .= "Destination: {$destination}\n";
    $prompt .= "Full trip duration: {$totalDays} days ({$nights} nights)\n";
    $prompt .= "Generate Day {$dayNumber} of {$totalDays} — role: {$role}\n";
    $prompt .= "Travelers: {$travelers}\n";
    if ($existingTitle !== '') {
        $prompt .= "Preferred day theme/title hint: {$existingTitle}\n";
    }
    if ($notes !== '') {
        $prompt .= "USER REQUEST FOR THIS DAY (must follow closely): {$notes}\n";
    }
    $prompt .= "\nReturn ONLY valid JSON with this exact structure:\n";
    $prompt .= "{\"title\":\"Short day title\",\"description\":\"<p>One paragraph of 60-65 words...</p>\"}\n\n";
    $prompt .= "Rules:\n";
    $prompt .= '- ' . crmAiItineraryParagraphRules() . "\n";
    $prompt .= "- Title must be concise (under 55 characters).\n";
    if ($notes !== '') {
        $prompt .= "- Build the day plan primarily from the USER REQUEST above.\n";
    }
    $prompt .= "- Write practical plans suitable for Indian holiday travelers visiting {$destination}.\n";
    $prompt .= "- Do not include prices or specific hotel brand names.\n";

    return $prompt;
}

/**
 * Suggest a single itinerary day (0-based day index).
 *
 * @return array{ok:bool,error?:string,source?:string,message?:string,day?:array{title:string,description:string,image:string}}
 */
function crmAiDayFromUserPrompt(
    string $destination,
    int $dayIndex,
    int $totalDays,
    string $notes,
    string $existingTitle = ''
): array {
    $destShort = trim(explode(',', $destination)[0]);
    if ($destShort === '') {
        $destShort = $destination;
    }
    $dayNumber = $dayIndex + 1;
    $notes = trim($notes);

    $title = trim($existingTitle);
    if ($title === '') {
        $short = preg_replace('/\s+/', ' ', $notes);
        $short = trim((string) $short);
        if (strlen($short) > 52) {
            $cut = substr($short, 0, 52);
            $space = strrpos($cut, ' ');
            $short = $space !== false ? substr($cut, 0, $space) : $cut;
            $short = rtrim($short, '.,;:') . '…';
        }
        if ($short !== '') {
            $title = $short;
        } elseif ($dayIndex === 0) {
            $title = 'Arrival in ' . $destShort;
        } elseif ($dayIndex === $totalDays - 1 && $totalDays > 1) {
            $title = 'Departure from ' . $destShort;
        } else {
            $title = 'Day ' . $dayNumber . ' in ' . $destShort;
        }
    }

    $parts = preg_split('/[\r\n]+|(?:\s*;\s*)|(?:\s+\band\s+)|,\s+/i', $notes) ?: [];
    $parts = array_values(array_filter(array_map(static function ($p) {
        return trim((string) $p);
    }, $parts), static function ($p) {
        return $p !== '';
    }));
    if (!$parts && $notes !== '') {
        $parts = [$notes];
    }

    $lines = [];
    if ($dayIndex === 0) {
        $lines[] = 'Arrive at ' . $destShort . ' with meet and greet assistance at the airport or railway station';
        $lines[] = 'Transfer to the hotel, complete check-in, and take time to freshen up';
    } else {
        $lines[] = 'Start the day with breakfast at the hotel before continuing with the planned activities';
    }

    foreach (array_slice($parts, 0, 4) as $part) {
        $lines[] = $part;
    }

    if ($dayIndex === $totalDays - 1 && $totalDays > 1) {
        $lines[] = 'Complete check-out and transfer to the airport or railway station for your onward journey';
    } else {
        $lines[] = 'Return for overnight stay in ' . $destShort;
    }

    return [
        'title' => $title,
        'description' => crmAiNormalizeItineraryDescriptionHtml(crmAiLinesToParagraphHtml($lines)),
        'image' => '',
    ];
}

function crmAiSuggestItineraryDay(
    string $destination,
    int $dayIndex,
    int $nights,
    int $adults,
    int $children,
    string $notes = '',
    string $existingTitle = ''
): array {
    $destination = trim($destination);
    if ($destination === '') {
        return ['ok' => false, 'error' => 'Please enter a destination on Guest & Tour step.'];
    }

    $nights = max(0, $nights);
    $totalDays = $nights + 1;
    if ($totalDays < 1) {
        return ['ok' => false, 'error' => 'Set No of Nights (at least 1) on Guest & Tour step.'];
    }
    if ($totalDays > 21) {
        return ['ok' => false, 'error' => 'Itinerary suggest supports up to 21 days (20 nights).'];
    }
    if ($dayIndex < 0 || $dayIndex >= $totalDays) {
        return ['ok' => false, 'error' => 'Invalid day selected.'];
    }

    $dayNumber = $dayIndex + 1;
    $notes = trim($notes);

    $pickDay = static function (array $days) use ($dayIndex): array {
        $day = $days[$dayIndex] ?? ['title' => '', 'description' => '', 'image' => ''];
        return [
            'title' => trim((string) ($day['title'] ?? '')),
            'description' => (string) ($day['description'] ?? ''),
            'image' => (string) ($day['image'] ?? ''),
        ];
    };

    // User typed a day-specific request — prefer that as the main signal.
    if ($notes !== '' && !crmAiUseGemini()) {
        return [
            'ok' => true,
            'source' => 'instant',
            'message' => '',
            'day' => crmAiDayFromUserPrompt($destination, $dayIndex, $totalDays, $notes, $existingTitle),
        ];
    }

    if (!crmAiUseGemini()) {
        $days = crmAiSmartItinerary($destination, $totalDays, $notes);
        return [
            'ok' => true,
            'source' => 'instant',
            'message' => '',
            'day' => $pickDay($days),
        ];
    }

    $prompt = crmAiBuildSingleDayPrompt(
        $destination,
        $dayNumber,
        $totalDays,
        $nights,
        $adults,
        $children,
        $notes,
        $existingTitle
    );
    $result = crmAiCallGemini($prompt);
    if (!$result['ok']) {
        if (crmAiIsQuotaOrRateError($result['error'] ?? '')) {
            $day = $notes !== ''
                ? crmAiDayFromUserPrompt($destination, $dayIndex, $totalDays, $notes, $existingTitle)
                : $pickDay(crmAiSmartItinerary($destination, $totalDays, $notes));
            return [
                'ok' => true,
                'source' => 'instant',
                'message' => 'Gemini quota reached — instant day suggestion applied.',
                'day' => $day,
            ];
        }
        return $result;
    }

    $data = is_array($result['data'] ?? null) ? $result['data'] : [];
    $title = trim((string) ($data['title'] ?? ''));
    $description = (string) ($data['description'] ?? '');

    // Some models wrap a single day inside days[0]
    if ($title === '' && $description === '' && !empty($data['days']) && is_array($data['days'])) {
        $first = $data['days'][0] ?? null;
        if (is_array($first)) {
            $title = trim((string) ($first['title'] ?? ''));
            $description = (string) ($first['description'] ?? '');
        }
    }

    if ($title === '' && $description === '') {
        $day = $notes !== ''
            ? crmAiDayFromUserPrompt($destination, $dayIndex, $totalDays, $notes, $existingTitle)
            : $pickDay(crmAiSmartItinerary($destination, $totalDays, $notes));
        return [
            'ok' => true,
            'source' => 'instant',
            'message' => 'AI response invalid — instant day suggestion applied.',
            'day' => $day,
        ];
    }

    $normalized = crmAiNormalizeItineraryDays([
        ['title' => $title, 'description' => $description],
    ], 1);

    return [
        'ok' => true,
        'source' => 'ai',
        'message' => '',
        'day' => $normalized[0] ?? ['title' => $title, 'description' => $description, 'image' => ''],
    ];
}

/**
 * Sanitize inclusions HTML for Summernote / preview.
 */
function crmAiSanitizeInclusionsHtml(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }
    $allowed = '<ul><ol><li><p><br><strong><em><b><i><div><span>';
    return strip_tags($html, $allowed);
}

/**
 * Canonical inclusion section definitions (label + icon), matching quote layout.
 *
 * @return array<string, array{label:string,icon:string}>
 */
function crmAiInclusionsSectionMeta(): array
{
    return [
        'airfare' => ['label' => 'Airfare', 'icon' => 'fas fa-plane'],
        'accommodation' => ['label' => 'Accommodation', 'icon' => 'fas fa-hotel'],
        'meals' => ['label' => 'Meals', 'icon' => 'fas fa-utensils'],
        'sightseeing' => ['label' => 'Sightseeing & Activities', 'icon' => 'fas fa-ticket-alt'],
        'transfers' => ['label' => 'Transfers & Transportation', 'icon' => 'fas fa-shuttle-van'],
        'other' => ['label' => 'Other Inclusions', 'icon' => 'fas fa-clipboard-list'],
        // Visa stays last so it appears at the end of the Inclusions list.
        'visa' => ['label' => 'Visa', 'icon' => 'fas fa-passport'],
    ];
}

/**
 * Allow limited inline markup inside a bullet (bold / italic / arrow).
 */
function crmAiInclusionsFormatBulletHtml(string $text): string
{
    $text = trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($text === '') {
        return '';
    }

    // Preserve intentional simple markup from the model: <strong>, <em>, <b>, <i>
    $text = strip_tags($text, '<strong><em><b><i>');
    // Normalize arrows
    $text = str_replace(['->', '=>', '→'], '→', $text);
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    return $text;
}

/**
 * Build categorized inclusions HTML (icon heading + bullets), matching quote format.
 *
 * @param array<string, mixed> $sections  keyed by airfare|accommodation|meals|sightseeing|transfers|other|visa
 */
function crmAiInclusionsSectionsToHtml(array $sections): string
{
    $meta = crmAiInclusionsSectionMeta();
    $html = '';
    $flatItems = [];

    foreach ($meta as $key => $info) {
        $rawItems = $sections[$key] ?? [];
        if (!is_array($rawItems)) {
            continue;
        }
        $bullets = [];
        foreach ($rawItems as $item) {
            if (is_array($item)) {
                $item = (string) ($item['html'] ?? $item['text'] ?? $item['title'] ?? $item['label'] ?? '');
            }
            $formatted = crmAiInclusionsFormatBulletHtml((string) $item);
            if ($formatted === '') {
                continue;
            }
            $bullets[] = $formatted;
            $flatItems[] = trim(strip_tags($formatted));
            if (count($bullets) >= 20) {
                break;
            }
        }
        if (!$bullets) {
            continue;
        }

        $html .= '<div class="q-ai-incl-sec" data-sec="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '">';
        $html .= '<p class="q-ai-incl-sec-title">'
            . '<i class="' . htmlspecialchars($info['icon'], ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></i> '
            . '<strong>' . htmlspecialchars($info['label'], ENT_QUOTES, 'UTF-8') . '</strong>'
            . '</p>';
        $html .= '<ul>';
        foreach ($bullets as $b) {
            $html .= '<li>' . $b . '</li>';
        }
        $html .= '</ul></div>';
    }

    if ($html === '') {
        return '';
    }

    return '<div data-q-ai-inclusions="1" class="q-ai-incl-doc">' . $html . '</div>';
}

/**
 * @deprecated kept for callers — wraps flat items into "other"
 * @param array<int, mixed> $items
 */
function crmAiInclusionsItemsToHtml(array $items): string
{
    return crmAiInclusionsSectionsToHtml(['other' => $items]);
}

/**
 * Normalize AI/instant section payload into canonical keys.
 *
 * @param array<string, mixed> $sections
 * @return array<string, array<int, string>>
 */
function crmAiNormalizeInclusionsSections(array $sections): array
{
    $aliases = [
        'airfare' => 'airfare',
        'air fare' => 'airfare',
        'flights' => 'airfare',
        'flight' => 'airfare',
        'accommodation' => 'accommodation',
        'hotel' => 'accommodation',
        'hotels' => 'accommodation',
        'stay' => 'accommodation',
        'meals' => 'meals',
        'meal' => 'meals',
        'food' => 'meals',
        'sightseeing' => 'sightseeing',
        'sightseeing & activities' => 'sightseeing',
        'sightseeing and activities' => 'sightseeing',
        'activities' => 'sightseeing',
        'tours' => 'sightseeing',
        'transfers' => 'transfers',
        'transfers & transportation' => 'transfers',
        'transfers and transportation' => 'transfers',
        'transportation' => 'transfers',
        'transport' => 'transfers',
        'other' => 'other',
        'other inclusions' => 'other',
        'misc' => 'other',
        'miscellaneous' => 'other',
        'visa' => 'visa',
        'tourist visa' => 'visa',
    ];

    $out = [
        'airfare' => [],
        'accommodation' => [],
        'meals' => [],
        'sightseeing' => [],
        'transfers' => [],
        'other' => [],
        'visa' => [],
    ];

    foreach ($sections as $key => $items) {
        if (!is_array($items)) {
            continue;
        }
        $normKey = $aliases[strtolower(trim((string) $key))] ?? '';
        if ($normKey === '' || !isset($out[$normKey])) {
            $normKey = 'other';
        }
        foreach ($items as $item) {
            if (is_array($item)) {
                $item = (string) ($item['html'] ?? $item['text'] ?? $item['title'] ?? '');
            }
            $item = trim((string) $item);
            if ($item === '') {
                continue;
            }
            $out[$normKey][] = $item;
        }
    }

    return $out;
}

/**
 * @param array<string, mixed> $context
 */
function crmAiNormalizeInclusionsContext(array $context): array
{
    $guest = is_array($context['guest'] ?? null) ? $context['guest'] : [];
    $tour = is_array($context['tour'] ?? null) ? $context['tour'] : [];
    $flights = is_array($context['flights'] ?? null) ? $context['flights'] : [];
    $hotels = is_array($context['hotels'] ?? null) ? $context['hotels'] : [];
    $itinerary = is_array($context['itinerary'] ?? null) ? $context['itinerary'] : [];
    $notes = trim((string) ($context['notes'] ?? $context['user_notes'] ?? ''));
    $contextText = trim((string) ($context['context_text'] ?? $context['prompt_context'] ?? ''));

    $cleanFlights = [];
    foreach ($flights as $f) {
        if (!is_array($f)) {
            continue;
        }
        $from = trim((string) ($f['from'] ?? ''));
        $to = trim((string) ($f['to'] ?? ''));
        $name = trim((string) ($f['name'] ?? $f['airline'] ?? ''));
        $no = trim((string) ($f['fl_tr_no'] ?? $f['flight_no'] ?? ''));
        if ($from === '' && $to === '' && $name === '' && $no === '') {
            continue;
        }
        $cleanFlights[] = [
            'from' => $from,
            'to' => $to,
            'name' => $name,
            'fl_tr_no' => $no,
            'dep_date' => trim((string) ($f['dep_date'] ?? '')),
            'dep_time' => trim((string) ($f['dep_time'] ?? '')),
            'arr_date' => trim((string) ($f['arr_date'] ?? '')),
            'arr_time' => trim((string) ($f['arr_time'] ?? '')),
            'hand_baggage' => trim((string) ($f['hand_baggage'] ?? '')),
            'checkin_baggage' => trim((string) ($f['checkin_baggage'] ?? '')),
        ];
    }

    $cleanHotels = [];
    foreach ($hotels as $h) {
        if (!is_array($h)) {
            continue;
        }
        $name = trim((string) ($h['name'] ?? $h['hotel_name'] ?? ''));
        $city = trim((string) ($h['city'] ?? ''));
        $nights = (int) ($h['nights'] ?? 0);
        if ($name === '' && $city === '') {
            continue;
        }
        $cleanHotels[] = [
            'name' => $name,
            'city' => $city,
            'nights' => max(0, $nights),
            'room_type' => trim((string) ($h['room_type'] ?? $h['room'] ?? '')),
            'meal_plan' => trim((string) ($h['meal_plan'] ?? $h['meal'] ?? '')),
            'star_category' => trim((string) ($h['star_category'] ?? $h['star'] ?? '')),
        ];
    }

    $cleanDays = [];
    foreach ($itinerary as $i => $day) {
        if (!is_array($day)) {
            continue;
        }
        $title = trim((string) ($day['title'] ?? ''));
        $desc = trim(strip_tags((string) ($day['description'] ?? '')));
        $desc = preg_replace('/\s+/u', ' ', $desc) ?? $desc;
        if ($title === '' && $desc === '') {
            continue;
        }
        $cleanDays[] = [
            'day' => (int) ($day['day'] ?? ($i + 1)),
            'title' => $title !== '' ? $title : ('Day ' . ($i + 1)),
            'description' => mb_substr($desc, 0, 500),
            'overnight' => trim((string) ($day['overnight'] ?? '')),
            'meal' => trim((string) ($day['meal'] ?? $day['meals'] ?? '')),
        ];
    }

    return [
        'guest' => [
            'guest_name' => trim((string) ($guest['guest_name'] ?? $guest['name'] ?? '')),
            'adults' => max(0, (int) ($guest['adults'] ?? $guest['no_of_adults'] ?? 0)),
            'children' => max(0, (int) ($guest['children'] ?? $guest['no_of_children'] ?? 0)),
            'mobile_no' => trim((string) ($guest['mobile_no'] ?? '')),
            'email' => trim((string) ($guest['email'] ?? '')),
        ],
        'tour' => [
            'destination' => trim((string) ($tour['destination'] ?? '')),
            'nights' => max(0, (int) ($tour['nights'] ?? $tour['no_of_nights'] ?? 0)),
            'tentative_date' => trim((string) ($tour['tentative_date'] ?? $tour['start_date'] ?? '')),
            'package_name' => trim((string) ($tour['package_name'] ?? $tour['header_text'] ?? '')),
        ],
        'flights' => $cleanFlights,
        'hotels' => $cleanHotels,
        'itinerary' => $cleanDays,
        'notes' => $notes,
        'context_text' => $contextText,
    ];
}

/**
 * Extract a simple Ex-city label from flight places when round-trip-like.
 *
 * @param array<int, array<string, mixed>> $flights
 */
function crmAiInclusionsAirfareLine(array $flights): string
{
    if (!$flights) {
        return '';
    }

    $places = [];
    foreach ($flights as $f) {
        $from = trim((string) ($f['from'] ?? ''));
        $to = trim((string) ($f['to'] ?? ''));
        if ($from !== '') {
            $places[] = $from;
        }
        if ($to !== '') {
            $places[] = $to;
        }
    }
    if (count($places) < 2) {
        return '';
    }

    $first = $places[0];
    $last = $places[count($places) - 1];
    $cityFrom = preg_replace('/\s*\([^)]*\)\s*$/', '', $first) ?? $first;
    $cityLast = preg_replace('/\s*\([^)]*\)\s*$/', '', $last) ?? $last;
    $cityFrom = trim((string) $cityFrom);
    $cityLast = trim((string) $cityLast);

    $bags = [];
    foreach ($flights as $f) {
        if (!empty($f['checkin_baggage'])) {
            $bags[] = trim((string) $f['checkin_baggage']);
        }
    }
    $bagNote = $bags ? ' <em>(' . htmlspecialchars($bags[0], ENT_QUOTES, 'UTF-8') . ' Check-in Baggage)</em>' : '';

    if ($cityFrom !== '' && strcasecmp($cityFrom, $cityLast) === 0) {
        return '<strong>Return airfare Ex-' . htmlspecialchars($cityFrom, ENT_QUOTES, 'UTF-8') . '.</strong>' . $bagNote;
    }

    // Multi-city / open-jaw: list legs briefly
    $legs = [];
    foreach ($flights as $f) {
        $from = trim((string) ($f['from'] ?? ''));
        $to = trim((string) ($f['to'] ?? ''));
        if ($from === '' || $to === '') {
            continue;
        }
        $legs[] = htmlspecialchars($from, ENT_QUOTES, 'UTF-8') . ' → ' . htmlspecialchars($to, ENT_QUOTES, 'UTF-8');
    }
    if (!$legs) {
        return '';
    }
    return '<strong>Airfare:</strong> ' . implode('; ', $legs) . '.' . $bagNote;
}

/**
 * Deterministic categorized inclusions from booking facts only.
 *
 * @param array<string, mixed> $context
 */
function crmAiInstantInclusions(array $context): array
{
    $ctx = crmAiNormalizeInclusionsContext($context);
    $sections = [
        'airfare' => [],
        'accommodation' => [],
        'meals' => [],
        'sightseeing' => [],
        'transfers' => [],
        'other' => [],
        'visa' => [],
    ];

    $dest = (string) ($ctx['tour']['destination'] ?? '');
    $air = crmAiInclusionsAirfareLine($ctx['flights']);
    if ($air !== '') {
        $sections['airfare'][] = $air;
    }

    $cities = [];
    foreach ($ctx['hotels'] as $h) {
        $city = trim((string) ($h['city'] ?? ''));
        if ($city !== '' && !in_array($city, $cities, true)) {
            $cities[] = $city;
        }
    }
    if ($cities) {
        $place = count($cities) === 1 ? $cities[0] : implode(' / ', $cities);
        $sections['accommodation'][] = 'Hotel accommodation in <strong>'
            . htmlspecialchars($place, ENT_QUOTES, 'UTF-8')
            . '</strong> as per the selected room category and duration.';
    } elseif ($dest !== '') {
        // Only if hotels missing but destination known — still avoid inventing hotel names
        $sections['accommodation'][] = 'Hotel accommodation in <strong>'
            . htmlspecialchars($dest, ENT_QUOTES, 'UTF-8')
            . '</strong> as per the selected room category and duration.';
    }

    // Meals from hotel meal plans + itinerary meal fields only
    $mealPlanCounts = [];
    foreach ($ctx['hotels'] as $h) {
        $plan = strtoupper(trim((string) ($h['meal_plan'] ?? '')));
        $nights = (int) ($h['nights'] ?? 0);
        if ($plan === '' || $nights <= 0) {
            continue;
        }
        $city = trim((string) ($h['city'] ?? $dest));
        $label = $plan;
        if (in_array($plan, ['CP', 'BB'], true)) {
            $label = 'Breakfast';
            $mealPlanCounts[$label . '|' . $city] = ($mealPlanCounts[$label . '|' . $city] ?? 0) + $nights;
        } elseif (in_array($plan, ['MAP', 'HB'], true)) {
            $mealPlanCounts['Breakfast|' . $city] = ($mealPlanCounts['Breakfast|' . $city] ?? 0) + $nights;
            $mealPlanCounts['Dinner|' . $city] = ($mealPlanCounts['Dinner|' . $city] ?? 0) + $nights;
        } elseif (in_array($plan, ['AP', 'FB'], true)) {
            $mealPlanCounts['Breakfast|' . $city] = ($mealPlanCounts['Breakfast|' . $city] ?? 0) + $nights;
            $mealPlanCounts['Lunch|' . $city] = ($mealPlanCounts['Lunch|' . $city] ?? 0) + $nights;
            $mealPlanCounts['Dinner|' . $city] = ($mealPlanCounts['Dinner|' . $city] ?? 0) + $nights;
        } else {
            $mealPlanCounts[$plan . '|' . $city] = ($mealPlanCounts[$plan . '|' . $city] ?? 0) + $nights;
        }
    }
    foreach ($mealPlanCounts as $key => $count) {
        [$type, $city] = array_pad(explode('|', $key, 2), 2, '');
        $qty = str_pad((string) $count, 2, '0', STR_PAD_LEFT);
        $plural = $count === 1 ? $type : ($type . (substr($type, -1) === 's' ? '' : 's'));
        if (preg_match('/breakfast|lunch|dinner/i', $type) && $count !== 1) {
            // Breakfasts / Lunches / Dinners
            if (stripos($type, 'Breakfast') === 0) {
                $plural = 'Breakfasts';
            } elseif (stripos($type, 'Lunch') === 0) {
                $plural = 'Lunches';
            } elseif (stripos($type, 'Dinner') === 0) {
                $plural = 'Dinners';
            }
        }
        $line = $qty . ' ' . $plural;
        if ($city !== '') {
            $line .= ' at ' . $city;
        }
        $sections['meals'][] = $line;
    }
    foreach ($ctx['itinerary'] as $day) {
        $meal = trim((string) ($day['meal'] ?? ''));
        if ($meal === '') {
            continue;
        }
        $title = trim((string) ($day['title'] ?? ''));
        $sections['meals'][] = $meal . ($title !== '' ? (' — ' . $title) : '');
    }

    foreach ($ctx['itinerary'] as $day) {
        $title = trim((string) ($day['title'] ?? ''));
        if ($title === '' || preg_match('/^day\s*\d+\b/i', $title)) {
            continue;
        }
        if (preg_match('/^(arrival|departure|check[\s-]?in|check[\s-]?out|free day|leisure day|travel day)$/i', $title)) {
            continue;
        }
        // Transfers mentioned in title go to transfers section
        if (preg_match('/\btransfer/i', $title)) {
            $sections['transfers'][] = $title;
            continue;
        }
        $sections['sightseeing'][] = '<strong>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</strong>';
    }

    $sections = crmAiNormalizeInclusionsSections($sections);
    $html = crmAiInclusionsSectionsToHtml($sections);

    $flat = [];
    foreach ($sections as $list) {
        foreach ($list as $line) {
            $flat[] = trim(strip_tags((string) $line));
        }
    }

    $missing = [];
    if ($dest === '') {
        $missing[] = 'destination';
    }
    if (!$ctx['flights'] && !$ctx['hotels'] && !$ctx['itinerary']) {
        $missing[] = 'flights/hotels/itinerary details';
    }

    if ($html === '') {
        return [
            'ok' => false,
            'error' => 'Not enough booking data to build inclusions. Add destination, hotels, flights, or itinerary first.',
            'missing' => $missing,
        ];
    }

    $message = '';
    if ($missing) {
        $message = 'Generated from available data only. Missing: ' . implode(', ', $missing) . '.';
    }

    return [
        'ok' => true,
        'source' => 'instant',
        'message' => $message,
        'items' => $flat,
        'sections' => $sections,
        'inclusions_html' => $html,
        'missing' => $missing,
    ];
}

/**
 * @param array<string, mixed> $context
 */
function crmAiBuildInclusionsPrompt(array $context): string
{
    $ctx = crmAiNormalizeInclusionsContext($context);
    $facts = json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($facts === false) {
        $facts = '{}';
    }

    $prompt = "You are a professional travel quotation writer for Multizone Travels (India).\n";
    $prompt .= "Task: Generate INCLUSIONS in a categorized quote format.\n\n";
    $prompt .= "OUTPUT FORMAT (JSON only):\n";
    $prompt .= "{\n";
    $prompt .= "  \"sections\": {\n";
    $prompt .= "    \"airfare\": [\"<strong>Return airfare Ex-City.</strong> <em>(20 Kgs Check-in Baggage)</em>\"],\n";
    $prompt .= "    \"accommodation\": [\"Hotel accommodation in <strong>City</strong> as per the selected room category and duration.\"],\n";
    $prompt .= "    \"meals\": [\"01 Breakfast at ...\", \"02 Lunches at ...\"],\n";
    $prompt .= "    \"sightseeing\": [\"<strong>Attraction Name</strong> – short detail\", \"<strong>Tour Name with Lunch</strong>\"],\n";
    $prompt .= "    \"transfers\": [\"Airport → Hotel\", \"<strong>4 hours shopping en route</strong>\", \"Private transportation as mentioned in the itinerary.\"],\n";
    $prompt .= "    \"other\": [\"<strong>DOCUMENT NAME</strong>\"],\n";
    $prompt .= "    \"visa\": [\"Dubai Tourist Visa\"]\n";
    $prompt .= "  },\n";
    $prompt .= "  \"notes\": \"optional note if data incomplete\"\n";
    $prompt .= "}\n\n";
    $prompt .= "SECTION RULES:\n";
    $prompt .= "- Use ONLY these section keys: airfare, accommodation, meals, sightseeing, transfers, other, visa.\n";
    $prompt .= "- Omit any section that has no supporting facts in BOOKING_DATA.\n";
    $prompt .= "- Put tourist visa under \"visa\" only (never under \"other\"), as \"{Destination} Tourist Visa\" when required in BOOKING_DATA.\n";
    $prompt .= "- Do NOT invent airport transfers, visas, insurance, tips, shopping hours, restaurants, or sightseeing unless clearly present in the data.\n";
    $prompt .= "- Do NOT invent meals unless meal_plan / meal fields exist.\n";
    $prompt .= "- Airfare: prefer \"Return airfare Ex-{city}.\" when round-trip; add baggage in <em>(...)</em> only if present.\n";
    $prompt .= "- Accommodation: city-level wording like the sample; do not invent hotel brand unless in data.\n";
    $prompt .= "- Sightseeing: bold the attraction/tour name with <strong>...</strong>.\n";
    $prompt .= "- Transfers: use → between points when route is known from itinerary/flights.\n";
    $prompt .= "- Each section value is an array of HTML-ready bullet strings (only <strong> and <em> tags allowed).\n";
    $prompt .= "- Keep bullets concise and professional.\n\n";
    $prompt .= "BOOKING_DATA:\n" . $facts . "\n";

    if ($ctx['context_text'] !== '') {
        $prompt .= "\nEDITOR_CONTEXT (user-editable summary — additional facts only, do not invent):\n";
        $prompt .= $ctx['context_text'] . "\n";
    }
    if ($ctx['notes'] !== '') {
        $prompt .= "\nUSER_NOTES:\n" . $ctx['notes'] . "\n";
    }

    return $prompt;
}

/**
 * @param array<string, mixed> $context
 */
function crmAiSuggestInclusions(array $context): array
{
    $instant = crmAiInstantInclusions($context);
    if (!crmAiUseGemini()) {
        if (!$instant['ok']) {
            return $instant;
        }
        $instant['message'] = trim(
            ($instant['message'] ?? '')
            . (crmAiGeminiApiKey() === ''
                ? ' (Gemini key not configured — used booking facts only.)'
                : ' (Gemini AI disabled in ai_config — used booking facts only. Set use_gemini_ai to true to enable.)')
        );
        return $instant;
    }

    $prompt = crmAiBuildInclusionsPrompt($context);
    $result = crmAiCallGemini($prompt, 'gemini-3.5-flash-lite', 45, crmAiGeminiModels());
    if (!$result['ok']) {
        if (crmAiIsQuotaOrRateError($result['error'] ?? '') && !empty($instant['ok'])) {
            $instant['message'] = 'Gemini busy / quota reached — inclusions built from booking facts only. Click Generate again in a moment.';
            return $instant;
        }
        if (!empty($instant['ok'])) {
            $instant['message'] = 'AI unavailable (' . ($result['error'] ?? 'error') . ') — inclusions built from booking facts only.';
            return $instant;
        }
        return $result;
    }

    $data = is_array($result['data'] ?? null) ? $result['data'] : [];
    $sections = [];
    if (!empty($data['sections']) && is_array($data['sections'])) {
        $sections = $data['sections'];
    } elseif (!empty($data['items']) && is_array($data['items'])) {
        $sections = ['other' => $data['items']];
    } elseif (!empty($data['inclusions']) && is_array($data['inclusions'])) {
        $sections = ['other' => $data['inclusions']];
    }

    $sections = crmAiNormalizeInclusionsSections($sections);
    $html = crmAiInclusionsSectionsToHtml($sections);
    if ($html === '') {
        if (!empty($instant['ok'])) {
            $instant['message'] = 'AI returned empty inclusions — used booking facts instead.';
            return $instant;
        }
        return ['ok' => false, 'error' => 'AI returned an empty inclusions list.'];
    }

    $flat = [];
    foreach ($sections as $list) {
        foreach ($list as $line) {
            $t = trim(strip_tags((string) $line));
            if ($t !== '') {
                $flat[] = $t;
            }
        }
    }

    return [
        'ok' => true,
        'source' => 'ai',
        'message' => trim((string) ($data['notes'] ?? '')),
        'items' => $flat,
        'sections' => $sections,
        'inclusions_html' => $html,
        'missing' => $instant['missing'] ?? [],
    ];
}

/**
 * Canonical exclusion section definitions (label + icon).
 *
 * @return array<string, array{label:string,icon:string}>
 */
function crmAiExclusionsSectionMeta(): array
{
    return [
        'airfare' => ['label' => 'Airfare', 'icon' => 'fas fa-plane'],
        'accommodation' => ['label' => 'Accommodation', 'icon' => 'fas fa-hotel'],
        'meals' => ['label' => 'Meals', 'icon' => 'fas fa-utensils'],
        'sightseeing' => ['label' => 'Sightseeing & Activities', 'icon' => 'fas fa-ticket-alt'],
        'transfers' => ['label' => 'Transfers & Transportation', 'icon' => 'fas fa-shuttle-van'],
        'other' => ['label' => 'Other Exclusions', 'icon' => 'fas fa-ban'],
    ];
}

/**
 * @param array<string, mixed> $sections
 */
function crmAiExclusionsSectionsToHtml(array $sections): string
{
    $meta = crmAiExclusionsSectionMeta();
    $html = '';

    foreach ($meta as $key => $info) {
        $rawItems = $sections[$key] ?? [];
        if (!is_array($rawItems)) {
            continue;
        }
        $bullets = [];
        foreach ($rawItems as $item) {
            if (is_array($item)) {
                $item = (string) ($item['html'] ?? $item['text'] ?? $item['title'] ?? $item['label'] ?? '');
            }
            $formatted = crmAiInclusionsFormatBulletHtml((string) $item);
            if ($formatted === '') {
                continue;
            }
            $bullets[] = $formatted;
            if (count($bullets) >= 20) {
                break;
            }
        }
        if (!$bullets) {
            continue;
        }

        $html .= '<div class="q-ai-excl-sec" data-sec="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '">';
        $html .= '<p class="q-ai-excl-sec-title">'
            . '<i class="' . htmlspecialchars($info['icon'], ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></i> '
            . '<strong>' . htmlspecialchars($info['label'], ENT_QUOTES, 'UTF-8') . '</strong>'
            . '</p>';
        $html .= '<ul>';
        foreach ($bullets as $b) {
            $html .= '<li>' . $b . '</li>';
        }
        $html .= '</ul></div>';
    }

    if ($html === '') {
        return '';
    }

    return '<div data-q-ai-exclusions="1" class="q-ai-excl-doc">' . $html . '</div>';
}

/**
 * @param array<string, mixed> $sections
 * @return array<string, array<int, string>>
 */
function crmAiNormalizeExclusionsSections(array $sections): array
{
    $aliases = [
        'airfare' => 'airfare',
        'air fare' => 'airfare',
        'flights' => 'airfare',
        'flight' => 'airfare',
        'accommodation' => 'accommodation',
        'hotel' => 'accommodation',
        'hotels' => 'accommodation',
        'stay' => 'accommodation',
        'meals' => 'meals',
        'meal' => 'meals',
        'food' => 'meals',
        'sightseeing' => 'sightseeing',
        'sightseeing & activities' => 'sightseeing',
        'activities' => 'sightseeing',
        'tours' => 'sightseeing',
        'transfers' => 'transfers',
        'transportation' => 'transfers',
        'transport' => 'transfers',
        'other' => 'other',
        'other exclusions' => 'other',
        'misc' => 'other',
        'miscellaneous' => 'other',
        'personal' => 'other',
        'visa' => 'other',
        'insurance' => 'other',
    ];

    $out = [
        'airfare' => [],
        'accommodation' => [],
        'meals' => [],
        'sightseeing' => [],
        'transfers' => [],
        'other' => [],
    ];

    foreach ($sections as $key => $items) {
        if (!is_array($items)) {
            continue;
        }
        $normKey = $aliases[strtolower(trim((string) $key))] ?? '';
        if ($normKey === '' || !isset($out[$normKey])) {
            $normKey = 'other';
        }
        foreach ($items as $item) {
            if (is_array($item)) {
                $item = (string) ($item['html'] ?? $item['text'] ?? $item['title'] ?? '');
            }
            $item = trim((string) $item);
            if ($item === '') {
                continue;
            }
            $out[$normKey][] = $item;
        }
    }

    return $out;
}

/**
 * @param array<string, mixed> $context
 */
function crmAiNormalizeExclusionsContext(array $context): array
{
    $base = crmAiNormalizeInclusionsContext($context);
    $inclusionsText = trim((string) ($context['inclusions_text'] ?? $context['inclusion_text'] ?? ''));
    if ($inclusionsText === '' && !empty($context['inclusions_html'])) {
        $inclusionsText = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $context['inclusions_html'])) ?? '');
    }
    $base['inclusions_text'] = mb_substr($inclusionsText, 0, 8000);
    $base['tour']['tour_type'] = trim((string) (
        (is_array($context['tour'] ?? null) ? ($context['tour']['tour_type'] ?? '') : '')
    ));
    return $base;
}

/**
 * Deterministic exclusions from booking facts + current inclusions (no generic spam).
 *
 * @param array<string, mixed> $context
 */
function crmAiInstantExclusions(array $context): array
{
    $ctx = crmAiNormalizeExclusionsContext($context);
    $incl = strtolower((string) ($ctx['inclusions_text'] ?? ''));
    $sections = [
        'airfare' => [],
        'accommodation' => [],
        'meals' => [],
        'sightseeing' => [],
        'transfers' => [],
        'other' => [],
    ];

    $covered = static function (array $needles) use ($incl): bool {
        foreach ($needles as $n) {
            $n = strtolower(trim((string) $n));
            if ($n !== '' && $incl !== '' && strpos($incl, $n) !== false) {
                return true;
            }
        }
        return false;
    };

    $hasFlights = !empty($ctx['flights']);
    if ($hasFlights || $covered(['airfare', 'air fare', 'return airfare', 'air ticket', 'flight'])) {
        if (!$covered(['excess baggage', 'extra baggage'])) {
            $sections['airfare'][] = 'Excess baggage charges beyond the free allowance mentioned in the inclusions.';
        }
    } else {
        $sections['airfare'][] = 'Airfare / air tickets (unless specifically mentioned in the inclusions).';
    }

    if (!$covered(['visa', 'tourist visa'])) {
        $sections['other'][] = 'Visa fees, immigration charges, and related documentation costs.';
    }

    if (!$covered(['travel insurance', 'insurance'])) {
        $sections['other'][] = 'Travel insurance of any kind.';
    }

    if (!$covered(['tips', 'gratuity', 'porterage', 'porter'])) {
        $sections['other'][] = 'Tips, porterage, and personal expenses.';
    }

    $mealCovered = $covered(['breakfast', 'lunch', 'dinner', 'meal plan', 'meals', 'cp', 'map', 'ap']);
    if (!$mealCovered) {
        $sections['meals'][] = 'Meals other than those specifically mentioned in the inclusions.';
    } else {
        $sections['meals'][] = 'Any meals not listed in the inclusions / meal plan.';
    }

    if (!$covered(['entrance', 'entry fee', 'monument', 'ticket']) && empty($ctx['itinerary'])) {
        $sections['sightseeing'][] = 'Entrance fees to monuments, parks, and attractions not mentioned in the inclusions.';
    } elseif (!$covered(['optional', 'personal sightseeing'])) {
        $sections['sightseeing'][] = 'Optional tours and activities not mentioned in the inclusions.';
    }

    if (!$covered(['transfer', 'airport transfer', 'private transportation', 'cab', 'taxi'])) {
        $sections['transfers'][] = 'Any transfers or transportation not mentioned in the inclusions.';
    }

    if (!$covered(['gst', 'taxes', 'tcs'])) {
        $sections['other'][] = 'GST, TCS, and any government taxes not included in the quoted price.';
    }

    $sections['other'][] = 'Anything not specifically mentioned in the inclusions.';

    $sections = crmAiNormalizeExclusionsSections($sections);
    $html = crmAiExclusionsSectionsToHtml($sections);

    $flat = [];
    foreach ($sections as $list) {
        foreach ($list as $line) {
            $t = trim(strip_tags((string) $line));
            if ($t !== '') {
                $flat[] = $t;
            }
        }
    }

    $missing = [];
    if (($ctx['tour']['destination'] ?? '') === '') {
        $missing[] = 'destination';
    }
    if ($incl === '') {
        $missing[] = 'inclusions content';
    }
    if (!$ctx['flights'] && !$ctx['hotels'] && !$ctx['itinerary'] && $incl === '') {
        $missing[] = 'flights/hotels/itinerary/inclusions details';
    }

    if ($html === '') {
        return [
            'ok' => false,
            'error' => 'Not enough booking data to build exclusions. Add tour details or inclusions first.',
            'missing' => $missing,
        ];
    }

    $message = '';
    if ($missing) {
        $message = 'Generated from available data only. Missing: ' . implode(', ', $missing) . '.';
    }

    return [
        'ok' => true,
        'source' => 'instant',
        'message' => $message,
        'items' => $flat,
        'sections' => $sections,
        'exclusions_html' => $html,
        'missing' => $missing,
    ];
}

/**
 * @param array<string, mixed> $context
 */
function crmAiBuildExclusionsPrompt(array $context): string
{
    $ctx = crmAiNormalizeExclusionsContext($context);
    $facts = json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($facts === false) {
        $facts = '{}';
    }

    $prompt = "You are a professional travel quotation writer for Multizone Travels (India).\n";
    $prompt .= "Task: Generate EXCLUSIONS for a quotation. Compare carefully against CURRENT_INCLUSIONS.\n\n";
    $prompt .= "CRITICAL RULES:\n";
    $prompt .= "1. Read CURRENT_INCLUSIONS first. Do NOT list anything already included or clearly covered there.\n";
    $prompt .= "2. Do NOT repeat, rephrase, or contradict inclusion items.\n";
    $prompt .= "3. Suggest only relevant package exclusions based on booking facts (services present / absent).\n";
    $prompt .= "4. Avoid generic filler lists that ignore the booking. Prefer specific, professional wording.\n";
    $prompt .= "5. If airfare/visa/meals/transfers ARE already in inclusions, do not exclude the same items.\n";
    $prompt .= "6. You may exclude related extras that are typically not covered (e.g. excess baggage when airfare is included).\n\n";
    $prompt .= "OUTPUT FORMAT (JSON only):\n";
    $prompt .= "{\n";
    $prompt .= "  \"sections\": {\n";
    $prompt .= "    \"airfare\": [\"...\"],\n";
    $prompt .= "    \"accommodation\": [\"...\"],\n";
    $prompt .= "    \"meals\": [\"...\"],\n";
    $prompt .= "    \"sightseeing\": [\"...\"],\n";
    $prompt .= "    \"transfers\": [\"...\"],\n";
    $prompt .= "    \"other\": [\"...\"]\n";
    $prompt .= "  },\n";
    $prompt .= "  \"notes\": \"optional note\"\n";
    $prompt .= "}\n\n";
    $prompt .= "SECTION RULES:\n";
    $prompt .= "- Use ONLY these section keys: airfare, accommodation, meals, sightseeing, transfers, other.\n";
    $prompt .= "- Omit empty sections.\n";
    $prompt .= "- Each section value is an array of HTML-ready bullet strings (only <strong> and <em> tags allowed).\n";
    $prompt .= "- Keep bullets concise and professional.\n\n";
    $prompt .= "BOOKING_DATA:\n" . $facts . "\n";
    $prompt .= "\nCURRENT_INCLUSIONS (do not duplicate these):\n";
    $prompt .= (($ctx['inclusions_text'] ?? '') !== '' ? $ctx['inclusions_text'] : '(empty — generate cautious exclusions from booking facts only)') . "\n";

    if ($ctx['context_text'] !== '') {
        $prompt .= "\nEDITOR_CONTEXT:\n" . $ctx['context_text'] . "\n";
    }
    if ($ctx['notes'] !== '') {
        $prompt .= "\nUSER_NOTES:\n" . $ctx['notes'] . "\n";
    }

    return $prompt;
}

/**
 * @param array<string, mixed> $context
 */
function crmAiSuggestExclusions(array $context): array
{
    $instant = crmAiInstantExclusions($context);
    if (!crmAiUseGemini()) {
        if (!$instant['ok']) {
            return $instant;
        }
        $instant['message'] = trim(
            ($instant['message'] ?? '')
            . (crmAiGeminiApiKey() === ''
                ? ' (Gemini key not configured — used booking facts only.)'
                : ' (Gemini AI disabled in ai_config — used booking facts only. Set use_gemini_ai to true to enable.)')
        );
        return $instant;
    }

    $prompt = crmAiBuildExclusionsPrompt($context);
    $result = crmAiCallGemini($prompt, 'gemini-3.5-flash-lite', 45, crmAiGeminiModels());
    if (!$result['ok']) {
        if (crmAiIsQuotaOrRateError($result['error'] ?? '') && !empty($instant['ok'])) {
            $instant['message'] = 'Gemini busy / quota reached — exclusions built from booking facts only. Click Generate again in a moment.';
            return $instant;
        }
        if (!empty($instant['ok'])) {
            $instant['message'] = 'AI unavailable (' . ($result['error'] ?? 'error') . ') — exclusions built from booking facts only.';
            return $instant;
        }
        return $result;
    }

    $data = is_array($result['data'] ?? null) ? $result['data'] : [];
    $sections = [];
    if (!empty($data['sections']) && is_array($data['sections'])) {
        $sections = $data['sections'];
    } elseif (!empty($data['items']) && is_array($data['items'])) {
        $sections = ['other' => $data['items']];
    } elseif (!empty($data['exclusions']) && is_array($data['exclusions'])) {
        $sections = ['other' => $data['exclusions']];
    }

    $sections = crmAiNormalizeExclusionsSections($sections);
    $html = crmAiExclusionsSectionsToHtml($sections);
    if ($html === '') {
        if (!empty($instant['ok'])) {
            $instant['message'] = 'AI returned empty exclusions — used booking facts instead.';
            return $instant;
        }
        return ['ok' => false, 'error' => 'AI returned an empty exclusions list.'];
    }

    $flat = [];
    foreach ($sections as $list) {
        foreach ($list as $line) {
            $t = trim(strip_tags((string) $line));
            if ($t !== '') {
                $flat[] = $t;
            }
        }
    }

    return [
        'ok' => true,
        'source' => 'ai',
        'message' => trim((string) ($data['notes'] ?? '')),
        'items' => $flat,
        'sections' => $sections,
        'exclusions_html' => $html,
        'missing' => $instant['missing'] ?? [],
    ];
}
