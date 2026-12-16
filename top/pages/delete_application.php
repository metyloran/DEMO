<?php
// pages/delete_application.php
require_once __DIR__ . '/../helpers/db.php';

// Проверка авторизации
if (!isset($_SESSION['user'])) {
    header('Location: auth.php');
    exit;
}

$user = $_SESSION['user'];

// Получаем ID заявки
$app_id = (int)($_GET['id'] ?? 0);

if ($app_id <= 0) {
    header('Location: ' . ($user['role'] == 1 ? 'admin.php' : 'zayavki.php'));
    exit;
}

// Получаем заявку
$stmt = $pdo->prepare("SELECT * FROM applicatons WHERE id_application = ?");
$stmt->execute([$app_id]);
$app = $stmt->fetch();

if (!$app) {
    die('Заявка не найдена');
}

// Проверка прав
if ($user['role'] != 1) {
    if ($app['user_id'] != $user['id_user'] || $app['status_id'] != 1) {
        die('У вас нет прав для удаления этой заявки');
    }
}

try {
    $pdo->beginTransaction();

    // Удаляем физический файл
    $stmt_doc = $pdo->prepare("SELECT file_path FROM documents WHERE application_id = ?");
    $stmt_doc->execute([$app_id]);
    $doc = $stmt_doc->fetch();
    
    if ($doc) {
        $full_path = __DIR__ . '/..' . $doc['file_path'];
        if (file_exists($full_path)) {
            unlink($full_path);
        }
    }

    // Удаляем заявку (CASCADE удалит связанные записи)
    $stmt = $pdo->prepare("DELETE FROM applicatons WHERE id_application = ?");
    $stmt->execute([$app_id]);

    $pdo->commit();

    // Редирект
    if ($user['role'] == 1) {
        header('Location: admin.php?deleted=1');
    } else {
        header('Location: zayavki.php?deleted=1');
    }
    exit;
} catch (Exception $e) {
    $pdo->rollBack();
    die('Ошибка при удалении: ' . $e->getMessage());
}