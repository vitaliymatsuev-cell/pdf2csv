<?php
ob_start();
require_once 'class.parser.php';

error_reporting(0);
ini_set('display_errors', 0);

while (ob_get_level()) ob_end_clean();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

function sendJson($data) {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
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
        $results = [];
        $total = count($articles);
        $errors = 0;

        foreach ($articles as $index => $article) {
            if ($isApi) {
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

    default:
        sendJson(['ok' => false, 'error' => 'Неизвестное действие: ' . $action]);
}
