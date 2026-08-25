<?php
/**
 * Карточки товаров + применяемость для HOLA (hola-auto.ru) и WEEN (ween.ru).
 * Серверного API у сайтов нет — разбираем HTML страниц товаров.
 *
 * Кэш HTML страниц: sys_get_temp_dir()/parser_html_cache/, TTL 30 минут
 * (чтобы «Карточка» и «Применяемость» одного артикула не качали страницу дважды).
 * Соответствие «артикул HOLA -> URL» кэшируется там же (hola_urls.json).
 */

const SP_CACHE_TTL = 1800;
const SP_HOLA_BASE = 'https://www.hola-auto.ru';
const SP_WEEN_BASE = 'https://ween.ru';
const SP_LYNX_BASE = 'https://ecatalogue.lynxauto.jp';

/* ── HTTP / кэш ─────────────────────────────────────────────── */

function sp_cacheDir(): string {
    $dir = sys_get_temp_dir() . '/parser_html_cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    return $dir;
}

function sp_httpGet(string $url, bool $follow = true): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => [
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7',
        ],
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $loc  = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    return [
        'code'     => $code,
        'body'     => ($body === false ? null : (string) $body),
        'location' => ($loc !== false ? (string) $loc : ''),
    ];
}

function sp_fetchCached(string $url): ?string {
    $file = sp_cacheDir() . '/' . md5($url) . '.html';
    if (is_file($file) && (time() - (int) filemtime($file)) < SP_CACHE_TTL) {
        $cached = file_get_contents($file);
        if ($cached !== false && $cached !== '') {
            return $cached;
        }
    }
    $resp = sp_httpGet($url);
    if ($resp['code'] !== 200 || $resp['body'] === null || $resp['body'] === '') {
        return null;
    }
    file_put_contents($file, $resp['body']);
    return $resp['body'];
}

/* ── Хелперы разбора HTML ───────────────────────────────────── */

function sp_clean(string $html): string {
    $s = preg_replace('/<br\s*\/?>/i', ', ', $html);
    $s = strip_tags((string) $s);
    $s = html_entity_decode((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = str_replace("\xC2\xA0", ' ', (string) $s);
    $s = preg_replace('/\s+/u', ' ', $s);
    return trim((string) $s);
}

/** Кусок HTML от маркера начала до ближайшего маркера конца (или до конца документа). */
function sp_slice(string $html, string $startMarker, ?string $endMarker = null): string {
    $pos = strpos($html, $startMarker);
    if ($pos === false) {
        return '';
    }
    $seg = substr($html, $pos);
    if ($endMarker !== null) {
        $end = strpos($seg, $endMarker, strlen($startMarker));
        if ($end !== false) {
            $seg = substr($seg, 0, $end);
        }
    }
    return $seg;
}

/** «(В) 60 x (Ш) 60 x (Д) 400 мм» -> [['Высота уп. (В)','60 мм'], ...] */
function sp_splitPackSize(string $raw): array {
    if (!preg_match('/\(В\)\s*([\d.,]+)\s*x\s*\(Ш\)\s*([\d.,]+)\s*x\s*\(Д\)\s*([\d.,]+)/iu', $raw, $m)) {
        return [];
    }
    return [
        ['Высота уп. (В)', trim($m[1]) . ' мм'],
        ['Ширина уп. (Ш)', trim($m[2]) . ' мм'],
        ['Длина уп. (Д)', trim($m[3]) . ' мм'],
    ];
}

/** Период «09/02 - по н.в.» -> ['09/02', 'н.в.'] */
function sp_period(string $raw): array {
    $s   = str_replace(["\xE2\x80\x94", "\xE2\x80\x93"], '-', $raw);
    $pos = strpos($s, '-');
    if ($pos === false) {
        return [$s !== '' ? $s : '', 'н.в.'];
    }
    $start = trim(substr($s, 0, $pos));
    $end   = trim(substr($s, $pos + 1));
    if ($end === '' || mb_stripos($end, 'по н.в.') !== false || $end === '->') {
        $end = 'н.в.';
    }
    return [$start, $end];
}

/**
 * Общий разбор блока применяемости.
 * $headerPattern — регэксп с 2 группами: (1) атрибуты class, (2) текст заголовка.
 * $darkLevels:
 *   true  (HOLA) — уровень задаётся классом darken (марка без darken, модель с darken);
 *   false (WEEN) — уровней нет: для каждой строки берём два последних заголовка слева
 *                  (предпоследний = марка, последний = модель).
 * Строки таблиц применяемости — ровно 6 <td>; строки с colspan/вложенными таблицами пропускаются.
 */
function sp_parseApplicability(string $html, string $segmentStart, string $headerPattern, bool $darkLevels): array {
    $seg = sp_slice($html, $segmentStart);
    if ($seg === '') {
        return [];
    }
    foreach (['КУПИТЬ', '<footer'] as $stop) {
        $cut = strpos($seg, $stop);
        if ($cut !== false) {
            $seg = substr($seg, 0, $cut);
        }
    }

    $events = [];
    if (preg_match_all($headerPattern, $seg, $mh, PREG_OFFSET_CAPTURE)) {
        foreach ($mh[0] as $i => $full) {
            $events[] = [
                'pos'   => $full[1],
                'type'  => 'header',
                'dark'  => (strpos($mh[1][$i][0], 'darken') !== false),
                'text'  => sp_clean($mh[2][$i][0]),
            ];
        }
    }
    if (preg_match_all('/<tr(?![^>]*colspan)[^>]*>([\s\S]*?)<\/tr>/u', $seg, $mr, PREG_OFFSET_CAPTURE)) {
        foreach ($mr[0] as $i => $full) {
            $inner = $mr[1][$i][0];
            if (strpos($inner, '<table') !== false || strpos($inner, '<th') !== false) {
                continue;
            }
            if (preg_match_all('/<td[^>]*>([\s\S]*?)<\/td>/u', $inner, $cells) && count($cells[1]) === 6) {
                $events[] = [
                    'pos'   => $full[1],
                    'type'  => 'row',
                    'cells' => array_map('sp_clean', $cells[1]),
                ];
            }
        }
    }
    usort($events, function ($a, $b) { return $a['pos'] <=> $b['pos']; });

    $rows       = [];
    $brand      = '';
    $model      = '';
    $headersLog = []; // история заголовков для режима без уровней (WEEN)
    foreach ($events as $e) {
        if ($e['type'] === 'header') {
            if ($e['text'] === '') {
                continue;
            }
            if ($darkLevels) {
                if ($e['dark']) {
                    $model = $e['text'];
                } else {
                    $brand = $e['text'];
                    $model = '';
                }
            } else {
                $headersLog[] = $e['text'];
                if (count($headersLog) > 2) {
                    array_shift($headersLog);
                }
            }
            continue;
        }
        if (!$darkLevels) {
            $n     = count($headersLog);
            $brand = $n >= 2 ? $headersLog[$n - 2] : ($n === 1 ? $headersLog[0] : '');
            $model = $n >= 2 ? $headersLog[$n - 1] : '';
        }
        $c = $e['cells'];
        [$sd, $ed] = sp_period($c[4]);
        $engine = $c[5];
        if ($engine === "\xE2\x80\x94" || $engine === '-' || $engine === '&mdash;' || $engine === '—') {
            $engine = '';
        }
        $rows[] = [
            'carMark'         => $brand,
            'carModel'        => $model,
            'carModification' => $c[0],
            'engine'          => $engine,
            'hp'              => preg_replace('/[^\d]/u', '', $c[2]),
            'kw'              => preg_replace('/[^\d]/u', '', $c[3]),
            'startDate'       => $sd,
            'endDate'         => $ed,
        ];
    }
    return $rows;
}

/* ── HOLA ───────────────────────────────────────────────────── */

/** Артикул -> URL карточки. Сайт канонизирует адрес 301-редиректом на верную категорию. */
function holaResolveUrl(string $article): ?string {
    static $map = null;
    $mapFile = sp_cacheDir() . '/hola_urls.json';
    if ($map === null) {
        $raw = is_file($mapFile) ? @file_get_contents($mapFile) : null;
        $map = json_decode((string) $raw, true);
        if (!is_array($map)) {
            $map = [];
        }
    }
    $a = mb_strtoupper(trim($article));
    if (isset($map[$a])) {
        return $map[$a];
    }

    $probe = SP_HOLA_BASE . '/production/shock-absorbers/' . rawurlencode($a) . '/';
    $resp  = sp_httpGet($probe, false);
    $url   = null;
    if ($resp['code'] === 200) {
        $url = $probe;
    } elseif ($resp['code'] === 301 && !empty($resp['location'])) {
        $loc = $resp['location'];
        if ($loc[0] === '/') {
            $loc = SP_HOLA_BASE . $loc;
        }
        if (stripos($loc, '/' . rawurlencode($a) . '/') !== false) {
            $url = rtrim($loc, '/') . '/';
        }
    }
    if ($url !== null) {
        $map[$a] = $url;
        @file_put_contents($mapFile, json_encode($map, JSON_UNESCAPED_SLASHES));
    }
    return $url;
}

function holaParseChars(string $html): array {
    $seg = sp_slice($html, 'table_decorated', 'data-tabs-value=');
    if ($seg === '') {
        return [];
    }
    preg_match_all(
        '/<tr[^>]*>\s*<td[^>]*>([^<]{2,60}?)\s*<\/td>\s*<td[^>]*class="right"[^>]*>([\s\S]*?)<\/td>/iu',
        $seg, $m, PREG_SET_ORDER
    );
    $out = [];
    foreach ($m as $x) {
        $k = sp_clean($x[1]);
        $v = sp_clean($x[2]);
        if ($k !== '' && !isset($out[$k])) {
            $out[$k] = $v;
        }
    }
    return $out;
}

function holaCategory(string $html): string {
    if (!preg_match_all('/<a[^>]+class="breads__item[^"]*"[^>]*>([\s\S]*?)<\/a>/u', $html, $m)) {
        return '';
    }
    $links = array_values(array_filter(array_map('sp_clean', $m[1]), function ($v) { return $v !== ''; }));
    $links = array_values(array_diff($links, ['Главная', 'Продукция']));
    return empty($links) ? '' : (string) end($links);
}

function holaDescription(string $html): string {
    if (preg_match('/<div class="formatted formatted__block">\s*([\s\S]*?)\s*<\/div>/u', $html, $m)) {
        return sp_clean($m[1]);
    }
    return '';
}

function holaProductFlat(string $article): ?array {
    $url = holaResolveUrl($article);
    if ($url === null) {
        return null;
    }
    $html = sp_fetchCached($url);
    if ($html === null) {
        return null;
    }
    $chars = holaParseChars($html);
    if (empty($chars)) {
        return null;
    }
    $name = isset($chars['Наименование']) ? $chars['Наименование'] : '';
    if ($name === '' && preg_match('/<h1[^>]*>([\s\S]*?)<\/h1>/u', $html, $m)) {
        $name = sp_clean($m[1]);
    }

    $dims = [];
    foreach ($chars as $label => $value) {
        if (in_array($label, ['Артикул', 'Наименование'], true) || $value === '') {
            continue;
        }
        if ($label === 'Размер упаковки') {
            foreach (sp_splitPackSize($value) as $pair) {
                $dims[] = ['typeId' => null, 'type' => $pair[0], 'value' => $pair[1]];
            }
            continue;
        }
        $dims[] = ['typeId' => null, 'type' => $label, 'value' => $value];
    }

    return [
        'article'        => isset($chars['Артикул']) ? $chars['Артикул'] : mb_strtoupper($article),
        'name'           => $name,
        'brand'          => 'HOLA',
        'category'       => holaCategory($html),
        'state'          => '',
        'barCode'        => isset($chars['Штрихкод']) ? $chars['Штрихкод'] : '',
        'packageCount'   => isset($chars['Кол-во в упаковке']) ? $chars['Кол-во в упаковке'] : '',
        'volume'         => '',
        'weight'         => isset($chars['Вес']) ? $chars['Вес'] : '',
        'weightNetto'    => '',
        'standard'       => '',
        'dimensionsText' => '',
        'dims'           => $dims,
        'description'    => holaDescription($html),
    ];
}

function holaProductApplicability(string $article): array {
    $url = holaResolveUrl($article);
    if ($url === null) {
        return [];
    }
    $html = sp_fetchCached($url);
    if ($html === null) {
        return [];
    }
    return sp_parseApplicability(
        $html,
        'data-tabs-value="stock"',
        '/<div class="accordion__group-header([^"]*)"[^>]*>\s*([\s\S]*?)\s*<\/div>/u',
        true
    );
}

/* ── WEEN ───────────────────────────────────────────────────── */

/** Артикул -> URL карточки. Пробуем /product/prof/ затем /product/accessories/. */
function weenResolveUrl(string $article): ?string {
    $slug = rawurlencode(mb_strtolower(trim($article)));
    foreach (['prof', 'accessories'] as $type) {
        $url  = SP_WEEN_BASE . '/product/' . $type . '/' . $slug;
        $resp = sp_httpGet($url, false);
        if ($resp['code'] === 200 && $resp['body'] !== null && $resp['body'] !== '') {
            file_put_contents(
                sp_cacheDir() . '/' . md5($url) . '.html',
                $resp['body']
            );
            return $url;
        }
    }
    return null;
}

function weenParseChars(string $html): array {
    if (preg_match_all(
        '/<li class="chars__item">\s*<span class="chars__heading">\s*([\s\S]*?)\s*<\/span>\s*<span class="chars__text">\s*([\s\S]*?)\s*<\/span>/u',
        $html, $m, PREG_SET_ORDER
    )) {
        $out = [];
        foreach ($m as $x) {
            $k = sp_clean($x[1]);
            $v = sp_clean($x[2]);
            if ($k !== '' && !isset($out[$k])) {
                $out[$k] = $v;
            }
        }
        return $out;
    }
    return [];
}

function weenCategory(string $html): string {
    if (preg_match_all('/<a[^>]+class="crumbs__item[^"]*"[^>]*>([\s\S]*?)<\/a>/u', $html, $m)) {
        $links = array_values(array_filter(array_map('sp_clean', $m[1]), function ($v) { return $v !== ''; }));
        $links = array_values(array_diff($links, ['Главная']));
        return empty($links) ? '' : (string) end($links);
    }
    return '';
}

function weenDescription(string $html): string {
    if (preg_match('/<div class="art-prof-intro__text">\s*([\s\S]*?)\s*<\/div>/u', $html, $m)) {
        return sp_clean($m[1]);
    }
    return '';
}

function weenProductFlat(string $article): ?array {
    $url = weenResolveUrl($article);
    if ($url === null) {
        return null;
    }
    $html = sp_fetchCached($url);
    if ($html === null) {
        return null;
    }
    $chars = weenParseChars($html);
    if (empty($chars)) {
        return null;
    }
    $name = '';
    if (preg_match('/<h1[^>]*>([\s\S]*?)<\/h1>/u', $html, $m)) {
        $name = sp_clean($m[1]);
    }

    $dims = [];
    foreach ($chars as $label => $value) {
        if (in_array($label, ['Артикул', 'Наименование'], true) || $value === '') {
            continue;
        }
        if ($label === 'Размер упаковки') {
            foreach (sp_splitPackSize($value) as $pair) {
                $dims[] = ['typeId' => null, 'type' => $pair[0], 'value' => $pair[1]];
            }
            continue;
        }
        $dims[] = ['typeId' => null, 'type' => $label, 'value' => $value];
    }

    return [
        'article'        => isset($chars['Артикул']) ? $chars['Артикул'] : mb_strtoupper($article),
        'name'           => $name !== '' ? $name : (isset($chars['Наименование']) ? $chars['Наименование'] : ''),
        'brand'          => 'WEEN',
        'category'       => weenCategory($html),
        'state'          => '',
        'barCode'        => isset($chars['Штрихкод']) ? $chars['Штрихкод'] : '',
        'packageCount'   => isset($chars['Кол-во в упаковке']) ? $chars['Кол-во в упаковке'] : '',
        'volume'         => '',
        'weight'         => isset($chars['Вес']) ? $chars['Вес'] : '',
        'weightNetto'    => '',
        'standard'       => '',
        'dimensionsText' => '',
        'dims'           => $dims,
        'description'    => weenDescription($html),
    ];
}

function weenProductApplicability(string $article): array {
    $url = weenResolveUrl($article);
    if ($url === null) {
        return [];
    }
    $html = sp_fetchCached($url);
    if ($html === null) {
        return [];
    }
    return sp_parseApplicability(
        $html,
        '<div class="accordion-auto"',
        '/<div class="accordion__group-header([^"]*)"[^>]*>\s*<span[^>]*>([\s\S]*?)\s*<\/span>/u',
        false
    );
}

/* ── LynxAuto ───────────────────────────────────────────────── */

function lynxResolveUrl(string $article): ?string {
    $slug = rawurlencode(trim($article));
    $url  = SP_LYNX_BASE . '/' . $slug . '.html';
    $resp = sp_httpGet($url);
    if ($resp['code'] === 200 && $resp['body'] !== null && $resp['body'] !== '') {
        file_put_contents(
            sp_cacheDir() . '/' . md5($url) . '.html',
            $resp['body']
        );
        return $url;
    }
    return null;
}

function lynxExtractProductId(string $html): ?string {
    if (preg_match('/<input[^>]+name="product_id"[^>]+value="(\d+)"/i', $html, $m)) {
        return $m[1];
    }
    return null;
}

function lynxExtractMarks(string $html): array {
    $marks = [];
    if (preg_match_all('/data-link="([^"]*getApplicability[^"]*mark=([A-Z]+)[^"]*)"/i', $html, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) {
            $marks[$x[2]] = $x[1];
        }
    }
    return $marks;
}

function lynxParseChars(string $html): array {
    $out = [];
    if (preg_match_all('/<tr[^>]*class="[^"]*odd[^"]*"[^>]*>\s*<td[^>]*class="title"[^>]*>\s*<b>([^<]+)<\/b>\s*<\/td>\s*<td[^>]*class="value"[^>]*>\s*([\s\S]*?)\s*<\/td>/iu', $html, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) {
            $k = sp_clean($x[1]);
            $v = sp_clean($x[2]);
            if ($k !== '' && !isset($out[$k])) {
                $out[$k] = $v;
            }
        }
    }
    return $out;
}

function lynxParseTable(array $htmlParts): array {
    $rows = [];
    foreach ($htmlParts as $block) {
        if (preg_match_all('/<tr[^>]*>\s*<td[^>]*>([^<]+)<\/td>\s*<td[^>]*>([^<]+)<\/td>/i', $block, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $brand = trim($x[1]);
                $article = trim($x[2]);
                if ($brand !== '' && $article !== '') {
                    $rows[] = ['brand' => $brand, 'article' => $article];
                }
            }
        }
    }
    return $rows;
}

function lynxProductFlat(string $article): ?array {
    $url = lynxResolveUrl($article);
    if ($url === null) {
        return null;
    }
    $html = sp_fetchCached($url);
    if ($html === null) {
        return null;
    }

    $name = '';
    if (preg_match('/<div[^>]*class="pcard-name"[^>]*>\s*<h1>([\s\S]*?)<\/h1>/iu', $html, $m)) {
        $name = sp_clean($m[1]);
    }

    $model = '';
    if (preg_match('/<div[^>]*class="pcard-model"[^>]*>([\s\S]*?)<\/div>/iu', $html, $m)) {
        $model = sp_clean($m[1]);
    }

    $dims = [];
    foreach (lynxParseChars($html) as $k => $v) {
        $dims[] = ['typeId' => null, 'type' => $k, 'value' => $v];
    }

    // OEM-номера
    $oemNumbers = [];
    $oenoBlock = lynxExtractBlock($html, 'pcard-oeno-bottom');
    if ($oenoBlock !== '') {
        if (preg_match_all('/<tr[^>]*>\s*<td[^>]*>([^<]+)<\/td>\s*<td[^>]*>([^<]+)<\/td>/i', $oenoBlock, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $b = trim($x[1]);
                $a = trim($x[2]);
                if ($b !== '' && $a !== '') {
                    $oemNumbers[] = ['brand' => $b, 'article' => $a];
                }
            }
        }
    }

    // Аналоги
    $analogNumbers = [];
    $analogBlock = lynxExtractBlock($html, 'pcard-analog-bottom');
    if ($analogBlock !== '') {
        if (preg_match_all('/<tr[^>]*>\s*<td[^>]*>([^<]+)<\/td>\s*<td[^>]*>([^<]+)<\/td>/i', $analogBlock, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $b = trim($x[1]);
                $a = trim($x[2]);
                if ($b !== '' && $a !== '') {
                    $analogNumbers[] = ['brand' => $b, 'article' => $a];
                }
            }
        }
    }

    return [
        'article'        => $model !== '' ? $model : mb_strtoupper($article),
        'name'           => $name,
        'brand'          => 'LynxAuto',
        'category'       => '',
        'state'          => '',
        'barCode'        => '',
        'packageCount'   => '',
        'volume'         => '',
        'weight'         => '',
        'weightNetto'    => '',
        'standard'       => '',
        'dimensionsText' => '',
        'dims'           => $dims,
        'oemNumbers'     => $oemNumbers,
        'analogNumbers'  => $analogNumbers,
        'description'    => '',
    ];
}

function lynxExtractBlock(string $html, string $class): string {
    $pattern = '/<table[^>]*class="[^"]*' . preg_quote($class, '/') . '[^"]*"[^>]*>/i';
    if (!preg_match($pattern, $html, $m, PREG_OFFSET_CAPTURE)) return '';
    $start = $m[0][1];
    $end = strpos($html, '</table>', $start);
    if ($end === false) return '';
    return substr($html, $start, $end - $start + 8);
}

function lynxProductApplicability(string $article): array {
    $url = lynxResolveUrl($article);
    if ($url === null) {
        return [];
    }
    $html = sp_fetchCached($url);
    if ($html === null) {
        return [];
    }

    $productId = lynxExtractProductId($html);
    $marks     = lynxExtractMarks($html);
    if ($productId === null || empty($marks)) {
        return [];
    }

    $rows = [];
    foreach ($marks as $mark => $link) {
        $ajaxUrl = $link;
        if (strpos($ajaxUrl, 'http') !== 0) {
            $ajaxUrl = SP_LYNX_BASE . '/' . ltrim($ajaxUrl, '/');
        }
        $resp = sp_httpGet($ajaxUrl);
        if ($resp['code'] !== 200 || $resp['body'] === null || $resp['body'] === '') {
            continue;
        }
        $appHtml = $resp['body'];

        // Таблица dialog-applicability-bottom: Model range / Engine / kW(h.p.) / Model year / Information
        if (preg_match_all('/<tr[^>]*>\s*<td[^>]*class="la_model"[^>]*>[\s\S]*?<b>([^<]*)<\/b>[\s\S]*?<\/td>\s*<td[^>]*class="la_engine"[^>]*>[\s\S]*?>([^<]*)<[\s\S]*?<\/td>\s*<td[^>]*class="la_power_engine"[^>]*>[\s\S]*?>([^<]*)<[\s\S]*?<\/td>\s*<td[^>]*class="la_model_year"[^>]*>[\s\S]*?>([^<]*)<[\s\S]*?<\/td>\s*<td[^>]*class="la_lp_comments"[^>]*>[\s\S]*?>([^<]*)<[\s\S]*?<\/td>/iu', $appHtml, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $carModel     = sp_clean($x[1]);
                $engine       = sp_clean($x[2]);
                $powerRaw     = sp_clean($x[3]);
                $periodRaw    = sp_clean($x[4]);
                $info         = sp_clean($x[5]);

                // powerRaw: "130 (177)" → hp=177, kw=130
                $hp = '';
                $kw = '';
                if (preg_match('/(\d+)\s*\((\d+)\)/', $powerRaw, $pm)) {
                    $kw = $pm[1];
                    $hp = $pm[2];
                } elseif (preg_match('/(\d+)/', $powerRaw, $pm)) {
                    $hp = $pm[1];
                }

                // periodRaw: "11/11-05/16" → startDate=11/2011, endDate=05/2016
                [$sd, $ed] = lynxPeriod($periodRaw);

                $rows[] = [
                    'article'         => $article,
                    'carMark'         => $mark,
                    'carModel'        => $carModel,
                    'carModification' => $engine,
                    'engine'          => $engine,
                    'hp'              => $hp,
                    'kw'              => $kw,
                    'startDate'       => $sd,
                    'endDate'         => $ed,
                    'info'            => $info,
                ];
            }
        }
        usleep(300000); // 300ms между запросами по маркам
    }
    return $rows;
}

function lynxPeriod(string $raw): array {
    $raw = str_replace(["\xE2\x80\x94", "\xE2\x80\x93"], '-', $raw);
    $parts = explode('-', $raw);
    if (count($parts) < 2) {
        return [$raw !== '' ? $raw : '', ''];
    }
    $start = trim($parts[0]);
    $end   = trim($parts[1]);
    // "11/11" → "11/2011", "05/16" → "05/2016"
    $start = lynxNormalizeMonthYear($start);
    $end   = lynxNormalizeMonthYear($end);
    return [$start, $end];
}

function lynxNormalizeMonthYear(string $raw): string {
    $raw = trim($raw);
    if ($raw === '' || $raw === '->' || stripos($raw, 'н.в') !== false) {
        return $raw === '' ? '' : 'н.в.';
    }
    if (preg_match('/^(\d{1,2})\/(\d{2,4})$/', $raw, $m)) {
        $month = $m[1];
        $year  = $m[2];
        if (strlen($year) === 2) {
            $year = ((int)$year > 50 ? '19' : '20') . $year;
        }
        return $month . '/' . $year;
    }
    return $raw;
}

/* ── Костромской фильтр (afilter.ru) ─────────────────────────── */

const SP_AFILTER_BASE = 'https://afilter.ru';
const SP_DZAF_BASE    = 'https://dzaf.ru';

/** Артикул -> URL карточки. Поиск через /poisk?Search[search]=... */
function afilterResolveUrl(string $article, string $baseUrl = SP_AFILTER_BASE): ?string {
    static $maps = [];
    $cacheKey = md5($baseUrl);
    if (!isset($maps[$cacheKey])) {
        $slug = preg_replace('/[^a-z0-9]/i', '', parse_url($baseUrl, PHP_URL_HOST));
        $mapFile = sp_cacheDir() . '/' . $slug . '_urls.json';
        $raw = is_file($mapFile) ? @file_get_contents($mapFile) : null;
        $maps[$cacheKey] = ['file' => $mapFile, 'data' => json_decode((string) $raw, true) ?: []];
    }
    $map = &$maps[$cacheKey]['data'];
    $a = mb_strtoupper(trim($article));
    if (isset($map[$a])) {
        return $map[$a];
    }

    $searchUrl = $baseUrl . '/poisk?' . http_build_query(['Search' => ['search' => $article]]);
    $html = sp_fetchCached($searchUrl);
    if ($html === null) {
        return null;
    }

    $slug = preg_replace('/[^a-z0-9]/i', '', mb_strtolower($article));

    if (preg_match_all('/<a[^>]+href="(\/catalog\/[^"]+)"[^>]*>/i', $html, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) {
            $href     = $x[1];
            $hrefSlug = preg_replace('/[^a-z0-9]/i', '', mb_strtolower($href));
            if ($slug !== '' && strpos($hrefSlug, $slug) !== false) {
                $url = $baseUrl . $href;
                $map[$a] = $url;
                @file_put_contents($maps[$cacheKey]['file'], json_encode($map, JSON_UNESCAPED_SLASHES));
                return $url;
            }
        }
    }
    return null;
}

/** Парсинг всех prod__params-row на странице товара. */
function afilterParseParams(string $html): array {
    $params = [];
    if (preg_match_all(
        '/<div[^>]*class="prod__params-row"[^>]*>\s*<div[^>]*class="prod__params-item"[^>]*>\s*([\s\S]*?)\s*<\/div>\s*<div[^>]*class="prod__params-item"[^>]*>\s*([\s\S]*?)\s*<\/div>/iu',
        $html, $m, PREG_SET_ORDER
    )) {
        foreach ($m as $x) {
            $key = sp_clean($x[1]);
            $val = sp_clean($x[2]);
            if ($key !== '' && !isset($params[$key])) {
                $params[$key] = $val;
            }
        }
    }
    return $params;
}

/** Размеры из блока prod__params_bg */
function afilterParseDims(string $html): array {
    $dims = [];
    $pos  = strpos($html, 'prod__params_bg');
    if ($pos === false) {
        return [];
    }
    $seg = substr($html, $pos);
    $end = strpos($seg, '</section>');
    if ($end !== false) {
        $seg = substr($seg, 0, $end);
    }

    if (preg_match_all(
        '/<div[^>]*class="prod__params-row"[^>]*>\s*<div[^>]*class="prod__params-item"[^>]*>\s*([\s\S]*?)\s*<\/div>\s*<div[^>]*class="prod__params-item"[^>]*>\s*([\s\S]*?)\s*<\/div>/iu',
        $seg, $m, PREG_SET_ORDER
    )) {
        foreach ($m as $x) {
            $key = sp_clean($x[1]);
            $val = sp_clean($x[2]);
            if ($key !== '' && $val !== '') {
                $dims[] = ['typeId' => null, 'type' => $key, 'value' => $val];
            }
        }
    }
    return $dims;
}

/** Ссылки на документы (PDF) — <a class="doc" href="..."> */
function afilterParseDocs(string $html, string $baseUrl = SP_AFILTER_BASE): array {
    $docs = [];
    if (preg_match_all('/<a[^>]+class="doc"[^>]+href="([^"]+)"[^>]*>/i', $html, $m)) {
        foreach ($m[1] as $href) {
            $href = trim($href);
            if ($href === '' || $href === '#') {
                continue;
            }
            if ($href[0] === '/') {
                $href = $baseUrl . $href;
            }
            $docs[] = $href;
        }
    }
    return $docs;
}

function afilterProductFlat(string $article, string $baseUrl = SP_AFILTER_BASE, string $brand = 'Костромской фильтр'): ?array {
    $url = afilterResolveUrl($article, $baseUrl);
    if ($url === null) {
        return null;
    }
    $html = sp_fetchCached($url);
    if ($html === null) {
        return null;
    }

    $name = '';
    if (preg_match('/<h1[^>]*>([\s\S]*?)<\/h1>/u', $html, $m)) {
        $name = sp_clean($m[1]);
    }

    $params = afilterParseParams($html);
    $dims   = afilterParseDims($html);
    $docs   = afilterParseDocs($html, $baseUrl);

    $description = '';
    if (preg_match('/<div[^>]*class="prose"[^>]*>([\s\S]*?)<\/div>/u', $html, $m)) {
        $description = sp_clean($m[1]);
    }

    return [
        'article'        => isset($params['Артикул:']) ? $params['Артикул:'] : mb_strtoupper($article),
        'name'           => $name,
        'brand'          => $brand,
        'category'       => '',
        'state'          => '',
        'barCode'        => '',
        'packageCount'   => isset($params['Количество в групповой упаковке, шт:']) ? $params['Количество в групповой упаковке, шт:'] : '',
        'volume'         => '',
        'weight'         => '',
        'weightNetto'    => '',
        'standard'       => '',
        'dimensionsText' => '',
        'dims'           => $dims,
        'oemNumbers'     => [],
        'analogNumbers'  => [],
        'documents'      => $docs,
        'description'    => $description,
    ];
}

function afilterProductAnalogs(string $article, string $baseUrl = SP_AFILTER_BASE, string $brand = 'Костромской фильтр'): array {
    $url = afilterResolveUrl($article, $baseUrl);
    if ($url === null) {
        return [];
    }
    $html = sp_fetchCached($url);
    if ($html === null) {
        return [];
    }

    $params  = afilterParseParams($html);
    $results = [];

    $analogStr = isset($params['Аналоги:']) ? $params['Аналоги:'] : '';
    if ($analogStr !== '') {
        $list = array_filter(array_map('trim', explode(',', $analogStr)));
        foreach ($list as $a) {
            if ($a !== '') {
                $results[] = [
                    'article'    => $article,
                    'brand'      => $brand,
                    'oem_article' => $a,
                    'oem_brand'  => '',
                ];
            }
        }
    }

    $oemStr = isset($params['OEM:']) ? $params['OEM:'] : '';
    if ($oemStr !== '') {
        $list = array_filter(array_map('trim', explode(',', $oemStr)));
        foreach ($list as $a) {
            if ($a !== '') {
                $results[] = [
                    'article'    => $article,
                    'brand'      => $brand,
                    'oem_article' => $a,
                    'oem_brand'  => '',
                ];
            }
        }
    }

    return $results;
}

/* ── ДЗАФ (dzaf.ru) — обёртки над afilter-логикой ──────────── */

function dzafProductFlat(string $article): ?array {
    return afilterProductFlat($article, SP_DZAF_BASE, 'ДЗАФ');
}

function dzafProductAnalogs(string $article): array {
    return afilterProductAnalogs($article, SP_DZAF_BASE, 'ДЗАФ');
}
