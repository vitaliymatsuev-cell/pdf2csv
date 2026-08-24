<?php
/**
 * Подключение к API ABCP (abcp.ru)
 * Зависимости: PHP + cURL (встроен).
 *
 * abcpFetch('/search/articles/', ['number' => 'AG 290', 'brand' => 'GoodWill'])
 * => ['error' => '', 'data' => [...]]
 */

define('ABCP_API_LOGIN', 'zip5@kamaz.org.ru');
define('ABCP_API_PASS',  '5c4b47a63a71c6bbd1e230a3696a1c5a');
define('ABCP_API_BASE',  'https://id34582.public.api.abcp.ru');
define('ABCP_CACHE_TTL', 300); // 5 минут

/**
 * GET-запрос к API ABCP с кэшированием.
 *
 * @param string $method  Путь, напр. '/search/articles/'
 * @param array  $params  Параметры запроса
 * @return array ['error' => string, 'data' => array]
 */
function abcpFetch(string $method, array $params = []): array
{
    $params['userlogin'] = ABCP_API_LOGIN;
    $params['userpsw']   = ABCP_API_PASS;

    $url = ABCP_API_BASE . $method . '?' . http_build_query($params);

    // ── Кэш ──
    $cacheDir = __DIR__ . '/abcp_cache';
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . '/abcp_' . md5($url) . '.json';
    if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < ABCP_CACHE_TTL) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if (is_array($cached)) return $cached;
    }

    // ── cURL ──
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    $body     = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error    = curl_error($ch);
    curl_close($ch);

    if ($error) {
        return ['error' => "cURL: $error", 'data' => []];
    }

    $data = json_decode($body, true);
    if ($httpCode !== 200) {
        $msg = is_array($data) ? ($data['error'] ?? $data['message'] ?? '') : '';
        return ['error' => "HTTP $httpCode" . ($msg ? ": $msg" : ''), 'data' => []];
    }

    $result = ['error' => '', 'data' => is_array($data) ? $data : []];
    file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_UNICODE));
    return $result;
}

// ══════════════════════════════════════════════════════════
//  Обёртки для частых методов
// ══════════════════════════════════════════════════════════

/**
 * Поиск товаров по артикулу и бренду.
 *
 * @param string $number  Артикул (напр. 'AG 290')
 * @param string $brand   Бренд (напр. 'GoodWill'), можно ''
 * @param array  $extra   Доп. параметры (useOnlineStocks, disableFiltering и т.д.)
 * @return array ['error'=>string, 'data'=>array]
 */
function abcpSearchArticles(string $number, string $brand = '', array $extra = []): array
{
    $params = array_merge([
        'number' => $number,
        'brand'  => $brand,
    ], $extra);
    return abcpFetch('/search/articles/', $params);
}

/**
 * Поиск брендов по номеру.
 */
function abcpSearchBrands(string $number): array
{
    return abcpFetch('/search/brands/', ['number' => $number]);
}

// ══════════════════════════════════════════════════════════
//  Пример использования (CLI)
// ══════════════════════════════════════════════════════════

if (php_sapi_name() === 'cli' && realpath($argv[0]) === __FILE__) {

    $number = $argv[1] ?? 'AG 290';
    $brand  = $argv[2] ?? '';

    echo "=== Поиск: $number ($brand) ===\n";
    $res = abcpSearchArticles($number, $brand);

    if ($res['error']) {
        echo "Ошибка: {$res['error']}\n";
        exit(1);
    }

    $items = $res['data'];
    echo "Найдено: " . count($items) . "\n\n";

    foreach (array_slice($items, 0, 10) as $item) {
        $b = $item['brand'] ?? '';
        $n = $item['number'] ?? '';
        $d = $item['description'] ?? '';
        echo "  $b $n — $d\n";
    }
    if (count($items) > 10) {
        echo "  ... (ещё " . (count($items) - 10) . ")\n";
    }
}
