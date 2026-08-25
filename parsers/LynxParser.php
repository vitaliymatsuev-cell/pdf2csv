<?php
require_once 'ParserInterface.php';

class LynxParser implements ParserInterface {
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
        $seen = [];

        // OEM-номера: table.pcard-oeno-bottom tr → <td>Manufacturer</td><td>No.</td>
        $oenoBlock = $this->extractBlock($html, 'pcard-oeno-bottom');
        if ($oenoBlock !== '') {
            $rows = $this->parseTableRows($oenoBlock);
            foreach ($rows as $row) {
                $key = $row['brand'] . '|' . $row['article'];
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $results[] = [
                    'brand'       => $this->config['brand'],
                    'article'     => $article,
                    'oem_brand'   => $row['brand'],
                    'oem_article' => $row['article'],
                ];
            }
        }

        // Аналоги: table.pcard-analog-bottom tr → <td>Manufacturer</td><td>No.</td>
        $analogBlock = $this->extractBlock($html, 'pcard-analog-bottom');
        if ($analogBlock !== '') {
            $rows = $this->parseTableRows($analogBlock);
            foreach ($rows as $r) {
                $key = $r['brand'] . '|' . $r['article'];
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $results[] = [
                    'brand'       => $this->config['brand'],
                    'article'     => $article,
                    'oem_brand'   => $r['brand'],
                    'oem_article' => $r['article'],
                ];
            }
        }

        return $results;
    }

    private function extractBlock(string $html, string $class): string {
        // Ищем <table class="...pcard-oeno-bottom..."> или <table class="...pcard-analog-bottom...">
        $pattern = '/<table[^>]*class="[^"]*' . preg_quote($class, '/') . '[^"]*"[^>]*>/i';
        if (!preg_match($pattern, $html, $m, PREG_OFFSET_CAPTURE)) return '';
        $start = $m[0][1];
        $end = strpos($html, '</table>', $start);
        if ($end === false) return '';
        return substr($html, $start, $end - $start + 8);
    }

    private function parseTableRows(string $block): array {
        $rows = [];
        $pattern = '/<tr[^>]*>\s*<td[^>]*>([^<]+)<\/td>\s*<td[^>]*>([^<]+)<\/td>/i';
        if (preg_match_all($pattern, $block, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $brand = strtoupper(trim($m[1]));
                $article = strtoupper(trim($m[2]));
                if ($brand !== '' && $article !== '') {
                    $rows[] = ['brand' => $brand, 'article' => $article];
                }
            }
        }
        return $rows;
    }
}
