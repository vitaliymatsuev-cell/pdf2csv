<form method="POST">
    <div class="form-group">
        <label>🌐 Выберите сайт:</label>
        <select name="site" id="siteSelect" style="padding:10px; width:100%; margin-bottom:15px; border:1px solid #ddd; border-radius:5px;" onchange="updatePlaceholder()">
            <?php
            $sites = json_decode(SITES, true);
            $current = $_SESSION['parsed_site'] ?? 'hola';
            foreach ($sites as $key => $cfg):
            ?>
                <option value="<?php echo $key; ?>" <?php echo $key === $current ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($cfg['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label>Артикулы (каждый с новой строки):</label>
        <textarea name="articles" id="articlesInput" required
            placeholder="SH20-291G&#10;SH20-292G"><?php echo htmlspecialchars($_POST['articles'] ?? $_SESSION['input_text'] ?? ''); ?></textarea>
        <small style="color:#666;">Примеры: HOLA → SH20-291G | WEEN → 121-1382</small>
    </div>

    <button type="submit" class="btn btn-primary">🚀 Запустить парсинг</button>
</form>

<script>
function updatePlaceholder() {
    const site = document.getElementById('siteSelect').value;
    const textarea = document.getElementById('articlesInput');
    const examples = {
        'hola': 'SH20-291G\nSH20-292G\nSH40-293G',
        'ween': '121-1382\n121-1383\n121-1384'
    };
    textarea.placeholder = examples[site] || 'Введите артикул';
}
</script>