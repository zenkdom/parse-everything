<?php

namespace ParseEverything;

class Client
{
    private const USER_AGENT = 'ParseEverything-PhpSDK/2.1.0';

    private string $apiKey;
    private string $baseUrl;
    private string $browserUrl;

    public function __construct(
        string $apiKey,
        string $baseUrl = 'https://parse-everything.com',
        string $browserUrl = 'https://browser.parse-everything.com'
    ) {
        if (trim($apiKey) === '') {
            throw new \InvalidArgumentException('API key is required. Get 10,000 free credits at https://parse-everything.com');
        }
        $this->apiKey = trim($apiKey);
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->browserUrl = rtrim($browserUrl, '/');
    }

    /**
     * @return array|string Returns decoded associative array or raw binary string when $expectBinary is true.
     */
    private function request(string $url, string $method = 'GET', ?array $payload = null, int $timeout = 45, string $errPrefix = 'API Error', bool $expectBinary = false)
    {
        $ch = curl_init($url);
        $headers = [
            'Accept: ' . ($expectBinary ? '*/*' : 'application/json'),
            'Authorization: Bearer ' . $this->apiKey,
            'User-Agent: ' . self::USER_AGENT,
        ];
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            $encoded = ($payload === []) ? '{}' : json_encode($payload, JSON_UNESCAPED_SLASHES);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $encoded === false ? '{}' : $encoded);
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $headers,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \RuntimeException('cURL Error: ' . $error);
        }

        if ($expectBinary && $httpCode < 400) {
            return (string)$response;
        }

        $json = $response ? json_decode($response, true) : [];
        if ($httpCode >= 400) {
            $msg = $json['reason'] ?? $json['message'] ?? $json['error'] ?? $json['detail'] ?? $response;
            throw new \RuntimeException("{$errPrefix} ({$httpCode}): {$msg}");
        }

        return is_array($json) ? $json : [];
    }

    // ------------------------------------------------------------------
    // Scraping REST API (parse-everything.com)
    // ------------------------------------------------------------------

    public function scrape(array $params): array
    {
        $targetUrl = $params['target_url'] ?? $params['url'] ?? null;
        if (empty($targetUrl)) {
            throw new \InvalidArgumentException('target_url (or url) is required');
        }

        $defaultParams = [
            'country_code' => 'US',
            'render_js' => true,
            'auto_detect' => true,
            'method' => 'GET',
        ];
        $params = array_merge($defaultParams, $params);
        $params['target_url'] = $targetUrl;
        $params['method'] = strtoupper((string)($params['method'] ?? 'GET'));

        return $this->request(
            $this->baseUrl . '/api/v1/extract',
            'POST',
            $params,
            (int)($params['timeout'] ?? 40) + 10,
            'API Error'
        );
    }

    public function get(string $url, array $options = []): array
    {
        return $this->scrape(array_merge(['target_url' => $url, 'method' => 'GET'], $options));
    }

    public function post(string $url, $body = null, array $options = []): array
    {
        $params = array_merge(['target_url' => $url, 'method' => 'POST'], $options);
        if ($body !== null) {
            $params['body'] = $body;
        }
        return $this->scrape($params);
    }

    public function put(string $url, $body = null, array $options = []): array
    {
        $params = array_merge(['target_url' => $url, 'method' => 'PUT'], $options);
        if ($body !== null) {
            $params['body'] = $body;
        }
        return $this->scrape($params);
    }

    public function delete(string $url, array $options = []): array
    {
        return $this->scrape(array_merge(['target_url' => $url, 'method' => 'DELETE'], $options));
    }

    public function batch(array $targetUrls, array $options = []): array
    {
        $defaultOptions = [
            'country_code' => 'US',
            'render_js' => true,
        ];
        $payload = array_merge($defaultOptions, $options, ['target_urls' => $targetUrls]);
        return $this->request($this->baseUrl . '/api/v1/batch', 'POST', $payload, 30, 'Batch Error');
    }

    public function getBatch(string $batchId): array
    {
        return $this->request(
            $this->baseUrl . '/api/v1/batch/' . rawurlencode($batchId),
            'GET',
            null,
            20,
            'Batch Poll Error'
        );
    }

    // ------------------------------------------------------------------
    // Cloud Browser & CDP Cluster (browser.parse-everything.com)
    // ------------------------------------------------------------------

    public function getCdpUrl(array $options = []): string
    {
        $wsBase = preg_replace('/^https:/i', 'wss:', preg_replace('/^http:/i', 'ws:', $this->browserUrl));
        $path = !empty($options['sessionId']) ? '/cdp/' . rawurlencode((string)$options['sessionId']) : '/connect';
        $query = ['token' => $this->apiKey];
        if (array_key_exists('stealth', $options)) {
            $query['stealth'] = $options['stealth'] ? 'true' : 'false';
        }
        if (array_key_exists('persistent', $options)) {
            $query['persistent'] = $options['persistent'] ? 'true' : 'false';
        }
        if (!empty($options['proxy'])) {
            $query['proxy'] = (string)$options['proxy'];
        }
        return $wsBase . $path . '?' . http_build_query($query);
    }

    public function createBrowserSession(array $options = []): array
    {
        return $this->request($this->browserUrl . '/v1/sessions', 'POST', $options, 30, 'Browser Session Error');
    }

    public function listBrowserSessions(): array
    {
        return $this->request($this->browserUrl . '/v1/sessions', 'GET', null, 15, 'Browser Session List Error');
    }

    public function getBrowserSession(string $sessionId): array
    {
        return $this->request(
            $this->browserUrl . '/v1/sessions/' . rawurlencode($sessionId),
            'GET',
            null,
            15,
            'Browser Session Error'
        );
    }

    public function closeBrowserSession(string $sessionId): array
    {
        return $this->request(
            $this->browserUrl . '/v1/sessions/' . rawurlencode($sessionId),
            'DELETE',
            null,
            15,
            'Browser Session Close Error'
        );
    }

    public function scrapePage(array $options): array
    {
        if (empty($options['url'])) {
            throw new \InvalidArgumentException('options["url"] is required for scrapePage()');
        }
        $payload = array_merge(['timeout' => 30000, 'extractText' => true], $options);
        return $this->request($this->browserUrl . '/v1/page/scrape', 'POST', $payload, 65, 'Browser Scrape Error');
    }

    /**
     * Capture a full-page, viewport, or CSS element screenshot via /api/v1/screenshot.
     *
     * @return array|string JSON metadata + base64 payload, or raw binary image string when response_type='binary'.
     */
    public function screenshot(array $params)
    {
        $targetUrl = trim((string)($params['target_url'] ?? $params['url'] ?? ''));
        if ($targetUrl === '') {
            throw new \InvalidArgumentException('target_url (or url) is required for screenshot()');
        }
        $responseType = strtolower((string)($params['response_type'] ?? $params['responseType'] ?? 'json'));
        $payload = array_merge([
            'format' => 'png',
            'full_page' => false,
            'width' => 1280,
            'height' => 800,
        ], $params);
        $payload['target_url'] = $targetUrl;
        $payload['response_type'] = $responseType;
        $timeout = max(40, (int)($payload['timeout'] ?? 30) + 20);

        return $this->request(
            $this->baseUrl . '/api/v1/screenshot',
            'POST',
            $payload,
            $timeout,
            'Screenshot Error',
            $responseType === 'binary'
        );
    }

    /**
     * Capture a Chromium screenshot directly on browser.parse-everything.com (/v1/page/screenshot).
     *
     * @return array|string JSON metadata + base64 payload, or raw binary image string when responseType='binary'.
     */
    public function screenshotPage(array $options)
    {
        $targetUrl = trim((string)($options['url'] ?? $options['target_url'] ?? ''));
        if ($targetUrl === '') {
            throw new \InvalidArgumentException('options["url"] is required for screenshotPage()');
        }
        $responseType = strtolower((string)($options['responseType'] ?? $options['response_type'] ?? 'json'));
        $payload = array_merge([
            'format' => 'png',
            'full_page' => false,
            'width' => 1280,
            'height' => 800,
            'timeout' => 30000,
        ], $options);
        $payload['url'] = $targetUrl;
        $payload['response_type'] = $responseType;

        return $this->request(
            $this->browserUrl . '/v1/page/screenshot',
            'POST',
            $payload,
            65,
            'Browser Screenshot Error',
            $responseType === 'binary'
        );
    }

    // ------------------------------------------------------------------
    // Unified Account Settings, Logs & Webhooks
    // ------------------------------------------------------------------

    public function getAccountSettings(): array
    {
        return $this->request($this->baseUrl . '/api/settings.php', 'GET', null, 15, 'Settings Error');
    }

    public function updateAccountSettings(array $settings): array
    {
        return $this->request($this->baseUrl . '/api/settings.php', 'POST', $settings, 15, 'Settings Update Error');
    }

    public function getLogs(int $limit = 30, int $offset = 0): array
    {
        $qs = http_build_query(['limit' => $limit, 'offset' => $offset]);
        return $this->request($this->baseUrl . '/api/v1/logs.php?' . $qs, 'GET', null, 15, 'Logs Error');
    }

    public static function verifyWebhookSignature(string $rawBody, string $headerSignature, string $webhookSecret): bool
    {
        if ($headerSignature === '' || $webhookSecret === '') {
            return false;
        }
        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $webhookSecret);
        return hash_equals($expected, trim($headerSignature));
    }
}
