<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AIService
{
    /**
     * Call the configured AI provider with a prompt.
     * Supports multiple API keys separated by commas.
     * Automatically falls back to the next key if one fails/exhausts.
     *
     * @param string $prompt
     * @return array
     */
    public static function call(string $prompt): array
    {
        $provider = config('services.ai.provider', 'ninerouter');
        $providerConfig = config("services.ai.providers.{$provider}");

        if (empty($providerConfig) || empty($providerConfig['key'])) {
            Log::error("API key is not configured for provider: {$provider} in .env file.");
            return [
                'error' => "API Key untuk provider '" . strtoupper($provider) . "' belum diisi di berkas .env Anda."
            ];
        }

        $rawKeys = $providerConfig['key'];
        $model = $providerConfig['model'];

        // Split comma-separated keys and trim spaces
        $apiKeys = array_filter(array_map('trim', explode(',', $rawKeys)));

        if (empty($apiKeys)) {
            Log::error("No valid API keys found after parsing for provider: {$provider}");
            return [
                'error' => "API Key untuk provider '" . strtoupper($provider) . "' kosong atau tidak valid."
            ];
        }

        $lastError = 'Unknown error';
        $totalKeys = count($apiKeys);

        foreach ($apiKeys as $index => $apiKey) {
            $keyIndexNum = $index + 1;
            Log::info("Attempting AI generation with {$provider} using API Key {$keyIndexNum} of {$totalKeys}...");

            try {
                // 170 seconds: the callers allow 180 (set_time_limit) for the whole request
                $result = static::requestRaw($provider, $providerConfig, $apiKey, $model, $prompt, true, 170);
                if (! empty($result['unsupported'])) {
                    return ['error' => $result['error']];
                }
                if (! $result['ok']) {
                    $lastError = $result['error'];
                    Log::warning(strtoupper($provider) . " API key index {$keyIndexNum} failed. Response: {$lastError}");
                    continue;
                }
                $rawJson = $result['text'];

                if ($rawJson !== null) {
                    // Clean up code block ticks if AI accidentally wraps it
                    $rawJson = trim($rawJson);

                    // 1. Remove <think>...</think> tags (e.g. DeepSeek R1, Qwen3 thinking models)
                    if (preg_match('/<think>.*?<\/think>/is', $rawJson)) {
                        $rawJson = preg_replace('/<think>.*?<\/think>/is', '', $rawJson);
                        $rawJson = trim($rawJson);
                    }

                    // 2. Strip markdown code block wrappers
                    if (Str::startsWith($rawJson, '```json')) {
                        $rawJson = Str::after($rawJson, '```json');
                    } elseif (Str::startsWith($rawJson, '```')) {
                        $rawJson = Str::after($rawJson, '```');
                    }
                    if (Str::endsWith($rawJson, '```')) {
                        $rawJson = Str::beforeLast($rawJson, '```');
                    }
                    $rawJson = trim($rawJson);

                    // 3. Extract first JSON object block (handles conversational prefix/suffix)
                    if (!Str::startsWith($rawJson, '{')) {
                        if (preg_match('/\{.*\}/s', $rawJson, $matches)) {
                            $rawJson = $matches[0];
                        }
                    }

                    // 4. Sanitize JSON (remove comments, trailing commas, escape literal control characters).
                    //    Only when needed: in valid JSON a "//" inside a text would be cut off as a comment
                    if (! is_array(json_decode($rawJson, true))) {
                        $rawJson = static::sanitizeJson($rawJson);
                    }

                    // 5. Attempt to repair truncated JSON (model cut off mid-response)
                    //    Count unmatched braces and close them
                    $data = json_decode($rawJson, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $repaired = static::repairTruncatedJson($rawJson);
                        if ($repaired !== null) {
                            $data = json_decode($repaired, true);
                            if (json_last_error() === JSON_ERROR_NONE) {
                                Log::warning("{$provider} response was truncated and auto-repaired.");
                                $rawJson = $repaired;
                            }
                        }
                    }

                    if (json_last_error() !== JSON_ERROR_NONE || (empty($data['title']) && ($data['ui_only'] ?? false) !== true)) {
                        $jsonErrorMsg = json_last_error_msg();
                        $tailSnippet  = mb_substr($rawJson, -300);
                        
                        // Save the full raw JSON to a file for debugging
                        file_put_contents(storage_path('logs/raw_json_fail.json'), $rawJson);
                        
                        Log::error("Failed to parse JSON response from {$provider} (key index {$keyIndexNum}). JSON error: {$jsonErrorMsg}. Saved full JSON to storage/logs/raw_json_fail.json. Tail of raw response: ...{$tailSnippet}");
                        $lastError = 'Gagal melakukan parsing JSON dari model AI. (' . $jsonErrorMsg . ')';
                        continue;
                    }

                    Log::info("AI generation with {$provider} succeeded using API Key {$keyIndexNum} of {$totalKeys}.");
                    return ['success' => true, 'data' => $data];
                }

            } catch (\Exception $e) {
                $lastError = $e->getMessage();
                Log::error("Exception occurred using {$provider} API key index {$keyIndexNum}: {$lastError}");
                continue;
            }
        }

        // If we get here, all API keys failed
        Log::error("All {$totalKeys} API keys for provider {$provider} failed.");
        return [
            'error' => "Semua API Key (" . $totalKeys . ") untuk " . strtoupper($provider) . " gagal digunakan atau habis kuotanya. Error terakhir: {$lastError}"
        ];
    }

    /**
     * Run call() or complete() again when it failed: one slow or broken answer is no reason to give up.
     * Not when the server is out of reach or the first attempt already took more than two minutes.
     */
    public static function retry(callable $ask, int $limit = 320): array
    {
        $started = time();
        @set_time_limit($limit);
        $result = $ask();
        if (isset($result['error']) && ! ProjectStudio::isBlocked($result['error']) && time() - $started < 120) {
            sleep(2);
            $result = $ask();
        }

        return $result;
    }

    /**
     * Free-form completion used by the Project Studio (screen plans and UI code).
     * Unlike call(), this does not force the PRD JSON contract and never runs sanitizeJson(),
     * which would corrupt code (it strips "//" comments and trailing commas).
     *
     * @return array ['success' => true, 'text' => string] | ['success' => true, 'data' => array] (json) | ['error' => string]
     */
    public static function complete(string $prompt, bool $json = false, int $timeout = 180): array
    {
        $provider = config('services.ai.provider', 'ninerouter');
        $providerConfig = config("services.ai.providers.{$provider}");

        if (empty($providerConfig) || empty($providerConfig['key'])) {
            return ['error' => "API Key untuk provider '" . strtoupper($provider) . "' belum diisi di berkas .env Anda."];
        }

        $apiKeys = array_filter(array_map('trim', explode(',', $providerConfig['key'])));
        if (empty($apiKeys)) {
            return ['error' => "API Key untuk provider '" . strtoupper($provider) . "' kosong atau tidak valid."];
        }

        $lastError = 'Unknown error';
        foreach (array_values($apiKeys) as $index => $apiKey) {
            $keyIndexNum = $index + 1;

            try {
                $result = static::requestRaw($provider, $providerConfig, $apiKey, $providerConfig['model'], $prompt, $json, $timeout);
                if (! empty($result['unsupported'])) {
                    return ['error' => $result['error']];
                }
                if (! $result['ok']) {
                    $lastError = $result['error'];
                    Log::warning(strtoupper($provider) . " completion with key index {$keyIndexNum} failed. Response: {$lastError}");
                    continue;
                }

                $text = trim(preg_replace('/<think>.*?<\/think>/is', '', (string) $result['text']) ?? '');
                if ($text === '') {
                    $lastError = 'Respons AI kosong.';
                    continue;
                }

                if (! $json) {
                    return ['success' => true, 'text' => $text];
                }

                // JSON mode: strip code fences, take the outermost object and decode it as-is
                $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text) ?? $text;
                if (preg_match('/\{.*\}/s', $text, $matches)) {
                    $text = $matches[0];
                }
                $data = json_decode($text, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
                    return ['success' => true, 'data' => $data];
                }
                $lastError = 'Gagal membaca JSON dari model AI. (' . json_last_error_msg() . ')';
            } catch (\Exception $e) {
                $lastError = $e->getMessage();
                Log::error("Exception during {$provider} completion with key index {$keyIndexNum}: {$lastError}");
            }
        }

        return ['error' => 'AI belum berhasil merespons. Coba lagi sebentar ya. (' . Str::limit($lastError, 200) . ')'];
    }

    /**
     * Send one prompt to the configured provider with a single API key and return the raw text reply.
     *
     * @return array ['ok' => true, 'text' => string] | ['ok' => false, 'error' => string, 'unsupported' => bool]
     */
    protected static function requestRaw(string $provider, array $providerConfig, string $apiKey, string $model, string $prompt, bool $json, int $timeout): array
    {
        if ($provider === 'gemini') {
            $payload = ['contents' => [['parts' => [['text' => $prompt]]]]];
            if ($json) {
                $payload['generationConfig'] = ['responseMimeType' => 'application/json'];
            }

            $response = Http::timeout($timeout)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . $apiKey,
                $payload
            );

            if (! $response->successful()) {
                return ['ok' => false, 'error' => $response->body() ?: $response->reason()];
            }

            return ['ok' => true, 'text' => $response->json('candidates.0.content.parts.0.text') ?? ''];
        }

        if (in_array($provider, ['openai', 'xai', 'deepseek', 'openrouter', 'iyh', 'ninerouter'])) {
            $endpoints = [
                'openai' => 'https://api.openai.com/v1/chat/completions',
                'xai' => 'https://api.x.ai/v1/chat/completions',
                'deepseek' => 'https://api.deepseek.com/chat/completions',
                'openrouter' => 'https://openrouter.ai/api/v1/chat/completions',
                'iyh' => 'https://api.iyh.app/v1/chat/completions',
                'ninerouter' => rtrim($providerConfig['url'] ?? 'https://api.9router.com/v1', '/') . '/chat/completions',
            ];

            $request = Http::timeout($timeout)->withToken($apiKey);

            if ($provider === 'openrouter') {
                $request->withHeaders([
                    'HTTP-Referer' => config('app.url', 'http://localhost:8000'),
                    'X-Title' => config('app.name', 'Ideora'),
                ]);
            }

            $payload = [
                'model' => $model,
                'messages' => [
                    ['role' => 'user', 'content' => $prompt],
                ],
                'stream' => false,
            ];
            if ($json) {
                $payload['response_format'] = ['type' => 'json_object'];
            }

            $response = $request->post($endpoints[$provider], $payload);

            if (! $response->successful()) {
                return ['ok' => false, 'error' => $response->body() ?: $response->reason()];
            }

            $rawBody = $response->body();
            if (! Str::startsWith(trim($rawBody), 'data:')) {
                return ['ok' => true, 'text' => $response->json('choices.0.message.content') ?? ''];
            }

            // Some routers stream Server-Sent Events even when stream=false
            $text = '';
            foreach (explode("\n", $rawBody) as $line) {
                $line = trim($line);
                if (! Str::startsWith($line, 'data:')) {
                    continue;
                }
                $dataText = trim(Str::after($line, 'data:'));
                if ($dataText === '[DONE]') {
                    continue;
                }
                $chunk = json_decode($dataText, true);
                if (isset($chunk['choices'][0]['delta']['content'])) {
                    $text .= $chunk['choices'][0]['delta']['content'];
                }
            }

            return ['ok' => true, 'text' => $text];
        }

        if ($provider === 'anthropic') {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                    'content-type' => 'application/json',
                ])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $model,
                    'max_tokens' => $json ? 8192 : 16000,
                    'messages' => [
                        ['role' => 'user', 'content' => $prompt],
                    ],
                ]);

            if (! $response->successful()) {
                return ['ok' => false, 'error' => $response->body() ?: $response->reason()];
            }

            return ['ok' => true, 'text' => $response->json('content.0.text') ?? ''];
        }

        return ['ok' => false, 'unsupported' => true, 'error' => "Provider AI '" . strtoupper($provider) . "' tidak didukung."];
    }

    /**
     * Sanitize JSON string before decoding.
     * Removes JavaScript-style comments, trailing commas, and escapes literal control characters.
     *
     * @param string $json
     * @return string
     */
    protected static function sanitizeJson(string $json): string
    {
        // 1. Remove comments
        // Multi-line comments: /* ... */
        $json = preg_replace('#/\*.*?\*/#s', '', $json);
        // Single-line comments: // ..., but ignore double-slashes in URLs (http:// or https://)
        $json = preg_replace('#^[ \t]*//.*$#m', '', $json); 
        $json = preg_replace('#(?<!:|http:|https:)//.*$#m', '', $json); 

        // 2. Remove trailing commas before closing braces/brackets
        $json = preg_replace('/,\s*([\]}])/m', '$1', $json);

        // 3. Fix unescaped literal control characters inside double quotes
        $len = strlen($json);
        $clean = '';
        $inString = false;
        $escape = false;

        for ($i = 0; $i < $len; $i++) {
            $char = $json[$i];

            if ($escape) {
                $clean .= $char;
                $escape = false;
                continue;
            }

            if ($char === '\\' && $inString) {
                $clean .= $char;
                $escape = true;
                continue;
            }

            if ($char === '"') {
                $inString = !$inString;
                $clean .= $char;
                continue;
            }

            if ($inString) {
                if ($char === "\n") {
                    $clean .= '\n';
                } elseif ($char === "\r") {
                    $clean .= '\r';
                } elseif ($char === "\t") {
                    $clean .= '\t';
                } else {
                    $clean .= $char;
                }
            } else {
                $clean .= $char;
            }
        }

        return $clean;
    }

    /**
     * Attempt to repair a truncated JSON string by closing any unmatched braces/brackets.
     * This handles cases where a model's response is cut off before completion (e.g. token limit).
     *
     * @param string $json
     * @return string|null Repaired JSON string, or null if it cannot be repaired.
     */
    protected static function repairTruncatedJson(string $json): ?string
    {
        $stack      = [];
        $inString   = false;
        $escape     = false;
        $lastGoodPos = 0;

        for ($i = 0, $len = strlen($json); $i < $len; $i++) {
            $char = $json[$i];

            if ($escape) {
                $escape = false;
                continue;
            }
            if ($char === '\\' && $inString) {
                $escape = true;
                continue;
            }
            if ($char === '"') {
                $inString = !$inString;
                if (!$inString) {
                    $lastGoodPos = $i;
                }
                continue;
            }
            if ($inString) {
                continue;
            }

            if ($char === '{' || $char === '[') {
                $stack[] = $char === '{' ? '}' : ']';
            } elseif ($char === '}' || $char === ']') {
                if (!empty($stack) && end($stack) === $char) {
                    array_pop($stack);
                    $lastGoodPos = $i;
                }
            } elseif (!in_array($char, [',', ':', ' ', "\n", "\r", "\t"])) {
                $lastGoodPos = $i;
            }
        }

        if (empty($stack)) {
            // JSON is already balanced
            return $json;
        }

        // Trim trailing comma or whitespace before closing
        $truncated = rtrim(substr($json, 0, $lastGoodPos + 1), ", \t\n\r");

        // Close all open containers in reverse order
        $repaired = $truncated . implode('', array_reverse($stack));

        // Validate repaired result
        json_decode($repaired);
        return json_last_error() === JSON_ERROR_NONE ? $repaired : null;
    }
}
