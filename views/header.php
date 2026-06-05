<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Парсер HOLA</title>

    <!-- 🖼️ Иконка вкладки (webp поддерживается современными браузерами) -->
    <link rel="icon" type="image/webp" href="ico.png">


    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <script>
        // ⏱️ Клиентский индикатор работы парсера
        let parsingInterval;
        let blinkState = false;

        function startParsingBlink() {
            parsingInterval = setInterval(() => {
                // Если блок результатов еще не появился
                if (!document.querySelector('.stats-box')) {
                    document.title = "HOLA Парсер 🔍";
                    blinkState = !blinkState;
                } else {
                    // Как только блок появился - останавливаем таймер
                    clearInterval(parsingInterval);
                }
            }, 1500); // Обновление каждые 1.5 секунды
        }

        function stopParsingBlink() {
            if (parsingInterval) clearInterval(parsingInterval);
        }

        // Запускаем при первой отрисовке страницы
        document.addEventListener('DOMContentLoaded', startParsingBlink);
    </script>