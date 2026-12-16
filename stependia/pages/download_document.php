<?php
// pages/download_document.php
require_once __DIR__ . '/../helpers/db.php';

// Проверка авторизации
if (!isset($_SESSION['user'])) {
    header('Location: auth.php');
    exit;
}

$user = $_SESSION['user'];
$doc_id = (int)($_GET['doc_id'] ?? 0);
$app_id = (int)($_GET['app_id'] ?? 0);

if ($doc_id <= 0 || $app_id <= 0) {
    die('Ошибка: не указаны ID документа или заявки.');
}

// Получаем документ и проверяем права доступа
$stmt = $pdo->prepare("
    SELECT d.*, a.id_application, a.user_id
    FROM documents d
    JOIN applicatons a ON d.application_id = a.id_application
    WHERE d.id_documents = ? AND d.application_id = ?
");
$stmt->execute([$doc_id, $app_id]);
$doc = $stmt->fetch();

if (!$doc) {
    die('Ошибка: документ не найден.');
}

// Проверка прав: админ или владелец заявки
if ($user['role'] != 1 && $doc['user_id'] != $user['id_user']) {
    die('Ошибка: у вас нет прав для скачивания этого документа.');
}

// Формируем путь к файлу
$file_path_from_db = $doc['file_path'];
if (strpos($file_path_from_db, '/media/') !== 0) {
    $file_path_from_db = '/media/' . ltrim($file_path_from_db, '/');
}

$full_path = __DIR__ . '/..' . $file_path_from_db;

if (!file_exists($full_path)) {
    die('Ошибка: файл не найден на сервере.');
}

// Определяем MIME-тип
$ext = strtolower(pathinfo($doc['file_name'], PATHINFO_EXTENSION));
$mime_types = [
    'pdf' => 'application/pdf',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
];
$content_type = $mime_types[$ext] ?? 'application/octet-stream';

// Отправляем заголовки для СКАЧИВАНИЯ (attachment вместо inline)
header('Content-Type: ' . $content_type);
header('Content-Length: ' . filesize($full_path));
header('Content-Disposition: attachment; filename="' . basename($doc['file_name']) . '"');
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

ob_clean();
flush();
readfile($full_path);
exit;