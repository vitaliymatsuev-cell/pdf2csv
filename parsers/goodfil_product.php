<?php
/**
 * Парсер карточки товара GoodWill с catalog.goodfil.com.
 * Источник данных — api.goodfil.com (тот же, что использует сайт).
 * Разделы: «Об этом товаре», «Размеры», «Описание» -> XLSX.
 *
 * CLI: php parsers/goodfil_product.php <артикул|ID|URL> [выход.xlsx]
 */
require_once __DIR__ . '/GoodfilParse.php';

function goodfilNormalizeQuery(string $query): array {
    $query = trim($query);
    if (preg_match('/products\/(\d+)/i', $query, $m)) {
        return ['id' => (int) $m[1]];
    }
    if (preg_match('/^\d+$/', $query)) {
        return ['id' => (int) $query];
    }
    return ['code' => $query];
}

function goodfilResolveProductId(string $query): ?int {
    $q = goodfilNormalizeQuery($query);
    if (!empty($q['id'])) return $q['id'];
    $code = $q['code'];
    $id = goodfilIdByCode($code);
    if ($id !== null) return $id;
    $compact = preg_replace('/[\s\-]+/u', '', mb_strtolower($code));
    foreach (goodfilSearchProducts($code, 50) as $p) {
        $pc = preg_replace('/[\s\-]+/u', '', mb_strtolower((string) ($p['productCode'] ?? '')));
        if ($pc === $compact && !empty($p['productID'])) {
            return (int) $p['productID'];
        }
    }
    return null;
}

/**
 * Возвращает данные трёх разделов карточки товара.
 */
function goodfilProductDetails(string $query): array {
    $id = goodfilResolveProductId($query);
    if ($id === null) {
        return ['ok' => false, 'error' => 'Товар не найден: ' . $query];
    }

    $d = goodfilApiGet('/catalog/products/details/' . $id);
    if (empty($d) || !is_array($d)) {
        return ['ok' => false, 'error' => 'Нет данных по товару ID ' . $id];
    }

    $about = [
        ['Наименование', (string) ($d['name'] ?? '')],
        ['Артикул', (string) ($d['code'] ?? '')],
        ['Производитель', (string) ($d['brandName'] ?? 'GoodWill')],
        ['Категория', (string) ($d['categoryName'] ?? '')],
        ['Статус', (string) ($d['productState'] ?? '')],
        ['Штрих-код', (string) ($d['barCode'] ?? '')],
        ['Групповая тара, шт', (string) ($d['packageCount'] ?? '')],
        ['Объем, м³', (string) ($d['volume'] ?? '')],
        ['Вес брутто, кг', (string) ($d['weight'] ?? '')],
        ['Вес нетто, кг', (string) ($d['weightNetto'] ?? '')],
    ];
    $repl = [];
    foreach (($d['cabinFilters'] ?? []) as $c) {
        $repl[] = (string) ($c['productCode'] ?? '');
    }
    if (!empty($repl)) {
        $about[] = ['Стандартное исполнение', implode(', ', $repl)];
    }

    $dimensions = [];
    foreach (($d['productDimensions'] ?? []) as $dim) {
        $dimensions[] = [
            (string) ($dim['dimensionType'] ?? ''),
            ((string) ($dim['value'] ?? '')) !== '' ? ((string) $dim['value']) . ' мм' : '',
        ];
    }

    return [
        'ok'          => true,
        'id'          => $id,
        'title'       => trim(($d['brandName'] ?? 'GoodWill') . ' ' . ($d['code'] ?? '')),
        'about'       => $about,
        'dimensions'  => $dimensions,
        'description' => trim((string) ($d['details'] ?? '')),
        'raw'         => $d,
    ];
}

/* ── Генерация XLSX (без внешних зависимостей, ZipArchive) ── */

function gf_x(string $s): string {
    return htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function gf_col(int $n): string {
    $r = '';
    while ($n > 0) {
        $m = ($n - 1) % 26;
        $r = chr(65 + $m) . $r;
        $n = intdiv($n - $m, 26);
    }
    return $r;
}

/** Стили: 0 — обычный, 1 — заголовок раздела, 2 — подпись (bold), 3 — текст описания (wrap) */
function gf_styles_xml(): string {
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<fonts count="4">
<font><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>
<font><b/><sz val="12"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
<font><b/><sz val="11"/><color theme="1"/><name val="Calibri"/></font>
<font><sz val="11"/><color theme="1"/><name val="Calibri"/></font>
</fonts>
<fills count="3">
<fill><patternFill patternType="none"/></fill>
<fill><patternFill patternType="gray125"/></fill>
<fill><patternFill patternType="solid"><fgColor rgb="FF1F6FB2"/><bgColor indexed="64"/></patternFill></fill>
</fills>
<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="4">
<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>
<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf>
</cellXfs>
<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
</styleSheet>';
}

function gf_sheet_xml(array $rows, array $colWidths = []): string {
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    if (!empty($colWidths)) {
        $xml .= '<cols>';
        foreach ($colWidths as $i => $w) {
            $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float) $w . '" customWidth="1"/>';
        }
        $xml .= '</cols>';
    }
    $xml .= '<sheetData>';
    foreach ($rows as $r => $cells) {
        $xml .= '<row r="' . ($r + 1) . '">';
        foreach ($cells as $ci => $cell) {
            $ref = gf_col($ci + 1) . ($r + 1);
            $style = $cell['s'] ?? 0;
            if (($cell['t'] ?? 'str') === 'num' && is_numeric($cell['v'])) {
                $xml .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $cell['v'] . '</v></c>';
            } elseif (($cell['v'] ?? '') === '') {
                $xml .= '<c r="' . $ref . '" s="' . $style . '"/>';
            } else {
                $xml .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . gf_x($cell['v']) . '</t></is></c>';
            }
        }
        $xml .= '</row>';
    }
    $xml .= '</sheetData></worksheet>';
    return $xml;
}

function gf_write_xlsx(string $path, array $rows, array $colWidths = []): bool {
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return false;
    }
    $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>';
    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';
    $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets><sheet name="Карточка" sheetId="1" r:id="rId1"/></sheets>
</workbook>';
    $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>';

    $zip->addFromString('[Content_Types].xml', $ct);
    $zip->addFromString('_rels/.rels', $rels);
    $zip->addFromString('xl/workbook.xml', $wb);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
    $zip->addFromString('xl/styles.xml', gf_styles_xml());
    $zip->addFromString('xl/worksheets/sheet1.xml', gf_sheet_xml($rows, $colWidths));
    return $zip->close();
}

/**
 * Плоский объект карточки для вывода в таблицу / экспорта.
 * Возвращает null, если товар не найден.
 */
function goodfilProductFlat(string $query): ?array {
    $info = goodfilProductDetails($query);
    if (!$info['ok']) {
        return null;
    }
    $d = $info['raw'];

    $dimsText = [];
    foreach ($info['dimensions'] as [$type, $val]) {
        if ($val !== '') {
            $dimsText[] = $type . ': ' . $val;
        }
    }
    $dims = [];
    foreach (($d['productDimensions'] ?? []) as $dim) {
        $dims[] = [
            'typeId' => (int) ($dim['dimensionTypeID'] ?? 0),
            'type'   => (string) ($dim['dimensionType'] ?? ''),
            'value'  => (string) ($dim['value'] ?? ''),
        ];
    }
    $repl = [];
    foreach (($d['cabinFilters'] ?? []) as $c) {
        $repl[] = (string) ($c['productCode'] ?? '');
    }

    return [
        'article'        => (string) ($d['code'] ?? ''),
        'name'           => (string) ($d['name'] ?? ''),
        'brand'          => (string) ($d['brandName'] ?? 'GoodWill'),
        'category'       => (string) ($d['categoryName'] ?? ''),
        'state'          => (string) ($d['productState'] ?? ''),
        'barCode'        => (string) ($d['barCode'] ?? ''),
        'packageCount'   => (string) ($d['packageCount'] ?? ''),
        'volume'         => (string) ($d['volume'] ?? ''),
        'weight'         => (string) ($d['weight'] ?? ''),
        'weightNetto'    => (string) ($d['weightNetto'] ?? ''),
        'standard'       => implode(', ', array_filter($repl)),
        'dimensionsText' => implode('; ', array_filter($dimsText)),
        'dims'           => $dims,
        'description'    => $info['description'],
    ];
}

/**
 * Собирает строки листа из результата goodfilProductDetails().
 */
function goodfilBuildRows(array $info): array {
    $rows = [];
    $rows[] = [['v' => 'Товар: ' . $info['title'], 's' => 1]];
    $r = 1;

    $rows[$r++] = [['v' => 'ОБ ЭТОМ ТОВАРЕ', 's' => 1]];
    foreach ($info['about'] as [$label, $val]) {
        $rows[$r++] = [['v' => $label, 's' => 2], ['v' => $val]];
    }
    $r++;

    $rows[$r++] = [['v' => 'РАЗМЕРЫ', 's' => 1]];
    if (!empty($info['dimensions'])) {
        $rows[$r++] = [['v' => 'Параметр', 's' => 2], ['v' => 'Значение']];
        foreach ($info['dimensions'] as [$param, $val]) {
            $rows[$r++] = [['v' => $param], ['v' => $val]];
        }
    } else {
        $rows[$r++] = [['v' => 'Нет данных']];
    }
    $r++;

    $rows[$r++] = [['v' => 'ОПИСАНИЕ', 's' => 1]];
    $rows[$r++] = [['v' => $info['description'] !== '' ? $info['description'] : '—', 's' => 3]];

    return $rows;
}

/* ── CLI ── */
if (php_sapi_name() === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $query = $argv[1] ?? '';
    $out   = $argv[2] ?? '';
    if ($query === '') {
        echo "Использование: php parsers/goodfil_product.php <артикул|ID|URL> [выход.xlsx]\n";
        exit(1);
    }

    $info = goodfilProductDetails($query);
    if (!$info['ok']) {
        echo "Ошибка: {$info['error']}\n";
        exit(1);
    }

    if ($out === '') {
        $slug = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', str_replace(' ', '', $info['raw']['code'] ?? ('ID' . $info['id']))));
        $out  = dirname(__DIR__) . '/' . $slug . '_goodwill.xlsx';
    }

    $rows = goodfilBuildRows($info);
    if (!gf_write_xlsx($out, $rows, [26, 46])) {
        echo "Ошибка записи файла: $out\n";
        exit(1);
    }

    echo "OK: $out\n";
    echo "Товар: {$info['title']} (ID {$info['id']})\n";
    echo "'Об этом товаре': " . count($info['about']) . " полей\n";
    echo "'Размеры': " . count($info['dimensions']) . " параметров\n";
    echo "'Описание': " . ($info['description'] !== '' ? mb_substr($info['description'], 0, 80) : '(пусто)') . "\n";
}
