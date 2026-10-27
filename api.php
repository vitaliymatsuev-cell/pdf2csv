<?php
ob_start();
require_once 'class.parser.php';

error_reporting(0);
ini_set('display_errors', 0);
ini_set('error_log', __DIR__ . '/php_error.log');

while (ob_get_level()) ob_end_clean();

register_shutdown_function(function () {
    $e = error_get_last();
    if ($e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        @file_put_contents(
            __DIR__ . '/php_error.log',
            date('Y-m-d H:i:s') . ' FATAL: ' . $e['message'] . ' in ' . $e['file'] . ':' . $e['line'] . PHP_EOL,
            FILE_APPEND
        );
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'ok'    => false,
            'error' => 'Фатальная ошибка сервера: ' . $e['message'],
        ], JSON_UNESCAPED_UNICODE);
    }
});

$action = $_POST['action'] ?? $_GET['action'] ?? '';

function sendJson($data) {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function handleHtmlParse(string $parserName) {
    $html = $_POST['html'] ?? '';
    $task = $_POST['task'] ?? 'analogs';
    if (empty($html)) {
        return ['ok' => false, 'error' => 'HTML-контент пуст'];
    }
    $parser = createParser($parserName);
    if (!$parser) {
        return ['ok' => false, 'error' => 'Парсер ' . $parserName . ' не создан'];
    }

    $article = $parser->extractArticle($html);
    $name    = $parser->extractProductName($html, $article);
    $brand   = $parser->getBrand();

    if ($task === 'preview') {
        return ['ok' => true, 'article' => $article, 'brand' => $brand, 'name' => $name];
    }

    if ($task === 'card') {
        return [
            'ok'             => true,
            'article'        => $article,
            'brand'          => $brand,
            'name'           => $name,
            'photo'          => $parser->extractPhoto($html),
            'characteristics'=> $parser->extractCharacteristics($html),
            'scheme'         => $parser->extractScheme($html),
        ];
    }

    if ($task === 'card_specs') {
        return [
            'ok'    => true,
            'article' => $article,
            'brand' => $brand,
            'name'  => $name,
            'photo' => $parser->extractPhoto($html),
            'items' => method_exists($parser, 'extractSpecs') ? $parser->extractSpecs($html) : [],
        ];
    }

    if ($task === 'card_params') {
        return [
            'ok'    => true,
            'article' => $article,
            'brand' => $brand,
            'name'  => $name,
            'items' => method_exists($parser, 'extractParams') ? $parser->extractParams($html) : [],
        ];
    }

    if ($task === 'applicability') {
        return [
            'ok'             => true,
            'article'        => $article,
            'brand'          => $brand,
            'name'           => $name,
            'applicability'  => $parser->extractApplicability($html),
        ];
    }

    $results = [];
    $seen = [];
    foreach ($parser->extractOems($html) as $oem) {
        $key = $oem['oem_brand'] . '|' . $oem['oem_article'];
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $results[] = [
            'brand'       => $brand,
            'article'     => $article,
            'name'        => $name,
            'oem_brand'   => $oem['oem_brand'],
            'oem_article' => $oem['oem_article'],
        ];
    }
    return [
        'ok'      => true,
        'total'   => 1,
        'found'   => count($results),
        'errors'  => empty($results) ? 1 : 0,
        'results' => $results,
    ];
}

switch ($action) {

    case 'parse':
        $site = $_POST['site'] ?? 'hola';
        $articlesRaw = $_POST['articles'] ?? '';

        $articles = array_filter(array_map('trim', explode("\n", $articlesRaw)));
        $articles = array_values($articles);

        if (empty($articles)) {
            sendJson(['ok' => false, 'error' => 'Список артикулов пуст']);
        }

        $parser = new BatchParser($site);
        if (!$parser || !$parser->hasParser()) {
            sendJson(['ok' => false, 'error' => 'Парсер не создан для сайта: ' . $site]);
        }

        $isApi = ($site === 'goodwill');
        $isMasuma = ($site === 'masuma');
        $results = [];
        $total = count($articles);
        $errors = 0;

        foreach ($articles as $index => $article) {
            if ($isApi) {
                $data = $parser->getInnerParser()->parseByArticle($article);
            } elseif ($isMasuma) {
                $data = $parser->getInnerParser()->parseByArticle($article);
            } else {
                $urlPattern = $parser->getUrlPattern();
                $url = sprintf($urlPattern, $article);
                $html = $parser->fetchPagePublic($url);
                $data = $html ? $parser->parsePage($html, $article) : [];
            }

            if (!empty($data)) {
                $results = array_merge($results, $data);
            } else {
                $errors++;
            }

            if ($index < $total - 1) {
                sleep(random_int(MIN_DELAY, MAX_DELAY));
            }
        }

        $_SESSION['parsed_data'] = $results;
        $_SESSION['parsed_items'] = $total;
        $_SESSION['parsed_time'] = time();
        $_SESSION['parsed_site'] = $site;
        $_SESSION['input_text'] = $articlesRaw;

        sendJson([
            'ok' => true,
            'total' => $total,
            'found' => count($results),
            'errors' => $errors,
            'site' => $site,
            'results' => $results
        ]);

    case 'status':
        if (isset($_SESSION['parsed_data'])) {
            sendJson([
                'ok' => true,
                'hasData' => true,
                'total' => $_SESSION['parsed_items'] ?? 0,
                'found' => count($_SESSION['parsed_data']),
                'site' => $_SESSION['parsed_site'] ?? 'hola'
            ]);
        } else {
            sendJson(['ok' => true, 'hasData' => false]);
        }

    case 'reset':
        unset($_SESSION['parsed_data'], $_SESSION['parsed_items'], $_SESSION['parsed_time']);
        sendJson(['ok' => true]);

    case 'abcp_prices':
        require_once __DIR__ . '/parsers/abcp_api.php';

        $itemsRaw = $_POST['items'] ?? '[]';
        $items = json_decode($itemsRaw, true);
        if (!is_array($items) || empty($items)) {
            sendJson(['ok' => false, 'error' => 'Нет позиций для запроса']);
        }

        $results = [];
        $errors = 0;

        foreach ($items as $idx => $item) {
            $article = trim($item['article'] ?? '');
            $brand   = trim($item['brand'] ?? '');

            if ($article === '') {
                $results[] = ['index' => $idx, 'article' => '', 'brand' => $brand, 'price' => null, 'error' => 'Пустой артикул'];
                $errors++;
                continue;
            }

            $res = abcpSearchArticles($article, $brand);

            if ($res['error']) {
                $results[] = ['index' => $idx, 'article' => $article, 'brand' => $brand, 'priceOpt' => 0, 'priceRozn' => 0, 'found' => false, 'error' => $res['error']];
                $errors++;
                continue;
            }

            $items_found = $res['data'];
            if (empty($items_found)) {
                $results[] = ['index' => $idx, 'article' => $article, 'brand' => $brand, 'priceOpt' => 0, 'priceRozn' => 0, 'found' => false, 'error' => 'Не найдено'];
                $errors++;
                continue;
            }

            $allPrices = [];
            $normArticle = mb_strtolower($article);
            $normBrand   = mb_strtolower($brand);
            foreach ($items_found as $fi) {
                $fp = floatval($fi['price'] ?? 0);
                if ($fp <= 0) continue;
                $fiBrand = mb_strtolower(trim($fi['brand'] ?? ''));
                $fiArticle = mb_strtolower(trim($fi['articleCode'] ?? $fi['number'] ?? ''));
                if ($normBrand !== '' && $fiBrand !== $normBrand) continue;
                if ($normArticle !== '' && $fiArticle !== $normArticle) continue;
                $allPrices[] = $fp;
            }
            sort($allPrices, SORT_NUMERIC);

            $priceOpt  = !empty($allPrices) ? $allPrices[0] : 0;
            $priceRozn = !empty($allPrices) ? $allPrices[count($allPrices) - 1] : 0;

            $results[] = [
                'index'     => $idx,
                'article'   => $article,
                'brand'     => $brand,
                'priceOpt'  => $priceOpt,
                'priceRozn' => $priceRozn,
                'found'     => !empty($allPrices),
                'error'     => empty($allPrices) ? '\u041d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d\u043e' : ''
            ];

            if (empty($allPrices)) $errors++;

            if ($idx < count($items) - 1) {
                usleep(200000);
            }
        }

        sendJson([
            'ok'      => true,
            'total'   => count($items),
            'found'   => count($items) - $errors,
            'errors'  => $errors,
            'results' => $results
        ]);

    case 'uga_prices':
        require_once __DIR__ . '/parsers/ugautopart.php';

        $itemsRaw = $_POST['items'] ?? '[]';
        $items = json_decode($itemsRaw, true);
        if (!is_array($items) || empty($items)) {
            sendJson(['ok' => false, 'error' => 'Нет позиций для запроса']);
        }

        $results = [];
        foreach ($items as $idx => $item) {
            $article = trim($item['article'] ?? '');
            $brand   = trim($item['brand'] ?? '');

            if ($article === '') {
                $results[] = ['index' => $idx, 'article' => '', 'brand' => $brand, 'price' => null, 'found' => false, 'items' => [], 'error' => 'Пустой артикул'];
                continue;
            }

            $res = ugaSearch($article, $brand);

            if ($res['error']) {
                $results[] = ['index' => $idx, 'article' => $article, 'brand' => $brand, 'price' => null, 'found' => false, 'items' => [], 'error' => $res['error']];
                continue;
            }

            $results[] = [
                'index'   => $idx,
                'article' => $article,
                'brand'   => $brand,
                'price'   => $res['price'],
                'found'   => $res['price'] !== null,
                'items'   => $res['items'],
                'error'   => $res['price'] === null ? 'Не найдено' : ''
            ];
        }

        sendJson([
            'ok'      => true,
            'total'   => count($items),
            'results' => $results
        ]);

    case 'dnr_prices':
        require_once __DIR__ . '/parsers/dnrpart.php';

        $itemsRaw = $_POST['items'] ?? '[]';
        $items = json_decode($itemsRaw, true);
        if (!is_array($items) || empty($items)) {
            sendJson(['ok' => false, 'error' => 'Нет позиций для запроса']);
        }

        $results = [];
        foreach ($items as $idx => $item) {
            $article = trim($item['article'] ?? '');
            $brand   = trim($item['brand'] ?? '');

            if ($article === '') {
                $results[] = ['index' => $idx, 'article' => '', 'brand' => $brand, 'price' => null, 'found' => false, 'items' => [], 'error' => 'Пустой артикул'];
                continue;
            }

            $res = dnrSearch($article, $brand);

            if ($res['error']) {
                $results[] = ['index' => $idx, 'article' => $article, 'brand' => $brand, 'price' => null, 'found' => false, 'items' => [], 'error' => $res['error']];
                continue;
            }

            $results[] = [
                'index'   => $idx,
                'article' => $article,
                'brand'   => $brand,
                'price'   => $res['price'],
                'found'   => $res['price'] !== null,
                'items'   => $res['items'],
                'error'   => $res['price'] === null ? 'Не найдено' : ''
            ];
        }

        sendJson([
            'ok'      => true,
            'total'   => count($items),
            'results' => $results
        ]);

    case 'goodwill_analogs':
        require_once __DIR__ . '/parsers/goodfil_product.php';

        $raw = $_POST['articles'] ?? '';
        $articles = array_values(array_filter(array_map('trim', explode("\n", $raw))));
        if (empty($articles)) {
            sendJson(['ok' => false, 'error' => 'Нет артикулов для запроса']);
        }

        $parser = createParser('goodwill');
        if (!$parser) {
            sendJson(['ok' => false, 'error' => 'Парсер GoodWill не создан']);
        }

        $results = [];
        $errors = 0;
        $total = count($articles);
        foreach ($articles as $idx => $article) {
            $data = $parser->parseByArticle($article);
            if (!empty($data)) {
                $results = array_merge($results, $data);
            } else {
                $errors++;
            }
            if ($idx < $total - 1) {
                usleep(500000);
            }
        }
        sendJson([
            'ok'      => true,
            'total'   => $total,
            'found'   => count($results),
            'errors'  => $errors,
            'results' => $results
        ]);

    case 'goodwill_card':
        require_once __DIR__ . '/parsers/goodfil_product.php';

        $raw = $_POST['articles'] ?? '';
        $articles = array_values(array_filter(array_map('trim', explode("\n", $raw))));
        if (empty($articles)) {
            sendJson(['ok' => false, 'error' => 'Нет артикулов для запроса']);
        }

        $products = [];
        $errors = 0;
        $total = count($articles);
        foreach ($articles as $idx => $article) {
            $flat = goodfilProductFlat($article);
            if ($flat !== null) {
                $products[] = $flat;
            } else {
                $errors++;
            }
            if ($idx < $total - 1) {
                usleep(500000);
            }
        }
        sendJson([
            'ok'       => true,
            'total'    => $total,
            'found'    => count($products),
            'errors'   => $errors,
            'products' => $products
        ]);

    case 'goodwill_applicability':
        require_once __DIR__ . '/parsers/goodfil_product.php';

        $raw = $_POST['articles'] ?? '';
        $articles = array_values(array_filter(array_map('trim', explode("\n", $raw))));
        if (empty($articles)) {
            sendJson(['ok' => false, 'error' => 'Нет артикулов для запроса']);
        }

        $rows = [];
        $errors = 0;
        $total = count($articles);
        foreach ($articles as $idx => $article) {
            $id = goodfilIdByCode($article);
            if ($id === null) {
                $errors++;
            } else {
                $app = goodfilApiGet('/catalog_old/applicability/product/' . $id);
                if (!empty($app) && is_array($app)) {
                    foreach ($app as $a) {
                        $rows[] = [
                            'article'        => $article,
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
                } else {
                    $errors++;
                }
            }
            if ($idx < $total - 1) {
                usleep(500000);
            }
        }
        sendJson([
            'ok'     => true,
            'total'  => $total,
            'count'  => count($rows),
            'errors' => $errors,
            'rows'   => $rows
        ]);

    case 'hola_card':
    case 'hola_applicability':
    case 'ween_card':
    case 'ween_applicability':
        require_once __DIR__ . '/parsers/site_products.php';

        $raw      = $_POST['articles'] ?? '';
        $articles = array_values(array_filter(array_map('trim', explode("\n", $raw))));
        if (empty($articles)) {
            sendJson(['ok' => false, 'error' => 'Нет артикулов для запроса']);
        }

        $rows     = [];
        $errors   = 0;
        $total    = count($articles);
        $isCard   = in_array($action, ['hola_card', 'ween_card'], true);
        $isHola   = str_starts_with($action, 'hola_');
        foreach ($articles as $idx => $article) {
            if ($isCard) {
                $flat = $isHola ? holaProductFlat($article) : weenProductFlat($article);
                if (!empty($flat)) {
                    $flat['article'] = $article;
                    $rows[]          = $flat;
                } else {
                    $errors++;
                }
            } else {
                $app = $isHola ? holaProductApplicability($article) : weenProductApplicability($article);
                if (!empty($app)) {
                    foreach ($app as $a) {
                        $a['article'] = $article;
                        $rows[]       = $a;
                    }
                } else {
                    $errors++;
                }
            }
            if ($idx < $total - 1) {
                usleep(random_int(3000000, 10000000));
            }
        }
        sendJson([
            'ok'     => true,
            'total'  => $total,
            'count'  => count($rows),
            'errors' => $errors,
            'rows'   => $rows,
        ]);

    case 'lynx_analogs':
        require_once __DIR__ . '/class.parser.php';

        $raw      = $_POST['articles'] ?? '';
        $articles = array_values(array_filter(array_map('trim', explode("\n", $raw))));
        if (empty($articles)) {
            sendJson(['ok' => false, 'error' => 'Нет артикулов для запроса']);
        }

        $parser = createParser('lynx');
        if (!$parser) {
            sendJson(['ok' => false, 'error' => 'Парсер LynxAuto не создан']);
        }

        $results = [];
        $errors  = 0;
        $total   = count($articles);
        $batch   = new BatchParser('lynx');
        foreach ($articles as $idx => $article) {
            $urlPattern = $parser->getUrlPattern();
            $url  = sprintf($urlPattern, rawurlencode(trim($article)));
            $html = $batch->fetchPagePublic($url);
            if ($html) {
                $data = $parser->parsePage($html, $article);
                if (!empty($data)) {
                    $results = array_merge($results, $data);
                } else {
                    $errors++;
                }
            } else {
                $errors++;
            }
            if ($idx < $total - 1) {
                usleep(random_int(3000000, 10000000));
            }
        }
        sendJson([
            'ok'     => true,
            'total'  => $total,
            'found'  => count($results),
            'errors' => $errors,
            'results'=> $results,
        ]);

    case 'lynx_card':
    case 'lynx_applicability':
        require_once __DIR__ . '/parsers/site_products.php';

        $raw      = $_POST['articles'] ?? '';
        $articles = array_values(array_filter(array_map('trim', explode("\n", $raw))));
        if (empty($articles)) {
            sendJson(['ok' => false, 'error' => 'Нет артикулов для запроса']);
        }

        $rows   = [];
        $errors = 0;
        $total  = count($articles);
        $isCard = ($action === 'lynx_card');
        foreach ($articles as $idx => $article) {
            if ($isCard) {
                $flat = lynxProductFlat($article);
                if (!empty($flat)) {
                    $flat['article'] = $article;
                    $rows[]          = $flat;
                } else {
                    $errors++;
                }
            } else {
                $app = lynxProductApplicability($article);
                if (!empty($app)) {
                    foreach ($app as $a) {
                        $a['article'] = $article;
                        $rows[]       = $a;
                    }
                } else {
                    $errors++;
                }
            }
            if ($idx < $total - 1) {
                usleep(random_int(3000000, 10000000));
            }
        }
        sendJson([
            'ok'     => true,
            'total'  => $total,
            'count'  => count($rows),
            'errors' => $errors,
            'rows'   => $rows,
        ]);

    case 'afilter_analogs':
    case 'afilter_card':
        require_once __DIR__ . '/parsers/site_products.php';

        $raw      = $_POST['articles'] ?? '';
        $articles = array_values(array_filter(array_map('trim', explode("\n", $raw))));
        if (empty($articles)) {
            sendJson(['ok' => false, 'error' => 'Нет артикулов для запроса']);
        }

        $rows   = [];
        $errors = 0;
        $total  = count($articles);
        $isCard = ($action === 'afilter_card');
        foreach ($articles as $idx => $article) {
            if ($isCard) {
                $flat = afilterProductFlat($article);
                if (!empty($flat)) {
                    $flat['article'] = $article;
                    $rows[]          = $flat;
                } else {
                    $errors++;
                }
            } else {
                $anogs = afilterProductAnalogs($article);
                if (!empty($anogs)) {
                    foreach ($anogs as $a) {
                        $rows[] = $a;
                    }
                } else {
                    $errors++;
                }
            }
            if ($idx < $total - 1) {
                usleep(random_int(3000000, 10000000));
            }
        }

        if ($isCard) {
            sendJson([
                'ok'       => true,
                'total'    => $total,
                'found'    => count($rows),
                'errors'   => $errors,
                'products' => $rows,
            ]);
        } else {
            sendJson([
                'ok'     => true,
                'total'  => $total,
                'found'  => count($rows),
                'errors' => $errors,
                'results'=> $rows,
            ]);
        }

    case 'dzaf_analogs':
    case 'dzaf_card':
        require_once __DIR__ . '/parsers/site_products.php';

        $raw      = $_POST['articles'] ?? '';
        $articles = array_values(array_filter(array_map('trim', explode("\n", $raw))));
        if (empty($articles)) {
            sendJson(['ok' => false, 'error' => 'Нет артикулов для запроса']);
        }

        $rows   = [];
        $errors = 0;
        $total  = count($articles);
        $isCard = ($action === 'dzaf_card');
        foreach ($articles as $idx => $article) {
            if ($isCard) {
                $flat = dzafProductFlat($article);
                if (!empty($flat)) {
                    $flat['article'] = $article;
                    $rows[]          = $flat;
                } else {
                    $errors++;
                }
            } else {
                $anogs = dzafProductAnalogs($article);
                if (!empty($anogs)) {
                    foreach ($anogs as $a) {
                        $rows[] = $a;
                    }
                } else {
                    $errors++;
                }
            }
            if ($idx < $total - 1) {
                usleep(random_int(3000000, 10000000));
            }
        }

        if ($isCard) {
            sendJson([
                'ok'       => true,
                'total'    => $total,
                'found'    => count($rows),
                'errors'   => $errors,
                'products' => $rows,
            ]);
        } else {
            sendJson([
                'ok'     => true,
                'total'  => $total,
                'found'  => count($rows),
                'errors' => $errors,
                'results'=> $rows,
            ]);
        }

    case 'masuma_analogs':
        require_once __DIR__ . '/class.parser.php';

        $raw      = $_POST['articles'] ?? '';
        $articles = array_values(array_filter(array_map('trim', explode("\n", $raw))));
        if (empty($articles)) {
            sendJson(['ok' => false, 'error' => 'Нет артикулов для запроса']);
        }

        $parser = createParser('masuma');
        if (!$parser) {
            sendJson(['ok' => false, 'error' => 'Парсер Masuma не создан']);
        }

        $results = [];
        $errors  = 0;
        $total   = count($articles);
        $lastErr = '';
        foreach ($articles as $idx => $article) {
            $data = $parser->parseByArticle($article);
            if (!empty($data)) {
                $results = array_merge($results, $data);
            } else {
                $errors++;
                if ($parser->lastError) $lastErr = $parser->lastError;
            }
            if ($idx < $total - 1) {
                usleep(random_int(3000000, 10000000));
            }
        }
        $resp = [
            'ok'     => true,
            'total'  => $total,
            'found'  => count($results),
            'errors' => $errors,
            'results'=> $results,
        ];
        if ($errors > 0 && $lastErr !== '') {
            $resp['warning'] = $lastErr;
        }
        sendJson($resp);

    case 'masuma_card':
    case 'masuma_applicability':
        sendJson(['ok' => false, 'error' => 'Действие не поддерживается для Masuma']);

    case 'masuma_parse_html':
    case 'hengst_parse_html':
        require_once __DIR__ . '/class.parser.php';
        $site = ($action === 'hengst_parse_html') ? 'hengst' : 'masuma';
        sendJson(handleHtmlParse($site));

    case 'masuma_parse_url':
        require_once __DIR__ . '/class.parser.php';

        $url = trim($_POST['url'] ?? '');
        $articleInput = $_POST['article'] ?? '';
        if (empty($url)) {
            sendJson(['ok' => false, 'error' => 'URL пуст']);
        }
        if (!preg_match('#^https?://masuma\.ru/product/#', $url)) {
            sendJson(['ok' => false, 'error' => 'Допустимы только ссылки masuma.ru/product/...']);
        }

        $parser = createParser('masuma');
        if (!$parser) {
            sendJson(['ok' => false, 'error' => 'Парсер Masuma не создан']);
        }

        $body = null;
        $reflection = new ReflectionMethod($parser, 'fetchPage');
        $reflection->setAccessible(true);
        $body = $reflection->invoke($parser, $url);

        if ($body === null) {
            $err = $parser->lastError ?: 'Не удалось загрузить страницу (captcha?)';
            sendJson(['ok' => false, 'error' => $err]);
        }

        $results = [];
        $seen = [];
        $cleanArticle = $parser->extractArticle($body);
        if ($cleanArticle === '') {
            $cleanArticle = $articleInput;
            $commaPos = strpos($cleanArticle, ',');
            if ($commaPos !== false) {
                $cleanArticle = trim(substr($cleanArticle, 0, $commaPos));
            }
            $cleanArticle = preg_replace('/^[A-ZА-ЯЁ]+\s+/i', '', $cleanArticle);
            $cleanArticle = trim($cleanArticle);
            if ($cleanArticle === '') $cleanArticle = $articleInput;
        }
        $productName = $parser->extractProductName($body, $cleanArticle);
        $pattern = '/<a[^>]*title="([^"]*)"[^>]*href="[^"]*\/oem\/[^"]*"[^>]*>([^<]*)<\/a>/i';
        if (preg_match_all($pattern, $body, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $title = trim($m[1]);
                $oemArticle = trim($m[2]);
                if ($oemArticle === '') continue;
                $brand = $parser->extractBrandFromTitle($title);
                $brand = MasumaParser::normalizeBrand($brand);
                $key = $brand . '|' . $oemArticle;
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $results[] = [
                    'brand'       => 'MASUMA',
                    'article'     => $cleanArticle,
                    'name'        => $productName,
                    'oem_brand'   => $brand,
                    'oem_article' => $oemArticle,
                ];
            }
        }
        sendJson([
            'ok'      => true,
            'total'   => 1,
            'found'   => count($results),
            'errors'  => empty($results) ? 1 : 0,
            'results' => $results,
        ]);

    case 'nc_search':
        require_once __DIR__ . '/class.parser.php';

        $raw      = $_POST['articles'] ?? '';
        $articles = array_values(array_filter(array_map('trim', explode("\n", $raw))));
        if (empty($articles)) {
            sendJson(['ok' => false, 'error' => 'Нет артикулов для запроса']);
        }

        $parser = createParser('nationalcatalog');
        if (!$parser) {
            sendJson(['ok' => false, 'error' => 'Парсер Национального каталога не создан']);
        }

        $perArticle = [];
        foreach ($articles as $article) {
            $found = $parser->search($article);
            $perArticle[$article] = [
                'article' => $article,
                'found'   => $found,
                'count'   => count($found),
            ];
        }

        sendJson([
            'ok'         => true,
            'total'      => count($articles),
            'per_article'=> array_values($perArticle),
        ]);

    case 'nc_product':
        require_once __DIR__ . '/class.parser.php';

        $url = trim($_POST['url'] ?? '');
        $article = trim($_POST['article'] ?? '');
        if (empty($url)) {
            sendJson(['ok' => false, 'error' => 'URL пуст']);
        }
        if (!preg_match('#^https://xn----7sbabas4ajkhfocclk9d3cvfsa\.xn--p1ai/product/#', $url)) {
            sendJson(['ok' => false, 'error' => 'Допустимы только ссылки национальный-каталог.рф/product/...']);
        }

        $parser = createParser('nationalcatalog');
        if (!$parser) {
            sendJson(['ok' => false, 'error' => 'Парсер Национального каталога не создан']);
        }

        $html = $parser->fetch($url);
        if ($html === null) {
            sendJson(['ok' => false, 'error' => 'Не удалось загрузить карточку товара (сайт медленный или заблокировал запрос)']);
        }

        $product = $parser->parseProduct($html);
        if (empty($product)) {
            sendJson(['ok' => false, 'error' => 'Не удалось извлечь данные из карточки товара']);
        }
        $product['article'] = $article;
        $product['url'] = $url;

        sendJson([
            'ok'      => true,
            'product' => $product,
        ]);

    case 'pdf_convert':
        if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            sendJson(['ok' => false, 'error' => 'Файл не загружен']);
        }
        $tmpName = $_FILES['file']['tmp_name'];
        $origName = basename($_FILES['file']['name']);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            sendJson(['ok' => false, 'error' => 'Поддерживаются только .pdf файлы']);
        }

        $uploadsDir = __DIR__ . '/uploads';
        if (!is_dir($uploadsDir)) {
            @mkdir($uploadsDir, 0777, true);
        }
        $uniq = md5(uniqid('', true));
        $savedPdf = $uploadsDir . '/' . $uniq . '_' . preg_replace('/[^\w.\-]/u', '_', $origName);
        if (!move_uploaded_file($tmpName, $savedPdf)) {
            sendJson(['ok' => false, 'error' => 'Не удалось сохранить PDF на сервер']);
        }

        $csvBase = preg_replace('/\.pdf$/i', '', $origName) . '.csv';
        $progressFile = $uploadsDir . '/' . $uniq . '.progress';
        $resultFile = $uploadsDir . '/' . $uniq . '.json';
        $logFile = $uploadsDir . '/' . $uniq . '.log';

        $pyScript = __DIR__ . '/converters/pdf_datamatrix_decode.py';
        $pythonCmd = escapeshellarg(PYTHON_BIN)
            . ' ' . escapeshellarg($pyScript)
            . ' ' . escapeshellarg($savedPdf)
            . ' --progress ' . escapeshellarg($progressFile)
            . ' --out ' . escapeshellarg($resultFile);

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $fullCmd = 'START /B "" ' . $pythonCmd . ' > "' . $logFile . '" 2>&1';
            $proc = popen('cmd /c ' . $fullCmd, 'r');
            if (is_resource($proc)) {
                // Windows START /B запускает процесс асинхронно; закрываем дескриптор сразу
                @pclose($proc);
            }
        } else {
            $fullCmd = $pythonCmd . ' > ' . escapeshellarg($logFile) . ' 2>&1 &';
            exec($fullCmd);
        }

        // Сразу возвращаем job_id для опроса
        sendJson([
            'ok'        => true,
            'job_id'    => $uniq,
            'filename'  => $csvBase,
            'status'    => 'started',
        ]);

    case 'pdf_convert_status':
        $uploadsDir = __DIR__ . '/uploads';
        $jobId = preg_replace('/[^a-f0-9]/', '', (string)($_POST['job_id'] ?? $_GET['job_id'] ?? ''));
        if (mb_strlen($jobId) !== 32) {
            sendJson(['ok' => false, 'error' => 'Некорректный job_id']);
        }

        $progressFile = $uploadsDir . '/' . $jobId . '.progress';
        $resultFile = $uploadsDir . '/' . $jobId . '.json';
        $logFile = $uploadsDir . '/' . $jobId . '.log';

        // Проверка завершения
        if (file_exists($resultFile)) {
            $json = file_get_contents($resultFile);
            $resp = json_decode($json, true);
            $csvBase = '';
            $pdfFiles = glob($uploadsDir . '/' . $jobId . '_*.pdf');
            if ($pdfFiles) {
                $csvBase = preg_replace('/\.pdf$/i', '', basename($pdfFiles[0])) . '.csv';
            }
            $csvPath = $uploadsDir . '/' . $jobId . '_' . $csvBase;
            if (!is_array($resp)) {
                sendJson(['ok' => false, 'error' => 'Некорректный результат конвертации']);
            }
            if (empty($resp['ok'])) {
                sendJson(['ok' => false, 'error' => $resp['error'] ?? 'Ошибка конвертации']);
            }

            // Формируем CSV (одна колонка значений)
            $lines = [];
            foreach (($resp['items'] ?? []) as $it) {
                $lines[] = (string)($it['value'] ?? '');
            }
            file_put_contents($csvPath, implode("\n", $lines));

            // Убираем временные файлы
            @unlink($progressFile);
            @unlink($resultFile);
            @unlink($logFile);
            if ($pdfFiles) @unlink($pdfFiles[0]);

            sendJson([
                'ok'        => true,
                'status'    => 'done',
                'filename'  => $csvBase,
                'download'  => 'uploads/' . urlencode($jobId . '_' . $csvBase),
                'total'     => (int)($resp['total'] ?? 0),
                'decoded'   => (int)($resp['decoded'] ?? 0),
                'failures'  => (int)($resp['failures'] ?? 0),
            ]);
        }

        // Иначе — прогресс
        $processed = 0;
        $total = 0;
        if (file_exists($progressFile)) {
            $content = file_get_contents($progressFile);
            if (preg_match('/processed=(\d+)&total=(\d+)/', $content, $m)) {
                $processed = (int)$m[1];
                $total = (int)$m[2];
            }
        }

        // Таймаут 300с
        $maxAge = 300;
        $created = filemtime($progressFile) ?: time();
        if (file_exists($progressFile) && (time() - $created) > $maxAge) {
            sendJson(['ok' => true, 'status' => 'timeout', 'processed' => $processed, 'total' => $total]);
        }

        $status = ($total > 0) ? 'working' : 'starting';
        sendJson([
            'ok'        => true,
            'status'    => $status,
            'processed' => $processed,
            'total'     => $total,
        ]);

    default:
        sendJson(['ok' => false, 'error' => 'Неизвестное действие: ' . $action]);
}
