<?php
require_once 'ParserInterface.php';

class WeenParser implements ParserInterface {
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

        // ✅ Паттерн специально под структуру HTML ween.ru
        // Ищет <li class="num__item">, внутри span с брендом и a с OEM-номером
        $pattern = '/<li[^>]*class="num__item"[^>]*>[\s\S]*?<span[^>]*class="num__heading"[^>]*>([^<]+)<\/span>[\s\S]*?<a[^>]*class="num__link"[^>]*>([^<]+)<\/a>[\s\S]*?<\/li>/i';

        if (preg_match_all($pattern, $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $brand = strtoupper(trim($match[1]));
                $oemArticle = strtoupper(trim($match[2]));

                // Пропускаем пустые или некорректные значения
                if (empty($brand) || empty($oemArticle)) {
                    continue;
                }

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