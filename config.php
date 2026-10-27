<?php
set_time_limit(0);
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

// Конфигурация поддерживаемых сайтов
define('SITES', json_encode([
    'hola' => [
        'name' => 'HOLA-AUTO.RU',
        'url_pattern' => 'https://www.hola-auto.ru/production/shock-absorbers/%s/',
        'brand' => 'HOLA',
        'parser_class' => 'HolaParser'
    ],
    'ween' => [
        'name' => 'WEEN.RU',
        'url_pattern' => 'https://ween.ru/product/prof/%s',
        'brand' => 'WEEN',
        'parser_class' => 'WeenParser'
    ],
    'goodwill' => [
        'name' => 'GoodWill (GoodFil)',
        'url_pattern' => '',
        'brand' => 'GoodWill',
        'parser_class' => 'GoodwillParser'
    ],
    'lynx' => [
        'name' => 'LynxAuto (ecatalogue)',
        'url_pattern' => 'https://ecatalogue.lynxauto.jp/%s.html',
        'brand' => 'LynxAuto',
        'parser_class' => 'LynxParser'
    ],
    'afilter' => [
        'name' => 'Костромской фильтр (afilter.ru)',
        'url_pattern' => '',
        'brand' => 'Костромской фильтр',
        'parser_class' => ''
    ],
    'dzaf' => [
        'name' => 'ДЗАФ (dzaf.ru)',
        'url_pattern' => '',
        'brand' => 'ДЗАФ',
        'parser_class' => ''
    ],
    'masuma' => [
        'name' => 'Masuma (masuma.ru)',
        'url_pattern' => 'https://masuma.ru/search?query=%s',
        'brand' => 'MASUMA',
        'parser_class' => 'MasumaParser'
    ],
    'hengst' => [
        'name' => 'Hengst (hengst.com)',
        'url_pattern' => 'https://catalog.hengst.com/ru/online-katalog/produkt/%s/ru/',
        'brand' => 'HENGST',
        'parser_class' => 'HengstParser'
    ],
    'nationalcatalog' => [
        'name' => 'Национальный каталог (национальный-каталог.рф)',
        'url_pattern' => 'https://xn----7sbabas4ajkhfocclk9d3cvfsa.xn--p1ai/search/?q=%s&type=goods',
        'brand' => 'Национальный каталог',
        'parser_class' => 'NationalCatalogParser'
    ]
]));

// Путь к Python для конвертации PDF
define('PYTHON_BIN', 'C:\\Users\\user\\AppData\\Local\\Programs\\Python\\Python313\\python.exe');

// Настройки задержек
define('MIN_DELAY', 3);
define('MAX_DELAY', 10);

/**
 * Получение конфигурации сайта
 */
function getSiteConfig($siteKey) {
    $sites = json_decode(SITES, true);
    return $sites[$siteKey] ?? null;
}

/**
 * Фабрика парсеров
 */
function createParser($siteKey) {
    $config = getSiteConfig($siteKey);
    if (!$config) return null;

    $class = $config['parser_class'];
    require_once "parsers/{$class}.php";

    return new $class($config);
}
?>