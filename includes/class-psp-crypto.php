<?php

class PSP_Crypto {
    public static function from_settings() {
        $provider = get_option('psp_crypto_provider'); // 'kraken'
        $apiKey = get_option('psp_crypto_api_key');
        $apiSecret = get_option('psp_crypto_api_secret');

        if ($provider === 'kraken' && $apiKey && $apiSecret) {
            return new PSP_Kraken_Client($apiKey, $apiSecret);
        }

        return null;
    }
}

class PSP_Kraken_Client {
    private $apiKey;
    private $apiSecret;
    private $apiBase;

    public function __construct($apiKey, $apiSecret, $apiBase = 'https://api.kraken.com') {
        $this->apiKey = $apiKey;
        $this->apiSecret = $apiSecret;
        $this->apiBase = rtrim($apiBase, '/');
    }

    public function market_buy_and_withdraw(string $fiatCurrency, string $cryptoAsset, float $fiatAmount, string $withdrawAddress): array {
        // This is a simplified illustrative flow. In production, handle precision, fees, min amounts, and polling for settlement.
        $pair = $this->map_pair($fiatCurrency, $cryptoAsset); // e.g., USD-BTC → XBTUSD

        // 1) Get price to approximate quantity
        $ticker = $this->public_get('/0/public/Ticker', ['pair' => $pair]);
        $last = $this->extract_last_price($ticker, $pair);
        if ($last <= 0) {
            throw new Exception('Failed to fetch market price');
        }

        $volume = $fiatAmount / $last; // approximate

        // 2) Place market buy order
        $orderResp = $this->private_post('/0/private/AddOrder', [
            'pair' => $pair,
            'type' => 'buy',
            'ordertype' => 'market',
            'volume' => $this->format_volume($cryptoAsset, $volume),
            'oflags' => 'fciq',
        ]);

        if (!empty($orderResp['error'])) {
            throw new Exception('Kraken order error: ' . implode('; ', $orderResp['error']));
        }

        // 3) Withdraw crypto
        // Requires a pre-whitelisted address name in Kraken (not raw address). We attempt raw address withdrawal via Kraken's Withdraw API if supported.
        $withdrawResp = $this->private_post('/0/private/Withdraw', [
            'asset' => $this->map_asset($cryptoAsset),
            'key' => $withdrawAddress, // For Kraken, this is often the key name of a saved address
            'amount' => $this->format_volume($cryptoAsset, $volume * 0.99), // leave headroom for fees
        ]);

        if (!empty($withdrawResp['error'])) {
            throw new Exception('Kraken withdraw error: ' . implode('; ', $withdrawResp['error']));
        }

        $refid = $withdrawResp['result']['refid'] ?? null;

        return [
            'order' => $orderResp['result'] ?? null,
            'withdraw' => $withdrawResp['result'] ?? null,
            'withdraw_refid' => $refid,
        ];
    }

    /**
     * Fetch recent withdrawal statuses for an asset and return array results.
     * We will search by refid client-side to find the matching withdrawal and extract txid/status.
     */
    public function fetch_withdraw_status(string $cryptoAsset): array {
        $resp = $this->private_post('/0/private/WithdrawStatus', [
            'asset' => $this->map_asset($cryptoAsset),
        ]);

        if (!empty($resp['error'])) {
            throw new Exception('Kraken withdraw status error: ' . implode('; ', $resp['error']));
        }

        return $resp['result'] ?? [];
    }

    private function extract_last_price(array $ticker, string $pair): float {
        if (!empty($ticker['result'])) {
            $result = $ticker['result'];
            $firstKey = array_key_first($result);
            $data = $result[$firstKey] ?? null;
            if ($data && isset($data['c'][0])) {
                return floatval($data['c'][0]);
            }
        }
        return 0.0;
    }

    private function map_pair(string $fiat, string $asset): string {
        $assetCode = $this->map_asset($asset); // e.g., BTC -> XBT
        $fiatCode = strtoupper($fiat) === 'USD' ? 'USD' : strtoupper($fiat);
        return $assetCode . $fiatCode; // e.g., XBTUSD, ETHUSD
    }

    private function map_asset(string $asset): string {
        $asset = strtoupper($asset);
        if ($asset === 'BTC') return 'XBT';
        return $asset; // ETH -> ETH
    }

    private function format_volume(string $asset, float $volume): string {
        // Simple precision mapping; refine per asset
        $precision = strtoupper($asset) === 'BTC' ? 6 : 6;
        return number_format($volume, $precision, '.', '');
    }

    private function public_get(string $path, array $query): array {
        $url = $this->apiBase . $path . '?' . http_build_query($query);
        $resp = wp_remote_get($url, [ 'timeout' => 20 ]);
        if (is_wp_error($resp)) {
            throw new Exception($resp->get_error_message());
        }
        return json_decode(wp_remote_retrieve_body($resp), true);
    }

    private function private_post(string $path, array $data): array {
        $nonce = (string) intval(microtime(true) * 1000);
        $data['nonce'] = $nonce;

        $postData = http_build_query($data, '', '&');
        $urlPath = parse_url($path, PHP_URL_PATH) ?: $path;
        $sha256 = hash('sha256', $nonce . $postData, true);
        $message = $urlPath . $sha256;
        $signature = hash_hmac('sha512', $message, base64_decode($this->apiSecret), true);
        $sig64 = base64_encode($signature);

        $url = $this->apiBase . $path;
        $resp = wp_remote_post($url, [
            'timeout' => 30,
            'headers' => [
                'API-Key' => $this->apiKey,
                'API-Sign' => $sig64,
                'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
            ],
            'body' => $postData,
        ]);

        if (is_wp_error($resp)) {
            throw new Exception($resp->get_error_message());
        }
        return json_decode(wp_remote_retrieve_body($resp), true);
    }
}


