<?php
require_once 'ParserInterface.php';

class HengstParser implements ParserInterface {
    private $config;

    public function __construct($config) {
        $this->config = $config;
    }

    public function getBrand(): string {
        return $this->config['brand'];
    }

    public function getUrlPattern(): string {
        return $this->config['url_pattern'] ?? '';
    }

    public function parsePage($html, $article): array {
        return [];
    }

    private static function dom($html) {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"?>' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        return new DOMXPath($doc);
    }

    private static function classContains($node, string $cls): bool {
        $c = ' ' . ($node->getAttribute('class') ?? '') . ' ';
        return mb_strpos($c, ' ' . $cls . ' ') !== false;
    }

    public function extractArticle(string $html): string {
        $xpath = self::dom($html);
        $nodes = $xpath->query("//h1[contains(concat(' ', normalize-space(@class), ' '), ' product__title ')]");
        if ($nodes && $nodes->length) return trim($nodes->item(0)->textContent);
        if (preg_match('/<h1[^>]*class="[^"]*product__title[^"]*"[^>]*>(.*?)<\/h1>/is', $html, $m)) return trim(strip_tags($m[1]));
        return '';
    }

    public function extractProductName(string $html, string $article = ''): string {
        $xpath = self::dom($html);
        $nodes = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' product__type ')]");
        if ($nodes && $nodes->length) {
            $name = trim($nodes->item(0)->textContent);
            if ($name !== '') return $name;
        }
        if (preg_match('/<div[^>]*class="[^"]*product__type[^"]*"[^>]*>(.*?)<\/div>/is', $html, $m)) {
            $name = trim(strip_tags($m[1]));
            if ($name !== '') return $name;
        }
        return $article;
    }

    public function extractPhoto(string $html): string {
        $xpath = self::dom($html);
        $nodes = $xpath->query("//a[contains(concat(' ', normalize-space(@class), ' '), ' chocolat-image ')]");
        if ($nodes && $nodes->length) {
            $href = $nodes->item(0)->getAttribute('href');
            if ($href !== '') return $href;
        }
        if (preg_match('/<a[^>]*class="[^"]*chocolat-image[^"]*"[^>]*href="([^"]+)"/i', $html, $m)) return trim($m[1]);
        return '';
    }

    private static function extractInfoPairs($html, string $containerClass): array {
        $xpath = self::dom($html);
        $pairs = [];
        $containers = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' $containerClass ')]");
        if (!$containers || !$containers->length) return $pairs;
        $container = $containers->item(0);
        $rows = $xpath->query(".//div[contains(concat(' ', normalize-space(@class), ' '), ' product__info-row ')]", $container);
        foreach ($rows as $row) {
            $t = $xpath->query(".//div[contains(concat(' ', normalize-space(@class), ' '), ' product__info-row-text ')]", $row)->item(0);
            $v = $xpath->query(".//div[contains(concat(' ', normalize-space(@class), ' '), ' product__info-row-value ')]", $row)->item(0);
            if ($t && $v) {
                $label = trim($t->textContent);
                $value = trim($v->textContent);
                if ($label !== '' && $value !== '') $pairs[] = ['label' => $label, 'value' => $value];
            }
        }
        return $pairs;
    }

    public function extractSpecs(string $html): array {
        return self::extractInfoPairs($html, 'product__toggle-box-product');
    }

    public function extractParams(string $html): array {
        return self::extractInfoPairs($html, 'product__dimension-toggle');
    }

    public function extractCharacteristics(string $html): string {
        $pairs = array_merge($this->extractSpecs($html), $this->extractParams($html));
        $out = [];
        foreach ($pairs as $p) $out[] = $p['label'] . ': ' . $p['value'];
        return implode('; ', $out);
    }

    public function extractScheme(string $html): string {
        return '';
    }

    public function extractApplicability(string $html): array {
        $xpath = self::dom($html);
        $out = [];
        $tables = $xpath->query("//div[@id='application_list']//table[contains(concat(' ', normalize-space(@class), ' '), ' result-table__table ')]");
        if (!$tables || !$tables->length) return $out;
        $trs = $xpath->query(".//tbody/tr", $tables->item(0));
        if (!$trs) return $out;
        foreach ($trs as $tr) {
            $tds = $xpath->query(".//td", $tr);
            if (!$tds || $tds->length < 1) continue;
            $cells = [];
            foreach ($tds as $td) $cells[] = trim($td->textContent);
            if (empty(array_filter($cells))) continue;
            $brand = $cells[0] ?? '';
            $model = $cells[1] ?? '';
            $config = implode(' | ', array_slice($cells, 2));
            $out[] = [
                'brand' => $brand,
                'models' => [
                    [
                        'model' => $model,
                        'rows' => [
                            ['body' => '', 'period' => '', 'config' => $config]
                        ]
                    ]
                ]
            ];
        }
        return $out;
    }

    public function extractOems(string $html): array {
        $xpath = self::dom($html);
        $oems = [];
        $seen = [];
        $tables = $xpath->query("//div[@id='reference_list']//table[contains(concat(' ', normalize-space(@class), ' '), ' result-table__table ')]");
        if ($tables && $tables->length) {
            $trs = $xpath->query(".//tbody/tr", $tables->item(0));
            if ($trs) {
                foreach ($trs as $tr) {
                    $tds = $xpath->query(".//td", $tr);
                    if (!$tds || $tds->length < 2) continue;
                    $oemArticle = trim($tds->item(0)->textContent);
                    $oemBrand = trim($tds->item(1)->textContent);
                    if ($oemArticle === '') continue;
                    $oemBrand = self::normalizeBrand($oemBrand);
                    $key = $oemBrand . '|' . $oemArticle;
                    if (isset($seen[$key])) continue;
                    $seen[$key] = true;
                    $oems[] = ['oem_brand' => $oemBrand, 'oem_article' => $oemArticle];
                }
            }
        }
        if (empty($oems)) {
            if (preg_match_all('/<td[^>]*>\s*<div class="result-table__space">\s*([^<]+?)\s*<\/div>/is', $html, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $oemArticle = trim($m[1]);
                    if ($oemArticle === '') continue;
                    $key = 'HENGST|' . $oemArticle;
                    if (isset($seen[$key])) continue;
                    $seen[$key] = true;
                    $oems[] = ['oem_brand' => 'HENGST', 'oem_article' => $oemArticle];
                }
            }
        }
        return $oems;
    }

    public static function normalizeBrand(string $brand): string {
        $map = [
            'VOLVO' => 'Volvo', 'FAW' => 'FAW', 'MERCEDES' => 'Mercedes',
            'MAN' => 'MAN', 'SCANIA' => 'Scania', 'DAF' => 'DAF', 'RENAULT' => 'Renault',
            'IVECO' => 'Iveco', 'CATERPILLAR' => 'Caterpillar', 'JCB' => 'JCB',
        ];
        $b = trim($brand);
        $u = mb_strtoupper($b, 'UTF-8');
        if (isset($map[$u])) return $map[$u];
        if ($b === '') return 'HENGST';
        return $b;
    }
}
