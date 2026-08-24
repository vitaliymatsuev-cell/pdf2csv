<?php
require_once 'ParserInterface.php';

class GoodwillParser implements ParserInterface {
    private $config;

    public function __construct($config) {
        $this->config = $config;
    }

    public function getBrand(): string {
        return $this->config['brand'];
    }

    public function getUrlPattern(): string {
        return '';
    }

    public function parsePage($html, $article): array {
        return [];
    }

    public function parseByArticle(string $article): array {
        $results = [];

        $productId = $this->goodfilIdByCode($article);
        if ($productId === null) {
            $searchResults = $this->goodfilSearchProducts($article);
            if (!empty($searchResults)) {
                $productId = $searchResults[0]['productID'] ?? null;
            }
        }

        if ($productId === null) {
            return [];
        }

        $cross = $this->goodfilApiGet('/catalog/cross_references/' . $productId);
        if (empty($cross)) {
            return [];
        }

        $brand = 'GoodWill';
        $code = $article;

        foreach ($cross as $c) {
            $man = trim((string) ($c['manufactor'] ?? ''));
            $art = trim((string) ($c['carPart'] ?? ''));
            if ($man === '' || $art === '') continue;

            $results[] = [
                'brand'       => $brand,
                'article'     => $code,
                'oem_brand'   => $man,
                'oem_article' => $art,
            ];
        }

        return $results;
    }

    private function goodfilIdByCode(string $code): ?int {
        $data = $this->goodfilApiGet('/catalog/products/details_by_code/' . rawurlencode(trim($code)));
        if (!empty($data) && is_int($data)) return $data;
        if (!empty($data) && is_numeric($data)) return (int) $data;
        return null;
    }

    private function goodfilSearchProducts(string $query, int $limit = 5): array {
        $data = $this->goodfilApiGet('/catalog/products', [
            'search'  => $query,
            'perPage' => $limit,
        ]);
        return is_array($data) ? $data : [];
    }

    private function goodfilApiGet(string $path, array $params = []): mixed {
        $url = 'https://api.goodfil.com' . $path;
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Accept-Language: ru-RU,ru;q=0.9',
            ],
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 400) return null;
        return json_decode($body, true);
    }
}
?>
