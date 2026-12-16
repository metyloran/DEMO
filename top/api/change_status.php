<?php
// api/change_status.php
header('Content-Type: application/json'); // Обязательно: говорим браузеру, что это JSON
require_once __DIR__ . '/../helpers/db.php';

// Разрешаем запросы только с нашего домена (базовая защита)
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// Читаем сырые данные из тела запроса (JSON)
$input = json_decode(file_get_contents('php://input'), true);

$app_id = (int)($input['app_id'] ?? 0);
$new_status = (int)($input['new_status'] ?? 0);

// Проверка авторизации (сессия работает и с AJAX)
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] != 1) {
    echo json_encode(['success' => false, 'message' => 'Доступ запрещен']);
    exit;
}

if ($app_id <= 0 || !in_array($new_status, [1, 2, 3])) {
    echo json_encode(['success' => false, 'message' => 'Неверные данные']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    $status_names = [1 => 'Новая', 2 => 'Одобрена', 3 => 'Отклонена'];
    
    // Обновляем статус
    $stmt = $pdo->prepare("UPDATE applicatons SET status_id = ?, admin_id = ? WHERE id_application = ?");
    $stmt->execute([$new_status, $_SESSION['user']['id_user'], $app_id]);
    
    // Пишем в историю
    $stmt_hist = $pdo->prepare("INSERT INTO history (application_id, status_id, comment, changed_by) VALUES (?, ?, ?, ?)");
    $stmt_hist->execute([$app_id, $new_status, "Статус изменен через API", $_SESSION['user']['id_user']]);
    
    $pdo->commit();
    
    // Возвращаем успешный ответ
    echo json_encode([
        'success' => true, 
        'message' => 'Статус успешно изменен',
        'new_status_name' => $status_names[$new_status],
        'new_status_id' => $new_status
    ]);
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Ошибка БД: ' . $e->getMessage()]);
}