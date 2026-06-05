<?php
require_once 'ParserInterface.php';

class HolaParser implements ParserInterface {
    private $config;

    public function __construct($config) {
        $this->config = $config;
    }

    public function getBrand(): string {
        return $this->config['brand'];
    }

    public function getUrlPattern(): string {
        return $this->config['url_pattern'];
    }

    public function parsePage($html, $article): array {
        $results = [];
        $pattern = '/<td>([A-Z]{2,})<\/td>\s*<td[^>]*class="right"[^>]*>([\w\-]+)<\/td>/i';

        if (preg_match_all($pattern, $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $brand = strtoupper(trim($match[1]));
                $oemArticle = strtoupper(trim($match[2]));
                $skip = ['Артикул', 'НАИМЕНОВАНИЕ', 'КОЛ', 'РАЗМЕР'];
                if (in_array($brand, $skip)) continue;

                $results[] = [
                    'brand' => $this->config['brand'],
                    'article' => $article,
                    'oem_brand' => $brand,
                    'oem_article' => $oemArticle
                ];
            }
        }
        return $results;
    }
}
?>