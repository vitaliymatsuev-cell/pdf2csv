<?php
/**
 * Парсер аналогов с catalog.goodfil.com
 * Зависимости: PHP + cURL (встроен).
 *
 * goodfilParse('http://catalog.goodfil.com/products/706')
 * goodfilParse('706')
 *
 * Возвращает:
 *   ['ok'=>true, 'brand'=>'GoodWill', 'code'=>'FG 1063', 'count'=>85,
 *    'lines'=>[['brand'=>'..','code'=>'..','cross_brand'=>'..','cross_article'=>'..'], ...],
 *    'text'=>"GoodWill;FG 1063;MEYLE;014 323 0008\n..."]
 */
function goodfilParse(string $input): array
{
    $id = 0;
    if (preg_match('/products\/(\d+)/i', $input, $m)) {
        $id = (int) $m[1];
    } elseif (preg_match('/(\d+)/', $input, $m)) {
        $id = (int) $m[1];
    }
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Не удалось извлечь ID товара из: ' . $input];
    }

    $details = goodfilApiGet('/catalog/products/details/' . $id);
    if (empty($details)) {
        return ['ok' => false, 'error' => 'Товар не найден (ID ' . $id . ')'];
    }

    $brand = trim((string) ($details['brandName'] ?? 'GoodWill'));
    $code  = trim((string) ($details['code'] ?? ''));
    if ($code === '') {
        return ['ok' => false, 'error' => 'У товара (ID ' . $id . ') нет артикула'];
    }

    $cross = goodfilApiGet('/catalog/cross_references/' . $id);
    if (empty($cross)) {
        return ['ok' => false, 'error' => 'Аналоги не найдены для ' . $brand . ' ' . $code];
    }

    $lines = [];
    foreach ($cross as $c) {
        $man = trim((string) ($c['manufactor'] ?? ''));
        $art = trim((string) ($c['carPart'] ?? ''));
        if ($man === '' || $art === '') continue;
        $lines[] = [
            'brand'        => $brand,
            'code'         => $code,
            'cross_brand'  => $man,
            'cross_article'=> $art,
        ];
    }
    if (empty($lines)) {
        return ['ok' => false, 'error' => 'Аналоги не найдены для ' . $brand . ' ' . $code];
    }

    return [
        'ok'    => true,
        'brand' => $brand,
        'code'  => $code,
        'count' => count($lines),
        'lines' => $lines,
        'text'  => implode("\n", array_map(
            fn($l) => $l['brand'] . ';' . $l['code'] . ';' . $l['cross_brand'] . ';' . $l['cross_article'],
            $lines
        )),
    ];
}

/**
 * Применимость товара к авто (каким модификациям подходит).
 * Возвращает ['ok'=>true, 'applicability'=>[...]] или ['ok'=>false, 'error'=>...]
 */
function goodfilApplicability(string $input): array
{
    $id = 0;
    if (preg_match('/products\/(\d+)/i', $input, $m)) {
        $id = (int) $m[1];
    } elseif (preg_match('/(\d+)/', $input, $m)) {
        $id = (int) $m[1];
    }
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Не удалось извлечь ID товара из: ' . $input];
    }

    $app = goodfilApiGet('/catalog_old/applicability/product/' . $id);
    if (empty($app)) {
        return ['ok' => false, 'error' => 'Применимость не найдена для ID ' . $id];
    }

    $rows = [];
    foreach ($app as $a) {
        $rows[] = [
            'carMark'        => trim((string) ($a['carMark'] ?? '')),
            'carModel'       => trim((string) ($a['carModel'] ?? '')),
            'carModification'=> trim((string) ($a['carModification'] ?? '')),
            'engine'         => trim((string) ($a['engine'] ?? '')),
            'hp'             => trim((string) ($a['hp'] ?? '')),
            'kw'             => trim((string) ($a['kw'] ?? '')),
            'startDate'      => trim((string) ($a['startDate'] ?? '')),
            'endDate'        => trim((string) ($a['endDate'] ?? '')),
        ];
    }

    return [
        'ok'             => true,
        'id'             => $id,
        'count'          => count($rows),
        'applicability'  => $rows,
    ];
}

/**
 * Поиск товара по коду (артикулу) — возвращает ID.
 * goodfilIdByCode('FG 1063') => 706
 */
function goodfilIdByCode(string $code): ?int
{
    $data = goodfilApiGet('/catalog/products/details_by_code/' . rawurlencode(trim($code)));
    if (!empty($data) && is_int($data)) return $data;
    if (!empty($data) && is_numeric($data)) return (int) $data;
    return null;
}

/**
 * Поиск товаров по коду/названию (список).
 * goodfilSearchProducts('FG 1063') => [['productID'=>706, 'productCode'=>'FG 1063', ...], ...]
 */
function goodfilSearchProducts(string $query, int $limit = 20): array
{
    $data = goodfilApiGet('/catalog/products', [
        'search'   => $query,
        'perPage'  => $limit,
    ]);
    return is_array($data) ? $data : [];
}

/**
 * Внутренняя: GET-запрос к api.goodfil.com
 */
function goodfilApiGet(string $path, array $params = []): mixed
{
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
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'Accept-Language: ru-RU,ru;q=0.9',
        ],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code < 200 || $code >= 400) return null;
    $data = json_decode($body, true);
    return $data;
}

/* ── Пример использования ── */

if (php_sapi_name() === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {

    $input = $argv[1] ?? '706';

    echo "=== Аналоги: $input ===\n";
    $r = goodfilParse($input);
    if (!$r['ok']) { echo "Ошибка: {$r['error']}\n"; exit(1); }
    echo "Бренд: {$r['brand']}\n";
    echo "Артикул: {$r['code']}\n";
    echo "Найдено: {$r['count']}\n\n";
    foreach (array_slice($r['lines'], 0, 5) as $l) {
        echo "  {$l['cross_brand']};{$l['cross_article']}\n";
    }
    if ($r['count'] > 5) echo "  ... (ещё " . ($r['count'] - 5) . ")\n";

    echo "\n=== Применимость ===\n";
    $a = goodfilApplicability($input);
    if (!$a['ok']) { echo "Ошибка: {$a['error']}\n"; exit(1); }
    echo "Найдено модификаций: {$a['count']}\n\n";
    foreach (array_slice($a['applicability'], 0, 5) as $row) {
        echo "  {$row['carMark']} {$row['carModel']} {$row['carModification']}\n";
    }
    if ($a['count'] > 5) echo "  ... (ещё " . ($a['count'] - 5) . ")\n";
}
