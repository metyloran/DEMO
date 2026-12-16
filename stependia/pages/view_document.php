<?php
// pages/view_document.php
require_once __DIR__ . '/../helpers/db.php';

// 1. Проверка авторизации администратора
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] ?? 0) != 1) {
    header('Location: auth.php');
    exit;
}

// 2. Получаем параметры из URL
$doc_id = (int)($_GET['doc_id'] ?? 0);
$app_id = (int)($_GET['app_id'] ?? 0);

if ($doc_id <= 0 || $app_id <= 0) {
    die('Ошибка: не указаны ID документа или заявки.<br>Получено: doc_id=' . $doc_id . ', app_id=' . $app_id);
}

// 3. Получаем документ И проверяем, что он принадлежит именно этой заявке
$stmt = $pdo->prepare("
    SELECT d.*, a.id_application AS real_app_id, a.user_id, u.full_name
    FROM documents d
    JOIN applicatons a ON d.application_id = a.id_application
    JOIN users u ON a.user_id = u.id_user
    WHERE d.id_documents = ? AND d.application_id = ?
");
$stmt->execute([$doc_id, $app_id]);
$doc = $stmt->fetch();

if (!$doc) {
    // Дополнительная проверка: существует ли документ вообще?
    $stmt_check = $pdo->prepare("SELECT application_id FROM documents WHERE id_documents = ?");
    $stmt_check->execute([$doc_id]);
    $check_doc = $stmt_check->fetch();
    
    if (!$check_doc) {
        die('❌ Ошибка: Документ с ID ' . $doc_id . ' не найден в базе данных.');
    } else {
        die('❌ Ошибка безопасности: Документ с ID ' . $doc_id . ' не принадлежит заявке №' . $app_id . '.<br>На самом деле он привязан к заявке №' . $check_doc['application_id'] . '.');
    }
}

// 4. Формируем полный путь к файлу
// Исправляем возможные ошибки в пути из БД (гарантируем, что он начинается с /media/)
$file_path_from_db = $doc['file_path'];
if (strpos($file_path_from_db, '/media/') !== 0) {
    $file_path_from_db = '/media/' . ltrim($file_path_from_db, '/');
}

$full_path = __DIR__ . '/..' . $file_path_from_db;

// 5. ПРОВЕРКА: существует ли файл физически?
if (!file_exists($full_path)) {
    die('❌ Ошибка: Файл не найден на сервере.<br><br>' .
        '📂 Ожидаемый путь на диске: <b>' . htmlspecialchars($full_path) . '</b><br>' .
        '💾 Путь, записанный в БД: <b>' . htmlspecialchars($doc['file_path']) . '</b><br><br>' .
        '💡 Решение: Проверьте, лежит ли файл по этому пути, или исправьте путь в таблице documents.');
}

// 6. Определяем MIME-тип файла для корректного отображения в браузере
$file_extension = strtolower(pathinfo($doc['file_name'], PATHINFO_EXTENSION));
$mime_types = [
    'pdf' => 'application/pdf',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
];
$content_type = $mime_types[$file_extension] ?? 'application/octet-stream';

// 7. Отправляем заголовки и выводим файл
header('Content-Type: ' . $content_type);
header('Content-Length: ' . filesize($full_path));
header('Content-Disposition: inline; filename="' . basename($doc['file_name']) . '"');
header('Cache-Control: private, max-age=0, must-revalidate');

ob_clean();
flush();
readfile($full_path);
exit;