<?php
// pages/view_application.php
require_once __DIR__ . '/../helpers/db.php';

// Проверка авторизации и прав администратора
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] ?? 0) != 1) {
    header('Location: auth.php');
    exit;
}

// 1. Получаем ID ЗАЯВКИ (а не документа!)
$app_id = (int)($_GET['app_id'] ?? $_GET['id'] ?? 0);

if ($app_id <= 0) {
    die('Ошибка: заявка не найдена (ID не указан)');
}

// 2. Получаем полную информацию о ЗАЯВКЕ
$stmt = $pdo->prepare("
    SELECT 
        a.*,
        u.full_name AS student_name,
        u.email AS student_email,
        u.phone AS student_phone,
        t.name AS type_name,
        t.description AS type_description,
        s.name AS status_name
    FROM applicatons a
    JOIN users u ON a.user_id = u.id_user
    JOIN types t ON a.type_id = t.id_type
    JOIN statuses s ON a.status_id = s.id_statuses
    WHERE a.id_application = ?
");
$stmt->execute([$app_id]);
$app = $stmt->fetch();

if (!$app) {
    die('Ошибка: заявка с ID ' . $app_id . ' не найдена в базе данных');
}
$stmt_doc = $pdo->prepare("SELECT * FROM documents WHERE application_id = ? ORDER BY id_documents ASC");
$stmt_doc->execute([$app_id]);
$documents = $stmt_doc->fetchAll();


// 4. Получаем историю изменений этой заявки
$stmt_hist = $pdo->prepare("
    SELECT h.*, s.name AS status_name, u.full_name AS changed_by_name
    FROM history h
    JOIN statuses s ON h.status_id = s.id_statuses
    JOIN users u ON h.changed_by = u.id_user
    WHERE h.application_id = ?
    ORDER BY h.id_history DESC
");
$stmt_hist->execute([$app_id]);
$history = $stmt_hist->fetchAll();

// 5. Обработка смены статуса
// 5. Обработка смены статуса
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_status'])) {
    $new_status = (int)$_POST['new_status'];
    $comment = trim($_POST['comment'] ?? '');
    
    if (in_array($new_status, [1, 2, 3])) {
        try {
            $pdo->beginTransaction();
            
            // Обновляем статус и назначаем админа
            $stmt_update = $pdo->prepare("UPDATE applicatons SET status_id = ?, admin_id = ? WHERE id_application = ?");
            $stmt_update->execute([$new_status, $_SESSION['user']['id_user'], $app_id]);
            
            // Добавляем запись в историю
            $status_names = [1 => 'Новая', 2 => 'Одобрена', 3 => 'Отклонена'];
            $hist_comment = "Статус изменён на '{$status_names[$new_status]}'" . ($comment ? ". Комментарий: $comment" : '');
            $stmt_hist_insert = $pdo->prepare("INSERT INTO history (application_id, status_id, comment, changed_by) VALUES (?, ?, ?, ?)");
            $stmt_hist_insert->execute([$app_id, $new_status, $hist_comment, $_SESSION['user']['id_user']]);
            
            // ДОБАВЛЕНО: Сохраняем комментарий в таблицу accruals
            if (!empty($comment)) {
                // Проверяем, есть ли уже запись в accruals для этой заявки
                $stmt_check_accrual = $pdo->prepare("SELECT id_accruals FROM accruals WHERE application_id = ? ORDER BY id_accruals DESC LIMIT 1");
                $stmt_check_accrual->execute([$app_id]);
                $existing_accrual = $stmt_check_accrual->fetch();
                
                if ($new_status == 2) { // Если заявка одобрена
                    if ($existing_accrual) {
                        // Обновляем существующую запись
                        $stmt_accrual = $pdo->prepare("
                            UPDATE accruals 
                            SET accrual_status = 'Назначено', 
                                comment = ?, 
                                accrual_date = CURDATE() 
                            WHERE id_accruals = ?
                        ");
                        $stmt_accrual->execute([$comment, $existing_accrual['id_accruals']]);
                    } else {
                        // Создаём новую запись
                        $stmt_accrual = $pdo->prepare("
                            INSERT INTO accruals (application_id, accrual_date, accrual_status, comment) 
                            VALUES (?, CURDATE(), 'Назначено', ?)
                        ");
                        $stmt_accrual->execute([$app_id, $comment]);
                    }
                } elseif ($new_status == 3) { // Если заявка отклонена
                    if ($existing_accrual) {
                        // Обновляем статус на "Отклонено"
                        $stmt_accrual = $pdo->prepare("
                            UPDATE accruals 
                            SET accrual_status = 'Отклонено', 
                                comment = ? 
                            WHERE id_accruals = ?
                        ");
                        $stmt_accrual->execute([$comment, $existing_accrual['id_accruals']]);
                    } else {
                        // Создаём запись с пометкой об отказе
                        $stmt_accrual = $pdo->prepare("
                            INSERT INTO accruals (application_id, accrual_date, accrual_status, comment) 
                            VALUES (?, CURDATE(), 'Отклонено', ?)
                        ");
                        $stmt_accrual->execute([$app_id, $comment]);
                    }
                }
            }
            
            $pdo->commit();
            $success = "Статус заявки №$app_id изменён на '{$status_names[$new_status]}'";
            
            // Обновляем данные в переменной $app для отображения на странице
            $stmt->execute([$app_id]);
            $app = $stmt->fetch();
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Ошибка: ' . $e->getMessage();
        }
    }
}

$page_title = 'Просмотр заявки №' . $app_id;

ob_start();
?>

<section class="application-detail">
    <div class="detail-header">
        <h2>Заявка №<?= $app_id ?></h2>
        <a href="admin.php" class="btn btn-secondary">← Назад к списку</a>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="detail-grid">
        <!-- Основная информация -->
        <div class="detail-card">
            <h3>Информация о заявке</h3>
            <div class="detail-row">
                <span class="detail-label">Студент:</span>
                <span class="detail-value"><?= htmlspecialchars($app['student_name']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Email:</span>
                <span class="detail-value"><?= htmlspecialchars($app['student_email']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Телефон:</span>
                <span class="detail-value"><?= htmlspecialchars($app['student_phone']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Тип стипендии:</span>
                <span class="detail-value"><?= htmlspecialchars($app['type_name']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Период:</span>
                <span class="detail-value"><?= date('d.m.Y', strtotime($app['start_date'])) ?> – <?= date('d.m.Y', strtotime($app['end_date'])) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Текущий статус:</span>
                <span class="badge badge-<?= $app['status_name'] === 'Одобрена' ? 'success' : ($app['status_name'] === 'Отклонена' ? 'danger' : 'warning') ?>">
                    <?= htmlspecialchars($app['status_name']) ?>
                </span>
            </div>
        </div>

        <!-- Основание (полный текст) -->
        <div class="detail-card full-width">
            <h3>📝 Основание для назначения</h3>
            <div class="reason-text">
                <?= nl2br(htmlspecialchars($app['reason'])) ?>
            </div>
        </div>

        <!-- Документы -->
        <!-- Документы -->
<div class="detail-card">
    <h3>📄 Подтверждающие документы</h3>
    <?php if (!empty($documents)): ?>
        <div class="document-info">
            <?php foreach ($documents as $index => $d): ?>
                <div class="document-item">
                    <p style="margin: 8px 0;"><strong>📎 Имя файла:</strong> <?= htmlspecialchars($d['file_name']) ?></p>
                    <p style="margin: 8px 0;"><strong>📦 Размер:</strong> <?= round($d['file_size'] / 1024, 2) ?> КБ</p>
                    <p style="margin: 8px 0;"><strong>📅 Загружен:</strong> <?= date('d.m.Y H:i', strtotime($d['upload_at'])) ?></p>
                    <div class="document-actions">
                        <a href="view_document.php?doc_id=<?= $d['id_documents'] ?>&app_id=<?= $app_id ?>" 
                           target="_blank" class="btn btn-sm btn-info">
                            👁️ Просмотреть
                        </a>
                        <a href="download_document.php?doc_id=<?= $d['id_documents'] ?>&app_id=<?= $app_id ?>" 
                           class="btn btn-sm btn-primary">
                            ⬇️ Скачать
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="text-muted" style="padding: 20px; background: #f8f9fa; border-radius: 6px;">
            📭 Документы не прикреплены к этой заявке
        </p>
    <?php endif; ?>
</div>

        <!-- История изменений -->
        <div class="detail-card full-width">
            <h3>📋 История изменений</h3>
            <?php if (empty($history)): ?>
                <p class="text-muted">История пуста</p>
            <?php else: ?>
                <div class="history-list">
                    <?php foreach ($history as $item): ?>
                        <div class="history-item">
                            <div class="history-date"><?= date('d.m.Y H:i', strtotime($app['start_date'])) ?></div> <!-- Можно добавить колонку changed_at в БД, пока берем дату заявки -->
                            <div class="history-content">
                                <span class="badge badge-<?= $item['status_name'] === 'Одобрена' ? 'success' : ($item['status_name'] === 'Отклонена' ? 'danger' : 'warning') ?>">
                                    <?= htmlspecialchars($item['status_name']) ?>
                                </span>
                                <span class="history-author"><?= htmlspecialchars($item['changed_by_name']) ?></span>
                                <p class="history-comment"><?= htmlspecialchars($item['comment']) ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Смена статуса -->
        <!-- Смена статуса -->
<div class="detail-card full-width">
    <h3>⚙️ Изменить статус заявки</h3>
    
    <?php if (!empty($accrual_comment)): ?>
        <div class="current-comment">
            <strong>Текущий комментарий бухгалтера:</strong>
            <p><?= htmlspecialchars($accrual_comment) ?></p>
        </div>
    <?php endif; ?>
    
    <form method="POST" class="status-form">
        <div class="form-group">
            <label for="new_status">Новый статус:</label>
            <select id="new_status" name="new_status" required>
                <option value="1" <?= $app['status_id'] == 1 ? 'selected' : '' ?>>Новая</option>
                <option value="2" <?= $app['status_id'] == 2 ? 'selected' : '' ?>>Одобрена</option>
                <option value="3" <?= $app['status_id'] == 3 ? 'selected' : '' ?>>Отклонена</option>
            </select>
        </div>
        <div class="form-group">
            <label for="comment">Комментарий бухгалтера (сохраняется в accruals):</label>
            <textarea id="comment" name="comment" rows="4" placeholder="Например: Документы проверены, стипендия назначена с сентября 2025 г. в размере 5000 руб."><?= htmlspecialchars($accrual_comment) ?></textarea>
            <small class="form-text text-muted">
                При одобрении заявки комментарий будет сохранён в таблицу начислений (accruals) со статусом "Назначено".
            </small>
        </div>
        <button type="submit" name="change_status" class="btn btn-primary">Сохранить изменения</button>
    </form>
</div>
    </div>
</section>

<?php 
$page_content = ob_get_clean(); 
require_once __DIR__ . '/layout.php'; 
?>