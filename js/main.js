(function () {
  'use strict';

  var MODE_MONITORING = 'monitoring';
  var MODE_PARSING = 'parsing';

  var MONITORING_COL_MAP = {
    direction:  0,
    name:       1,
    brand:      2,
    kamazOpt:   4,
    kamazRozn:  5,
    dnrOpt:     7,
    dnrRozn:    8,
    rfOpt:     10,
    rfRozn:    11,
    notes:     18
  };

  function applyFixedMapping() {
    state.detectedDirectionCol  = MONITORING_COL_MAP.direction;
    state.detectedNameCol       = MONITORING_COL_MAP.name;
    state.detectedBrandCol      = MONITORING_COL_MAP.brand;
    state.detectedKamazOptCol   = MONITORING_COL_MAP.kamazOpt;
    state.detectedKamazRoznCol  = MONITORING_COL_MAP.kamazRozn;
    state.detectedDnrOptCol     = MONITORING_COL_MAP.dnrOpt;
    state.detectedDnrRoznCol    = MONITORING_COL_MAP.dnrRozn;
    state.detectedRfOptCol      = MONITORING_COL_MAP.rfOpt;
    state.detectedRfRoznCol     = MONITORING_COL_MAP.rfRozn;
    state.detectedNotesCol      = MONITORING_COL_MAP.notes;
  }

  var state = {
    mode: MODE_PARSING,
    activeSite: 'hola',
    showAll: true,
    file: null,
    workbook: null,
    headers: [],
    rows: [],
    articles: [],
    parseResults: [],
    detectedArticleCol: -1,
    detectedBrandCol: -1,
    detectedNameCol: -1,
    detectedQtyCol: -1,
    detectedPriceCol: -1,
    detectedDirectionCol: -1,
    detectedKamazOptCol: -1,
    detectedKamazRoznCol: -1,
    detectedDnrOptCol: -1,
    detectedDnrRoznCol: -1,
    detectedRfOptCol: -1,
    detectedRfRoznCol: -1,
    detectedNotesCol: -1,
    monitoringData: [],
    ugaResults: {},
    dnrResults: {},
    gwCard: [],
    gwTask: null,
    ncResults: [],
    ncFilter: '',
    ncSortCol: -1,
    ncSortDir: 1,
    parsing: false,
    pdfEtaStart: null,
    pdfEtaProcessed: 0
  };

  var GW_SITES = ['goodwill', 'hola', 'ween', 'lynx', 'afilter', 'dzaf', 'masuma', 'hengst'];
  var GW_TASKS = {
    goodwill: ['analogs', 'card', 'applicability'],
    hola:     ['card', 'applicability'],
    ween:     ['card', 'applicability'],
    lynx:     ['analogs', 'card', 'applicability'],
    afilter:  ['analogs', 'card'],
    dzaf:     ['analogs', 'card'],
    masuma:   ['analogs', 'card', 'applicability'],
    hengst:   ['analogs', 'card_specs', 'card_params', 'applicability']
  };
  var GW_LABELS = { analogs: 'Аналоги', card: 'Карточка товара', card_specs: 'Карточка товара (Технические спецификации)', card_params: 'Карточка товара (Параметры)', applicability: 'Применяемость' };

  function log(msg, type) {
    var logEl = document.getElementById('kpLog');
    if (!logEl) return;
    var entry = document.createElement('div');
    entry.className = 'kp-log-entry' + (type ? ' is-' + type : '');
    var time = document.createElement('time');
    time.textContent = new Date().toLocaleTimeString('ru-RU');
    entry.appendChild(time);
    entry.appendChild(document.createTextNode(' ' + msg));
    logEl.appendChild(entry);
    logEl.scrollTop = logEl.scrollHeight;
  }

  function setStage(name, status) {
    document.querySelectorAll('#kpPipeline .kp-stage').forEach(function (el) {
      if (el.getAttribute('data-stage') === name) {
        el.classList.remove('is-active', 'is-done', 'is-error');
        if (status) el.classList.add('is-' + status);
      }
    });
  }

  function setProcessing(on) {
    var dz = document.getElementById('kpDropzone');
    if (dz) {
      if (on) dz.classList.add('is-processing');
      else dz.classList.remove('is-processing');
    }
  }

  function formatSize(bytes) {
    if (bytes < 1024) return bytes + ' \u0411';
    if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' \u041a\u0411';
    return (bytes / 1048576).toFixed(1) + ' \u041c\u0411';
  }

  function showFileInfo(file) {
    var meta = document.getElementById('kpFileMeta');
    if (meta) {
      meta.hidden = false;
      meta.textContent = file.name + ' (' + formatSize(file.size) + ')';
    }
  }

  function updateKpi(key, val) {
    var el = document.getElementById('kpi' + key.charAt(0).toUpperCase() + key.slice(1));
    if (el) el.textContent = val;
  }

  function enableButtons(enabled) {
    if (state.mode === MODE_MONITORING) {
      ['kpBtnSetPrices','kpBtnMon1','kpBtnMon2','kpBtnMon3','kpBtnMon4','kpBtnMon5'].forEach(function (id) {
        var btn = document.getElementById(id);
        if (btn) btn.disabled = !enabled;
      });
    } else {
      ['kpBtnParse','kpBtnParseFull','kpBtnReparse','kpBtnCopy','kpBtnExcel'].forEach(function (id) {
        var btn = document.getElementById(id);
        if (btn) btn.disabled = !enabled;
      });
      var parseFullBtn = document.getElementById('kpBtnParseFull');
      if (parseFullBtn && state.showAll) parseFullBtn.disabled = true;
    }
  }

  function setActiveSite(site) {
    state.activeSite = site;
    if (GW_SITES.indexOf(site) < 0) state.gwTask = null;
    state.showAll = false;
    var showAllCb = document.getElementById('kpShowAll');
    if (showAllCb) showAllCb.checked = false;
    var hidden = document.getElementById('activeSite');
    if (hidden) hidden.value = site;
    document.querySelectorAll('.kp-kpi--parser').forEach(function (el) {
      el.classList.remove('is-active');
    });
    var active = document.querySelector('[data-site="' + site + '"]');
    if (active) active.classList.add('is-active');
    if (state.rows.length > 0 && state.mode === MODE_PARSING) {
      state.articles = extractArticles();
      renderParsingTable();
      renderPreview();
      updateKpi('lines', state.articles.length);
      updateKpi('found', state.articles.length);
      enableButtons(state.articles.length > 0);
    } else if (state.mode === MODE_PARSING) {
      var manualEl = document.getElementById('kpManualArticles');
      if (manualEl && manualEl.value.trim()) {
        state.articles = manualEl.value.split(/[\n,]+/).map(function(s){ return s.trim(); }).filter(function(s){ return s.length >= 2; });
        var seenArt = {}; state.articles = state.articles.filter(function(a){ var k=a.toUpperCase(); if(seenArt[k])return false; seenArt[k]=true; return true; });
      }
      if (state.articles.length > 0) {
        updateKpi('lines', state.articles.length);
        updateKpi('found', state.articles.length);
        enableButtons(true);
      }
    }
  }

  function setMode(mode) {
    state.mode = mode;
    var actionsMon = document.getElementById('kpActionsMonitoring');
    var actionsParse = document.getElementById('kpActionsParsing');
    var tableMon = document.getElementById('kpTableMonitoring');
    var tableParse = document.getElementById('kpTable');
    var empty = document.getElementById('kpEmpty');
    var manualInput = document.getElementById('kpManualInput');
    var modeLabel = document.getElementById('kpiModeLabel');
    var modeIcon = document.getElementById('kpiModeIcon');
    var grid = document.querySelector('.kp-grid');

    if (mode === MODE_MONITORING) {
      if (grid) grid.classList.add('kp-grid--monitoring');
      if (actionsMon) { actionsMon.hidden = false; actionsMon.style.display = ''; }
      if (actionsParse) { actionsParse.hidden = true; actionsParse.style.display = 'none'; }
      if (modeLabel) modeLabel.textContent = '\u041c\u043e\u043d\u0438\u0442\u043e\u0440\u0438\u043d\u0433 \u0446\u0435\u043d';
      if (modeIcon) modeIcon.innerHTML = '&#128200;';
      document.querySelectorAll('.kp-kpi--parser').forEach(function (el) { el.style.display = 'none'; });
      var logo = document.getElementById('kpLogo');
      var tag = document.getElementById('kpTopTag');
      if (logo) logo.textContent = '\u041c\u043e\u043d\u0438\u0442\u043e\u0440\u0438\u043d\u0433 \u0446\u0435\u043d';
      if (tag) tag.textContent = '\u0420\u0435\u0436\u0438\u043c \u043c\u043e\u043d\u0438\u0442\u043e\u0440\u0438\u043d\u0433\u0430';
      if (state.monitoringData.length > 0) {
        if (tableMon) tableMon.hidden = false;
        if (tableParse) tableParse.hidden = true;
        if (empty) empty.hidden = true;
        enableButtons(true);
      } else {
        if (tableMon) tableMon.hidden = true;
        if (tableParse) tableParse.hidden = true;
        if (empty) empty.hidden = false;
        enableButtons(false);
      }
    } else {
      if (grid) grid.classList.remove('kp-grid--monitoring');
      if (actionsMon) { actionsMon.hidden = true; actionsMon.style.display = 'none'; }
      if (actionsParse) { actionsParse.hidden = false; actionsParse.style.display = ''; }
      if (modeLabel) modeLabel.textContent = '\u0420\u0435\u0436\u0438\u043c \u043f\u0430\u0440\u0441\u0438\u043d\u0433\u0430';
      if (modeIcon) modeIcon.innerHTML = '&#128269;';
      document.querySelectorAll('.kp-kpi--parser').forEach(function (el) { el.style.display = ''; });
      var logo = document.getElementById('kpLogo');
      var tag = document.getElementById('kpTopTag');
      if (logo) logo.textContent = '\u041f\u0430\u0440\u0441\u0438\u043d\u0433 \u0445\u0430\u0440\u0430\u043a\u0442\u0435\u0440\u0438\u0441\u0442\u0438\u043a \u0431\u0440\u0435\u043d\u0434\u043e\u0432';
      if (tag) tag.textContent = '\u0420\u0435\u0436\u0438\u043c \u043f\u0430\u0440\u0441\u0438\u043d\u0433\u0430';
      if (state.parseResults.length > 0) {
        if (tableMon) tableMon.hidden = true;
        if (tableParse) tableParse.hidden = false;
        if (empty) empty.hidden = true;
        enableButtons(true);
      } else if (state.rows.length > 0 && state.articles.length > 0) {
        if (tableMon) tableMon.hidden = true;
        if (tableParse) tableParse.hidden = false;
        if (empty) empty.hidden = true;
        enableButtons(true);
      } else {
        if (tableMon) tableMon.hidden = true;
        if (tableParse) tableParse.hidden = true;
        if (empty) empty.hidden = false;
        enableButtons(false);
      }
    }
    if (manualInput) manualInput.hidden = !(mode === MODE_PARSING && empty && !empty.hidden);
  }

  function toggleMode() {
    if (state.mode === MODE_MONITORING) {
      setMode(MODE_PARSING);
      log('\u041f\u0435\u0440\u0435\u043a\u043b\u044e\u0447\u0435\u043d \u0440\u0435\u0436\u0438\u043c: \u041f\u0430\u0440\u0441\u0438\u043d\u0433', 'success');
    } else {
      setMode(MODE_MONITORING);
      log('\u041f\u0435\u0440\u0435\u043a\u043b\u044e\u0447\u0435\u043d \u0440\u0435\u0436\u0438\u043c: \u041c\u043e\u043d\u0438\u0442\u043e\u0440\u0438\u043d\u0433 \u0446\u0435\u043d', 'success');
    }
  }

  /* === Column detection === */

  function isHeaderRow(row) {
    var known = /^(art|article|\u0430\u0440\u0442|part.?no|part.?num|brand|\u0431\u0440\u0435\u043d\u0434|\u043f\u0440\u043e\u0438\u0437\u0432\u043e\u0434\u0438\u0442\u0435\u043b|name|\u043d\u0430\u0437\u0432|\u043e\u043f\u0438\u0441\u0430\u043d|description|\u043d\u0430\u0438\u043c\u0435\u043d\u043e\u0432\u0430\u043d\u0438\u0435|qty|price|\u0446\u0435\u043d|\u0441\u0442\u043e\u0438\u043c|\u0441\u0443\u043c\u043c\u0430|total|\u043d\u0430\u043f\u0440\u0430\u0432\u043b\u0435\u043d|\u043a\u0430\u043c\u0430\u0437|\u0434\u043d\u0440|\u0440\u0444|\u043e\u043f\u0442|\u0440\u043e\u0437\u043d\u0438\u0446|\u043f\u0440\u0438\u043c\u0435\u0447\u0430\u043d|\u043a\u043e\u043c\u043c\u0435\u043d\u0442\u0430\u0440|\u0442\u043e\u0432\u0430\u0440|\u043a\u043e\u043b|qty|\u043a\u043e\u043b-\u0432\u043e|\u043a\u043e\u043b\u0438\u0447\u0435\u0441\u0442\u0432\u043e|\u043e\u0441\u0442\u0430\u0442)$/i;
    var matches = 0;
    var total = row.length || 1;
    for (var i = 0; i < row.length; i++) {
      var val = String(row[i] || '').trim().toLowerCase();
      if (val !== '' && known.test(val)) matches++;
    }
    return matches >= Math.ceil(total * 0.3) && matches >= 1;
  }

  function detectColumn(headerText, colIndex) {
    var h = headerText.toLowerCase().trim();

    if (/^\u043d\u0430\u043f\u0440\u0430\u0432\u043b\u0435\u043d/.test(h)) return 'direction';
    if (/^\u043d\u0430\u0438\u043c\u0435\u043d\u043e\u0432\u0430\u043d\u0438\u0435 \u0442\u043e\u0432\u0430\u0440\u0430?$/.test(h)) return 'name';
    if (/^\u0431\u0440\u0435\u043d\u0434\s*[\/\u0438]\s*\u043f\u0440\u043e\u0438\u0437\u0432\u043e\u0434/.test(h)) return 'brand';
    if (/^\u043f\u0440\u0438\u043c\u0435\u0447\u0430\u043d\u0438\u044f|^comment/.test(h)) return 'notes';

    if (/\u043a\u0430\u043c\u0430\u0437.*\u0446\u0435\u043d\u0442\u0440.*\u043e\u043f\u0442|\u043e\u043f\u0442.*\u043a\u0430\u043c\u0430\u0437|\u043a\u0430\u043c\u0430\u0437.*\u043e\u043f\u0442/.test(h)) return 'kamazOpt';
    if (/\u043a\u0430\u043c\u0430\u0437.*\u0446\u0435\u043d\u0442\u0440.*\u0440\u043e\u0437\u043d|\u0440\u043e\u0437\u043d.*\u043a\u0430\u043c\u0430\u0437|\u043a\u0430\u043c\u0430\u0437.*\u0440\u043e\u0437\u043d/.test(h)) return 'kamazRozn';
    if (/\u0434\u043d\u0440.*\u043e\u043f\u0442|\u043e\u043f\u0442.*\u0434\u043d\u0440/.test(h)) return 'dnrOpt';
    if (/\u0434\u043d\u0440.*\u0440\u043e\u0437\u043d|\u0440\u043e\u0437\u043d.*\u0434\u043d\u0440/.test(h)) return 'dnrRozn';
    if (/\u0440\u0444.*\u043e\u043f\u0442|\u043e\u043f\u0442.*\u0440\u0444/.test(h)) return 'rfOpt';
    if (/\u0440\u0444.*\u0440\u043e\u0437\u043d|\u0440\u043e\u0437\u043d.*\u0440\u0444/.test(h)) return 'rfRozn';

    if (/art|article|\u0430\u0440\u0442[^\u0438]|\u0430\u0440\u0442$|part.?no|part.?num/.test(h)) return 'article';
    if (/brand|\u0431\u0440\u0435\u043d\u0434|\u043f\u0440\u043e\u0438\u0437\u0432\u043e\u0434\u0438\u0442\u0435\u043b|maker/.test(h)) return 'brand';
    if (/name|\u043d\u0430\u0437\u0432|\u043e\u043f\u0438\u0441\u0430\u043d|description|\u043d\u043e\u043c\u0435\u043d\u043a\u043b\u0430\u0442\u0443\u0440|\u0442\u043e\u0432\u0430\u0440/.test(h)) return 'name';
    if (/\u043a\u043e\u043b|qty|quant|\u043a\u043e\u043b-\u0432\u043e|\u043a\u043e\u043b\u0438\u0447\u0435\u0441\u0442\u0432\u043e|\u043a\u043e\u043b\u043b\u0438\u0447\u0435\u0441\u0442\u0432\u043e/.test(h)) return 'qty';
    if (/\u0446\u0435\u043d|price|\u0441\u0442\u043e\u0438\u043c|\u0441\u0443\u043c\u043c\u0430|total/.test(h)) return 'price';
    if (/\u043d\u0430\u043b\u0438\u0447|stock|\u0441\u043a\u043b\u0430\u0434|\u0435\u0441\u0442\u044c|\u043e\u0441\u0442\u0430\u0442/.test(h)) return 'stock';
    return null;
  }

  function autoDetectColumns(headers) {
    state.detectedArticleCol = -1;
    state.detectedBrandCol = -1;
    state.detectedNameCol = -1;
    state.detectedQtyCol = -1;
    state.detectedPriceCol = -1;
    state.detectedDirectionCol = -1;
    state.detectedKamazOptCol = -1;
    state.detectedKamazRoznCol = -1;
    state.detectedDnrOptCol = -1;
    state.detectedDnrRoznCol = -1;
    state.detectedRfOptCol = -1;
    state.detectedRfRoznCol = -1;
    state.detectedNotesCol = -1;
    if (headers.length === 0) return;
    headers.forEach(function (h, i) {
      var type = detectColumn(h, i);
      if (type === 'direction' && state.detectedDirectionCol === -1) state.detectedDirectionCol = i;
      if (type === 'article' && state.detectedArticleCol === -1) state.detectedArticleCol = i;
      if (type === 'brand' && state.detectedBrandCol === -1) state.detectedBrandCol = i;
      if (type === 'name' && state.detectedNameCol === -1) state.detectedNameCol = i;
      if (type === 'qty' && state.detectedQtyCol === -1) state.detectedQtyCol = i;
      if (type === 'price' && state.detectedPriceCol === -1) state.detectedPriceCol = i;
      if (type === 'kamazOpt' && state.detectedKamazOptCol === -1) state.detectedKamazOptCol = i;
      if (type === 'kamazRozn' && state.detectedKamazRoznCol === -1) state.detectedKamazRoznCol = i;
      if (type === 'dnrOpt' && state.detectedDnrOptCol === -1) state.detectedDnrOptCol = i;
      if (type === 'dnrRozn' && state.detectedDnrRoznCol === -1) state.detectedDnrRoznCol = i;
      if (type === 'rfOpt' && state.detectedRfOptCol === -1) state.detectedRfOptCol = i;
      if (type === 'rfRozn' && state.detectedRfRoznCol === -1) state.detectedRfRoznCol = i;
      if (type === 'notes' && state.detectedNotesCol === -1) state.detectedNotesCol = i;
    });
  }

  function tryDetectArticleColByContent(rows) {
    if (state.detectedArticleCol >= 0) return;
    for (var col = 0; col < 10; col++) {
      var looksLikeArticle = 0;
      for (var r = 0; r < Math.min(rows.length, 20); r++) {
        var val = String(rows[r][col] || '').trim();
        if (val.length >= 3 && /^[A-Za-z0-9\-\.]+$/.test(val)) looksLikeArticle++;
      }
      if (looksLikeArticle >= Math.min(3, rows.length)) {
        state.detectedArticleCol = col;
        return;
      }
    }
  }

  function tryDetectBrandColByContent(rows) {
    if (state.detectedBrandCol >= 0) return;
    for (var col = 0; col < 10; col++) {
      var brandHits = 0;
      for (var r = 0; r < Math.min(rows.length, 20); r++) {
        var val = String(rows[r][col] || '').trim().toUpperCase();
        if (val.length >= 2 && /^[A-Z\s\-\.]+$/.test(val)) brandHits++;
      }
      if (brandHits >= Math.min(3, rows.length)) {
        state.detectedBrandCol = col;
        return;
      }
    }
  }

  /* === Article extraction === */

  var BRAND_MAP = { hola: 'HOLA', ween: 'WEEN', goodwill: 'GOODWILL', lynx: 'LYNXAUTO', afilter: 'КОСТРОМСКОЙ ФИЛЬТР', dzaf: 'ДЗАФ', masuma: 'MASUMA', hengst: 'HENGST' };

  var SITE_URL_PATTERNS = {
    hola:   'https://www.hola-auto.ru/production/shock-absorbers/%s/',
    ween:   'https://ween.ru/product/prof/%s',
    lynx:   'https://ecatalogue.lynxauto.jp/%s.html',
    masuma: 'https://masuma.ru/search?query=%s',
    hengst: 'https://catalog.hengst.com/ru/online-katalog/produkt/%s/ru/'
  };

  function buildProductUrl(site, article) {
    if (!site || !article) return '';
    var pattern = SITE_URL_PATTERNS[site];
    if (!pattern) return '';
    return pattern.replace('%s', encodeURIComponent(String(article).trim()));
  }

  function extractArticles() {
    var articles = [];
    var col = state.detectedArticleCol;
    var brandCol = state.detectedBrandCol;
    var activeBrand = (BRAND_MAP[state.activeSite] || '').toUpperCase();
    if (col >= 0 && state.rows.length > 0) {
      state.rows.forEach(function (row) {
        var val = String(row[col] || '').trim();
        if (val === '' || val.length < 2) return;
        if (!state.showAll && brandCol >= 0) {
          var rowBrand = String(row[brandCol] || '').trim().toUpperCase();
          if (rowBrand !== '' && rowBrand !== activeBrand) return;
        }
        articles.push(val);
      });
    }
    var unique = [];
    var seen = {};
    articles.forEach(function (a) {
      var key = a.toUpperCase();
      if (!seen[key]) { seen[key] = true; unique.push(a); }
    });
    return unique;
  }

  /* === Monitoring: price deviations === */

  function calcDeviation(sourcePrice, basePrice) {
    var s = parseFloat(String(sourcePrice).replace(',', '.').replace(/[^\d.\-]/g, ''));
    var b = parseFloat(String(basePrice).replace(',', '.').replace(/[^\d.\-]/g, ''));
    if (isNaN(s) || isNaN(b) || b === 0) return '';
    var dev = ((s - b) / b * 100);
    return dev.toFixed(2) + '%';
  }

  function formatPrice(val) {
    if (val === '' || val === null || val === undefined) return '';
    var s = String(val).replace(',', '.').replace(/[^\d.\-]/g, '');
    var n = parseFloat(s);
    if (isNaN(n)) return '';
    return n % 1 === 0 ? String(n) : n.toFixed(2);
  }

  function buildMonitoringRow(row) {
    var nameRaw = state.detectedNameCol >= 0 ? String(row[state.detectedNameCol] || '').trim() : '';
    var nameParts = nameRaw.split('|');
    var nameClean = nameParts[0] ? nameParts[0].trim() : '';
    var articleFromName = nameParts.length > 1 ? nameParts.slice(1).join('|').trim() : '';

    var direction = state.detectedDirectionCol >= 0 ? String(row[state.detectedDirectionCol] || '').trim() : '';
    var article = articleFromName;
    var brand = state.detectedBrandCol >= 0 ? String(row[state.detectedBrandCol] || '').trim() : '';
    var kamazOpt = state.detectedKamazOptCol >= 0 ? formatPrice(row[state.detectedKamazOptCol]) : '';
    var kamazRozn = state.detectedKamazRoznCol >= 0 ? formatPrice(row[state.detectedKamazRoznCol]) : '';
    var dnrOpt = state.detectedDnrOptCol >= 0 ? formatPrice(row[state.detectedDnrOptCol]) : '';
    var dnrRozn = state.detectedDnrRoznCol >= 0 ? formatPrice(row[state.detectedDnrRoznCol]) : '';
    var rfOpt = state.detectedRfOptCol >= 0 ? formatPrice(row[state.detectedRfOptCol]) : '';
    var rfRozn = state.detectedRfRoznCol >= 0 ? formatPrice(row[state.detectedRfRoznCol]) : '';
    var notes = state.detectedNotesCol >= 0 ? String(row[state.detectedNotesCol] || '').trim() : '';

    return {
      direction: direction,
      name: nameClean,
      article: article,
      brand: brand,
      kamazOpt: kamazOpt,
      kamazRozn: kamazRozn,
      dnrOpt: dnrOpt,
      dnrRozn: dnrRozn,
      rfOpt: rfOpt,
      rfRozn: rfRozn,
      devDnrOpt: calcDeviation(kamazOpt, dnrOpt),
      devDnrRozn: calcDeviation(kamazRozn, dnrRozn),
      devRfOpt: calcDeviation(kamazOpt, rfOpt),
      devRfRozn: calcDeviation(kamazRozn, rfRozn),
      notes: notes
    };
  }

  /* === Monitoring table === */

  function renderMonitoringTable() {
    var table = document.getElementById('kpTableMonitoring');
    var tbody = document.getElementById('kpTableMonitoringBody');
    var empty = document.getElementById('kpEmpty');
    if (!table || !tbody) return;
    if (state.monitoringData.length === 0) {
      table.hidden = true;
      if (empty) empty.hidden = false;
      return;
    }
    table.hidden = false;
    if (empty) empty.hidden = true;
    tbody.innerHTML = '';

    state.monitoringData.forEach(function (item, i) {
      var tr = document.createElement('tr');
      tr.setAttribute('data-row', i);

      var tdNum = document.createElement('td');
      tdNum.textContent = i + 1;
      tr.appendChild(tdNum);

      tr.appendChild(makeInputCell(item.name, 'name', i, true));
      tr.appendChild(makeInputCell(item.article, 'article', i, false));
      tr.appendChild(makeInputCell(item.brand, 'brand', i, false));
      tr.appendChild(makeInputCell(item.kamazOpt, 'kamazOpt', i, false));
      tr.appendChild(makeInputCell(item.kamazRozn, 'kamazRozn', i, false));
      tr.appendChild(makeInputCell(item.dnrOpt, 'dnrOpt', i, false));
      tr.appendChild(makeInputCell(item.dnrRozn, 'dnrRozn', i, false));
      tr.appendChild(makeInputCell(item.rfOpt, 'rfOpt', i, false));
      tr.appendChild(makeInputCell(item.rfRozn, 'rfRozn', i, false));
      tr.appendChild(makeDevCell(item.devDnrOpt, 'devDnrOpt', i));
      tr.appendChild(makeDevCell(item.devDnrRozn, 'devDnrRozn', i));
      tr.appendChild(makeDevCell(item.devRfOpt, 'devRfOpt', i));
      tr.appendChild(makeDevCell(item.devRfRozn, 'devRfRozn', i));
      tr.appendChild(makeInputCell(item.notes, 'notes', i, false));

      tbody.appendChild(tr);
    });
  }

  function updateMonitoringRow(rowIndex) {
    var tr = document.querySelector('#kpTableMonitoringBody tr[data-row="' + rowIndex + '"]');
    if (!tr) return;
    var item = state.monitoringData[rowIndex];
    var inputs = tr.querySelectorAll('input[data-field]');
    inputs.forEach(function (inp) {
      var f = inp.getAttribute('data-field');
      if (f && item[f] !== undefined) inp.value = item[f] || '';
    });
    var devs = tr.querySelectorAll('.kp-cell-deviation');
    devs.forEach(function (cell) {
      var f = cell.getAttribute('data-field');
      if (f && item[f] !== undefined) {
        cell.textContent = item[f];
        applyDevClass(cell, item[f]);
      }
    });
  }

  function makeInputCell(value, field, rowIndex, isWide) {
    var td = document.createElement('td');
    var input = document.createElement('input');
    input.type = 'text';
    input.className = 'kp-cell-input';
    input.value = value || '';
    input.setAttribute('data-field', field);
    input.setAttribute('data-row', rowIndex);
    if (isWide) input.classList.add('kp-cell-name');
    if (field === 'kamazOpt' || field === 'kamazRozn') {
      input.title = 'Ctrl+ПКМ — открыть на kamaz-dnr.ru';
      input.addEventListener('contextmenu', function (e) {
        if (!e.ctrlKey) return;
        e.preventDefault();
        var item = state.monitoringData[rowIndex];
        var brand   = encodeURIComponent(item.brand || '');
        var article = encodeURIComponent(item.article || '');
        if (!brand && !article) return;
        var url = 'https://kamaz-dnr.ru/search/' + brand + '/' + article + '#brands=' + brand;
        window.open(url, '_blank');
      });
    }
    if (field === 'dnrOpt') {
      input.title = 'Ctrl+ПКМ — открыть на ugaautopart.ru\nAlt+ПКМ — показать результаты парсинга';
      input.addEventListener('contextmenu', function (e) {
        e.preventDefault();
        var item = state.monitoringData[rowIndex];
        var brand   = encodeURIComponent(item.brand || '');
        var article = encodeURIComponent(item.article || '');
        if (e.ctrlKey) {
          if (!brand && !article) return;
          var url = 'https://ugautopart.ru/search/' + brand + '/' + article + '#brands=' + brand;
          window.open(url, '_blank');
        } else if (e.altKey) {
          showUgaModal(rowIndex);
        }
      });
    }
    if (field === 'dnrRozn') {
      input.title = 'Ctrl+ПКМ — открыть на dnrpart.ru\nAlt+ПКМ — показать результаты парсинга';
      input.addEventListener('contextmenu', function (e) {
        e.preventDefault();
        var item = state.monitoringData[rowIndex];
        var brand   = encodeURIComponent(item.brand || '');
        var article = encodeURIComponent(item.article || '');
        if (e.ctrlKey) {
          if (!brand && !article) return;
          var url = 'https://dnrpart.ru/search/' + brand + '/' + article + '#brands=' + brand;
          window.open(url, '_blank');
        } else if (e.altKey) {
          showDnrModal(rowIndex);
        }
      });
    }
    input.addEventListener('input', function () {
      state.monitoringData[rowIndex][field] = input.value;
      recalcRowDeviations(rowIndex);
    });
    td.appendChild(input);
    return td;
  }

  function makeDevCell(value, field, rowIndex) {
    var td = document.createElement('td');
    td.className = 'kp-cell-deviation';
    td.textContent = value || '';
    td.setAttribute('data-field', field);
    td.setAttribute('data-row', rowIndex);
    applyDevClass(td, value);
    return td;
  }

  function applyDevClass(td, val) {
    td.classList.remove('kp-dev-pos', 'kp-dev-neg', 'kp-dev-zero');
    if (val) {
      var num = parseFloat(val);
      if (num > 0) td.classList.add('kp-dev-pos');
      else if (num < 0) td.classList.add('kp-dev-neg');
      else td.classList.add('kp-dev-zero');
    }
  }

  function highlightPriceCell(rowIndex, field, newVal, oldVal) {
    var tr = document.querySelector('#kpTableMonitoringBody tr[data-row="' + rowIndex + '"]');
    if (!tr) return;
    var input = tr.querySelector('input[data-field="' + field + '"]');
    if (!input) return;
    input.classList.remove('kp-price-up', 'kp-price-down');
    var n = parseFloat(newVal);
    var o = parseFloat(oldVal);
    if (!isNaN(n) && !isNaN(o) && n !== o) {
      input.classList.add(n > o ? 'kp-price-up' : 'kp-price-down');
    }
  }

  function recalcRowDeviations(rowIndex) {
    var item = state.monitoringData[rowIndex];
    item.devDnrOpt = calcDeviation(item.kamazOpt, item.dnrOpt);
    item.devDnrRozn = calcDeviation(item.kamazRozn, item.dnrRozn);
    item.devRfOpt = calcDeviation(item.kamazOpt, item.rfOpt);
    item.devRfRozn = calcDeviation(item.kamazRozn, item.rfRozn);

    var tr = document.querySelector('#kpTableMonitoringBody tr[data-row="' + rowIndex + '"]');
    if (!tr) return;
    var cells = tr.querySelectorAll('.kp-cell-deviation');
    cells.forEach(function (cell) {
      var f = cell.getAttribute('data-field');
      if (f && item[f] !== undefined) {
        cell.textContent = item[f];
        applyDevClass(cell, item[f]);
      }
    });
  }

  /* === Parsing table === */

  function renderParsingTable() {
    var table = document.getElementById('kpTable');
    var tbody = document.getElementById('kpTableBody');
    var empty = document.getElementById('kpEmpty');
    if (!table || !tbody) return;
    if (state.rows.length === 0) {
      table.hidden = true;
      if (empty) empty.hidden = false;
      return;
    }
    table.hidden = false;
    if (empty) empty.hidden = true;
    tbody.innerHTML = '';
    var brandCol = state.detectedBrandCol;
    var activeBrand = (BRAND_MAP[state.activeSite] || '').toUpperCase();
    var num = 0;
    state.rows.forEach(function (row) {
      if (!state.showAll && brandCol >= 0) {
        var rowBrand = String(row[brandCol] || '').trim().toUpperCase();
        if (rowBrand !== '' && rowBrand !== activeBrand) return;
      }
      num++;
      var tr = document.createElement('tr');
      var tdNum = document.createElement('td');
      tdNum.textContent = num;
      tr.appendChild(tdNum);
      var tdArt = document.createElement('td');
      tdArt.style.fontWeight = 'bold';
      tdArt.style.color = '#1a73e8';
      var artVal = state.detectedArticleCol >= 0 ? (row[state.detectedArticleCol] || '') : '';
      var artUrl = buildProductUrl(state.activeSite, artVal);
      if (artUrl) {
        var aArt = document.createElement('a');
        aArt.href = artUrl;
        aArt.target = '_blank';
        aArt.rel = 'noopener';
        aArt.textContent = artVal;
        aArt.title = '\u041e\u0442\u043a\u0440\u044b\u0442\u044c \u043d\u0430 ' + (state.activeSite || '');
        tdArt.appendChild(aArt);
      } else {
        tdArt.textContent = artVal;
      }
      tr.appendChild(tdArt);
      var tdBrand = document.createElement('td');
      tdBrand.textContent = brandCol >= 0 ? (row[brandCol] || '') : '';
      tr.appendChild(tdBrand);
      var tdOemArt = document.createElement('td');
      tdOemArt.textContent = '';
      tr.appendChild(tdOemArt);
      var tdOemBrand = document.createElement('td');
      tdOemBrand.textContent = '';
      tr.appendChild(tdOemBrand);
      tbody.appendChild(tr);
    });
  }

  function renderPreview() {
    var el = document.getElementById('kpOcrPreview');
    if (!el) return;
    var lines = [];

    lines.push('=== ИМПОРТ EXCEL ===');
    lines.push('Файл: ' + (state.file ? state.file.name : '—'));
    if (state.workbook) {
      lines.push('Листов: ' + state.workbook.SheetNames.length + ' (' + state.workbook.SheetNames.join(', ') + ')');
    }
    lines.push('Строк в файле: ' + state.rows.length);

    if (state.mode === MODE_MONITORING) {
      lines.push('');
      lines.push('=== МОНИТОРИНГ ЦЕН ===');
      lines.push('Позиций: ' + state.monitoringData.length);
    } else {
      lines.push('');
      lines.push('=== ПАРСИНГ ===');
      lines.push('Парсер: ' + (state.activeSite || '—').toUpperCase());
      lines.push('Бренд парсера: ' + (BRAND_MAP[state.activeSite] || '—'));

      if (state.headers && state.headers.length > 0) {
        lines.push('');
        lines.push('Заголовки: ' + state.headers.join(' | '));
      }

      var artCol = state.detectedArticleCol;
      var brandCol = state.detectedBrandCol;
      lines.push('Столбец артикула: ' + (artCol >= 0 ? 'столбец ' + (artCol + 1) + ' (' + (state.headers[artCol] || '—') + ')' : 'не найден'));
      lines.push('Столбец бренда: ' + (brandCol >= 0 ? 'столбец ' + (brandCol + 1) + ' (' + (state.headers[brandCol] || '—') + ')' : 'не найден'));

      if (state.articles.length > 0) {
        lines.push('');
        lines.push('Артикулов к парсингу: ' + state.articles.length);
        lines.push('---');
        state.articles.forEach(function (a, i) {
          lines.push('  ' + (i + 1) + '. ' + a);
        });
      }

      var allBrands = getUniqueBrands();
      if (allBrands.length > 0) {
        lines.push('');
        lines.push('Бренды в файле: ' + allBrands.length);
        allBrands.forEach(function (b) {
          var site = BRAND_TO_SITE[b] || '?';
          var cnt = extractArticlesForBrand(b).length;
          lines.push('  • ' + b + ' (' + site + ') — ' + cnt + ' арт.');
        });
      }
    }

    if (state.parseResults && state.parseResults.length > 0) {
      lines.push('');
      lines.push('=== РЕЗУЛЬТАТЫ ПАРСИНГА ===');
      lines.push('Найдено аналогов: ' + state.parseResults.length);
      lines.push('---');
      state.parseResults.forEach(function (r, i) {
        lines.push('  ' + (i + 1) + '. ' + (r.article || '—') + ' / ' + (r.brand || '—') + '  →  ' + (r.oem_article || '—') + ' / ' + (r.oem_brand || ''));
      });
    }

    el.textContent = lines.join('\n');
    el.scrollTop = el.scrollHeight;
  }

  /* === File processing === */

  function processFile(file) {
    if (!file) return;
    var ext = file.name.split('.').pop().toLowerCase();
    if (ext !== 'xlsx' && ext !== 'xls' && ext !== 'html' && ext !== 'htm' && ext !== 'pdf') {
      log('\u041e\u0448\u0438\u0431\u043a\u0430: \u043f\u043e\u0434\u0434\u0435\u0440\u0436\u0438\u0432\u0430\u044e\u0442\u0441\u044f \u0444\u0430\u0439\u043b\u044b .xlsx, .xls, .html \u0438\u043b\u0438 .pdf', 'error');
      alert('\u041f\u043e\u0434\u0434\u0435\u0440\u0436\u0438\u0432\u0430\u044e\u0442\u0441\u044f \u0444\u0430\u0439\u043b\u044b .xlsx, .xls, .html \u0438\u043b\u0438 .pdf');
      return;
    }
    state.file = file;
    state.articles = [];
    state.monitoringData = [];
    showFileInfo(file);
    setProcessing(true);
    setStage('upload', 'active');
    var manualInput = document.getElementById('kpManualInput');
    if (manualInput) manualInput.hidden = true;
    log('\u0417\u0430\u0433\u0440\u0443\u0436\u0435\u043d \u0444\u0430\u0439\u043b: ' + file.name);

    var fileExt = file.name.split('.').pop().toLowerCase();
    if (fileExt === 'html' || fileExt === 'htm') {
      var htmlReader = new FileReader();
      htmlReader.onload = function (ev) {
        var htmlContent = ev.target.result;
        var site = (/hengst/i.test(htmlContent)) ? 'hengst' : 'masuma';
        var fd = new FormData();
        fd.append('action', site + '_parse_html');
        fd.append('task', 'preview');
        fd.append('html', htmlContent);
        fd.append('article', file.name.replace(/\.[^.]+$/, ''));
        setStage('upload', 'done');
        setStage('read', 'active');
        log('Запрос предпросмотра HTML (' + site + ')...');
        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'api.php', true);
        xhr.timeout = 30000;
        xhr.onload = function () {
          try {
            var resp = JSON.parse(xhr.responseText);
            setStage('read', 'done');
            setStage('parse', 'done');
            setStage('done', 'done');
            setProcessing(false);
            if (resp.ok && resp.article) {
              state.htmlContent = htmlContent;
              state.articles = [resp.article];
              state.masumaProduct = null;
              state.masumaApplicability = [];
              var applicEl = document.getElementById('kpMasumaApplicability');
              if (applicEl) { applicEl.innerHTML = ''; applicEl.hidden = true; }
              setActiveSite(site);
              showParseResults([{ brand: resp.brand, article: resp.article, name: resp.name }]);
              updateKpi('found', 1);
              enableButtons(true);
              log('\u041d\u0430\u0439\u0434\u0435\u043d: \u0410\u0440\u0442\u0438\u043a\u0443\u043b ' + resp.article + ', \u0411\u0440\u0435\u043d\u0434 ' + resp.brand + '. \u0412\u044b\u0431\u0435\u0440\u0438\u0442\u0435 \u0434\u0435\u0439\u0441\u0442\u0432\u0438\u0435 \u0438\u0437 \u041f\u041a\u041c (\u041a\u0430\u0440\u0442\u043e\u0447\u043a\u0430 \u0442\u043e\u0430\u0440\u0430 / \u0410\u043d\u0430\u043b\u043e\u0433\u0438 / \u041f\u0440\u0438\u043c\u0435\u043d\u044f\u0435\u043c\u043e\u0441\u0442\u044c) \u0438 \u043d\u0430\u0436\u043c\u0438\u0442\u0435 \u00ab\u0417\u0430\u043f\u0443\u0441\u0442\u0438\u0442\u044c \u043f\u0430\u0440\u0441\u0438\u043d\u0433\u00bb.', 'success');
            } else {
              log('\u0418\u0437 HTML \u043d\u0435 \u0443\u0434\u0430\u043b\u043e\u0441\u044c \u0438\u0437\u0432\u043b\u0435\u0447\u044c \u0430\u0440\u0442\u0438\u043a\u0443\u043b: ' + (resp.error || 'нет данных'), 'error');
            }
          } catch (e) {
            setStage('read', 'error');
            setProcessing(false);
            log('\u041e\u0448\u0438\u0431\u043a\u0430 \u043e\u0431\u0440\u0430\u0431\u043e\u0442\u043a\u0438 HTML: ' + e.message, 'error');
          }
        };
        xhr.onerror = function () { setProcessing(false); log('\u041e\u0448\u0438\u0431\u043a\u0430 \u0441\u0435\u0442\u0438', 'error'); };
        xhr.ontimeout = function () { setProcessing(false); log('\u0422\u0430\u0439\u043c\u0430\u0443\u0442', 'error'); };
        xhr.send(fd);
      };
      htmlReader.readAsText(file);
      return;
    }

    if (fileExt === 'pdf') {
      convertPdfToCsv(file);
      return;
    }

    var reader = new FileReader();
    reader.onload = function (e) {
      try {
        if (typeof XLSX === 'undefined') throw new Error('\u0411\u0438\u0431\u043b\u0438\u043e\u0442\u0435\u043a\u0430 XLSX \u043d\u0435 \u0437\u0430\u0433\u0440\u0443\u0436\u0435\u043d\u0430.');
        setStage('upload', 'done');
        setStage('read', 'active');
        var data = new Uint8Array(e.target.result);
        var workbook = XLSX.read(data, { type: 'array' });
        state.workbook = workbook;
        var sheetName = workbook.SheetNames[0];
        var sheet = workbook.Sheets[sheetName];
        var json = XLSX.utils.sheet_to_json(sheet, { header: 1, defval: '' });
        if (json.length < 1) { log('\u0424\u0430\u0439\u043b \u043f\u0443\u0441\u0442', 'error'); setStage('read', 'error'); setProcessing(false); return; }
        var firstRow = json[0].map(function (h) { return String(h || '').trim(); });
        var hasHeader = isHeaderRow(firstRow);

        if (state.mode === MODE_MONITORING) {
          var headerRowIdx = -1;
          for (var ri = 0; ri < Math.min(json.length, 10); ri++) {
            var rowVals = json[ri].map(function (c) { return String(c || '').trim().toLowerCase(); });
            var hasPrice = rowVals.some(function (v) { return /\u043a\u0430\u043c\u0430\u0437|\u0434\u043d\u0440|\u0440\u0444|\u043e\u043f\u0442|\u0440\u043e\u0437\u043d\u0438\u0446|\u043d\u0430\u043f\u0440\u0430\u0432\u043b\u0435\u043d|\u0431\u0440\u0435\u043d\u0434|\u043f\u0440\u043e\u0438\u0437\u0432\u043e\u0434\u0438\u0442/.test(v); });
            if (hasPrice) { headerRowIdx = ri; break; }
          }
          if (headerRowIdx >= 0) {
            state.headers = json[headerRowIdx].map(function (h) { return String(h || '').trim(); });
            state.rows = json.slice(headerRowIdx + 1);
          } else {
            state.headers = json[5] ? json[5].map(function (h) { return String(h || '').trim(); }) : [];
            state.rows = json.slice(6);
          }
        } else {
          if (hasHeader) { state.headers = firstRow; state.rows = json.slice(1); }
          else { state.headers = []; state.rows = json; }
        }

        state.rows = state.rows.filter(function (row) { return row.some(function (cell) { return String(cell || '').trim() !== ''; }); });
        state.rows = state.rows.map(function (row) { return row.map(function (cell) { return String(cell || '').trim(); }); });
        if (state.mode === MODE_MONITORING) {
          applyFixedMapping();
        } else {
          autoDetectColumns(state.headers);
          tryDetectArticleColByContent(state.rows);
          tryDetectBrandColByContent(state.rows);
        }
        setStage('read', 'done');
        setStage('parse', 'active');
        log('\u041b\u0438\u0441\u0442: ' + sheetName + (hasHeader ? ' | \u0428\u0430\u043f\u043a\u0430 \u0435\u0441\u0442\u044c' : ' | \u0411\u0435\u0437 \u0448\u0430\u043f\u043a\u0438'), 'success');
        log('\u0421\u0442\u0440\u043e\u043a \u0432 \u0444\u0430\u0439\u043b\u0435: ' + state.rows.length);

        if (state.mode === MODE_MONITORING) {
          buildMonitoringData();
          renderMonitoringTable();
          log('\u041f\u043e\u0437\u0438\u0446\u0438\u0439 \u0434\u043b\u044f \u043c\u043e\u043d\u0438\u0442\u043e\u0440\u0438\u043d\u0433\u0430: ' + state.monitoringData.length, 'success');
          enableButtons(state.monitoringData.length > 0);
        } else {
          state.articles = extractArticles();
          renderParsingTable();
          log('\u0410\u0440\u0442\u0438\u043a\u0443\u043b\u043e\u0432 \u043a \u043f\u0430\u0440\u0441\u0438\u043d\u0433\u0443: ' + state.articles.length);
          enableButtons(state.articles.length > 0);
        }
        renderPreview();
        updateKpi('lines', state.mode === MODE_MONITORING ? state.monitoringData.length : state.articles.length);
        updateKpi('found', state.mode === MODE_MONITORING ? state.monitoringData.length : state.articles.length);
        setStage('parse', 'done');
        setStage('done', 'done');
        setProcessing(false);
        if (state.mode === MODE_MONITORING) {
          log('\u041c\u043e\u043d\u0438\u0442\u043e\u0440\u0438\u043d\u0433 \u0446\u0435\u043d \u0433\u043e\u0442\u043e\u0432. \u0412\u0441\u0435 \u044f\u0447\u0435\u0439\u043a\u0438 \u0440\u0435\u0434\u0430\u043a\u0442\u0438\u0440\u0443\u0435\u043c\u044b.', 'success');
        } else {
          log('\u0413\u043e\u0442\u043e\u0432\u043e \u043a \u043f\u0430\u0440\u0441\u0438\u043d\u0433\u0443. \u0412\u044b\u0431\u0440\u0430\u043d \u043f\u0430\u0440\u0441\u0435\u0440: ' + state.activeSite.toUpperCase(), 'success');
        }
      } catch (err) {
        log('\u041e\u0448\u0438\u0431\u043a\u0430 \u0447\u0442\u0435\u043d\u0438\u044f Excel: ' + err.message, 'error');
        setStage('read', 'error');
        setProcessing(false);
      }
    };
    reader.readAsArrayBuffer(file);
  }

  function buildMonitoringData() {
    state.monitoringData = [];
    state.rows.forEach(function (row) {
      var item = buildMonitoringRow(row);
      var hasData = item.name || item.article || item.brand ||
        item.kamazOpt || item.kamazRozn ||
        item.dnrOpt || item.dnrRozn ||
        item.rfOpt || item.rfRozn || item.notes;
      if (hasData) state.monitoringData.push(item);
    });
  }

  /* === AJAX parsing === */

  var BRAND_TO_SITE = {};
  Object.keys(BRAND_MAP).forEach(function (k) {
    BRAND_TO_SITE[BRAND_MAP[k].toUpperCase()] = k;
  });

  function extractArticlesForBrand(brand) {
    var articles = [];
    var col = state.detectedArticleCol;
    var brandCol = state.detectedBrandCol;
    if (col < 0 || state.rows.length === 0) return articles;
    state.rows.forEach(function (row) {
      var val = String(row[col] || '').trim();
      if (val === '' || val.length < 2) return;
      if (brandCol >= 0) {
        var rowBrand = String(row[brandCol] || '').trim().toUpperCase();
        if (brand !== '' && rowBrand !== '' && rowBrand !== brand) return;
        if (brand === '' && rowBrand !== '') return;
      }
      articles.push(val);
    });
    var unique = [];
    var seen = {};
    articles.forEach(function (a) {
      var key = a.toUpperCase();
      if (!seen[key]) { seen[key] = true; unique.push(a); }
    });
    return unique;
  }

  function getUniqueBrands() {
    var brandCol = state.detectedBrandCol;
    var brands = {};
    if (brandCol >= 0) {
      state.rows.forEach(function (row) {
        var b = String(row[brandCol] || '').trim().toUpperCase();
        if (b !== '') brands[b] = true;
      });
    }
    return Object.keys(brands);
  }

  function parseOneGroup(site, articles) {
    return new Promise(function (resolve) {
      var formData = new FormData();
      formData.append('action', 'parse');
      formData.append('site', site);
      formData.append('articles', articles.join('\n'));
      var xhr = new XMLHttpRequest();
      xhr.open('POST', 'api.php', true);
      xhr.timeout = 600000;
      xhr.onload = function () {
        if (xhr.status === 200) {
          try {
            var resp = JSON.parse(xhr.responseText);
            resolve(resp.ok ? resp : { ok: false, error: resp.error, results: [] });
          } catch (e) {
            resolve({ ok: false, error: '\u041e\u0448\u0438\u0431\u043a\u0430 \u0440\u0430\u0437\u0431\u043e\u0440\u0430 \u043e\u0442\u0432\u0435\u0442\u0430', results: [] });
          }
        } else {
          resolve({ ok: false, error: 'HTTP ' + xhr.status, results: [] });
        }
      };
      xhr.onerror = function () { resolve({ ok: false, error: '\u041e\u0448\u0438\u0431\u043a\u0430 \u0441\u0435\u0442\u0438', results: [] }); };
      xhr.ontimeout = function () { resolve({ ok: false, error: '\u0422\u0430\u0439\u043c\u0430\u0443\u0442', results: [] }); };
    xhr.addEventListener('loadend', function () { state.parsing = false; setProcessing(false); enableButtons(true); });
    xhr.send(formData);
    });
  }

  async function startFullParse() {
    if (state.parsing) return;
    if (GW_SITES.indexOf(state.activeSite) >= 0 && state.gwTask) {
      runSiteTask(state.activeSite, state.gwTask, state.articles);
      return;
    }
    if (state.rows.length === 0) { log('\u041d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445 \u0434\u043b\u044f \u043f\u0430\u0440\u0441\u0438\u043d\u0433\u0430', 'error'); return; }
    state.parsing = true;
    enableButtons(false);
    setStage('upload', 'done');
    setStage('read', 'done');
    setStage('parse', 'active');
    var allBrands = getUniqueBrands();
    var groups = [];
    if (allBrands.length === 0) {
      var arts = extractArticlesForBrand('');
      if (arts.length > 0) groups.push({ site: state.activeSite, brand: '(\u0431\u0435\u0437 \u0431\u0440\u0435\u043d\u0434\u0430)', articles: arts });
    } else {
      allBrands.forEach(function (brand) {
        var site = BRAND_TO_SITE[brand];
        if (!site) { log('\u0411\u0440\u0435\u043d\u0434 "' + brand + '" \u043d\u0435 \u043f\u043e\u0434\u0434\u0435\u0440\u0436\u0438\u0432\u0430\u0435\u0442\u0441\u044f', 'error'); return; }
        var a = extractArticlesForBrand(brand);
        if (a.length > 0) groups.push({ site: site, brand: brand, articles: a });
      });
    }
    if (groups.length === 0) { log('\u041d\u0435\u0442 \u0430\u0440\u0442\u0438\u043a\u0443\u043b\u043e\u0432', 'error'); state.parsing = false; setProcessing(false); return; }
    log('\u0420\u0430\u0437\u0431\u043e\u0440 \u043f\u043e \u0431\u0440\u0435\u043d\u0434\u0430\u043c: ' + groups.length + ' \u0433\u0440\u0443\u043f\u043f', 'success');
    var allResults = [];
    var totalFound = 0;
    var totalArticles = 0;
    for (var i = 0; i < groups.length; i++) {
      var g = groups[i];
      totalArticles += g.articles.length;
      log('\u041f\u0430\u0440\u0441\u0438\u043d\u0433 ' + g.brand + ' (' + (i + 1) + '/' + groups.length + ') \u2014 ' + g.articles.length + ' \u0430\u0440\u0442\u0438\u043a\u0443\u043b\u043e\u0432...');
      var resp = await parseOneGroup(g.site, g.articles);
      if (resp.ok && resp.results) {
        allResults = allResults.concat(resp.results);
        totalFound += resp.results.length;
        log(g.brand + ': \u043d\u0430\u0439\u0434\u0435\u043d\u043e ' + resp.results.length, 'success');
      } else {
        log(g.brand + ': ' + (resp.error || '\u043d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445'), 'error');
      }
    }
    state.parsing = false;
    setProcessing(false);
    setStage('parse', 'done');
    setStage('done', 'done');
    updateKpi('found', totalFound);
    if (allResults.length > 0) {
      state.parseResults = allResults;
      enableButtons(true);
      showParseResults(allResults);
      renderPreview();
      log('\u041f\u0430\u0440\u0441\u0438\u043d\u0433 \u0437\u0430\u0432\u0435\u0440\u0448\u0451\u043d. \u0418\u0442\u043e\u0433\u043e: ' + totalFound + ' \u0438\u0437 ' + totalArticles, 'success');
    } else {
      log('\u041d\u0438\u0447\u0435\u0433\u043e \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d\u043e.', 'error');
      renderPreview();
    }
  }

  async function startParse() {
    if (state.parsing) return;
    if (GW_SITES.indexOf(state.activeSite) >= 0 && state.gwTask) {
      runSiteTask(state.activeSite, state.gwTask, state.articles);
      return;
    }
    if (state.articles.length === 0) { log('\u041d\u0435\u0442 \u0430\u0440\u0442\u0438\u043a\u0443\u043b\u043e\u0432 \u0434\u043b\u044f \u043f\u0430\u0440\u0441\u0438\u043d\u0433\u0430', 'error'); return; }

    if (state.activeSite === 'masuma') {
      var masumaUrls = state.articles.filter(function (a) { return /^https?:\/\/masuma\.ru\/product\//i.test(a); });
      if (masumaUrls.length > 0) {
        state.parsing = true;
        enableButtons(false);
        setStage('upload', 'done');
        setStage('read', 'done');
        setStage('parse', 'active');
        log('\u041f\u0430\u0440\u0441\u0438\u043d\u0433 masuma \u043f\u043e URL \u2014 ' + masumaUrls.length + ' \u0441\u0441\u044b\u043b\u043e\u043a...');
        var allUrlResults = [];
        var ocrUrl = document.getElementById('kpOcrPreview');
        for (var ui = 0; ui < masumaUrls.length; ui++) {
          var masumaUrl = masumaUrls[ui];
          var fdUrl = new FormData();
          fdUrl.append('action', 'masuma_parse_url');
          fdUrl.append('url', masumaUrl);
          fdUrl.append('article', masumaUrl);
          try {
            var respUrl = await new Promise(function (resolve, reject) {
              var xhrUrl = new XMLHttpRequest();
              xhrUrl.open('POST', 'api.php', true);
              xhrUrl.timeout = 60000;
              xhrUrl.onload = function () { try { resolve(JSON.parse(xhrUrl.responseText)); } catch (e) { reject(e); } };
              xhrUrl.onerror = function () { reject(new Error('\u041e\u0448\u0438\u0431\u043a\u0430 \u0441\u0435\u0442\u0438')); };
              xhrUrl.ontimeout = function () { reject(new Error('\u0422\u0430\u0439\u043c\u0430\u0443\u0442')); };
              xhrUrl.send(fdUrl);
            });
            if (respUrl.ok && respUrl.results) {
              allUrlResults = allUrlResults.concat(respUrl.results);
              if (ocrUrl) {
                if (ocrUrl.textContent === '\u0417\u0430\u0433\u0440\u0443\u0436\u0438\u0442\u0435 Excel-\u0444\u0430\u0439\u043b \u0434\u043b\u044f \u043e\u0442\u043e\u0431\u0440\u0430\u0436\u0435\u043d\u0438\u044f \u0441\u043e\u0434\u0435\u0440\u0436\u0438\u043c\u043e\u0433\u043e.') ocrUrl.textContent = '';
                var uLine = document.createElement('div');
                uLine.textContent = (ui + 1) + '. ' + masumaUrl + ' \u2192 ' + respUrl.results.length + ' \u0448\u0442.';
                uLine.style.color = respUrl.results.length > 0 ? '#1a73e8' : '#999';
                ocrUrl.appendChild(uLine);
                ocrUrl.scrollTop = ocrUrl.scrollHeight;
              }
            } else {
              if (ocrUrl) {
                if (ocrUrl.textContent === '\u0417\u0430\u0433\u0440\u0443\u0436\u0438\u0442\u0435 Excel-\u0444\u0430\u0439\u043b \u0434\u043b\u044f \u043e\u0442\u043e\u0431\u0440\u0430\u0436\u0435\u043d\u0438\u044f \u0441\u043e\u0434\u0435\u0440\u0436\u0438\u043c\u043e\u0433\u043e.') ocrUrl.textContent = '';
                var uErr = document.createElement('div');
                uErr.textContent = (ui + 1) + '. ' + masumaUrl + ' \u2192 \u043e\u0448\u0438\u0431\u043a\u0430: ' + (respUrl.error || '\u043d\u0435\u0442');
                uErr.style.color = '#d93025';
                ocrUrl.appendChild(uErr);
                ocrUrl.scrollTop = ocrUrl.scrollHeight;
              }
            }
          } catch (eUrl) {
            if (ocrUrl) {
              if (ocrUrl.textContent === '\u0417\u0430\u0433\u0440\u0443\u0436\u0438\u0442\u0435 Excel-\u0444\u0430\u0439\u043b \u0434\u043b\u044f \u043e\u0442\u043e\u0431\u0440\u0430\u0436\u0435\u043d\u0438\u044f \u0441\u043e\u0434\u0435\u0440\u0436\u0438\u043c\u043e\u0433\u043e.') ocrUrl.textContent = '';
              var uErr2 = document.createElement('div');
              uErr2.textContent = (ui + 1) + '. ' + masumaUrl + ' \u2192 \u043e\u0448\u0438\u0431\u043a\u0430: ' + eUrl.message;
              uErr2.style.color = '#d93025';
              ocrUrl.appendChild(uErr2);
              ocrUrl.scrollTop = ocrUrl.scrollHeight;
            }
          }
          if (ui < masumaUrls.length - 1) await new Promise(function (r) { setTimeout(r, 1000); });
        }
        state.parsing = false;
        setProcessing(false);
        setStage('parse', 'done');
        setStage('done', 'done');
        updateKpi('found', allUrlResults.length);
        if (allUrlResults.length > 0) {
          state.parseResults = allUrlResults;
          enableButtons(true);
          showParseResults(allUrlResults);
        } else {
          enableButtons(state.articles.length > 0);
          log('\u041d\u0438\u0447\u0435\u0433\u043e \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d\u043e.', 'error');
        }
        renderPreview();
        return;
      }
    }

    if (state.activeSite === 'nationalcatalog') {
      await startNcParse();
      return;
    }

    state.parsing = true;
    enableButtons(false);
    setStage('upload', 'done');
    setStage('read', 'done');
    setStage('parse', 'active');
    log('\u0417\u0430\u043f\u0443\u0441\u043a \u043f\u0430\u0440\u0441\u0438\u043d\u0433\u0430 (' + state.activeSite.toUpperCase() + ') \u2014 ' + state.articles.length + ' \u0430\u0440\u0442\u0438\u043a\u0443\u043b\u043e\u0432...');

    var allResults = [];
    var ocrEl = document.getElementById('kpOcrPreview');
    for (var i = 0; i < state.articles.length; i++) {
      var article = state.articles[i];
      var formData = new FormData();
      formData.append('action', 'parse');
      formData.append('site', state.activeSite);
      formData.append('articles', article);

      try {
        var resp = await new Promise(function (resolve, reject) {
          var xhr = new XMLHttpRequest();
          xhr.open('POST', 'api.php', true);
          xhr.timeout = 300000;
          xhr.onload = function () {
            try { resolve(JSON.parse(xhr.responseText)); }
            catch (e) { reject(e); }
          };
          xhr.onerror = function () { reject(new Error('\u041e\u0448\u0438\u0431\u043a\u0430 \u0441\u0435\u0442\u0438')); };
          xhr.ontimeout = function () { reject(new Error('\u0422\u0430\u0439\u043c\u0430\u0443\u0442')); };
          xhr.send(formData);
        });

        if (resp.ok && resp.results) {
          var count = resp.results.length;
          allResults = allResults.concat(resp.results);
          if (ocrEl) {
            if (ocrEl.textContent === '\u0417\u0430\u0433\u0440\u0443\u0436\u0438\u0442\u0435 Excel-\u0444\u0430\u0439\u043b \u0434\u043b\u044f \u043e\u0442\u043e\u0431\u0440\u0430\u0436\u0435\u043d\u0438\u044f \u0441\u043e\u0434\u0435\u0440\u0436\u0438\u043c\u043e\u0433\u043e.') ocrEl.textContent = '';
            var line = document.createElement('div');
            line.textContent = (i + 1) + '. ' + article + ' \u2192 ' + count + ' \u0448\u0442.';
            line.style.color = count > 0 ? '#1a73e8' : '#999';
            ocrEl.appendChild(line);
            if (resp.warning) {
              var warnLine = document.createElement('div');
              warnLine.textContent = '  \u26a0 ' + resp.warning;
              warnLine.style.color = '#d93025';
              warnLine.style.fontStyle = 'italic';
              ocrEl.appendChild(warnLine);
            }
            ocrEl.scrollTop = ocrEl.scrollHeight;
          }
        } else {
          if (ocrEl) {
            if (ocrEl.textContent === '\u0417\u0430\u0433\u0440\u0443\u0436\u0438\u0442\u0435 Excel-\u0444\u0430\u0439\u043b \u0434\u043b\u044f \u043e\u0442\u043e\u0431\u0440\u0430\u0436\u0435\u043d\u0438\u044f \u0441\u043e\u0434\u0435\u0440\u0436\u0438\u043c\u043e\u0433\u043e.') ocrEl.textContent = '';
            var errLine = document.createElement('div');
            errLine.textContent = (i + 1) + '. ' + article + ' \u2192 \u043d\u0435\u0442';
            errLine.style.color = '#999';
            ocrEl.appendChild(errLine);
            ocrEl.scrollTop = ocrEl.scrollHeight;
          }
        }
      } catch (e) {
        if (ocrEl) {
          if (ocrEl.textContent === '\u0417\u0430\u0433\u0440\u0443\u0436\u0438\u0442\u0435 Excel-\u0444\u0430\u0439\u043b \u0434\u043b\u044f \u043e\u0442\u043e\u0431\u0440\u0430\u0436\u0435\u043d\u0438\u044f \u0441\u043e\u0434\u0435\u0440\u0436\u0438\u043c\u043e\u0433\u043e.') ocrEl.textContent = '';
          var errLine2 = document.createElement('div');
          errLine2.textContent = (i + 1) + '. ' + article + ' \u2192 \u043e\u0448\u0438\u0431\u043a\u0430: ' + e.message;
          errLine2.style.color = '#d93025';
          ocrEl.appendChild(errLine2);
          ocrEl.scrollTop = ocrEl.scrollHeight;
        }
      }

      if (i < state.articles.length - 1) {
        await new Promise(function (r) { setTimeout(r, 1000); });
      }
    }

    state.parsing = false;
    setProcessing(false);
    setStage('parse', 'done');
    setStage('done', 'done');
    updateKpi('found', allResults.length);
    if (allResults.length > 0) {
      state.parseResults = allResults;
      enableButtons(true);
      showParseResults(allResults);
    } else {
      enableButtons(state.articles.length > 0);
      log('\u041d\u0438\u0447\u0435\u0433\u043e \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d\u043e.', 'error');
    }
    renderPreview();
  }

  /* === Национальный каталог === */

  function ncNote(ocr, color, html) {
    if (!ocr) return;
    if (ocr.textContent === '\u0417\u0430\u0433\u0440\u0443\u0437\u0438\u0442\u0435 Excel-\u0444\u0430\u0439\u043b \u0434\u043b\u044f \u043e\u0442\u043e\u0431\u0440\u0430\u0436\u0435\u043d\u0438\u044f \u0441\u043e\u0434\u0435\u0440\u0436\u0438\u043c\u043e\u0433\u043e.') ocr.textContent = '';
    var div = document.createElement('div');
    div.style.color = color || '#333';
    div.style.margin = '2px 0';
    if (html instanceof Node) div.appendChild(html);
    else div.textContent = String(html);
    ocr.appendChild(div);
    ocr.scrollTop = ocr.scrollHeight;
  }

  function ncShowTable() {
    var table = document.getElementById('kpTableNc');
    var toolbar = document.getElementById('kpNcToolbar');
    var empty = document.getElementById('kpEmpty');
    var parseTable = document.getElementById('kpTable');
    var gwTable = document.getElementById('kpTableGw');
    var monTable = document.getElementById('kpTableMonitoring');
    if (table) table.hidden = false;
    if (toolbar) toolbar.hidden = false;
    if (empty) empty.hidden = true;
    if (parseTable) parseTable.hidden = true;
    if (gwTable) gwTable.hidden = true;
    if (monTable) monTable.hidden = true;
    ncRenderTable();
  }

  function ncTransposed() {
    return state.activeSite === 'nationalcatalog' && state.showAll;
  }

  function ncBuildArticleCell(product) {
    var td = document.createElement('td');
    if (product.url) {
      var a = document.createElement('a');
      a.href = product.url;
      a.target = '_blank';
      a.rel = 'noopener';
      a.textContent = (product.article === undefined || product.article === null) ? '' : String(product.article);
      a.style.fontWeight = 'bold';
      a.style.color = '#1a73e8';
      td.appendChild(a);
    } else {
      td.textContent = product.article || '';
      td.style.fontWeight = 'bold';
      td.style.color = '#1a73e8';
    }
    return td;
  }

  function ncPlainCell(val) {
    var td = document.createElement('td');
    td.textContent = (val === undefined || val === null) ? '' : String(val);
    return td;
  }

  function ncBuildCertificateCell(product) {
    var td = document.createElement('td');
    var cert = product.certificate;
    if (cert) {
      var span = document.createElement('span');
      span.className = 'kp-nc-cert';
      span.textContent = String(cert);
      if (product.certificate_url) {
        span.title = 'Ctrl+\u041b\u041a\u041c \u2014 \u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u0442\u044c \u043d\u043e\u043c\u0435\u0440 \u0438 \u043e\u0442\u043a\u0440\u044b\u0442\u044c \u0432 \u0440\u0435\u0435\u0441\u0442\u0440\u0435 \u0424\u0421\u0410';
        span.addEventListener('click', function (e) {
          if (!e.ctrlKey) return;
          e.preventDefault();
          var num = product.certificate_number;
          if (!num) {
            num = String(cert).split('|')[0].trim();
          }
          var copyText = num;
          var clipboardApi = !!(navigator.clipboard && navigator.clipboard.writeText);
          var doCopy = function () {
            if (clipboardApi) {
              navigator.clipboard.writeText(copyText).then(function () {
                log('\u041d\u043e\u043c\u0435\u0440 \u0441\u0435\u0440\u0442\u0438\u0444\u0438\u043a\u0430\u0442\u0430 \u0441\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d: ' + copyText, 'success');
              }).catch(function () {
                if (fallbackCopy(copyText)) {
                  log('\u041d\u043e\u043c\u0435\u0440 \u0441\u0435\u0440\u0442\u0438\u0444\u0438\u043a\u0430\u0442\u0430 \u0441\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d: ' + copyText, 'success');
                } else {
                  log('\u041d\u0435 \u0443\u0434\u0430\u043b\u043e\u0441\u044c \u0441\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u0442\u044c \u043d\u043e\u043c\u0435\u0440 \u0441\u0435\u0440\u0442\u0438\u0444\u0438\u043a\u0430\u0442\u0430', 'error');
                }
              });
            } else {
              if (fallbackCopy(copyText)) {
                log('\u041d\u043e\u043c\u0435\u0440 \u0441\u0435\u0440\u0442\u0438\u0444\u0438\u043a\u0430\u0442\u0430 \u0441\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d: ' + copyText, 'success');
              } else {
                log('\u041d\u0435 \u0443\u0434\u0430\u043b\u043e\u0441\u044c \u0441\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u0442\u044c \u043d\u043e\u043c\u0435\u0440 \u0441\u0435\u0440\u0442\u0438\u0444\u0438\u043a\u0430\u0442\u0430', 'error');
              }
            }
          };
          doCopy();
          var win = window.open(product.certificate_url, '_blank');
          if (win) win.opener = null;
        });
      }
      td.appendChild(span);
    } else {
      td.textContent = '';
    }
    return td;
  }

  function ncGetRowValue(product, colIndex) {
    if (colIndex === 0) return '';
    var field = NC_FIELDS[colIndex - 1];
    if (!field) return '';
    return (product[field] === undefined || product[field] === null) ? '' : String(product[field]);
  }

  function ncMatchesFilter(product) {
    var f = (state.ncFilter || '').toLowerCase();
    if (!f) return true;
    return NC_FIELDS.some(function (field) {
      var v = product[field];
      return v !== undefined && v !== null && String(v).toLowerCase().indexOf(f) !== -1;
    });
  }

  function ncSortRows(rows) {
    if (state.ncSortCol <= 0) return rows.slice();
    var sorted = rows.slice();
    var col = state.ncSortCol;
    var dir = state.ncSortDir;
    sorted.sort(function (a, b) {
      var va = ncGetRowValue(a, col);
      var vb = ncGetRowValue(b, col);
      return va.localeCompare(vb, 'ru', { numeric: true }) * dir;
    });
    return sorted;
  }

  function ncSortClick(colIndex) {
    if (state.ncSortCol === colIndex) {
      state.ncSortDir = -state.ncSortDir;
    } else {
      state.ncSortCol = colIndex;
      state.ncSortDir = 1;
    }
    ncRenderTable();
  }

  function ncRenderTable() {
    var table = document.getElementById('kpTableNc');
    var thead = table ? table.querySelector('thead') : null;
    var tbody = document.getElementById('kpTableNcBody');
    if (!table || !thead || !tbody) return;
    var rows = state.ncResults || [];

    if (ncTransposed()) {
      // Транспонированная таблица: строки = поля, колонки = товары
      var thRow = document.createElement('tr');
      var thNum = document.createElement('th');
      thNum.textContent = '\u2116';
      thRow.appendChild(thNum);
      var thField = document.createElement('th');
      thField.textContent = '\u041f\u043e\u043b\u0435';
      thRow.appendChild(thField);
      rows.forEach(function (product, i) {
        var th = document.createElement('th');
        if (product.url) {
          var a = document.createElement('a');
          a.href = product.url;
          a.target = '_blank';
          a.rel = 'noopener';
          a.textContent = '\u0422\u043e\u0432\u0430\u0440 ' + (i + 1) + (product.article ? ' (' + product.article + ')' : '');
          a.style.color = '#1a73e8';
          a.style.fontWeight = 'bold';
          th.appendChild(a);
        } else {
          th.textContent = '\u0422\u043e\u0432\u0430\u0440 ' + (i + 1);
        }
        thRow.appendChild(th);
      });
      thead.innerHTML = '';
      thead.appendChild(thRow);

      tbody.innerHTML = '';
      NC_FIELDS.forEach(function (field, ri) {
        var tr = document.createElement('tr');
        tr.appendChild(ncPlainCell(ri + 1));
        tr.appendChild(ncPlainCell(NC_COLS[ri]));
        rows.forEach(function (product) {
          if (field === 'article' && product.url) {
            tr.appendChild(ncBuildArticleCell(product));
          } else {
            tr.appendChild(ncPlainCell(product[field]));
          }
        });
        tbody.appendChild(tr);
      });
    } else {
      // Обычная таблица: строки = товары, колонки = поля
      var visibleRows = rows.filter(ncMatchesFilter);
      visibleRows = ncSortRows(visibleRows);

      var thRow2 = document.createElement('tr');
      var numTh = document.createElement('th');
      numTh.textContent = '\u2116';
      numTh.style.cursor = 'default';
      thRow2.appendChild(numTh);
      NC_COLS.forEach(function (h, idx) {
        var th = document.createElement('th');
        th.textContent = h + (state.ncSortCol === idx + 1 ? (state.ncSortDir === 1 ? ' \u2191' : ' \u2193') : '');
        th.style.cursor = 'pointer';
        th.title = '\u0421\u043e\u0440\u0442\u0438\u0440\u043e\u0432\u043a\u0430';
        (function (ci) {
          th.addEventListener('click', function () { ncSortClick(ci); });
        })(idx + 1);
        thRow2.appendChild(th);
      });
      thead.innerHTML = '';
      thead.appendChild(thRow2);

      tbody.innerHTML = '';
      visibleRows.forEach(function (product, i) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-nc-url', product.url || '');
        tr.appendChild(ncPlainCell(i + 1));
        tr.appendChild(ncBuildArticleCell(product));
        NC_FIELDS.slice(1).forEach(function (field) {
          if (field === 'certificate') {
            tr.appendChild(ncBuildCertificateCell(product));
          } else {
            tr.appendChild(ncPlainCell(product[field]));
          }
        });
        tbody.appendChild(tr);
      });
    }
  }

  function ncUpdateFilterVisibility() {
    var wrap = document.getElementById('kpNcFilterWrap');
    var ncVisible = (state.activeSite === 'nationalcatalog' && state.ncResults && state.ncResults.length > 0);
    if (wrap) wrap.hidden = !ncVisible;
  }

  function ncAppendRow(product) {
    state.ncResults.push(product);
    updateKpi('found', state.ncResults.length);
    ncUpdateFilterVisibility();
    ncShowTable();
  }

  function ncParseProduct(url, article) {
    return new Promise(function (resolve, reject) {
      var fd = new FormData();
      fd.append('action', 'nc_product');
      fd.append('url', url);
      fd.append('article', article);
      var xhr = new XMLHttpRequest();
      xhr.open('POST', 'api.php', true);
      xhr.timeout = 120000;
      xhr.onload = function () {
        try { resolve(JSON.parse(xhr.responseText)); }
        catch (e) { reject(e); }
      };
      xhr.onerror = function () { reject(new Error('\u041e\u0448\u0438\u0431\u043a\u0430 \u0441\u0435\u0442\u0438')); };
      xhr.ontimeout = function () { reject(new Error('\u0422\u0430\u0439\u043c\u0430\u0443\u0442')); };
      xhr.send(fd);
    });
  }

  function ncRenderVariantLinks(ocr, article, found) {
    ncNote(ocr, '#1a2b4a', article + ' \u2014 \u043d\u0430\u0439\u0434\u0435\u043d\u043e ' + found.length + ' \u0432\u0430\u0440\u0438\u0430\u043d\u0442\u0430, \u0432\u044b\u0431\u0435\u0440\u0438\u0442\u0435:');
    found.forEach(function (v, idx) {
      var a = document.createElement('a');
      a.className = 'kp-nc-link';
      a.textContent = (idx + 1) + '. ' + v.name + (v.brand ? ' [' + v.brand + ']' : '');
      a.href = 'javascript:void(0)';
      a.addEventListener('click', function () {
        ncParseProduct(v.url, article).then(function (resp) {
          if (resp.ok && resp.product) {
            ncAppendRow(resp.product);
            log('\u041d\u0430\u0446.\u043a\u0430\u0442\u0430\u043b\u043e\u0433: ' + article + ' \u2192 ' + (resp.product.full_name || v.name), 'success');
          } else {
            log('Ошибка парсинга карточки: ' + (resp.error || '\u043d\u0435\u0442'), 'error');
          }
        }).catch(function (err) {
          log('Ошибка: ' + err.message, 'error');
        });
      });
      ncNote(ocr, '#333', a);
    });

    var aAll = document.createElement('a');
    aAll.className = 'kp-nc-link';
    aAll.textContent = '\u0412\u044b\u0432\u0435\u0441\u0442\u0438 \u0432\u0441\u0435 \u0432\u0430\u0440\u0438\u0430\u043d\u0442\u044b (' + found.length + ')';
    aAll.href = 'javascript:void(0)';
    aAll.style.fontWeight = 'bold';
    ncNote(ocr, '#1a73e8', aAll);
    aAll.addEventListener('click', async function () {
      aAll.style.pointerEvents = 'none';
      aAll.style.opacity = '0.6';
      for (var k = 0; k < found.length; k++) {
        try {
          var r = await ncParseProduct(found[k].url, article);
          if (r.ok && r.product) {
            ncAppendRow(r.product);
            log('\u041d\u0430\u0446.\u043a\u0430\u0442\u0430\u043b\u043e\u0433: ' + article + ' \u2192 ' + (r.product.full_name || found[k].name) + ' (' + (k + 1) + '/' + found.length + ')', 'success');
          } else {
            log('\u041e\u0448\u0438\u0431\u043a\u0430 \u0432\u0430\u0440\u0438\u0430\u043d\u0442\u0430 ' + (k + 1) + ': ' + (r.error || '\u043d\u0435\u0442'), 'error');
          }
        } catch (err) {
          log('\u041e\u0448\u0438\u0431\u043a\u0430 \u0432\u0430\u0440\u0438\u0430\u043d\u0442\u0430 ' + (k + 1) + ': ' + err.message, 'error');
        }
      }
      ncNote(ocr, '#2e7d32', article + ' \u2014 \u0432\u044b\u0432\u0435\u0434\u0435\u043d\u044b \u0432\u0441\u0435 \u0432\u0430\u0440\u0438\u0430\u043d\u0442\u044b (' + found.length + ')');
      aAll.style.pointerEvents = 'auto';
      aAll.style.opacity = '1';
    });
  }

  async function startNcParse() {
    if (state.parsing) return;
    var manualEl = document.getElementById('kpManualArticles');
    if (manualEl && manualEl.value.trim()) {
      var arts = manualEl.value.split(/[\n,]+/).map(function (s) { return s.trim(); }).filter(function (s) { return s.length >= 2; });
      var seen = {}; arts = arts.filter(function (a) { var k = a.toUpperCase(); if (seen[k]) return false; seen[k] = true; return true; });
      if (arts.length > 0) state.articles = arts;
    }
    if (state.articles.length === 0) { log('\u041d\u0435\u0442 \u0430\u0440\u0442\u0438\u043a\u0443\u043b\u043e\u0432 \u0434\u043b\u044f \u043f\u0430\u0440\u0441\u0438\u043d\u0433\u0430', 'error'); return; }

    state.parsing = true;
    enableButtons(false);
    setProcessing(true);
    setStage('upload', 'done');
    setStage('read', 'done');
    setStage('parse', 'active');
    log('\u041d\u0430\u0446.\u043a\u0430\u0442\u0430\u043b\u043e\u0433: \u043f\u043e\u0438\u0441\u043a \u043f\u043e ' + state.articles.length + ' \u0430\u0440\u0442\u0438\u043a\u0443\u043b\u0430\u043c...');

    var ocr = document.getElementById('kpOcrPreview');
    var allTotal = 0;

    for (var i = 0; i < state.articles.length; i++) {
      var article = state.articles[i];
      try {
        var resp = await new Promise(function (resolve, reject) {
          var fd = new FormData();
          fd.append('action', 'nc_search');
          fd.append('articles', article);
          var xhr = new XMLHttpRequest();
          xhr.open('POST', 'api.php', true);
          xhr.timeout = 120000;
          xhr.onload = function () { try { resolve(JSON.parse(xhr.responseText)); } catch (e) { reject(e); } };
          xhr.onerror = function () { reject(new Error('\u041e\u0448\u0438\u0431\u043a\u0430 \u0441\u0435\u0442\u0438')); };
          xhr.ontimeout = function () { reject(new Error('\u0422\u0430\u0439\u043c\u0430\u0443\u0442')); };
          xhr.send(fd);
        });

        if (resp && resp.ok) {
          var per = resp.per_article && resp.per_article[0];
          var found = (per && per.found) ? per.found : [];
          if (found.length === 0) {
            ncNote(ocr, '#999', article + ' \u2014 \u043d\u0438\u0447\u0435\u0433\u043e \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d\u043e');
          } else if (found.length === 1) {
            ncNote(ocr, '#1a73e8', article + ' \u2192 \u043d\u0430\u0439\u0434\u0435\u043d 1 \u0432\u0430\u0440\u0438\u0430\u043d\u0442, \u043f\u0430\u0440\u0441\u0438\u043c...');
            var respP = await ncParseProduct(found[0].url, article);
            if (respP.ok && respP.product) {
              ncAppendRow(respP.product);
              allTotal++;
            } else {
              ncNote(ocr, '#d93025', article + ' \u2192 \u043e\u0448\u0438\u0431\u043a\u0430: ' + (respP.error || '\u043d\u0435\u0442'));
            }
          } else {
            ncRenderVariantLinks(ocr, article, found);
          }
        } else {
          ncNote(ocr, '#d93025', article + ' \u2192 \u043e\u0448\u0438\u0431\u043a\u0430: ' + ((resp && resp.error) || '\u043d\u0435\u0442'));
        }
      } catch (e) {
        ncNote(ocr, '#d93025', article + ' \u2192 \u043e\u0448\u0438\u0431\u043a\u0430: ' + e.message);
      }
    }

    state.parsing = false;
    setProcessing(false);
    setStage('parse', 'done');
    setStage('done', 'done');
    updateKpi('lines', state.articles.length);
    updateKpi('found', state.ncResults.length);
    enableButtons(state.articles.length > 0);
    if (state.ncResults.length > 0) log('\u041d\u0430\u0446.\u043a\u0430\u0442\u0430\u043b\u043e\u0433: \u043f\u0430\u0440\u0441\u0438\u043d\u0433 \u0437\u0430\u0432\u0435\u0440\u0448\u0451\u043d (' + state.ncResults.length + ' \u0441\u0442\u0440\u043e\u043a).', 'success');
    else log('\u041d\u0430\u0446.\u043a\u0430\u0442\u0430\u043b\u043e\u0433: \u043d\u0438\u0447\u0435\u0433\u043e \u043d\u0435 \u043f\u043e\u043b\u0443\u0447\u0435\u043d\u043e.', 'error');
  }

  var NC_COLS = ['\u0410\u0440\u0442\u0438\u043a\u0443\u043b', '\u041d\u0430\u0438\u043c\u0435\u043d\u043e\u0432\u0430\u043d\u0438\u0435', '\u0428\u0442\u0440\u0438\u0445\u043a\u043e\u0434', '\u0422\u041c', '\u0413\u0440\u0443\u043f\u043f\u0430 \u0422\u041d\u0412\u042d\u0414', '\u041a\u043e\u0434 \u0422\u041d\u0412\u042d\u0414', '\u041a\u043e\u0434 \u041e\u041a\u041f\u04142', '\u0412\u0438\u0434 \u0442\u043e\u0432\u0430\u0440\u0430', '\u0414\u0421/\u0421\u0421', '\u0421\u0435\u0440\u0442\u0438\u0444\u0438\u043a\u0430\u0442', '\u0426\u0438\u0444\u0440. \u043f\u043e\u0434\u043f\u0438\u0441\u044c'];
  var NC_FIELDS = ['article', 'full_name', 'barcode', 'trademark', 'tnved_group', 'tnved', 'okpd2', 'product_kind', 'ds_ss_attachment', 'certificate', 'digital_signature'];

  function copyNcRows() {
    if (!state.ncResults || state.ncResults.length === 0) { log('\u041d\u0435\u0442 \u0440\u0435\u0437\u0443\u043b\u044c\u0442\u0430\u0442\u043e\u0432', 'error'); return; }
    var lines = [NC_COLS.join('\t')];
    state.ncResults.forEach(function (row) {
      lines.push(NC_FIELDS.map(function (f) { return (row[f] || ''); }).join('\t'));
    });
    var text = lines.join('\n');
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function () { log('\u0421\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d\u043e: ' + state.ncResults.length + ' \u0441\u0442\u0440\u043e\u043a', 'success'); })
        .catch(function () { fallbackCopy(text); });
    } else { fallbackCopy(text); }
  }

  function exportNcExcel() {
    if (!state.ncResults || state.ncResults.length === 0) { log('\u041d\u0435\u0442 \u0440\u0435\u0437\u0443\u043b\u044c\u0442\u0430\u0442\u043e\u0432 \u0434\u043b\u044f \u044d\u043a\u0441\u043f\u043e\u0440\u0442\u0430', 'error'); return; }
    var wsData = [NC_COLS];
    state.ncResults.forEach(function (row) {
      wsData.push(NC_FIELDS.map(function (f) { return (row[f] || ''); }));
    });
    var ws = XLSX.utils.aoa_to_sheet(wsData);
    ws['!cols'] = [{ wch: 15 }, { wch: 45 }, { wch: 15 }, { wch: 12 }, { wch: 12 }, { wch: 12 }, { wch: 12 }, { wch: 30 }, { wch: 8 }, { wch: 40 }];
    var wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, '\u041d\u0430\u0446.\u043a\u0430\u0442\u0430\u043b\u043e\u0433');
    XLSX.writeFile(wb, 'national_catalog.xlsx');
    log('\u0424\u0430\u0439\u043b \u0441\u043e\u0445\u0440\u0430\u043d\u0451\u043d: national_catalog.xlsx', 'success');
  }

  function showParseResults(results) {
    var tbody = document.getElementById('kpTableBody');
    var table = document.getElementById('kpTable');
    var empty = document.getElementById('kpEmpty');
    if (!tbody) return;
    state.parseResults = results;
    if (table) table.hidden = false;
    if (empty) empty.hidden = true;
    var gwTable = document.getElementById('kpTableGw');
    if (gwTable) gwTable.hidden = true;
    var gwToolbar = document.getElementById('kpGwToolbar');
    if (gwToolbar) gwToolbar.hidden = true;
    tbody.innerHTML = '';
    results.forEach(function (row, i) {
      var tr = document.createElement('tr');
      var tdNum = document.createElement('td');
      tdNum.textContent = i + 1;
      tr.appendChild(tdNum);
      var tdArt = document.createElement('td');
      tdArt.style.fontWeight = 'bold';
      tdArt.style.color = '#1a73e8';
      tdArt.textContent = row.article || '';
      tr.appendChild(tdArt);
      var tdBrand = document.createElement('td');
      tdBrand.textContent = row.brand || '';
      tr.appendChild(tdBrand);
      var tdName = document.createElement('td');
      tdName.textContent = row.name || '';
      tdName.style.fontSize = '0.85em';
      tdName.style.color = '#666';
      tr.appendChild(tdName);
      var tdOemArt = document.createElement('td');
      tdOemArt.style.fontWeight = '600';
      tdOemArt.textContent = row.oem_article || '';
      tr.appendChild(tdOemArt);
      var tdOemBrand = document.createElement('td');
      tdOemBrand.textContent = row.oem_brand || '';
      tr.appendChild(tdOemBrand);
      tbody.appendChild(tr);
    });
    updateKpi('lines', results.length);
  }

  /* === Copy / Download === */

  function copyToClipboard() {
    if (!state.parseResults || state.parseResults.length === 0) { log('\u041d\u0435\u0442 \u0440\u0435\u0437\u0443\u043b\u044c\u0442\u0430\u0442\u043e\u0432', 'error'); return; }
    var lines = ['\u0410\u0440\u0442\u0438\u043a\u0443\u043b\t\u0411\u0440\u0435\u043d\u0434\t\u041d\u0430\u0438\u043c\u0435\u043d\u043e\u0432\u0430\u043d\u0438\u0435\t\u0410\u0440\u0442\u0438\u043a\u0443\u043b \u0430\u043d\u0430\u043b\u043e\u0433\u0430\t\u0411\u0440\u0435\u043d\u0434 \u0430\u043d\u0430\u043b\u043e\u0433\u0430'];
    state.parseResults.forEach(function (row) {
      lines.push((row.article || '') + '\t' + (row.brand || '') + '\t' + (row.name || '') + '\t' + (row.oem_article || '') + '\t' + (row.oem_brand || ''));
    });
    var text = lines.join('\n');
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function () {
        log('\u0421\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d\u043e: ' + state.parseResults.length + ' \u0441\u0442\u0440\u043e\u043a', 'success');
      }).catch(function () { fallbackCopy(text); });
    } else {
      fallbackCopy(text);
    }
  }

  function fallbackCopy(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.top = '-1000px';
    ta.style.left = '-1000px';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    var ok = false;
    try {
      ta.focus();
      ta.select();
      ok = document.execCommand('copy');
    } catch (e) { ok = false; }
    document.body.removeChild(ta);
    return ok;
  }

  function fallbackCopyMonitoring(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); log('\u0426\u0435\u043d\u044b \u0441\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d\u044b \u0432 \u0431\u0443\u0444\u0435\u0440 \u043e\u0431\u043c\u0435\u043d\u0430 (' + state.monitoringData.length + ' \u0441\u0442\u0440\u043e\u043a)', 'success'); }
    catch (e) { log('\u041d\u0435 \u0443\u0434\u0430\u043b\u043e\u0441\u044c \u0441\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u0442\u044c', 'error'); }
    document.body.removeChild(ta);
  }

  function downloadExcel() {
    if (!state.parseResults || state.parseResults.length === 0) { log('\u041d\u0435\u0442 \u0440\u0435\u0437\u0443\u043b\u044c\u0442\u0430\u0442\u043e\u0432 \u0434\u043b\u044f \u044d\u043a\u0441\u043f\u043e\u0440\u0442\u0430', 'error'); return; }
    var wsData = [['\u0410\u0440\u0442\u0438\u043a\u0443\u043b', '\u0411\u0440\u0435\u043d\u0434', '\u041d\u0430\u0438\u043c\u0435\u043d\u043e\u0432\u0430\u043d\u0438\u0435', '\u0410\u0440\u0442\u0438\u043a\u0443\u043b \u0430\u043d\u0430\u043b\u043e\u0433\u0430', '\u0411\u0440\u0435\u043d\u0434 \u0430\u043d\u0430\u043b\u043e\u0433\u0430']];
    state.parseResults.forEach(function (row) {
      wsData.push([row.article || '', row.brand || '', row.name || '', row.oem_article || '', row.oem_brand || '']);
    });
    var ws = XLSX.utils.aoa_to_sheet(wsData);
    ws['!cols'] = [{ wch: 20 }, { wch: 15 }, { wch: 40 }, { wch: 20 }, { wch: 15 }];
    var wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, '\u0410\u043d\u0430\u043b\u043e\u0433\u0438');
    var fileName = 'parsed_analogs.xlsx';
    if (state.file && state.file.name) {
      fileName = state.file.name.replace(/\.[^.]+$/, '') + '_parsed.xlsx';
    }
    XLSX.writeFile(wb, fileName);
    log('\u0424\u0430\u0439\u043b \u0441\u043e\u0445\u0440\u0430\u043d\u0451\u043d: ' + fileName, 'success');
  }

  function convertPdfToCsv(file) {
    setStage('upload', 'done');
    setStage('read', 'active');
    state.pdfEtaStart = null;
    state.pdfEtaProcessed = 0;
    log('\u041e\u0442\u043f\u0440\u0430\u0432\u043a\u0430 PDF \u043d\u0430 \u043a\u043e\u043d\u0432\u0435\u0440\u0442\u0430\u0446\u0438\u044e: ' + file.name);
    var fd = new FormData();
    fd.append('action', 'pdf_convert');
    fd.append('file', file);
    var xhr = new XMLHttpRequest();
    xhr.open('POST', 'api.php', true);
    xhr.timeout = 300000;
    xhr.onload = function () {
      try {
        var resp = JSON.parse(xhr.responseText);
        if (!resp.ok) {
          setStage('read', 'error');
          setProcessing(false);
          log('\u041e\u0448\u0438\u0431\u043a\u0430 \u043a\u043e\u043d\u0432\u0435\u0440\u0442\u0430\u0446\u0438\u0438 PDF: ' + (resp.error || '\u043d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445'), 'error');
          return;
        }
        showPdfProgress('0%', 0, 0);
        pollPdfStatus(resp.job_id, resp.filename);
      } catch (e) {
        setStage('read', 'error');
        setProcessing(false);
        log('\u041e\u0448\u0438\u0431\u043a\u0430 \u043e\u0431\u0440\u0430\u0431\u043e\u0442\u043a\u0438 PDF: ' + e.message, 'error');
      }
    };
    xhr.onerror = function () { setProcessing(false); setStage('read', 'error'); log('\u041e\u0448\u0438\u0431\u043a\u0430 \u0441\u0435\u0442\u0438', 'error'); };
    xhr.ontimeout = function () { setProcessing(false); hidePdfProgress(); log('\u0422\u0430\u0439\u043c\u0430\u0443\u0442 \u043a\u043e\u043d\u0432\u0435\u0440\u0442\u0430\u0446\u0438\u0438 PDF', 'error'); };
    xhr.send(fd);
  }

  function pollPdfStatus(jobId, filename) {
    var fd = new FormData();
    fd.append('action', 'pdf_convert_status');
    fd.append('job_id', jobId);
    var xhr = new XMLHttpRequest();
    xhr.open('POST', 'api.php', true);
    xhr.timeout = 300000;
    xhr.onload = function () {
      try {
        var resp = JSON.parse(xhr.responseText);
        if (!resp.ok) { finishPdfFail(resp.error || '\u043d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445'); return; }
        if (resp.status === 'working' || resp.status === 'starting') {
          var pct = resp.total ? Math.round(resp.processed / resp.total * 100) : 0;
          showPdfProgress(pct + '%', resp.processed, resp.total);
          setTimeout(function () { pollPdfStatus(jobId, filename); }, 1500);
        } else if (resp.status === 'timeout') {
          finishPdfFail('\u043f\u0440\u0435\u0432\u044b\u0448\u0435\u043d\u043e \u0432\u0440\u0435\u043c\u044f \u043e\u0436\u0438\u0434\u0430\u043d\u0438\u044f (300\u0441)');
        } else if (resp.status === 'done') {
          hidePdfProgress();
          setStage('read', 'done');
          setStage('parse', 'done');
          setStage('done', 'done');
          setProcessing(false);
          state.masumaProduct = null;
          state.masumaApplicability = [];
          var applicEl = document.getElementById('kpMasumaApplicability');
          if (applicEl) { applicEl.innerHTML = ''; applicEl.hidden = true; }
          renderPdfCsvResult(resp);
          enableButtons(true);
          log('\u041a\u043e\u043d\u0432\u0435\u0440\u0442\u0430\u0446\u0438\u044f \u0433\u043e\u0442\u043e\u0432\u0430: \u0440\u0430\u0441\u043f\u043e\u0437\u043d\u0430\u043d\u043e ' + resp.decoded + ' \u0438\u0437 ' + resp.total + '.', 'success');
        }
      } catch (e) {
        finishPdfFail(e.message);
      }
    };
    xhr.onerror = function () { finishPdfFail('\u043e\u0448\u0438\u0431\u043a\u0430 \u0441\u0435\u0442\u0438'); };
    xhr.ontimeout = function () { finishPdfFail('\u0442\u0430\u0439\u043c\u0430\u0443\u0442 \u043e\u043f\u0440\u043e\u0441\u0430 \u0441\u0442\u0430\u0442\u0443\u0441\u0430'); };
    xhr.send(fd);
  }

  function showPdfProgress(pct, processed, total) {
    var el = document.getElementById('kpPdfProgress');
    if (el) el.hidden = false;
    var txt = document.getElementById('kpPdfProgressText');
    if (txt) {
      txt.textContent = total ? ('\u041e\u0431\u0440\u0430\u0431\u043e\u0442\u043a\u0430\u2026 ' + processed + ' / ' + total) : '\u041e\u0431\u0440\u0430\u0431\u043e\u0442\u043a\u0430\u2026';
    }
    var bar = document.getElementById('kpPdfProgressBar');
    if (bar) { bar.style.width = pct; }
    var etaEl = document.getElementById('kpPdfProgressEta');
    if (etaEl && total > 0 && processed > 0) {
      if (!state.pdfEtaStart && processed >= 50) {
        state.pdfEtaStart = Date.now();
        state.pdfEtaProcessed = processed;
      }
      if (state.pdfEtaStart && processed >= 50) {
        var elapsedMs = Date.now() - state.pdfEtaStart;
        var itemsSinceStart = processed - state.pdfEtaProcessed;
        var remaining = total - processed;
        if (itemsSinceStart > 0 && elapsedMs > 2000) {
          var speedMs = elapsedMs / itemsSinceStart;
          var etaSec = Math.max(0, Math.round(speedMs * remaining / 1000));
          var h = Math.floor(etaSec / 3600);
          var m = Math.floor((etaSec % 3600) / 60);
          var s = etaSec % 60;
          var parts = [];
          if (h > 0) parts.push(h + '\u0447');
          if (m > 0) parts.push(m + '\u043c');
          parts.push(s + '\u0441');
          etaEl.textContent = '\u041e\u0441\u0442\u0430\u043b\u043e\u0441\u044c \u043e\u043a\u043e\u043b\u043e ~' + parts.join(' ');
          etaEl.hidden = false;
        }
      } else {
        etaEl.textContent = '\u041f\u043e\u0434\u0441\u0447\u0438\u0442\u044b\u0432\u0430\u044e \u0441\u043a\u043e\u0440\u043e\u0441\u0442\u044c\u2026';
        etaEl.hidden = false;
      }
    }
  }

  function hidePdfProgress() {
    var el = document.getElementById('kpPdfProgress');
    if (el) el.hidden = true;
    state.pdfEtaStart = null;
    state.pdfEtaProcessed = 0;
  }

  function finishPdfFail(msg) {
    hidePdfProgress();
    setStage('read', 'error');
    setProcessing(false);
    log('\u041e\u0448\u0438\u0431\u043a\u0430 \u043a\u043e\u043d\u0432\u0435\u0440\u0442\u0430\u0446\u0438\u0438 PDF: ' + msg, 'error');
  }

  function renderPdfCsvResult(resp) {
    var summary = document.getElementById('kpPdfSummary');
    if (summary) {
      summary.hidden = false;
      summary.innerHTML = '';
      var head = document.createElement('strong');
      head.textContent = '\u0420\u0430\u0441\u043f\u043e\u0437\u043d\u0430\u043d\u043e ' + resp.decoded + ' \u0438\u0437 ' + resp.total;
      summary.appendChild(head);
      var saveBtn = document.createElement('button');
      saveBtn.type = 'button';
      saveBtn.className = 'kp-btn kp-btn--secondary';
      saveBtn.textContent = '\u0421\u043a\u0430\u0447\u0430\u0442\u044c ' + resp.filename;
      saveBtn.style.marginTop = '8px';
      saveBtn.addEventListener('click', function () { downloadPdfCsv(resp.download, resp.filename); });
      summary.appendChild(saveBtn);
    }
    var empty = document.getElementById('kpEmpty');
    if (empty) empty.hidden = true;
    var wrap = document.getElementById('kpTable');
    if (wrap) {
      var existing = wrap.parentNode.querySelector('.kp-pdf-table-note');
      if (existing) existing.remove();
      var note = document.createElement('p');
      note.className = 'kp-pdf-table-note';
      note.textContent = '\u0421\u043f\u0438\u0441\u043e\u043a \u0437\u043d\u0430\u0447\u0435\u043d\u0438\u0439 \u0441\u043e\u0445\u0440\u0430\u043d\u0451\u043d \u0432 CSV \u2014 \u0441\u043a\u0430\u0447\u0430\u0439\u0442\u0435 \u0444\u0430\u0439\u043b \u0432\u044b\u0448\u0435.';
      wrap.parentNode.appendChild(note);
    }
    state.parseResults = [];
  }

  function downloadPdfCsv(url, filename) {
    var a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    log('\u0417\u0430\u043f\u0443\u0449\u0435\u043d\u043e \u0441\u043a\u0430\u0447\u0438\u0432\u0430\u043d\u0438\u0435: ' + filename, 'success');
  }

  function saveMonitoringExcel() {
    if (state.monitoringData.length === 0) { log('\u041d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445 \u0434\u043b\u044f \u0441\u043e\u0445\u0440\u0430\u043d\u0435\u043d\u0438\u044f', 'error'); return; }
    var cols = [
      '\u041d\u0430\u0438\u043c\u0435\u043d\u043e\u0432\u0430\u043d\u0438\u0435 \u0442\u043e\u0432\u0430\u0440\u0430',
      '\u0410\u0440\u0442\u0438\u043a\u0443\u043b',
      '\u0411\u0440\u0435\u043d\u0434',
      '\u041a\u0410\u041c\u0410\u0417 \u0426\u0415\u041d\u0422\u0420 \u041e\u043f\u0442',
      '\u041a\u0410\u041c\u0410\u0417 \u0426\u0415\u041d\u0422\u0420 \u0420\u043e\u0437\u043d',
      '',
      '\u0426\u0435\u043d\u044b \u0432 \u0414\u041d\u0420 \u041e\u043f\u0442',
      '\u0426\u0435\u043d\u044b \u0432 \u0414\u041d\u0420 \u0420\u043e\u0437\u043d',
      '',
      '\u0426\u0435\u043d\u044b \u0432 \u0420\u0424 \u041e\u043f\u0442',
      '\u0426\u0435\u043d\u044b \u0432 \u0420\u0424 \u0420\u043e\u0437\u043d',
      ''
    ];
    var wsData = [cols];
    state.monitoringData.forEach(function (item) {
      wsData.push([
        item.name    || '',
        item.article || '',
        item.brand   || '',
        item.kamazOpt  || '0',
        item.kamazRozn || '0',
        '',
        item.dnrOpt  || '0',
        item.dnrRozn || '0',
        '',
        item.rfOpt  || '0',
        item.rfRozn || '0',
        ''
      ]);
    });
    var ws = XLSX.utils.aoa_to_sheet(wsData);
    ws['!cols'] = [{ wch: 40 }, { wch: 18 }, { wch: 14 }, { wch: 14 }, { wch: 14 }, { wch: 2 }, { wch: 14 }, { wch: 14 }, { wch: 2 }, { wch: 14 }, { wch: 14 }, { wch: 2 }];
    var wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, '\u041c\u043e\u043d\u0438\u0442\u043e\u0440\u0438\u043d\u0433');
    var fileName = 'monitoring_prices.xlsx';
    if (state.file && state.file.name) {
      fileName = state.file.name.replace(/\.[^.]+$/, '') + '_prices.xlsx';
    }
    XLSX.writeFile(wb, fileName);
    log('\u0424\u0430\u0439\u043b \u0441\u043e\u0445\u0440\u0430\u043d\u0451\u043d: ' + fileName, 'success');
  }

  function copyMonitoringPrices() {
    if (state.monitoringData.length === 0) { log('\u041d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445 \u0434\u043b\u044f \u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d\u0438\u044f', 'error'); return; }
    log('\u041a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d\u0438\u0435 \u0446\u0435\u043d \u0432 \u0431\u0443\u0444\u0435\u0440 \u043e\u0431\u043c\u0435\u043d\u0430...');
    var lines = [];
    state.monitoringData.forEach(function (item) {
      var row = [
        item.kamazOpt  || '0',
        item.kamazRozn || '0',
        '',
        item.dnrOpt    || '0',
        item.dnrRozn   || '0',
        '',
        item.rfOpt     || '0',
        item.rfRozn    || '0'
      ];
      lines.push(row.join('\t'));
    });
    var text = lines.join('\n');
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function () {
        log('\u0426\u0435\u043d\u044b \u0441\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d\u044b \u0432 \u0431\u0443\u0444\u0435\u0440 \u043e\u0431\u043c\u0435\u043d\u0430 (' + state.monitoringData.length + ' \u0441\u0442\u0440\u043e\u043a)', 'success');
      }).catch(function () { fallbackCopyMonitoring(text); });
    } else {
      fallbackCopyMonitoring(text);
    }
  }

  /* === Reset === */

  function resetState() {
    state.file = null;
    state.workbook = null;
    state.headers = [];
    state.rows = [];
    state.articles = [];
    state.parseResults = [];
    state.monitoringData = [];
    state.htmlContent = null;
    state.masumaProduct = null;
    state.masumaApplicability = [];
    state.ugaResults = {};
    state.dnrResults = {};
    state.detectedArticleCol = -1;
    state.detectedBrandCol = -1;
    state.detectedNameCol = -1;
    state.detectedQtyCol = -1;
    state.detectedPriceCol = -1;
    state.detectedDirectionCol = -1;
    state.detectedKamazOptCol = -1;
    state.detectedKamazRoznCol = -1;
    state.detectedDnrOptCol = -1;
    state.detectedDnrRoznCol = -1;
    state.detectedRfOptCol = -1;
    state.detectedRfRoznCol = -1;
    state.detectedNotesCol = -1;
    state.ncResults = [];
    state.ncFilter = '';
    state.ncSortCol = -1;
    state.ncSortDir = 1;
    state.parsing = false;
    state.showAll = true;
    var showAllCb = document.getElementById('kpShowAll');
    if (showAllCb) showAllCb.checked = true;
    var ncFilterInput = document.getElementById('kpNcFilter');
    if (ncFilterInput) ncFilterInput.value = '';
    ncUpdateFilterVisibility();

    var tMon = document.getElementById('kpTableMonitoring');
    var tParse = document.getElementById('kpTable');
    var tbMon = document.getElementById('kpTableMonitoringBody');
    var tbParse = document.getElementById('kpTableBody');
    var empty = document.getElementById('kpEmpty');
    var meta = document.getElementById('kpFileMeta');
    var ocr = document.getElementById('kpOcrPreview');
    var logEl = document.getElementById('kpLog');
    var fileInput = document.getElementById('kpFileInput');

    if (tMon) tMon.hidden = true;
    if (tParse) tParse.hidden = true;
    if (tbMon) tbMon.innerHTML = '';
    if (tbParse) tbParse.innerHTML = '';
    var tNc = document.getElementById('kpTableNc');
    var tbNc = document.getElementById('kpTableNcBody');
    var ncToolbar = document.getElementById('kpNcToolbar');
    if (tNc) tNc.hidden = true;
    if (tbNc) tbNc.innerHTML = '';
    if (ncToolbar) ncToolbar.hidden = true;
    var applicEl = document.getElementById('kpMasumaApplicability');
    if (applicEl) { applicEl.innerHTML = ''; applicEl.hidden = true; }
    if (empty) empty.hidden = false;
    var manualInput = document.getElementById('kpManualInput');
    var manualArticles = document.getElementById('kpManualArticles');
    if (manualInput) manualInput.hidden = false;
    if (manualArticles) manualArticles.value = '';
    if (meta) { meta.hidden = true; meta.textContent = ''; }
    if (ocr) ocr.textContent = '\u0417\u0430\u0433\u0440\u0443\u0437\u0438\u0442\u0435 Excel-\u0444\u0430\u0439\u043b \u0434\u043b\u044f \u043e\u0442\u043e\u0431\u0440\u0430\u0436\u0435\u043d\u0438\u044f \u0441\u043e\u0434\u0435\u0440\u0436\u0438\u043c\u043e\u0433\u043e.';
    if (logEl) logEl.innerHTML = '';
    if (fileInput) fileInput.value = '';
    document.querySelectorAll('#kpPipeline .kp-stage').forEach(function (el) {
      el.classList.remove('is-active', 'is-done', 'is-error');
    });
    updateKpi('lines', '\u2014');
    updateKpi('found', '\u2014');
    enableButtons(false);
  }

  /* === Init === */

  function initParserSelector() {
    document.querySelectorAll('.kp-kpi--parser').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var site = btn.getAttribute('data-site');
        if (site) {
          setActiveSite(site);
          log('\u0412\u044b\u0431\u0440\u0430\u043d \u043f\u0430\u0440\u0441\u0435\u0440: ' + site.toUpperCase());
          if (state.articles.length > 0) enableButtons(true);
          else if (state.rows.length === 0 && state.mode === MODE_PARSING) {
            var manualEl = document.getElementById('kpManualArticles');
            if (manualEl && manualEl.value.trim()) {
              state.articles = manualEl.value.split(/[\n,]+/).map(function(s){ return s.trim(); }).filter(function(s){ return s.length >= 2; });
              var seenArt = {}; state.articles = state.articles.filter(function(a){ var k=a.toUpperCase(); if(seenArt[k])return false; seenArt[k]=true; return true; });
              if (state.articles.length > 0) {
                updateKpi('lines', state.articles.length);
                enableButtons(true);
              }
            }
          }
        }
      });
    });
  }

  function initDropzone() {
    var dz = document.getElementById('kpDropzone');
    var fi = document.getElementById('kpFileInput');
    var btn = document.getElementById('kpPickBtn');
    if (!dz || !fi) return;
    if (btn) btn.addEventListener('click', function (e) { e.stopPropagation(); fi.click(); });
    dz.addEventListener('click', function () { fi.click(); });
    fi.addEventListener('change', function () { if (fi.files && fi.files[0]) processFile(fi.files[0]); });
    dz.addEventListener('dragover', function (e) { e.preventDefault(); e.stopPropagation(); dz.classList.add('is-dragover'); });
    dz.addEventListener('dragleave', function (e) { e.preventDefault(); e.stopPropagation(); dz.classList.remove('is-dragover'); });
    dz.addEventListener('drop', function (e) {
      e.preventDefault();
      e.stopPropagation();
      dz.classList.remove('is-dragover');
      var files = e.dataTransfer.files;
      if (files && files[0]) processFile(files[0]);
    });
  }

  function initButtons() {
    var resetBtn = document.getElementById('kpBtnReset');
    if (resetBtn) resetBtn.addEventListener('click', function () { resetState(); log('\u0421\u043e\u0441\u0442\u043e\u044f\u043d\u0438\u0435 \u0441\u0431\u0440\u043e\u0448\u0435\u043d\u043e.'); });
    var resetParsingBtn = document.getElementById('kpBtnResetParsing');
    if (resetParsingBtn) resetParsingBtn.addEventListener('click', function () { resetState(); log('\u0421\u043e\u0441\u0442\u043e\u044f\u043d\u0438\u0435 \u0441\u0431\u0440\u043e\u0448\u0435\u043d\u043e.'); });
    var parseBtn = document.getElementById('kpBtnParse');
    if (parseBtn) parseBtn.addEventListener('click', function () { startParse(); });
    var parseFullBtn = document.getElementById('kpBtnParseFull');
    if (parseFullBtn) parseFullBtn.addEventListener('click', function () { startFullParse(); });
    var reparseBtn = document.getElementById('kpBtnReparse');
    if (reparseBtn) {
      reparseBtn.addEventListener('click', function () {
        if (state.rows.length > 0) {
          state.articles = extractArticles();
          renderParsingTable();
          renderPreview();
          updateKpi('lines', state.articles.length);
          updateKpi('found', state.articles.length);
          enableButtons(state.articles.length > 0);
          log('\u041f\u043e\u0432\u0442\u043e\u0440\u043d\u044b\u0439 \u0440\u0430\u0437\u0431\u043e\u0440: ' + state.articles.length + ' \u0430\u0440\u0442\u0438\u043a\u0443\u043b\u043e\u0432', 'success');
        } else {
          var manualEl = document.getElementById('kpManualArticles');
          if (manualEl && manualEl.value.trim()) {
            state.articles = manualEl.value.split(/[\n,]+/).map(function(s){ return s.trim(); }).filter(function(s){ return s.length >= 2; });
            var seenArt = {}; state.articles = state.articles.filter(function(a){ var k=a.toUpperCase(); if(seenArt[k])return false; seenArt[k]=true; return true; });
            renderParsingTable();
            renderPreview();
            updateKpi('lines', state.articles.length);
            enableButtons(state.articles.length > 0);
            log('\u041f\u043e\u0432\u0442\u043e\u0440\u043d\u044b\u0439 \u0440\u0430\u0437\u0431\u043e\u0440: ' + state.articles.length + ' \u0430\u0440\u0442\u0438\u043a\u0443\u043b\u043e\u0432', 'success');
          } else {
            log('\u041d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445', 'error');
          }
        }
      });
    }
    var copyBtn = document.getElementById('kpBtnCopy');
    if (copyBtn) copyBtn.addEventListener('click', function () { copyToClipboard(); });
    var excelBtn = document.getElementById('kpBtnExcel');
    if (excelBtn) excelBtn.addEventListener('click', function () { downloadExcel(); });

    var ncExcelBtn = document.getElementById('kpNcExcel');
    if (ncExcelBtn) ncExcelBtn.addEventListener('click', function () { exportNcExcel(); });
    var ncCopyBtn = document.getElementById('kpNcCopy');
    if (ncCopyBtn) ncCopyBtn.addEventListener('click', function () { copyNcRows(); });

    var ncFilterInput = document.getElementById('kpNcFilter');
    if (ncFilterInput) {
      ncFilterInput.value = state.ncFilter || '';
      ncFilterInput.addEventListener('input', function () {
        state.ncFilter = ncFilterInput.value;
        ncRenderTable();
      });
    }

    var monBtns = document.querySelectorAll('#kpActionsMonitoring .kp-btn[id^="kpBtnMon"]');
    monBtns.forEach(function (btn) {
      if (btn.id === 'kpBtnMon1') {
        btn.addEventListener('click', function () { setPricesDnr(); });
      } else if (btn.id === 'kpBtnMon2') {
        btn.addEventListener('click', function () { setPricesDnrRozn(); });
      } else if (btn.id === 'kpBtnMon4') {
        btn.title = '\u041a\u043b\u0438\u043a \u2014 \u0441\u043e\u0445\u0440\u0430\u043d\u0438\u0442\u044c \u0444\u0430\u0439\u043b (.xlsx)\nCtrl+\u041f\u041a\u041c \u2014 \u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u0442\u044c \u0446\u0435\u043d\u044b \u0432 \u0431\u0443\u0444\u0435\u0440 \u043e\u0431\u043c\u0435\u043d\u0430';
        btn.addEventListener('mousedown', function (e) {
          if (e.button === 2 && e.ctrlKey) {
            e.preventDefault();
            copyMonitoringPrices();
          }
        });
        btn.addEventListener('click', function (e) { if (!e.ctrlKey) saveMonitoringExcel(); });
      } else {
        btn.addEventListener('click', function () {
          log('\u041d\u0430\u0436\u0430\u0442\u0430 \u043a\u043d\u043e\u043f\u043a\u0430: ' + btn.textContent);
        });
      }
    });

    var setPricesBtn = document.getElementById('kpBtnSetPrices');
    if (setPricesBtn) {
      setPricesBtn.addEventListener('click', function () { setPricesKamaz(); });
    }
  }

  /* === ABCP: Проставить цены КАМАЗ === */

  function appendOcrLine(text, cls) {
    var el = document.getElementById('kpOcrPreview');
    if (!el) return;
    if (el.textContent === '\u0417\u0430\u0433\u0440\u0443\u0437\u0438\u0442\u0435 Excel-\u0444\u0430\u0439\u043b \u0434\u043b\u044f \u043e\u0442\u043e\u0431\u0440\u0430\u0436\u0435\u043d\u0438\u044f \u0441\u043e\u0434\u0435\u0440\u0436\u0438\u043c\u043e\u0433\u043e.') {
      el.textContent = '';
    }
    var span = document.createElement('div');
    span.textContent = text;
    if (cls) span.style.color = cls;
    el.appendChild(span);
    el.scrollTop = el.scrollHeight;
  }

  function clearOcrPreview() {
    var el = document.getElementById('kpOcrPreview');
    if (el) el.textContent = '';
  }

  function setPricesKamaz() {
    if (state.monitoringData.length === 0) {
      log('\u041d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445 \u0434\u043b\u044f \u0437\u0430\u043f\u0440\u043e\u0441\u0430 \u0446\u0435\u043d', 'error');
      return;
    }

    var items = [];
    state.monitoringData.forEach(function (item, i) {
      if (item.article) {
        items.push({ index: i, article: item.article, brand: item.brand });
      }
    });

    if (items.length === 0) {
      log('\u041d\u0435\u0442 \u043f\u043e\u0437\u0438\u0446\u0438\u0439 \u0441 \u0437\u0430\u043f\u043e\u043b\u043d\u0435\u043d\u043d\u044b\u043c \u0430\u0440\u0442\u0438\u043a\u0443\u043b\u043e\u043c', 'error');
      return;
    }

    var btn = document.getElementById('kpBtnSetPrices');
    if (btn) btn.disabled = true;
    setProcessing(true);
    clearOcrPreview();

    var cur = 0;
    var filled = 0;

    function processNext() {
      if (cur >= items.length) {
        setProcessing(false);
        if (btn) btn.disabled = false;
        appendOcrLine('\u0413\u043e\u0442\u043e\u0432\u043e! \u041f\u0440\u043e\u0441\u0442\u0430\u0432\u043b\u0435\u043d\u043e: ' + filled + ' \u0438\u0437 ' + items.length, '#1a73e8');
        return;
      }

      var item = items[cur];
      cur++;

      var fd = new FormData();
      fd.append('action', 'abcp_prices');
      fd.append('items', JSON.stringify([item]));

      var xhr = new XMLHttpRequest();
      xhr.open('POST', 'api.php', true);
      xhr.timeout = 30000;

      xhr.onload = function () {
        var it = state.monitoringData[item.index];
        var oldOpt  = it.kamazOpt;
        var oldRozn = it.kamazRozn;

        if (xhr.status === 200) {
          try {
            var resp = JSON.parse(xhr.responseText);
            if (resp.ok && resp.results && resp.results[0]) {
              var r = resp.results[0];
              if (r.found) {
                it.kamazOpt  = String(r.priceOpt);
                it.kamazRozn = String(r.priceRozn);
              } else {
                it.kamazOpt  = '0';
                it.kamazRozn = '0';
              }

              it.devDnrOpt  = calcDeviation(it.kamazOpt,  it.dnrOpt);
              it.devDnrRozn = calcDeviation(it.kamazRozn, it.dnrRozn);
              it.devRfOpt   = calcDeviation(it.kamazOpt,  it.rfOpt);
              it.devRfRozn  = calcDeviation(it.kamazRozn, it.rfRozn);

              var optOld = oldOpt !== '0' && oldOpt !== String(r.priceOpt) ? ' (' + oldOpt + ')' : '';
              var roznOld = oldRozn !== '0' && oldRozn !== String(r.priceRozn) ? ' (' + oldRozn + ')' : '';
              var note = '#' + (item.index + 1) + ';' + r.article + ';' +
                ' \u043e\u043f\u0442. - ' + it.kamazOpt + optOld + ';' +
                ' \u0440\u043e\u0437\u043d. - ' + it.kamazRozn + roznOld;
              appendOcrLine(note, r.found ? '' : '#c5221f');

              filled++;

              updateMonitoringRow(item.index);
              highlightPriceCell(item.index, 'kamazOpt',  it.kamazOpt,  oldOpt);
              highlightPriceCell(item.index, 'kamazRozn', it.kamazRozn, oldRozn);
            }
          } catch (e) { /* ignore parse error for single item */ }
        }

        setTimeout(processNext, 200);
      };

      xhr.onerror = function () { setTimeout(processNext, 200); };
      xhr.ontimeout = function () { setTimeout(processNext, 200); };
      xhr.send(fd);
    }

    processNext();
  }

  /* === Парсер ugaautopart.ru: Проставить цены ДНР Опт === */

  function setPricesDnr() {
    if (state.monitoringData.length === 0) {
      log('\u041d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445 \u0434\u043b\u044f \u0437\u0430\u043f\u0440\u043e\u0441\u0430 \u0446\u0435\u043d', 'error');
      return;
    }

    var items = [];
    state.monitoringData.forEach(function (item, i) {
      if (item.article) {
        items.push({ index: i, article: item.article, brand: item.brand });
      }
    });

    if (items.length === 0) {
      log('\u041d\u0435\u0442 \u043f\u043e\u0437\u0438\u0446\u0438\u0439 \u0441 \u0437\u0430\u043f\u043e\u043b\u043d\u0435\u043d\u043d\u044b\u043c \u0430\u0440\u0442\u0438\u043a\u0443\u043b\u043e\u043c', 'error');
      return;
    }

    var btn = document.getElementById('kpBtnMon1');
    if (btn) btn.disabled = true;
    setProcessing(true);
    clearOcrPreview();
    state.ugaResults = {};

    var cur = 0;
    var filled = 0;

    function processNext() {
      if (cur >= items.length) {
        setProcessing(false);
        if (btn) btn.disabled = false;
        appendOcrLine('\u0413\u043e\u0442\u043e\u0432\u043e! \u041f\u0440\u043e\u0441\u0442\u0430\u0432\u043b\u0435\u043d\u043e: ' + filled + ' \u0438\u0437 ' + items.length, '#1a73e8');
        log('\u0426\u0435\u043d\u044b \u0414\u041d\u0420 \u041e\u043f\u0442 \u043f\u0440\u043e\u0441\u0442\u0430\u0432\u043b\u0435\u043d\u044b: ' + filled + ' \u0438\u0437 ' + items.length, 'success');
        return;
      }

      var item = items[cur];
      cur++;

      var fd = new FormData();
      fd.append('action', 'uga_prices');
      fd.append('items', JSON.stringify([item]));

      var xhr = new XMLHttpRequest();
      xhr.open('POST', 'api.php', true);
      xhr.timeout = 90000;

      xhr.onload = function () {
        var it = state.monitoringData[item.index];
        var oldOpt = it.dnrOpt;

        if (xhr.status === 200) {
          try {
            var resp = JSON.parse(xhr.responseText);
            if (resp.ok && resp.results && resp.results[0]) {
              var r = resp.results[0];
              state.ugaResults[item.index] = r.items || [];

              if (r.found) {
                it.dnrOpt = String(r.price);
              } else {
                it.dnrOpt = '0';
              }

              it.devDnrRozn = calcDeviation(it.dnrOpt, it.dnrRozn);

              var optOld = oldOpt !== '0' && oldOpt !== String(r.price) ? ' (' + oldOpt + ')' : '';
              var note = '#' + (item.index + 1) + ';' + r.article + ';' +
                ' \u0414\u041d\u0420 \u041e\u043f\u0442 - ' + it.dnrOpt + optOld;
              appendOcrLine(note, r.found ? '' : '#c5221f');

              filled++;

              updateMonitoringRow(item.index);
              highlightPriceCell(item.index, 'dnrOpt', it.dnrOpt, oldOpt);
            }
          } catch (e) { /* ignore */ }
        }

        setTimeout(processNext, 2000);
      };

      xhr.onerror = function () { setTimeout(processNext, 2000); };
      xhr.ontimeout = function () { setTimeout(processNext, 2000); };
      xhr.send(fd);
    }

    processNext();
  }

  /* === Парсер dnrpart.ru: Проставить цены ДНР Розн === */

  function setPricesDnrRozn() {
    if (state.monitoringData.length === 0) {
      log('\u041d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445 \u0434\u043b\u044f \u0437\u0430\u043f\u0440\u043e\u0441\u0430 \u0446\u0435\u043d', 'error');
      return;
    }

    var items = [];
    state.monitoringData.forEach(function (item, i) {
      if (item.article) {
        items.push({ index: i, article: item.article, brand: item.brand });
      }
    });

    if (items.length === 0) {
      log('\u041d\u0435\u0442 \u043f\u043e\u0437\u0438\u0446\u0438\u0439 \u0441 \u0437\u0430\u043f\u043e\u043b\u043d\u0435\u043d\u043d\u044b\u043c \u0430\u0440\u0442\u0438\u043a\u0443\u043b\u043e\u043c', 'error');
      return;
    }

    var btn = document.getElementById('kpBtnMon2');
    if (btn) btn.disabled = true;
    setProcessing(true);
    clearOcrPreview();
    state.dnrResults = {};

    var cur = 0;
    var filled = 0;

    function processNext() {
      if (cur >= items.length) {
        setProcessing(false);
        if (btn) btn.disabled = false;
        appendOcrLine('\u0413\u043e\u0442\u043e\u0432\u043e! \u041f\u0440\u043e\u0441\u0442\u0430\u0432\u043b\u0435\u043d\u043e: ' + filled + ' \u0438\u0437 ' + items.length, '#1a73e8');
        log('\u0426\u0435\u043d\u044b \u0414\u041d\u0420 \u0420\u043e\u0437\u043d \u043f\u0440\u043e\u0441\u0442\u0430\u0432\u043b\u0435\u043d\u044b: ' + filled + ' \u0438\u0437 ' + items.length, 'success');
        return;
      }

      var item = items[cur];
      cur++;

      var fd = new FormData();
      fd.append('action', 'dnr_prices');
      fd.append('items', JSON.stringify([item]));

      var xhr = new XMLHttpRequest();
      xhr.open('POST', 'api.php', true);
      xhr.timeout = 90000;

      xhr.onload = function () {
        var it = state.monitoringData[item.index];
        var oldRozn = it.dnrRozn;

        if (xhr.status === 200) {
          try {
            var resp = JSON.parse(xhr.responseText);
            if (resp.ok && resp.results && resp.results[0]) {
              var r = resp.results[0];
              state.dnrResults[item.index] = r.items || [];

              if (r.found) {
                it.dnrRozn = String(r.price);
              } else {
                it.dnrRozn = '0';
              }

              it.devDnrOpt   = calcDeviation(it.kamazOpt, it.dnrOpt);
              it.devDnrRozn  = calcDeviation(it.kamazRozn, it.dnrRozn);

              var roznOld = oldRozn !== '0' && oldRozn !== String(r.price) ? ' (' + oldRozn + ')' : '';
              var note = '#' + (item.index + 1) + ';' + r.article + ';' +
                ' \u0414\u041d\u0420 \u0420\u043e\u0437\u043d - ' + it.dnrRozn + roznOld;
              appendOcrLine(note, r.found ? '' : '#c5221f');

              filled++;

              updateMonitoringRow(item.index);
              highlightPriceCell(item.index, 'dnrRozn', it.dnrRozn, oldRozn);
            }
          } catch (e) { /* ignore */ }
        }

        setTimeout(processNext, 2000);
      };

      xhr.onerror = function () { setTimeout(processNext, 2000); };
      xhr.ontimeout = function () { setTimeout(processNext, 2000); };
      xhr.send(fd);
    }

    processNext();
  }

  /* === Модалка результатов парсинга === */

  function showUgaModal(rowIndex) {
    showModalResults(rowIndex, state.ugaResults, 'ugaautopart.ru', '\u041f\u0440\u043e\u0441\u0442\u0430\u0432\u0438\u0442\u044c \u0446\u0435\u043d\u044b \u0414\u041d\u0420 \u041e\u043f\u0442');
  }

  function showDnrModal(rowIndex) {
    showModalResults(rowIndex, state.dnrResults, 'dnrpart.ru', '\u041f\u0440\u043e\u0441\u0442\u0430\u0432\u0438\u0442\u044c \u0446\u0435\u043d\u044b \u0414\u041d\u0420 \u0420\u043e\u0437\u043d');
  }

  function showModalResults(rowIndex, store, siteName, btnName) {
    var overlay = document.getElementById('ugaModalOverlay');
    var body = document.getElementById('ugaModalBody');
    var title = document.getElementById('ugaModalTitle');
    if (!overlay || !body) return;
    var items = store[rowIndex] || [];
    var item = state.monitoringData[rowIndex];
    if (title) {
      title.textContent = siteName + ' \u2014 ' + (item ? (item.brand || '') + ' ' + (item.article || '') : '');
    }
    body.innerHTML = '';
    if (items.length === 0) {
      var tr = document.createElement('tr');
      var td = document.createElement('td');
      td.colSpan = 5;
      td.textContent = '\u041d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445. \u0421\u043d\u0430\u0447\u0430\u043b\u0430 \u0437\u0430\u043f\u0443\u0441\u0442\u0438\u0442\u0435 "' + btnName + '".';
      tr.appendChild(td);
      body.appendChild(tr);
    } else {
      items.forEach(function (it) {
        var tr = document.createElement('tr');
        [it.brand || '', it.code || '', String(it.stock), formatDeadline(it.deadline), it.price.toFixed(2)].forEach(function (v) {
          var td = document.createElement('td');
          td.textContent = v;
          tr.appendChild(td);
        });
        body.appendChild(tr);
      });
    }
    overlay.hidden = false;
  }

  function hideUgaModal() {
    var overlay = document.getElementById('ugaModalOverlay');
    if (overlay) overlay.hidden = true;
  }

  function formatDeadline(hours) {
    if (!hours || hours <= 0) return '\u2014';
    var days = Math.ceil(hours / 24);
    return days + ' \u0434\u043d.';
  }

  function initUgaModal() {
    var overlay = document.getElementById('ugaModalOverlay');
    var closeBtn = document.getElementById('ugaModalClose');
    if (closeBtn) closeBtn.addEventListener('click', hideUgaModal);
    if (overlay) {
      overlay.addEventListener('click', function (e) {
        if (e.target === overlay) hideUgaModal();
      });
    }
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') hideUgaModal();
    });
  }

  function initModeToggle() {
    var modeKpi = document.getElementById('kpiMode');
    if (modeKpi) {
      modeKpi.addEventListener('click', function () { toggleMode(); });
    }
  }

  /* === GoodWill: ПКМ-меню (Аналоги / Карточка / Применяемость) === */

  function showCenterTable(target) {
    ['kpTableMonitoring', 'kpTable', 'kpTableGw'].forEach(function (id) {
      var t = document.getElementById(id);
      if (t) t.hidden = (id !== target);
    });
    var gwToolbar = document.getElementById('kpGwToolbar');
    if (gwToolbar) gwToolbar.hidden = (target !== 'kpTableGw');
    var empty = document.getElementById('kpEmpty');
    if (empty) empty.hidden = true;
  }

  function renderGenericTable(headers, rowCells, container) {
    var table = document.getElementById(container.tableId);
    var tbody = document.getElementById(container.tbodyId);
    if (!table || !tbody) return;
    var thead = table.querySelector('thead');
    if (thead) {
      var htr = document.createElement('tr');
      headers.forEach(function (h) {
        var th = document.createElement('th');
        th.textContent = h;
        htr.appendChild(th);
      });
      thead.innerHTML = '';
      thead.appendChild(htr);
    }
    tbody.innerHTML = '';
    rowCells.forEach(function (cells) {
      var tr = document.createElement('tr');
      cells.forEach(function (c) {
        var td = document.createElement('td');
        if (c === null || c === undefined) { td.textContent = ''; }
        else if (typeof c === 'object') {
          if (c.url) {
            var a = document.createElement('a');
            a.href = c.url;
            a.target = '_blank';
            a.rel = 'noopener';
            a.textContent = c.text || c.url;
            a.title = c.url;
            td.appendChild(a);
          } else if (c.html !== undefined) {
            td.innerHTML = c.html;
          } else {
            td.textContent = '';
          }
        }
        else {
          var s = String(c);
          if (s.indexOf('http') === 0 && s.indexOf('\n') === -1) {
            var a = document.createElement('a');
            a.href = s;
            a.target = '_blank';
            a.textContent = s.split('/').pop() || s;
            a.title = s;
            td.appendChild(a);
          } else if (s.indexOf('\n') !== -1 && s.indexOf('http') === 0) {
            s.split('\n').forEach(function (line, li) {
              line = line.trim();
              if (li > 0) td.appendChild(document.createElement('br'));
              if (line.indexOf('http') === 0) {
                var a2 = document.createElement('a');
                a2.href = line;
                a2.target = '_blank';
                a2.textContent = line.split('/').pop() || line;
                a2.title = line;
                td.appendChild(a2);
              } else {
                td.appendChild(document.createTextNode(line));
              }
            });
          } else {
            td.textContent = s;
          }
        }
        tr.appendChild(td);
      });
      tbody.appendChild(tr);
    });
  }

  function buildGwCardTable() {
    var baseHeaders = ['№', 'Артикул', 'Наименование', 'Категория', 'Статус', 'Штрих-код',
      'Групп. тара', 'Объём, м³', 'Вес брутто, кг', 'Вес нетто, кг'];
    function dimKey(d) {
      return (d.typeId !== null && d.typeId !== undefined && d.typeId !== '')
        ? 'id:' + d.typeId : 't:' + (d.type || '');
    }
    var dimTypes = [];
    var seenDim = {};
    state.gwCard.forEach(function (p) {
      (p.dims || []).forEach(function (d) {
        var key = dimKey(d);
        if (!seenDim[key]) { seenDim[key] = true; dimTypes.push({ key: key, type: d.type }); }
      });
    });
    var headers = baseHeaders.slice();
    dimTypes.forEach(function (d) { headers.push(d.type); });
    headers.push('Описание');
    var rows = state.gwCard.map(function (p, i) {
      var byType = {};
      (p.dims || []).forEach(function (d) { byType[dimKey(d)] = d.value; });
      var row = [i + 1, p.article, p.name, p.category, p.state, p.barCode, p.packageCount,
        p.volume, p.weight, p.weightNetto];
      dimTypes.forEach(function (d) { row.push(byType[d.key] || ''); });
      row.push(p.description);
      return row;
    });
    return { headers: headers, rows: rows, dimTypes: dimTypes };
  }

  function renderGwCard(products) {
    state.gwCard = products;
    var t = buildGwCardTable();
    renderGenericTable(t.headers, t.rows, { tableId: 'kpTableGw', tbodyId: 'kpTableGwBody' });
    showCenterTable('kpTableGw');
  }

  function exportGwExcel() {
    if (!state.gwCard || !state.gwCard.length) { log('Нет данных карточки', 'error'); return; }
    if (typeof XLSX === 'undefined') { log('Библиотека XLSX недоступна', 'error'); return; }
    var t = buildGwCardTable();
    var baseMap = { '№': null, 'Артикул': 'article', 'Наименование': 'name', 'Категория': 'category',
      'Статус': 'state', 'Штрих-код': 'barCode', 'Групп. тара': 'packageCount',
      'Объём, м³': 'volume', 'Вес брутто, кг': 'weight', 'Вес нетто, кг': 'weightNetto' };
    var data = state.gwCard.map(function (p, i) {
      var byType = {};
      (p.dims || []).forEach(function (d) { byType[d.type] = d.value; });
      var o = {};
      o['№'] = i + 1;
      Object.keys(baseMap).forEach(function (h) {
        if (h !== '№') o[h] = p[baseMap[h]];
      });
      t.dimTypes.forEach(function (d) { o[d.type] = byType[d.type] || ''; });
      o['Описание'] = p.description;
      return o;
    });
    var ws = XLSX.utils.json_to_sheet(data);
    var wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Карточки');
    XLSX.writeFile(wb, state.activeSite + '_cards.xlsx');
    log('Карточки выгружены в Excel: ' + data.length + ' шт.', 'success');
  }

  function copyGwCard() {
    if (!state.gwCard || !state.gwCard.length) { log('Нет данных карточки', 'error'); return; }
    var t = buildGwCardTable();
    var lines = [t.headers.join('\t')];
    t.rows.forEach(function (r) { lines.push(r.join('\t')); });
    var text = lines.join('\n');
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function () {
        log('Скопировано: ' + state.gwCard.length + ' строк', 'success');
      }).catch(function () { gwFallbackCopy(text); });
    } else {
      gwFallbackCopy(text);
    }
  }

  function gwFallbackCopy(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); log('Скопировано: ' + state.gwCard.length + ' строк', 'success'); }
    catch (e) { log('Не удалось скопировать', 'error'); }
    document.body.removeChild(ta);
  }

  async function runSiteTask(site, type, articles) {
    if (state.mode !== MODE_PARSING) setMode(MODE_PARSING);
    setActiveSite(site);
    articles = (articles && articles.length) ? articles : state.articles;
    if (!articles.length && state.rows.length === 0) {
      var el = document.getElementById('kpManualArticles');
      if (el && el.value.trim()) {
        articles = el.value.split(/[\n,]+/).map(function(s){ return s.trim(); }).filter(function(s){ return s.length >= 2; });
        var seen = {}; articles = articles.filter(function(a){ var k=a.toUpperCase(); if(seen[k])return false; seen[k]=true; return true; });
      }
    }
    if (site === 'masuma' || site === 'hengst') {
      if (!state.htmlContent) {
        log('Сначала импортируйте HTML-файл ' + (site === 'hengst' ? 'Hengst' : 'Masuma') + ' (перетащите файл в зону загрузки)', 'error');
        state.parsing = false;
        setProcessing(false);
        enableButtons(true);
        return;
      }
      await runHtmlTask(site, type || 'analogs');
      return;
    }
    state.parsing = true;
    enableButtons(false);
    setStage('upload', 'done');
    setStage('read', 'done');
    setStage('parse', 'active');
    if (articles.length === 0) {
      state.parsing = false;
      setProcessing(false);
      enableButtons(true);
      log('Нет артикулов: загрузите Excel и переключитесь в режим парсинга', 'error');
      return;
    }
    var label = GW_LABELS[type] || type;
    var siteUpper = site === 'goodwill' ? 'GoodWill' : site.toUpperCase();
    log(siteUpper + ' (' + label + '): запрос для ' + articles.length + ' артикулов...');

    var action = (site === 'goodwill' ? 'goodwill_' : site + '_') + type;
    var allResults = [];
    var ocrEl = document.getElementById('kpOcrPreview');

    for (var i = 0; i < articles.length; i++) {
      var article = articles[i];
      var formData = new FormData();
      formData.append('action', action);
      formData.append('articles', article);

      try {
        var resp = await new Promise(function (resolve, reject) {
          var xhr = new XMLHttpRequest();
          xhr.open('POST', 'api.php', true);
          xhr.timeout = 300000;
          xhr.onload = function () {
            try { resolve(JSON.parse(xhr.responseText)); }
            catch (e) { reject(e); }
          };
          xhr.onerror = function () { reject(new Error('Ошибка сети')); };
          xhr.ontimeout = function () { reject(new Error('Таймаут')); };
          xhr.send(formData);
        });

        var count = 0;
        if (type === 'analogs' && resp.results) {
          count = resp.results.length;
          allResults = allResults.concat(resp.results);
        } else if (type === 'card' && (resp.products || resp.rows)) {
          var cardItems = resp.products || resp.rows;
          count = cardItems.length;
          allResults = allResults.concat(cardItems);
        } else if (type === 'applicability' && resp.rows) {
          count = resp.rows.length;
          allResults = allResults.concat(resp.rows);
        }

        var status = count > 0 ? count + ' шт.' : 'нет';
        if (ocrEl) {
          if (ocrEl.textContent === 'Загрузите Excel-файл для отображения содержимого.') ocrEl.textContent = '';
          var line = document.createElement('div');
          line.textContent = (i + 1) + '. ' + article + ' → ' + status;
          line.style.color = count > 0 ? '#1a73e8' : '#999';
          ocrEl.appendChild(line);
          if (resp.warning) {
            var warnLine = document.createElement('div');
            warnLine.textContent = '  ⚠ ' + resp.warning;
            warnLine.style.color = '#d93025';
            warnLine.style.fontStyle = 'italic';
            ocrEl.appendChild(warnLine);
          }
          ocrEl.scrollTop = ocrEl.scrollHeight;
        }
      } catch (e) {
        if (ocrEl) {
          if (ocrEl.textContent === 'Загрузите Excel-файл для отображения содержимого.') ocrEl.textContent = '';
          var errLine = document.createElement('div');
          errLine.textContent = (i + 1) + '. ' + article + ' → ошибка: ' + e.message;
          errLine.style.color = '#d93025';
          ocrEl.appendChild(errLine);
          ocrEl.scrollTop = ocrEl.scrollHeight;
        }
      }

      if (i < articles.length - 1) {
        await new Promise(function (r) { setTimeout(r, 1000); });
      }
    }

    state.parsing = false;
    setProcessing(false);
    setStage('parse', 'done');
    setStage('done', 'done');
    enableButtons(true);

    if (type === 'analogs') {
      if (allResults.length) {
        state.parseResults = allResults;
        var headers = ['№', 'Артикул', 'Бренд', 'Артикул аналога', 'Бренд аналога'];
        var rows = allResults.map(function (r, i) {
          var artCell = buildProductUrl(site, r.article) ? { url: buildProductUrl(site, r.article), text: r.article } : r.article;
          return [i + 1, artCell, r.brand, r.oem_article, r.oem_brand];
        });
        renderGenericTable(headers, rows, { tableId: 'kpTable', tbodyId: 'kpTableBody' });
        showCenterTable('kpTable');
        log('Аналоги: найдено ' + allResults.length + ' из ' + articles.length, 'success');
      } else { log('Аналоги не найдены', 'error'); }
    } else if (type === 'card') {
      if (allResults.length) {
        renderGwCard(allResults);
        log('Карточки получены: ' + allResults.length + ' из ' + articles.length, 'success');
      } else { log('Карточки не найдены', 'error'); }
    } else if (type === 'applicability') {
      if (allResults.length) {
        state.parseResults = allResults;
        var headers = ['№', 'Артикул', 'Марка авто', 'Модель', 'Модификация', 'Двигатель', 'Л.с.', 'кВт', 'Дата от', 'Дата до'];
        var rows = allResults.map(function (r, i) {
          var artCell = buildProductUrl(site, r.article) ? { url: buildProductUrl(site, r.article), text: r.article } : r.article;
          return [i + 1, artCell, r.carMark, r.carModel, r.carModification, r.engine, r.hp, r.kw, r.startDate, r.endDate];
        });
        renderGenericTable(headers, rows, { tableId: 'kpTable', tbodyId: 'kpTableBody' });
        showCenterTable('kpTable');
        log('Применяемость: ' + allResults.length + ' записей для ' + articles.length + ' артикулов', 'success');
      } else { log('Применяемость не найдена', 'error'); }
    }
    renderPreview();
  }

  function htmlFetch(site, task) {
    return new Promise(function (resolve, reject) {
      var fd = new FormData();
      fd.append('action', site + '_parse_html');
      fd.append('task', task);
      fd.append('html', state.htmlContent || '');
      var xhr = new XMLHttpRequest();
      xhr.open('POST', 'api.php', true);
      xhr.timeout = 60000;
      xhr.onload = function () {
        try {
          var r = JSON.parse(xhr.responseText);
          if (r.ok) resolve(r); else reject(new Error(r.error || 'пустой ответ'));
        } catch (e) { reject(e); }
      };
      xhr.onerror = function () { reject(new Error('Ошибка сети')); };
      xhr.ontimeout = function () { reject(new Error('Таймаут запроса')); };
      xhr.send(fd);
    });
  }

  async function runHtmlTask(site, type) {
    state.parsing = true;
    enableButtons(false);
    setStage('upload', 'done');
    setStage('read', 'done');
    setStage('parse', 'active');
    setProcessing(true);
    try {
      if (type === 'applicability') {
        var applic = await htmlFetch(site, 'applicability');
        state.masumaApplicability = applic.applicability || [];
        renderHtmlApplicability(state.masumaApplicability);
        log('Применяемость: ' + state.masumaApplicability.length + ' бренд(ов)', 'success');
      } else if (type === 'card_specs' || type === 'card_params') {
        var cardData = await htmlFetch(site, type);
        renderHtmlCardView(cardData, type);
        var label = GW_LABELS[type] || type;
        log(label + ': ' + (cardData.items ? cardData.items.length : 0) + ' парам.(ов) для ' + cardData.article, 'success');
      } else {
        var card = await htmlFetch(site, 'card');
        state.masumaProduct = {
          article: card.article, brand: card.brand, name: card.name,
          photo: card.photo, characteristics: card.characteristics, scheme: card.scheme
        };
        var analogs = [];
        if (type === 'analogs') {
          var a = await htmlFetch(site, 'analogs');
          analogs = a.results || [];
        }
        renderHtmlTable(state.masumaProduct, analogs, type);
        var label = GW_LABELS[type] || type;
        log(label + ': ' + (type === 'analogs' ? analogs.length + ' аналог(ов)' : 'карточка товара') + ' для ' + card.article, 'success');
      }
      setStage('parse', 'done');
      setStage('done', 'done');
    } catch (e) {
      setStage('parse', 'error');
      log('Ошибка парсинга ' + site + ': ' + e.message, 'error');
    }
    state.parsing = false;
    setProcessing(false);
    enableButtons(true);
  }

  function renderHtmlTable(product, analogs, type) {
    var applic = document.getElementById('kpMasumaApplicability');
    if (applic && (!state.masumaApplicability || !state.masumaApplicability.length)) applic.hidden = true;

    var headers, rows = [];
    if (type === 'analogs') {
      headers = ['№', 'Артикул', 'Бренд', 'Оригинальный номер', 'Производитель'];
      analogs.forEach(function (r, i) {
        rows.push([i + 1, product.article, product.brand, r.oem_article || '', r.oem_brand || '']);
      });
      if (rows.length === 0) rows.push([1, product.article, product.brand, '', '']);
    } else {
      headers = ['№', 'Артикул', 'Бренд', 'Наименование', 'Характеристики', 'Показать на схеме', 'Артикул аналога', 'Бренд аналога'];
      var schemeCell = product.scheme ? { url: product.scheme, text: 'Схема' } : '';
      if (analogs.length === 0) {
        rows.push([1, product.article, product.brand, product.name, product.characteristics || '', schemeCell, '', '']);
      } else {
        analogs.forEach(function (r, i) {
          rows.push([i + 1, product.article, product.brand, product.name, product.characteristics || '', schemeCell, r.oem_article || '', r.oem_brand || '']);
        });
      }
    }
    renderGenericTable(headers, rows, { tableId: 'kpTable', tbodyId: 'kpTableBody' });
    showCenterTable('kpTable');
    if (type === 'card') {
      state.parseResults = [{ brand: product.brand, article: product.article, name: product.name, oem_article: '', oem_brand: '' }];
    } else {
      state.parseResults = analogs.map(function (r) {
        return { brand: product.brand, article: product.article, name: product.name, oem_article: r.oem_article, oem_brand: r.oem_brand };
      });
    }
  }

  function renderHtmlCardView(data, type) {
    var applic = document.getElementById('kpMasumaApplicability');
    if (applic && (!state.masumaApplicability || !state.masumaApplicability.length)) applic.hidden = true;

    var headers = ['№', 'Артикул', 'Бренд'];
    var row = [1, data.article, data.brand];
    (data.items || []).forEach(function (it) {
      headers.push(it.label);
      row.push(it.value);
    });
    if (type === 'card_specs') {
      headers.push('Фото');
      row.push(data.photo ? { url: data.photo, text: data.photo } : '');
    }
    renderGenericTable(headers, [row], { tableId: 'kpTable', tbodyId: 'kpTableBody' });
    showCenterTable('kpTable');
    state.parseResults = [{ brand: data.brand, article: data.article, name: data.name, oem_article: '', oem_brand: '' }];
  }

  function renderHtmlApplicability(data) {
    var el = document.getElementById('kpMasumaApplicability');
    if (!el) return;
    el.innerHTML = '';
    if (!data || !data.length) { el.hidden = true; return; }
    el.hidden = false;
    var h = document.createElement('h3');
    h.textContent = 'Применяемость';
    el.appendChild(h);
    data.forEach(function (brandBlock) {
      var bh = document.createElement('h4');
      bh.className = 'kp-applic-brand';
      bh.textContent = brandBlock.brand;
      el.appendChild(bh);
      (brandBlock.models || []).forEach(function (model) {
        var mh = document.createElement('div');
        mh.className = 'kp-applic-model';
        mh.textContent = model.model + ' (' + (model.rows ? model.rows.length : 0) + ' конф.)';
        el.appendChild(mh);
        var table = document.createElement('table');
        table.className = 'kp-table kp-table--applic';
        var thead = document.createElement('thead');
        var htr = document.createElement('tr');
        ['Кузов / объём', 'Период', 'Конфигурация'].forEach(function (t) {
          var th = document.createElement('th'); th.textContent = t; htr.appendChild(th);
        });
        thead.appendChild(htr); table.appendChild(thead);
        var tbody = document.createElement('tbody');
        (model.rows || []).forEach(function (row) {
          var tr = document.createElement('tr');
          [row.body, row.period, row.config].forEach(function (v) {
            var td = document.createElement('td'); td.textContent = v || ''; tr.appendChild(td);
          });
          tbody.appendChild(tr);
        });
        table.appendChild(tbody);
        el.appendChild(table);
      });
    });
  }

  function initSiteMenu() {
    var menu = document.getElementById('kpGwMenu');
    if (!menu) return;

    var BTN_IDS = { goodwill: 'kpiParserGoodwill', hola: 'kpiParserHola', ween: 'kpiParserWeen', lynx: 'kpiParserLynx', afilter: 'kpiParserAfilter', dzaf: 'kpiParserDzaf', masuma: 'kpiParserMasuma', hengst: 'kpiParserHengst' };

    function openMenu(e, site) {
      e.preventDefault();
      setActiveSite(site);
      var allowed = GW_TASKS[site] || [];
      menu.querySelectorAll('.kp-gw-menu-item').forEach(function (item) {
        item.hidden = allowed.indexOf(item.getAttribute('data-gw')) < 0;
      });
      menu.style.left = e.clientX + 'px';
      menu.style.top = e.clientY + 'px';
      menu.hidden = false;
      hideUgaModal();
    }

    GW_SITES.forEach(function (site) {
      var btn = document.getElementById(BTN_IDS[site]);
      if (btn) {
        btn.addEventListener('contextmenu', function (e) { openMenu(e, site); });
      }
    });

    menu.querySelectorAll('.kp-gw-menu-item').forEach(function (item) {
      item.addEventListener('click', function () {
        var type = item.getAttribute('data-gw');
        menu.hidden = true;
        state.gwTask = type;
        if (state.articles.length === 0 && state.rows.length === 0) {
          var manualEl = document.getElementById('kpManualArticles');
          if (manualEl && manualEl.value.trim()) {
            state.articles = manualEl.value.split(/[\n,]+/).map(function(s){ return s.trim(); }).filter(function(s){ return s.length >= 2; });
            var seenArt = {}; state.articles = state.articles.filter(function(a){ var k=a.toUpperCase(); if(seenArt[k])return false; seenArt[k]=true; return true; });
          }
        }
        if (state.articles.length > 0) {
          enableButtons(true);
          updateKpi('lines', state.articles.length);
        }
        var siteLabel = state.activeSite === 'goodwill' ? 'GoodWill' : state.activeSite.toUpperCase();
        log(siteLabel + ': выбран режим «' + (GW_LABELS[type] || type) + '». Нажмите «Запустить парсинг» для запуска.', 'success');
      });
    });

    document.addEventListener('click', function (e) {
      if (menu.hidden) return;
      var btns = GW_SITES.map(function (s) { return document.getElementById(BTN_IDS[s]); });
      var clickedBtn = btns.some(function (b) { return b && b.contains(e.target); });
      if (!menu.contains(e.target) && !clickedBtn) menu.hidden = true;
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') menu.hidden = true; });
    window.addEventListener('scroll', function () { menu.hidden = true; }, true);

    var gwExcel = document.getElementById('kpGwExcel');
    if (gwExcel) gwExcel.addEventListener('click', exportGwExcel);
    var gwCopy = document.getElementById('kpGwCopy');
    if (gwCopy) gwCopy.addEventListener('click', copyGwCard);
  }

  function initShowAllToggle() {
    var cb = document.getElementById('kpShowAll');
    if (!cb) return;
    cb.checked = true;
    state.showAll = true;
    cb.addEventListener('change', function () {
      state.showAll = cb.checked;
      if (state.activeSite === 'nationalcatalog' && state.ncResults.length > 0) {
        ncShowTable();
        return;
      }
      if (state.rows.length > 0 && state.mode === MODE_PARSING) {
        state.articles = extractArticles();
        renderParsingTable();
        renderPreview();
        updateKpi('lines', state.articles.length);
        updateKpi('found', state.articles.length);
        enableButtons(state.articles.length > 0);
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var hidden = document.getElementById('activeSite');
    if (hidden && hidden.value) state.activeSite = hidden.value;
    initParserSelector();
    initDropzone();
    initButtons();
    initModeToggle();
    initSiteMenu();
    initUgaModal();
    initShowAllToggle();
    setMode(MODE_PARSING);
    log('\u0421\u0438\u0441\u0442\u0435\u043c\u0430 \u0433\u043e\u0442\u043e\u0432\u0430. \u0420\u0435\u0436\u0438\u043c: \u041f\u0430\u0440\u0441\u0438\u043d\u0433.', 'success');
  });

})();
