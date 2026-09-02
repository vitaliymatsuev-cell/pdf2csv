<?php
require_once 'ParserInterface.php';

class MasumaParser implements ParserInterface {
    private $config;
    private static $sitemapIndex = null;
    private static $requestCount = 0;
    private static $lastRequestTime = 0;
    public $lastError = '';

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

    public function parseByArticle(string $article): array {
        $this->lastError = '';
        $productUrl = $this->searchProduct($article);
        if ($productUrl === null) {
            $this->lastError = 'Артикул не найден в каталоге masuma.ru';
            return [];
        }

        $html = $this->fetchPage($productUrl);
        if ($html === null) {
            $this->lastError = 'Сайт masuma.ru заблокировал запрос (captcha). Попробуйте позже или смените IP.';
            return [];
        }

        $results = $this->parseOemLinks($html, $article);
        if (empty($results)) {
            $this->lastError = 'OEM-ссылки не найдены на странице товара';
        }
        return $results;
    }

    private function searchProduct(string $article): ?string {
        $index = $this->getSitemapIndex();
        $key = mb_strtolower(trim($article));

        if (isset($index[$key])) {
            return $index[$key];
        }

        $normalized = preg_replace('/[\s\-]+/', '', $key);
        foreach ($index as $k => $url) {
            $normK = preg_replace('/[\s\-]+/', '', $k);
            if ($normK === $normalized) {
                return $url;
            }
        }

        return null;
    }

    private function getSitemapIndex(): array {
        if (self::$sitemapIndex !== null) {
            return self::$sitemapIndex;
        }

        $sitemaps = [
            'https://masuma.ru/sitemaps/sitemap_catalog-1.xml',
            'https://masuma.ru/sitemaps/sitemap_catalog-2.xml',
            'https://masuma.ru/sitemaps/sitemap_catalog-3.xml',
            'https://masuma.ru/sitemaps/sitemap_catalog-4.xml',
        ];

        $index = [];
        foreach ($sitemaps as $sitemapUrl) {
            $xml = $this->fetchRaw($sitemapUrl);
            if ($xml === null) continue;

            if (preg_match_all('/<loc>(.*?)<\/loc>/', $xml, $locs)) {
                foreach ($locs[1] as $loc) {
                    if (preg_match('#/product/([^/]+)/?#', $loc, $m)) {
                        $slug = $m[1];
                        $parts = explode('-', $slug);

                        $lastPart = end($parts);
                        if (preg_match('/^\d+$/', $lastPart)) {
                            array_pop($parts);
                        }

                        $variants = [mb_strtolower($slug)];
                        $fullArticle = strtoupper(implode('-', $parts));
                        $variants[] = mb_strtolower($fullArticle);

                        $masumaIdx = array_search('masuma', array_map('mb_strtolower', $parts));
                        if ($masumaIdx !== false && $masumaIdx < count($parts) - 1) {
                            $articleOnly = strtoupper(implode('-', array_slice($parts, $masumaIdx + 1)));
                            $variants[] = mb_strtolower($articleOnly);
                        }

                        foreach ($variants as $v) {
                            $v = trim($v);
                            if ($v !== '' && !isset($index[$v])) {
                                $index[$v] = rtrim($loc, '/');
                            }
                        }
                    }
                }
            }
        }

        self::$sitemapIndex = $index;
        return $index;
    }

    private function throtle($minDelay = 3.0) {
        $now = microtime(true);
        $elapsed = $now - self::$lastRequestTime;
        if ($elapsed < $minDelay) {
            usleep((int)(($minDelay - $elapsed) * 1000000));
        }
        self::$lastRequestTime = microtime(true);
        self::$requestCount++;
    }

    private function doFetch(string $url): ?string {
        $cookieFile = tempnam(sys_get_temp_dir(), 'masuma_');

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            CURLOPT_COOKIEJAR      => $cookieFile,
        ]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 307) {
            $this->throtle();
            $ch2 = curl_init();
            curl_setopt_array($ch2, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                CURLOPT_COOKIEFILE     => $cookieFile,
            ]);
            $body = curl_exec($ch2);
            $code2 = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
            curl_close($ch2);
            @unlink($cookieFile);

            if ($body === false || $code2 < 200 || $code2 >= 400) {
                return null;
            }
            return $body;
        }

        @unlink($cookieFile);
        if ($body === false || $code < 200 || $code >= 400) {
            return null;
        }
        return $body;
    }

    private function fetchRaw(string $url): ?string {
        $this->throtle(0.5);
        return $this->doFetch($url);
    }

    private function fetchPage(string $url): ?string {
        $this->throtle(5.0);
        $body = $this->doFetch($url);
        if ($body === null) return null;
        if (strpos($body, 'captcha') !== false || preg_match('/<title[^>]*>\s*Верификация/i', $body)) {
            return null;
        }
        return $body;
    }

    private function parseOemLinks(string $html, string $article): array {
        $results = [];
        $seen = [];

        $productName = $this->extractProductName($html);

        $pattern = '/<a[^>]*title="([^"]*)"[^>]*href="[^"]*\/oem\/[^"]*"[^>]*>([^<]*)<\/a>/i';
        if (preg_match_all($pattern, $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $title = trim($m[1]);
                $oemArticle = trim($m[2]);

                if ($oemArticle === '') continue;

                $brand = $this->extractBrandFromTitle($title);
                $brand = self::normalizeBrand($brand);

                $key = $brand . '|' . $oemArticle;
                if (isset($seen[$key])) continue;
                $seen[$key] = true;

                $results[] = [
                    'brand'       => $this->config['brand'],
                    'article'     => $article,
                    'name'        => $productName,
                    'oem_brand'   => $brand,
                    'oem_article' => $oemArticle,
                ];
            }
        }

        return $results;
    }

    public function extractOems(string $html): array {
        $oems = [];
        $seen = [];
        $pattern = '/<a[^>]*title="([^"]*)"[^>]*href="[^"]*\/oem\/[^"]*"[^>]*>([^<]*)<\/a>/i';
        if (preg_match_all($pattern, $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $title = trim($m[1]);
                $oemArticle = trim($m[2]);
                if ($oemArticle === '') continue;
                $brand = $this->extractBrandFromTitle($title);
                $brand = self::normalizeBrand($brand);
                $key = $brand . '|' . $oemArticle;
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $oems[] = ['oem_brand' => $brand, 'oem_article' => $oemArticle];
            }
        }
        return $oems;
    }

    private static $cyrillicToLatin = [
        'ХЁНДАЙ'  => 'HYUNDAI', 'ХЕНДАЙ'   => 'HYUNDAI',
        'КИА'     => 'KIA',
        'ХОНДА'   => 'HONDA', 'ХОНДЭ'    => 'HONDA',
        'ТОЙОТА'  => 'TOYOTA',
        'НИССАН'  => 'NISSAN', 'НИСАН'    => 'NISSAN',
        'МИТСУБИСИ' => 'MITSUBISHI', 'МИЦУБИСИ' => 'MITSUBISHI',
        'МАЗДА'   => 'MAZDA',
        'СУБАРУ'  => 'SUBARU',
        'СУЗУКИ'  => 'SUZUKI',
        'ОПЕЛЬ'   => 'OPEL',
        'ФОЛЬКСВАГЕН' => 'VW', 'ФОЛКСВАГЕН' => 'VW',
        'АУДИ'    => 'AUDI',
        'БМВ'     => 'BMW', 'БЕЭМВЭ'   => 'BMW',
        'МЕРСЕДЕС' => 'MERCEDES',
        'ФОРД'    => 'FORD',
        'ШЕВРОЛЕ' => 'CHEVROLET',
        'РЕНО'    => 'RENAULT', 'РЕНАЛЬТ' => 'RENAULT',
        'ПЕЖО'    => 'PEUGEOT', 'ПЕЖОТЕ'  => 'PEUGEOT',
        'СИТРОЕН' => 'CITROEN', 'СИТРОЭН' => 'CITROEN',
        'ФИАТ'    => 'FIAT',
        'ВОЛЬВО'  => 'VOLVO',
        'СЕАТ'    => 'SEAT',
        'ШКОДА'   => 'SKODA', 'ШКОДЕ'    => 'SKODA',
        'ЧЕРРИ'   => 'CHERY', 'ЧЕРІ'     => 'CHERY',
        'ГЕЛИ'    => 'GEELY', 'ЖИЛИ'     => 'GEELY',
        'ХАВАЛ'   => 'HAVAL', 'ХАВЭЛ'    => 'HAVAL',
        'ЧАНГАН'  => 'CHANGAN',
        'ЛАДА'    => 'LADA',
        'УАЗ'     => 'UAZ',
        'ГАЗ'     => 'GAZ',
        'КАМАЗ'   => 'KAMAZ',
        'ВАЗ'     => 'VAZ',
    ];

    private static $brandNormalizations = [
        'BMW' => 'BMW', 'БМВ' => 'BMW', 'БЕЭМВЭ' => 'BMW',
        'VW'  => 'VW', 'ФОЛКСВАГЕН' => 'VW', 'ФОЛЬКСВАГЕН' => 'VW',
        'ХЁНДАЙ' => 'Hyundai', 'ХЕНДАЙ' => 'Hyundai', 'HYUNDAI' => 'Hyundai',
        'KIA' => 'Kia', 'КИА' => 'Kia',
        'HONDA' => 'Honda', 'ХОНДА' => 'Honda',
        'TOYOTA' => 'Toyota', 'ТОЙОТА' => 'Toyota',
        'NISSAN' => 'Nissan', 'НИССАН' => 'Nissan', 'НИСАН' => 'Nissan',
        'MITSUBISHI' => 'Mitsubishi', 'МИТСУБИСИ' => 'Mitsubishi', 'МИЦУБИСИ' => 'Mitsubishi',
        'MAZDA' => 'Mazda', 'МАЗДА' => 'Mazda',
        'SUBARU' => 'Subaru', 'СУБАРУ' => 'Subaru',
        'SUZUKI' => 'Suzuki', 'СУЗУКИ' => 'Suzuki',
        'OPEL' => 'Opel', 'ОПЕЛЬ' => 'Opel',
        'AUDI' => 'Audi', 'АУДИ' => 'Audi',
        'MERCEDES' => 'Mercedes', 'МЕРСЕДЕС' => 'Mercedes',
        'FORD' => 'Ford', 'ФОРД' => 'Ford',
        'CHEVROLET' => 'Chevrolet', 'ШЕВРОЛЕ' => 'Chevrolet',
        'RENAULT' => 'Renault', 'РЕНО' => 'Renault', 'РЕНАЛЬТ' => 'Renault',
        'PEUGEOT' => 'Peugeot', 'ПЕЖО' => 'Peugeot',
        'CITROEN' => 'Citroen', 'СИТРОЕН' => 'Citroen', 'СИТРОЭН' => 'Citroen',
        'FIAT' => 'Fiat', 'ФИАТ' => 'Fiat',
        'VOLVO' => 'Volvo', 'ВОЛЬВО' => 'Volvo',
        'SEAT' => 'Seat', 'СЕАТ' => 'Seat',
        'SKODA' => 'Skoda', 'ШКОДА' => 'Skoda', 'ШКОДЕ' => 'Skoda',
        'CHERY' => 'Chery', 'ЧЕРРИ' => 'Chery',
        'GEELY' => 'Geely', 'ГЕЛИ' => 'Geely', 'ЖИЛИ' => 'Geely',
        'HAVAL' => 'Haval', 'ХАВАЛ' => 'Haval',
        'CHANGAN' => 'Changan', 'ЧАНГАН' => 'Changan',
        'LADA' => 'Lada', 'ЛАДА' => 'Lada',
        'UAZ' => 'UAZ', 'УАЗ' => 'UAZ',
        'GAZ' => 'GAZ', 'ГАЗ' => 'GAZ',
        'KAMAZ' => 'KAMAZ', 'КАМАЗ' => 'KAMAZ',
        'VAZ' => 'VAZ', 'ВАЗ' => 'VAZ',
        'MASUMA' => 'Masuma', 'МАСУМА' => 'Masuma',
    ];

    public function extractBrandFromTitle(string $title): string {
        $title = trim($title);
        $titleUpper = mb_strtoupper($title, 'UTF-8');

        foreach (self::$cyrillicToLatin as $cyr => $lat) {
            if (mb_strpos($titleUpper, mb_strtoupper($cyr)) !== false) {
                return $lat;
            }
        }

        $knownBrands = [
            'HYUNDAI', 'KIA', 'MASUMA', 'HONDA', 'TOYOTA', 'NISSAN', 'MITSUBISHI',
            'MAZDA', 'SUBARU', 'SUZUKI', 'OPEL', 'VW', 'AUDI',
            'BMW', 'MERCEDES', 'FORD', 'CHEVROLET', 'RENAULT', 'PEUGEOT',
            'CITROEN', 'FIAT', 'VOLVO', 'SAAB', 'SEAT', 'SKODA',
            'CHERY', 'GEELY', 'HAVAL', 'CHANGAN', 'LADA', 'UAZ',
            'ГАЗ', 'КАМАЗ', 'УАЗ', 'ВАЗ', 'ЛАДА',
        ];
        foreach ($knownBrands as $b) {
            if (mb_strpos($titleUpper, $b) !== false) {
                return $b;
            }
        }

        $pattern = '/,\s*([А-Яа-яA-Za-z][А-Яа-яA-Za-z\s]+?)$/u';
        if (preg_match($pattern, $title, $m)) {
            $val = trim($m[1]);
            if (!preg_match('/^[A-Z]+-/', $val)) {
                return strtoupper($val);
            }
        }

        $pattern = '/\s+([A-Z][A-Z\s]+)\s+\S+$/u';
        if (preg_match($pattern, $title, $m)) {
            $val = trim($m[1]);
            if (!preg_match('/^[A-Z]+-/', $val) && strlen($val) >= 3) {
                return strtoupper($val);
            }
        }

        $pattern = '/\s+([А-ЯЁ][А-ЯЁ\s]+)\s+\S+$/u';
        if (preg_match($pattern, $title, $m)) {
            $val = trim($m[1]);
            if (!preg_match('/^[А-ЯЁ]+-/', $val) && strlen($val) >= 3) {
                return strtoupper($val);
            }
        }

        return 'UNKNOWN';
    }

    public static function normalizeBrand(string $brand): string {
        $upper = mb_strtoupper(trim($brand), 'UTF-8');
        if (isset(self::$brandNormalizations[$upper])) {
            return self::$brandNormalizations[$upper];
        }
        if (isset(self::$brandNormalizations[$brand])) {
            return self::$brandNormalizations[$brand];
        }
        return $brand;
    }

    public function extractArticle(string $html): string {
        if (preg_match('/Артикул:\s*<\/span>\s*<span[^>]*>([^<]+)</i', $html, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/product-page__props-value">([^<]+)</i', $html, $m)) {
            return trim($m[1]);
        }
        return '';
    }

    public function extractProductName(string $html, string $article = ''): string {
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $m)) {
            $raw = strip_tags($m[1]);
            $raw = preg_replace('/\s+/', ' ', $raw);
            $raw = trim($raw);
            $raw = preg_replace('/\s*,?\s*Бренд автозапчастей.*$/i', '', $raw);
            $raw = preg_replace('/\s*\.?\s*Интернет-магазин.*$/i', '', $raw);
            $raw = trim($raw);
            if (mb_strlen($raw) > 1) {
                $commaPos = mb_strpos($raw, ',');
                if ($commaPos !== false) {
                    $parts = array_map('trim', explode(',', $raw));
                    $raw = $this->pickNamePart($parts, $article);
                }
                $raw = preg_replace('/\s+Masuma\s*$/iu', '', $raw);
                $raw = preg_replace('/\.\s*$/u', '', $raw);
                $raw = trim($raw);
                if (mb_strlen($raw) > 1) return $raw;
            }
        }
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            $name = strip_tags($m[1]);
            $name = preg_replace('/\s+/', ' ', $name);
            $name = trim($name);
            $name = preg_replace('/\s*[\|–—-]\s*masuma\.ru\s*$/i', '', $name);
            $name = preg_replace('/\s*,?\s*Бренд автозапчастей.*$/i', '', $name);
            $name = preg_replace('/\s*,?\s*Интернет-магазин.*$/i', '', $name);
            $commaPos = mb_strpos($name, ',');
            if ($commaPos !== false) {
                $parts = array_map('trim', explode(',', $name));
                $name = $this->pickNamePart($parts, $article);
            }
            $name = preg_replace('/\s+Masuma\s*$/iu', '', $name);
            $name = trim($name);
            if (mb_strlen($name) > 3) return $name;
        }
        return '';
    }

    private function pickNamePart(array $parts, string $article): string {
        if ($article !== '' && count($parts) === 2) {
            if (mb_strtoupper($parts[0]) === mb_strtoupper($article)) return $parts[1];
            if (mb_strtoupper($parts[1]) === mb_strtoupper($article)) return $parts[0];
        }
        foreach ($parts as $p) {
            if (!preg_match('/^[A-Z0-9][A-Z0-9\-\.]*$/i', $p)) return $p;
        }
        return $parts[0] ?? '';
    }

    public function extractPhoto(string $html): string {
        if (preg_match('/class="product-gallery"[^>]*>.*?data-src="([^"]+)"/is', $html, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/product-gallery[^>]*>.*?<img[^>]+src="([^"]+)"/is', $html, $m)) {
            return trim($m[1]);
        }
        return '';
    }

    public function extractCharacteristics(string $html): string {
        if (preg_match('/<h4>\s*Характеристики:\s*<\/h4>(.*?)(?=<h4>|<p>|$)/is', $html, $m)) {
            $chunk = $m[1];
            $chunk = preg_replace('/<div class="product-card-extended__scheme".*?<\/div>/is', '', $chunk);
            $text = strip_tags($chunk);
            $text = preg_replace('/\s+/', ' ', $text);
            $text = trim($text);
            if (mb_strlen($text) > 0) return $text;
        }
        return '';
    }

    public function extractScheme(string $html): string {
        if (preg_match('/product-card-extended__scheme[^>]*>.*?data-scheme="([^"]+)"/is', $html, $m)) {
            $url = trim($m[1]);
            if ($url !== '' && strpos($url, 'http') !== 0) {
                $url = 'https://masuma.ru' . $url;
            }
            return $url;
        }
        return '';
    }

    public function extractApplicability(string $html): array {
        $result = [];
        if (!preg_match('/data-tabby="product_info:02"[^>]*class="tabs-panel">(.*?)(?=<div js-tabby-panel="" data-tabby="product_info:03")/is', $html, $m)) {
            return $result;
        }
        $block = $m[1];

        $brands = [];
        if (preg_match_all('/brand-item__title">([^<]+)<\/span>/i', $block, $bm)) {
            $brands = array_map('trim', $bm[1]);
        }

        if (preg_match_all('/<div class="tab-pane" id="brand-[^"]*"[^>]*>(.*?)(?=<div class="tab-pane" id="brand-|$)/is', $block, $pm, PREG_SET_ORDER)) {
            foreach ($pm as $idx => $paneM) {
                $pane = $paneM[1];
                $brand = $brands[$idx] ?? ('Бренд ' . ($idx + 1));
                $models = [];
                if (preg_match_all('/panel-title"[^>]*>.*?<span[^>]*>(.*?)<\/span>.*?panel-body"[^>]*>(.*?)<\/div>\s*<\/div>\s*<\/div>/is', $pane, $mm, PREG_SET_ORDER)) {
                    foreach ($mm as $modelM) {
                        $modelName = trim(strip_tags($modelM[1]));
                        $body = $modelM[2];
                        $rows = [];
                        if (preg_match_all('/<tr>(.*?)<\/tr>/is', $body, $trm)) {
                            foreach ($trm[1] as $tr) {
                                if (preg_match_all('/<t[dh][^>]*>(.*?)<\/t[dh]>/is', $tr, $tdm)) {
                                    $cells = array_map(function ($c) { return trim(strip_tags($c)); }, $tdm[1]);
                                    if (count($cells) >= 3 && $cells[0] !== 'Кузов/объем') {
                                        $rows[] = ['body' => $cells[0], 'period' => $cells[1], 'config' => $cells[2]];
                                    }
                                }
                            }
                        }
                        if ($modelName !== '') $models[] = ['model' => $modelName, 'rows' => $rows];
                    }
                }
                $result[] = ['brand' => $brand, 'models' => $models];
            }
        }
        return $result;
    }
}
