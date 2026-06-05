<?php $siteName = $parser->getSiteName(); ?>
<div class="stats-box">
    <h3>✅ Парсинг для <?php echo $siteName; ?> завершён!</h3>
    <p>Артикуллов: <?php echo $parser->getTotalItems(); ?> | Записей: <?php echo count($parser->getResults()); ?></p>
</div>

<div style="margin:15px 0;">
    <a href="?export=csv" class="btn btn-success">📥 Скачать CSV</a>
    <button onclick="copyTableToClipboard()" class="btn btn-warning">📋 Копировать</button>
    <a href="?clear=1" class="btn btn-danger">🗑️ Очистить</a>
</div>

<table>
    <thead>
        <tr>
            <th>#</th>
            <th>Бренд</th>
            <th>Артикул</th>
            <th>OEM Бренд</th>
            <th>OEM Номер</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($parser->getResults() as $i => $row): ?>
        <tr>
            <td><?php echo $i + 1; ?></td>
            <td><?php echo $row['brand']; ?></td>
            <td style="font-weight:bold; color:#3498db;"><?php echo $row['article']; ?></td>
            <td><?php echo $row['oem_brand']; ?></td>
            <td style="font-family:monospace;"><?php echo $row['oem_article']; ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<script>
    if (typeof stopParsingBlink === 'function') stopParsingBlink();
    document.title = "ГОТОВО";
    (function removeFavicon() {
        document.querySelectorAll('link[rel*="icon"]').forEach(l => l.remove());
        const blank = document.createElement('link');
        blank.rel = 'icon';
        blank.href = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        document.head.appendChild(blank);
    })();
    if (typeof notifyFinish === 'function') notifyFinish();
</script>