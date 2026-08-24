<?php
/**
 * Парсер цен с сайта ugaautopart.ru (платформа ABCP).
 * Логин + поиск + разбор таблицы searchResultsRequestArticlesHeader.
 *
 * ugaSearch('SA 535', 'METEOR')
 * => ['error'=>'', 'items'=>[[brand,code,stock,deadlineH,price],...], 'price'=>float|null]
 */

define('UGA_LOGIN', 'sbyt18@kamaz.org.ru');
define('UGA_PASS',  '436192');
define('UGA_BASE',  'https://ugautopart.ru');
define('UGA_COOKIE_FILE', __DIR__ . '/abcp_cache/uga_cookies.txt');
define('UGA_SESSION_TTL', 3600); // 1 час

/**
 * Базовый cURL-запрос с cookie-jar.
 */
function ugaRequest(string $url, array $post = []): array
{
    $ch = curl_init();
    $opts = [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
        CURLOPT_COOKIEJAR      => UGA_COOKIE_FILE,
        CURLOPT_COOKIEFILE     => UGA_COOKIE_FILE,
        CURLOPT_HTTPHEADER     => [
            'Accept: text/html,application/xhtml+xml',
            'Accept-Language: ru-RU,ru;q=0.9',
        ],
    ];
    if ($post) {
        $opts[CURLOPT_POST]       = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
    }
    curl_setopt_array($ch, $opts);
    $body     = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error    = curl_error($ch);
    curl_close($ch);

    if ($error)    return ['error' => "cURL: $error", 'body' => '', 'code' => 0];
    if ($httpCode !== 200) return ['error' => "HTTP $httpCode", 'body' => '', 'code' => $httpCode];
    return ['error' => '', 'body' => (string)$body, 'code' => $httpCode];
}

/**
 * Авторизация на сайте. true — успех.
 */
function ugaLogin(): bool
{
    // Если cookie свежие — считаем что сессия жива
    if (is_file(UGA_COOKIE_FILE) && (time() - filemtime(UGA_COOKIE_FILE)) < UGA_SESSION_TTL) {
        return true;
    }
    $res = ugaRequest(UGA_BASE . '/', [
        'login' => UGA_LOGIN,
        'pass'  => UGA_PASS,
        'go'    => "\u{0412}\u{0445}\u{043e}\u{0434}",
    ]);
    if ($res['error']) return false;
    touch(UGA_COOKIE_FILE);
    return true;
}

/**
 * Нормализация артикула/бренда для сравнения.
 */
function ugaNorm(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]/u', '', $s);
    return $s;
}

/**
 * Поиск позиции и разбор таблицы результатов.
 *
 * @return array {
 *   error: string,
 *   items: array<int, array{brand:string, code:string, stock:int, deadline:int, price:float}>,
 *   price: float|null   // минимальная цена по фильтру (срок<=240ч, нал>8)
 * }
 */
function ugaSearch(string $article, string $brand): array
{
    $empty = ['error' => '', 'items' => [], 'price' => null];

    if (!ugaLogin()) {
        $empty['error'] = 'Ошибка авторизации на ugaautopart.ru';
        return $empty;
    }

    $url = UGA_BASE . '/search/' . rawurlencode($brand) . '/' . rawurlencode($article);
    $res = ugaRequest($url);
    if ($res['error']) {
        // Сессия могла истечь — перелогин и повтор
        @unlink(UGA_COOKIE_FILE);
        if (!ugaLogin()) { $empty['error'] = 'Ошибка авторизации'; return $empty; }
        $res = ugaRequest($url);
        if ($res['error']) { $empty['error'] = $res['error']; return $empty; }
    }
    $html = $res['body'];

    // Вырезаем секцию таблицы искомой позиции (до следующей большой секции/конца)
    $start = strpos($html, 'searchResultsRequestArticlesHeader');
    if ($start === false) {
        $empty['error'] = 'Таблица результатов не найдена';
        return $empty;
    }
    $section = substr($html, $start, 400000);

    // Каждая строка результата: <tr class="resultTr2 ..." ... data-атрибуты ...>
    preg_match_all(
        '/<tr class="resultTr2[^"]*"(.*?)>/s',
        $section,
        $trMatches,
        PREG_OFFSET_CAPTURE
    );

    $items = [];
    foreach ($trMatches[1] as $m) {
        $attrs = $m[0];
        $get = function (string $name) use ($attrs) {
            if (preg_match('/data-' . $name . '="([^"]*)"/', $attrs, $mm)) return $mm[1];
            return '';
        };
        $deadlineH = intval($get('deadline'));
        $avail     = intval($get('availability'));
        $priceStr  = str_replace(',', '.', $get('output-price'));
        $price     = floatval($priceStr);
        if ($price <= 0) continue;

        // Бренд и код из ячеек строки (после атрибутов)
        $rowStart = $m[1] + strlen($m[0]);
        $rowEnd   = strpos($section, '</tr>', $rowStart);
        $rowHtml  = $rowEnd !== false ? substr($section, $rowStart, $rowEnd - $rowStart) : '';

        $rowBrandName = '';
        if (preg_match('/class="resultBrand[^"]*"[^>]*>\s*(?:<div>)?\s*(?:<a[^>]*>)?\s*([^<]+?)\s*</su', $rowHtml, $bm)) {
            $rowBrandName = trim(preg_replace('/\s+/u', ' ', $bm[1]));
        }
        $rowCodeName = '';
        if (preg_match('/class="[^"]*resultPartCode[^"]*"[^>]*>(.*?)<\/td>/su', $rowHtml, $cm)) {
            $rowCodeName = trim(preg_replace('/\s+/u', ' ', strip_tags($cm[1])));
        }

        $items[] = [
            'brand'    => $rowBrandName,
            'code'     => $rowCodeName,
            'stock'    => $avail,
            'deadline' => $deadlineH,
            'price'    => $price,
        ];
    }

    $empty['items'] = $items;

    // Фильтр: ожидаемый срок <= 10 дней (240 ч), остаток > 8.
    // Точное совпадение бренд+артикул; если бренд строки не извлечён — только по артикулу.
    $normArticle = ugaNorm($article);
    $normBrand   = ugaNorm($brand);
    $best = null;
    foreach ($items as $it) {
        if ($it['deadline'] > 0 && $it['deadline'] > 240) continue;
        if ($it['stock'] <= 8) continue;
        $rowBrand = ugaNorm($it['brand']);
        if ($rowBrand !== '') {
            if ($normBrand !== '' && $rowBrand !== $normBrand) continue;
        }
        $rowCode = ugaNorm($it['code']);
        if ($normArticle !== '' && $rowCode !== '' && $rowCode !== $normArticle) continue;
        if ($best === null || $it['price'] < $best['price']) $best = $it;
    }
    $empty['price'] = $best !== null ? round($best['price']) : null;

    return $empty;
}

// CLI-проверка
if (php_sapi_name() === 'cli' && realpath($argv[0]) === __FILE__) {
    $article = $argv[1] ?? 'SA535';
    $brand   = $argv[2] ?? 'METEOR';
    echo "=== Поиск: $brand $article ===\n";
    $r = ugaSearch($article, $brand);
    if ($r['error']) { echo "Ошибка: {$r['error']}\n"; exit(1); }
    echo "Строк в таблице: " . count($r['items']) . "\n";
    echo "Мин. цена (срок<=10дн, нал>8): " . ($r['price'] ?? '—') . "\n";
    foreach (array_slice($r['items'], 0, 10) as $it) {
        echo sprintf("  %s | %s | нал=%d | срок=%dч | %.2f\n",
            $it['brand'], $it['code'], $it['stock'], $it['deadline'], $it['price']);
    }
}
