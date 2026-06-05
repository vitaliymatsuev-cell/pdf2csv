function copyTableToClipboard() {
    const table = document.querySelector('table');
    if (!table) return;

    let csvContent = "БРЕНД;АРТИКУЛ;OEM_БРЕНД;OEM_НОМЕР\n";
    const rows = table.querySelectorAll('tbody tr');

    rows.forEach(row => {
        const cols = row.querySelectorAll('td');
        // Индексы: 0=ID, 1=Бренд, 2=Артикул, 3=OEM Бренд, 4=OEM Номер
        if (cols.length >= 5) {
            csvContent += `${cols[1].innerText};${cols[2].innerText};${cols[3].innerText};${cols[4].innerText}\n`;
        }
    });

    // Попытка через современный API
    if (navigator.clipboard) {
        navigator.clipboard.writeText(csvContent).then(() => showNotify('Скопировано!', 'success')).catch(() => fallbackCopy(csvContent));
    } else {
        fallbackCopy(csvContent);
    }
}

function fallbackCopy(text) {
    const textArea = document.createElement("textarea");
    textArea.value = text;
    document.body.appendChild(textArea);
    textArea.select();
    try {
        document.execCommand('copy');
        showNotify('Скопировано (резервный метод)', 'success');
    } catch (err) {
        showNotify('Ошибка копирования', 'error');
    }
    document.body.removeChild(textArea);
}

function showNotify(msg, type) {
    const div = document.createElement('div');
    div.textContent = msg;
    div.style.cssText = `position:fixed; top:20px; right:20px; padding:15px; border-radius:5px; color:white; z-index:10000; font-weight:bold; ${type === 'success' ? 'background:#27ae60' : 'background:#e74c3c'}`;
    document.body.appendChild(div);
    setTimeout(() => div.remove(), 3000);
}

function notifyFinish() {
    // Звук
    try {
        const audio = new Audio('https://actions.google.com/sounds/v1/alarms/beep_short.ogg');
        audio.play().catch(e => {});
    } catch(e) {}

    // Мигание вкладки
    let original = document.title;
    let state = false;
    const interval = setInterval(() => {
        if (document.hidden) {
            document.title = state ? "✅ ГОТОВО!" : "... Парсинг ...";
            state = !state;
        } else {
            clearInterval(interval);
            document.title = original;
        }
    }, 1000);

    // Уведомление
    showNotify('🎉 Парсинг завершен!', 'success');
}