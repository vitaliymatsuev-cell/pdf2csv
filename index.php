<?php
require_once 'class.parser.php';

$parser = null;
$articlesInput = '';
$showResults = false;
$result = null;
$currentSite = $_SESSION['parsed_site'] ?? 'hola';

// Очистка
if (isset($_GET['clear'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}

// Экспорт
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

// Восстановление сессии
if (isset($_SESSION['parsed_data'])) {
    $parser = new BatchParser($_SESSION['parsed_site']);
    $parser->setSessionData($_SESSION['parsed_data'], $_SESSION['parsed_items'], $_SESSION['parsed_time']);
    $showResults = true;
    $articlesInput = $_SESSION['input_text'] ?? '';
    $currentSite = $_SESSION['parsed_site'];
}

// Обработка формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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

<div class="container">
    <h1>🔧 Универсальный парсер</h1>
    <?php include 'views/form.php'; ?>
    <?php if ($showResults) include 'views/results.php'; ?>
</div>

<?php include 'views/footer.php'; ?>