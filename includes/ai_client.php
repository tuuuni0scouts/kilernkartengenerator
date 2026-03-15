<?php
/**
 * Multi-Provider AI Client
 *
 * Unterstützt:
 *  - OpenAI          (api.openai.com)
 *  - Mistral AI      (api.mistral.ai)  – inkl. Free Tier
 *  - Anthropic/Claude
 *  - Ollama          (lokal, OpenAI-kompatibel)
 *  - Custom          (beliebige OpenAI-kompatible API)
 */

class AiClient {

    private string $provider;
    private string $apiKey;
    private string $model;
    private string $baseUrl;

    // Provider-Konfiguration
    private const PROVIDERS = [
        'openai'   => ['url' => 'https://api.openai.com/v1',         'type' => 'openai'],
        'mistral'  => ['url' => 'https://api.mistral.ai/v1',         'type' => 'openai'],
        'claude'   => ['url' => 'https://api.anthropic.com/v1',      'type' => 'anthropic'],
        'groq'     => ['url' => 'https://api.groq.com/openai/v1',    'type' => 'openai'],
        'ollama'   => ['url' => 'http://localhost:11434/v1',          'type' => 'openai'],
        'custom'   => ['url' => '',                                   'type' => 'openai'],
    ];

    public function __construct(array $config) {
        $this->provider = strtolower($config['provider'] ?? 'mistral');
        $this->apiKey   = trim($config['api_key'] ?? '');
        $this->model    = trim($config['model'] ?? '');
        $this->baseUrl  = rtrim(trim($config['base_url'] ?? ''), '/');

        // Base-URL aus Provider-Defaults wenn nicht manuell gesetzt
        if (empty($this->baseUrl) && isset(self::PROVIDERS[$this->provider])) {
            $this->baseUrl = self::PROVIDERS[$this->provider]['url'];
        }

        // Standard-Modelle
        if (empty($this->model)) {
            $this->model = match($this->provider) {
                'openai'  => DEFAULT_MODEL_OPENAI,
                'mistral' => DEFAULT_MODEL_MISTRAL,
                'claude'  => DEFAULT_MODEL_CLAUDE,
                'ollama'  => DEFAULT_MODEL_OLLAMA,
                'groq'    => 'llama-3.3-70b-versatile',
                default   => 'gpt-3.5-turbo',
            };
        }
    }

    /**
     * Sendet eine Chat-Anfrage an die KI und gibt den Antworttext zurück.
     */
    public function chat(string $systemPrompt, string $userMessage): string {
        $type = self::PROVIDERS[$this->provider]['type'] ?? 'openai';

        if ($type === 'anthropic') {
            return $this->callAnthropic($systemPrompt, $userMessage);
        }
        return $this->callOpenAiCompatible($systemPrompt, $userMessage);
    }

    // ---- OpenAI-kompatible APIs (OpenAI, Mistral, Ollama, Custom) --------

    private function callOpenAiCompatible(string $system, string $user): string {
        $payload = [
            'model'    => $this->model,
            'messages' => [
                ['role' => 'system',  'content' => $system],
                ['role' => 'user',    'content' => $user],
            ],
            'temperature' => 0.3,
            'max_tokens'  => 4096,
        ];

        $headers = [
            'Content-Type: application/json',
        ];

        if (!empty($this->apiKey)) {
            $headers[] = 'Authorization: Bearer ' . $this->apiKey;
        }

        $response = $this->httpPost(
            $this->baseUrl . '/chat/completions',
            $payload,
            $headers
        );

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Ungültige JSON-Antwort vom KI-Provider: ' . substr($response, 0, 500));
        }

        if (isset($data['error'])) {
            throw new RuntimeException('KI-API Fehler: ' . ($data['error']['message'] ?? json_encode($data['error'])));
        }

        return $data['choices'][0]['message']['content'] ?? '';
    }

    // ---- Anthropic / Claude -----------------------------------------------

    private function callAnthropic(string $system, string $user): string {
        $payload = [
            'model'      => $this->model,
            'max_tokens' => 4096,
            'system'     => $system,
            'messages'   => [
                ['role' => 'user', 'content' => $user],
            ],
        ];

        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: 2023-06-01',
        ];

        $response = $this->httpPost(
            $this->baseUrl . '/messages',
            $payload,
            $headers
        );

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Ungültige JSON-Antwort von Anthropic: ' . substr($response, 0, 500));
        }

        if (isset($data['error'])) {
            throw new RuntimeException('Anthropic API Fehler: ' . ($data['error']['message'] ?? json_encode($data['error'])));
        }

        return $data['content'][0]['text'] ?? '';
    }

    // ---- HTTP-Helper -------------------------------------------------------

    private function httpPost(string $url, array $payload, array $headers): string {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        $body  = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0) {
            throw new RuntimeException('cURL Fehler (' . $errno . '): ' . $error);
        }

        if ($code >= 400) {
            $errData = json_decode($body, true);
            $msg = $errData['error']['message'] ?? $errData['message'] ?? substr($body, 0, 300);
            throw new RuntimeException("HTTP $code vom KI-Provider: $msg");
        }

        return $body;
    }
}
