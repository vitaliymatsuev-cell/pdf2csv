<?php
require_once 'class.parser.php';

$parser = null;
$articlesInput = '';
$showResults = false;
$result = null;
$currentSite = $_SESSION['parsed_site'] ?? 'hola';

if (isset($_GET['clear'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}

if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    if (isset($_SESSION['parsed_data'])) {
        $p = new BatchParser($_SESSION['parsed_site']);
        $p->setSessionData($_SESSION['parsed_data'], $_SESSION['parsed_items'], $_SESSION['parsed_time']);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="export_' . $_SESSION['parsed_site'] . '.csv"');
        echo "\xEF\xBB\xBF" . $p->exportCsv();
        exit;
    }
}

if (isset($_SESSION['parsed_data'])) {
    $parser = new BatchParser($_SESSION['parsed_site']);
    $parser->setSessionData($_SESSION['parsed_data'], $_SESSION['parsed_items'], $_SESSION['parsed_time']);
    $showResults = true;
    $articlesInput = $_SESSION['input_text'] ?? '';
    $currentSite = $_SESSION['parsed_site'];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $site = $_POST['site'] ?? 'hola';
    $articlesInput = $_POST['articles'] ?? '';
    $_SESSION['input_text'] = $articlesInput;

    if (!empty(trim($articlesInput))) {
        $parser = new BatchParser($site);
        $result = $parser->processArticles($articlesInput);
        $showResults = true;
        $currentSite = $site;
    }
}
?>

<?php include 'views/header.php'; ?>

<input type="hidden" id="activeSite" value="<?php echo htmlspecialchars($currentSite); ?>">

<main class="kp-shell">
  <section class="kp-kpi-bar" id="kpKpiBar" aria-label="Показатели">
    <div class="kp-kpi kp-kpi--mode" data-kpi="mode" id="kpiMode" title="Переключить режим">
      <span class="kp-kpi-val" id="kpiModeIcon">&#128200;</span>
      <span class="kp-kpi-lbl" id="kpiModeLabel">Мониторинг цен</span>
    </div>
    <div class="kp-kpi kp-kpi--parser is-active" data-site="hola" id="kpiParserHola" title="Выбрать парсер HOLA">
      <span class="kp-kpi-val" id="kpiParserHolaIcon">&#128269;</span>
      <span class="kp-kpi-lbl">Парсер HOLA</span>
    </div>
    <div class="kp-kpi kp-kpi--parser" data-site="ween" id="kpiParserWeen" title="Выбрать парсер WEEN">
      <span class="kp-kpi-val" id="kpiParserWeenIcon">&#128269;</span>
      <span class="kp-kpi-lbl">Парсер WEEN</span>
    </div>
    <div class="kp-kpi kp-kpi--parser" data-site="goodwill" id="kpiParserGoodwill" title="Выбрать парсер GoodWill">
      <span class="kp-kpi-val" id="kpiParserGoodwillIcon">&#128269;</span>
      <span class="kp-kpi-lbl">Парсер GoodWill</span>
    </div>
    <div class="kp-kpi kp-kpi--parser" data-site="lynx" id="kpiParserLynx" title="Выбрать парсер LynxAuto">
      <span class="kp-kpi-val" id="kpiParserLynxIcon">&#128269;</span>
      <span class="kp-kpi-lbl">Парсер LynxAuto</span>
    </div>
    <div class="kp-kpi kp-kpi--parser" data-site="afilter" id="kpiParserAfilter" title="Выбрать парсер Костромской фильтр">
      <span class="kp-kpi-val" id="kpiParserAfilterIcon">&#128269;</span>
      <span class="kp-kpi-lbl">Парсер Костр.фильтр</span>
    </div>
    <div class="kp-kpi" data-kpi="lines">
      <span class="kp-kpi-val" id="kpiLines">&#8212;</span>
      <span class="kp-kpi-lbl">Артикулов</span>
    </div>
    <div class="kp-kpi" data-kpi="found">
      <span class="kp-kpi-val" id="kpiFound">&#8212;</span>
      <span class="kp-kpi-lbl">Найдено</span>
    </div>
    <div class="kp-kpi kp-kpi--accent" data-kpi="coverage">
      <span class="kp-kpi-val" id="kpiCoverage">&#8212;</span>
      <span class="kp-kpi-lbl">Покрытие</span>
    </div>
    <div class="kp-kpi kp-kpi--warn" data-kpi="problems">
      <span class="kp-kpi-val" id="kpiProblems">&#8212;</span>
      <span class="kp-kpi-lbl">Проблемы</span>
    </div>
  </section>

  <div class="kp-grid">

    <aside class="kp-panel kp-panel--left" aria-label="Документ">
      <div class="kp-panel-head"><h2>Документ</h2></div>

      <div class="kp-dropzone" id="kpDropzone" tabindex="0">
        <input type="file" id="kpFileInput" class="kp-file-input" accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel">
        <p class="kp-drop-title">Перетащите Excel сюда</p>
        <p class="kp-drop-hint">Только .xlsx / .xls &#183; до 10 МБ</p>
        <button type="button" class="kp-btn kp-btn--secondary" id="kpPickBtn">Выбрать файл</button>
      </div>

      <div class="kp-file-meta" id="kpFileMeta" hidden></div>

      <div class="kp-panel-head kp-panel-head--sub"><h3>Пайплайн</h3></div>
      <ol class="kp-pipeline" id="kpPipeline">
        <li class="kp-stage" data-stage="upload"><span class="kp-stage-dot"></span><span class="kp-stage-name">Загрузка</span></li>
        <li class="kp-stage" data-stage="read"><span class="kp-stage-dot"></span><span class="kp-stage-name">Чтение Excel</span></li>
        <li class="kp-stage" data-stage="parse"><span class="kp-stage-dot"></span><span class="kp-stage-name">Разбор строк</span></li>
        <li class="kp-stage" data-stage="done"><span class="kp-stage-dot"></span><span class="kp-stage-name">Готово</span></li>
      </ol>

      <div class="kp-panel-head kp-panel-head--sub"><h3>Данные / примечания</h3></div>
      <pre class="kp-ocr-preview" id="kpOcrPreview">Загрузите Excel-файл для отображения содержимого.</pre>
    </aside>

    <section class="kp-panel kp-panel--center" aria-label="Позиции">
      <div class="kp-panel-head kp-panel-head--toolbar">
        <h2>Обработка номенклатуры</h2>
        <div class="kp-toolbar">
          <label class="kp-filter-toggle"><input type="checkbox" id="kpShowAll"> Показать все</label>
        </div>
      </div>
      <div class="kp-table-wrap" id="kpTableWrap">
        <p class="kp-empty" id="kpEmpty">Загрузите Excel &#8212; таблица заполнится после разбора.</p>

        <!-- Режим: Мониторинг цен -->
        <table class="kp-table kp-table--monitoring" id="kpTableMonitoring" hidden>
          <thead>
            <tr>
              <th class="kp-th-num">&#8470;</th>
              <th class="kp-th-name">Наименование товара</th>
              <th class="kp-th-article">Артикул</th>
              <th class="kp-th-brand">Бренд / производитель</th>
              <th class="kp-th-price">КАМАЗ ЦЕНТР Опт</th>
              <th class="kp-th-price">КАМАЗ ЦЕНТР Розница</th>
              <th class="kp-th-price">ДНР Опт</th>
              <th class="kp-th-price">ДНР Розница</th>
              <th class="kp-th-price">РФ Опт</th>
              <th class="kp-th-price">РФ Розница</th>
              <th class="kp-th-dev">Откл. ДНР Опт</th>
              <th class="kp-th-dev">Откл. ДНР Розн.</th>
              <th class="kp-th-dev">Откл. РФ Опт</th>
              <th class="kp-th-dev">Откл. РФ Розн.</th>
              <th class="kp-th-notes">Примечания</th>
            </tr>
          </thead>
          <tbody id="kpTableMonitoringBody"></tbody>
        </table>

         <!-- Режим: Парсинг -->
        <table class="kp-table kp-table--parsing" id="kpTable" hidden>
          <thead>
            <tr>
              <th>&#8470;</th>
              <th>Артикул</th>
              <th>Бренд</th>
              <th>Артикул аналога</th>
              <th>Бренд аналога</th>
            </tr>
          </thead>
          <tbody id="kpTableBody"></tbody>
        </table>

        <!-- Режим: Карточка GoodWill (ПКМ по Парсер GoodWill) -->
        <div class="kp-gw-toolbar" id="kpGwToolbar" hidden>
          <button type="button" class="kp-btn kp-btn--teal" id="kpGwExcel">Скачать Excel</button>
          <button type="button" class="kp-btn kp-btn--secondary" id="kpGwCopy">Копировать</button>
        </div>
        <table class="kp-table kp-table--gw" id="kpTableGw" hidden>
          <thead>
            <tr>
              <th>&#8470;</th>
              <th>Артикул</th>
              <th>Наименование</th>
              <th>Категория</th>
              <th>Статус</th>
              <th>Штрих-код</th>
              <th>Групп. тара</th>
              <th>Объём, м³</th>
              <th>Вес брутто, кг</th>
              <th>Вес нетто, кг</th>
              <th>Размеры</th>
              <th>Описание</th>
            </tr>
          </thead>
          <tbody id="kpTableGwBody"></tbody>
        </table>
      </div>
    </section>

    <aside class="kp-panel kp-panel--right" aria-label="Действия">
      <div class="kp-panel-head"><h2>Действия</h2></div>

      <!-- Кнопки: Мониторинг цен -->
      <div class="kp-actions kp-actions--monitoring" id="kpActionsMonitoring">
        <button type="button" class="kp-btn kp-btn--primary" id="kpBtnSetPrices" disabled>Проставить цены КАМАЗ</button>
        <button type="button" class="kp-btn kp-btn--teal" id="kpBtnMon1" disabled>Проставить цены ДНР Опт</button>
        <button type="button" class="kp-btn kp-btn--secondary" id="kpBtnMon2" disabled>Проставить цены ДНР Розн</button>
        <button type="button" class="kp-btn kp-btn--secondary" id="kpBtnMon3" disabled>Кнопка 3</button>
        <button type="button" class="kp-btn kp-btn--warn" id="kpBtnMon4" disabled>Сохранить изменения</button>
        <button type="button" class="kp-btn kp-btn--secondary" id="kpBtnMon5" disabled>Кнопка 5</button>
        <button type="button" class="kp-btn kp-btn--ghost" id="kpBtnReset">Сбросить</button>
      </div>

      <!-- Кнопки: Парсинг -->
      <div class="kp-actions kp-actions--parsing" id="kpActionsParsing" hidden>
        <button type="button" class="kp-btn kp-btn--primary" id="kpBtnParseFull" disabled>Запустить парсинг полностью</button>
        <button type="button" class="kp-btn kp-btn--teal" id="kpBtnParse" disabled>Запустить парсинг</button>
        <button type="button" class="kp-btn kp-btn--secondary" id="kpBtnReparse" disabled>Разбор по брендам</button>
        <button type="button" class="kp-btn kp-btn--warn" id="kpBtnCopy" disabled>Копировать в буфер</button>
        <button type="button" class="kp-btn kp-btn--secondary" id="kpBtnExcel" disabled>Скачать Excel</button>
        <button type="button" class="kp-btn kp-btn--ghost" id="kpBtnResetParsing">Сбросить</button>
      </div>

      <div class="kp-panel-head kp-panel-head--sub"><h3>Журнал</h3></div>
      <div class="kp-log" id="kpLog" aria-live="polite"></div>
    </aside>

  </div>
</main>

<!-- Контекстное меню: Парсер GoodWill (ПКМ по кнопке бренда) -->
<div class="kp-gw-menu" id="kpGwMenu" hidden>
  <button type="button" class="kp-gw-menu-item" data-gw="analogs">Аналоги</button>
  <button type="button" class="kp-gw-menu-item" data-gw="card">Карточка товара (Об этом товаре / Размеры / Описание)</button>
  <button type="button" class="kp-gw-menu-item" data-gw="applicability">Применяемость к автомобилям</button>
</div>

<!-- Модальное окно: результаты парсинга ugaautopart.ru -->
<div class="uga-modal-overlay" id="ugaModalOverlay" hidden>
  <div class="uga-modal">
    <div class="uga-modal-head">
      <h3 id="ugaModalTitle">Результаты парсинга ugaautopart.ru</h3>
      <button type="button" class="uga-modal-close" id="ugaModalClose">&times;</button>
    </div>
    <div class="uga-modal-body">
      <table class="uga-modal-table">
        <thead>
          <tr><th>Бренд</th><th>Код детали</th><th>Нал.</th><th>Ожид. срок</th><th>Цена</th></tr>
        </thead>
        <tbody id="ugaModalBody"></tbody>
      </table>
    </div>
  </div>
</div>

<?php include 'views/footer.php'; ?>
