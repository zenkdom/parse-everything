# parse-everything/client

[![Packagist version](https://img.shields.io/badge/packagist-v2.1.1-orange.svg)](https://packagist.org/packages/parse-everything/client)
[![Free Credits](https://img.shields.io/badge/Free%20Tier-10%2C000%20Credits-green.svg)](https://parse-everything.com)
[![Cloud Browser](https://img.shields.io/badge/Cloud%20Browser-Playwright%20CDP-blueviolet.svg)](https://browser.parse-everything.com)

Official PHP SDK for [Parse Everything](https://parse-everything.com) & [Cloud Browser](https://browser.parse-everything.com) — Anti-Bot Scraping API, Web Screenshot API, and Remote Headless Chromium CDP Cluster.

- **Fast TLS Core (`render_js => false`)**: `10 credits` per HTTP 200–399 extraction.
- **Full Chromium Render (`render_js => true`) / Web Screenshot API / Cloud Browser CDP**: `50 credits` per successful extraction or screenshot.
- **Zero-Risk Policy**: Failed, blocked, or unreachable requests cost **0 credits**.

---

## Installation

```bash
composer require parse-everything/client
```

---

## Usage Examples

### 1. Single URL Scraping (`/api/v1/extract`)

```php
use ParseEverything\Client;

$client = new Client('pe_live_YOUR_API_KEY');

$result = $client->scrape([
    'target_url' => 'https://parse-everything.com/demo/cloudflare',
    'country_code' => 'US',
    'render_js' => true,
    'extract_text' => true,
    'selectors' => ['title' => 'h1', 'price' => '.price'],
]);

echo "HTTP Status: " . $result['data']['http_status'] . PHP_EOL;
echo "Clean Text: " . ($result['data']['cleaned_text'] ?? '') . PHP_EOL;
```

### 2. Cloud Browser & Batch Jobs

```php
// One-shot headless browser render (/v1/page/scrape)
$page = $client->scrapePage([
    'url' => 'https://example.com',
    'waitForSelector' => 'h1',
    'extractText' => true,
]);

// Async batch + polling
$batch = $client->batch(['https://example.com/1', 'https://example.com/2']);
$status = $client->getBatch($batch['batch_id']);
```

### 3. Web Screenshot API (`/api/v1/screenshot` & `/v1/page/screenshot`)

```php
// JSON metadata + base64 screenshot
$shot = $client->screenshot([
    'target_url' => 'https://example.com',
    'format' => 'webp',
    'full_page' => true,
    'dark_mode' => true,
    'block_ads' => true,
]);
echo "Captured {$shot['width']}x{$shot['height']} ({$shot['size_bytes']} bytes)\n";

// Binary PNG bytes via Cloud Browser
$pngBytes = $client->screenshotPage([
    'url' => 'https://example.com',
    'format' => 'png',
    'responseType' => 'binary',
]);
file_put_contents('hero.png', $pngBytes);
```

### 4. Webhook Signature Verification (`X-Parse-Signature`)

```php
$isValid = Client::verifyWebhookSignature(
    file_get_contents('php://input'),
    $_SERVER['HTTP_X_PARSE_SIGNATURE'] ?? '',
    'whsec_your_secret'
);
```
