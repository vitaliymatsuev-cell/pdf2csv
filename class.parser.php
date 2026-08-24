<?php
require_once 'config.php';

class BatchParser {
    private $parser;
    private $results = [];
    private $totalItems = 0;
    private $currentTime = 0;

    public function __construct($siteKey) {
        $this->parser = createParser($siteKey);
    }

    public function processArticles($articlesText) {
        if (!$this->parser) {
            return ['error' => 'Неверный сайт или парсер не создан'];
        }

        $articles = array_filter(array_map('trim', explode("\n", $articlesText)));
        $articles = array_values($articles);

        $this->totalItems = count($articles);

        if (empty($articles)) {
            return ['error' => 'Список артикулов пуст'];
        }

        $siteName = $this->parser->getBrand();
        echo "<div class='info-box'>
            <h3>🚀 Запуск парсинга для {$siteName}...</h3>
            <p>Всего артикулов: <strong>{$this->totalItems}</strong></p>
        </div>";

        if (ob_get_level() == 0) ob_start();
        $this->results = [];

        foreach ($articles as $index => $article) {
            $currentNumber = $index + 1;
            $this->currentTime = time();

            echo "<div class='progress-info'>⏳ <strong>Выполнено {$currentNumber} из {$this->totalItems}</strong> - {$article}</div>";
            echo "<script>window.parserProgress = {current: {$currentNumber}, total: {$this->totalItems}};</script>\n";
            ob_flush(); flush();

            // Получаем шаблон URL напрямую из парсера
            $urlPattern = $this->parser->getUrlPattern();
            $url = sprintf($urlPattern, $article);

            $html = $this->fetchPage($url);

            if ($html) {
                $data = $this->parser->parsePage($html, $article);
                if (!empty($data)) {
                    $this->results = array_merge($this->results, $data);
                    echo "<div class='success-msg'>✅ Найдено: " . count($data) . "</div>";
                } else {
                    echo "<div class='error-msg'>❌ Нет данных</div>";
                }
            } else {
                echo "<div class='error-msg'>❌ Ошибка загрузки страницы</div>";
            }

            $_SESSION['parsed_data'] = $this->results;

            if ($currentNumber < $this->totalItems) {
                $delay = random_int(MIN_DELAY, MAX_DELAY);
                echo "<div class='delay-info'>⏱️ Пауза {$delay} сек...</div>";
                ob_flush(); flush();
                sleep($delay);
            }
        }

        ob_end_flush();
        $_SESSION['parsed_data'] = $this->results;
        $_SESSION['parsed_items'] = $this->totalItems;
        $_SESSION['parsed_time'] = $this->currentTime;
        $_SESSION['parsed_site'] = $this->getSiteKey();

        return ['success' => true];
    }

    private function fetchPage($url) {
        return $this->fetchPagePublic($url);
    }

    public function fetchPagePublic($url) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language: ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7',
            ],
        ]);
        $content = curl_exec($ch);
        curl_close($ch);
        return $content ?: false;
    }

    // Геттеры
    public function hasParser(): bool {
        return $this->parser !== null;
    }

    public function getInnerParser() {
        return $this->parser;
    }

    public function getUrlPattern(): string {
        if (!$this->parser) return '';
        return $this->parser->getUrlPattern();
    }

    public function parsePage($html, $article): array {
        if (!$this->parser) return [];
        return $this->parser->parsePage($html, $article);
    }

    public function getResults() {
        return $this->results;
    }

    public function getTotalItems() {
        return $this->totalItems;
    }

    public function getCurrentTime() {
        return $this->currentTime;
    }

    public function setSessionData($data, $count, $time) {
        $this->results = $data;
        $this->totalItems = $count;
        $this->currentTime = $time;
    }

    public function exportCsv() {
        $output = "БРЕНД;АРТИКУЛ;OEM_БРЕНД;OEM_НОМЕР\n";
        foreach ($this->results as $row) {
            $output .= "{$row['brand']};{$row['article']};{$row['oem_brand']};{$row['oem_article']}\n";
        }
        return $output;
    }

    // Определяем ключ сайта по классу парсера
    private function getSiteKey(): string {
        $class = get_class($this->parser);
        $sites = json_decode(SITES, true);
        foreach ($sites as $key => $cfg) {
            if (($cfg['parser_class'] ?? '') === $class) {
                return $key;
            }
        }
        return 'hola';
    }

    // Возвращает имя сайта для отображения (ОДИН метод!)
    public function getSiteName(): string {
        return $this->parser ? $this->parser->getBrand() : 'Unknown';
    }
}
?>