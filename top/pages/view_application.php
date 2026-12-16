<?php
// pages/view_application.php
require_once __DIR__ . '/../helpers/db.php';

// Проверка авторизации и прав администратора
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] ?? 0) != 1) {
    header('Location: auth.php');
    exit;
}

// 1. Получаем ID заявки
$app_id = (int)($_GET['app_id'] ?? $_GET['id'] ?? 0);

if ($app_id <= 0) {
    die('Ошибка: заявка не найдена (ID не указан)');
}

// 2. Получаем полную информацию о заявке + ОТЗЫВ (ОБНОВЛЕННЫЙ ЗАПРОС)
$stmt = $pdo->prepare("
    SELECT 
        a.*,
        u.full_name AS user_full_name,
        u.email AS user_email,
        t.branch_name,
        s.name AS status_name,
        r.review_text,
        r.rating
    FROM applicatons a
    JOIN users u ON a.user_id = u.id_user
    JOIN types t ON a.branch_id = t.id_branch
    JOIN statuses s ON a.status_id = s.id_statuses
    LEFT JOIN reviews r ON a.id_application = r.application_id
    WHERE a.id_application = ?
");
$stmt->execute([$app_id]);
$app = $stmt->fetch();

if (!$app) {
    die('Ошибка: заявка с ID ' . $app_id . ' не найдена в базе данных');
}

// 3. Получаем историю изменений (с полем changed_at)
$stmt_hist = $pdo->prepare("
    SELECT h.*, s.name AS status_name, u.full_name AS changed_by_name, h.changed_at
    FROM history h
    JOIN statuses s ON h.status_id = s.id_statuses
    JOIN users u ON h.changed_by = u.id_user
    WHERE h.application_id = ?
    ORDER BY h.id_history DESC
");
$stmt_hist->execute([$app_id]);
$history = $stmt_hist->fetchAll();

// 4. Получаем текущий комментарий из таблицы начислений (accruals)
$stmt_accrual = $pdo->prepare("SELECT comment FROM accruals WHERE application_id = ? ORDER BY id_accruals DESC LIMIT 1");
$stmt_accrual->execute([$app_id]);
$accrual_data = $stmt_accrual->fetch();
$accrual_comment = $accrual_data ? $accrual_data['comment'] : '';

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
            
            // Добавляем запись в историю с текущим временем
            $status_names = [1 => 'Новая', 2 => 'Одобрена', 3 => 'Отклонена'];
            $hist_comment = "Статус изменён на '{$status_names[$new_status]}'" . ($comment ? ". Комментарий: $comment" : '');
            $stmt_hist_insert = $pdo->prepare("
                INSERT INTO history (application_id, status_id, comment, changed_by, changed_at) 
                VALUES (?, ?, ?, ?, NOW())
            ");
            $stmt_hist_insert->execute([$app_id, $new_status, $hist_comment, $_SESSION['user']['id_user']]);
            
            // Сохраняем/обновляем комментарий в таблице accruals
            if (!empty($comment) || $new_status == 2 || $new_status == 3) {
                $stmt_check_accrual = $pdo->prepare("SELECT id_accruals FROM accruals WHERE application_id = ? ORDER BY id_accruals DESC LIMIT 1");
                $stmt_check_accrual->execute([$app_id]);
                $existing_accrual = $stmt_check_accrual->fetch();
                
                $accrual_status = ($new_status == 2) ? 'Назначено' : 'Отклонено';
                
                if ($existing_accrual) {
                    $stmt_accrual_update = $pdo->prepare("
                        UPDATE accruals 
                        SET accrual_status = ?, comment = ?, accrual_date = CURDATE() 
                        WHERE id_accruals = ?
                    ");
                    $stmt_accrual_update->execute([$accrual_status, $comment, $existing_accrual['id_accruals']]);
                } else {
                    $stmt_accrual_insert = $pdo->prepare("
                        INSERT INTO accruals (application_id, accrual_date, accrual_status, comment) 
                        VALUES (?, CURDATE(), ?, ?)
                    ");
                    $stmt_accrual_insert->execute([$app_id, $accrual_status, $comment]);
                }
            }
            
            $pdo->commit();
            $success = "Статус заявки №$app_id изменён на '{$status_names[$new_status]}'";
            
            // Обновляем данные в переменных для мгновенного отображения на странице
            $stmt->execute([$app_id]);
            $app = $stmt->fetch();
            $stmt_hist->execute([$app_id]);
            $history = $stmt_hist->fetchAll();
            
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
            <h3>👤 Информация о заявителе и ребенке</h3>
            <div class="detail-row">
                <span class="detail-label">ФИО заявителя:</span>
                <span class="detail-value"><?= htmlspecialchars($app['parent_fio']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">ФИО ребенка:</span>
                <span class="detail-value"><?= htmlspecialchars($app['child_fio']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Возраст ребенка:</span>
                <span class="detail-value"><?= htmlspecialchars($app['child_age']) ?> лет</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Контактный телефон:</span>
                <span class="detail-value"><?= htmlspecialchars($app['contact_phone']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Email аккаунта:</span>
                <span class="detail-value"><?= htmlspecialchars($app['user_email']) ?></span>
            </div>
        </div>

        <div class="detail-card">
            <h3>🏢 Детали заявки</h3>
            <div class="detail-row">
                <span class="detail-label">Выбранный филиал:</span>
                <span class="detail-value"><?= htmlspecialchars($app['branch_name']) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Дата создания:</span>
                <span class="detail-value"><?= date('d.m.Y H:i', strtotime($app['created_at'] ?? 'now')) ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Текущий статус:</span>
                <span class="badge badge-<?= $app['status_name'] === 'Одобрена' ? 'success' : ($app['status_name'] === 'Отклонена' ? 'danger' : 'warning') ?>">
                    <?= htmlspecialchars($app['status_name']) ?>
                </span>
            </div>
            <?php if ($app['admin_id']): ?>
            <div class="detail-row">
                <span class="detail-label">Курирующий админ:</span>
                <span class="detail-value">ID: <?= htmlspecialchars($app['admin_id']) ?></span>
            </div>
            <?php endif; ?>
        </div>

        <!-- Дополнительный комментарий заявителя -->
        <div class="detail-card full-width">
            <h3>📝 Дополнительная информация от заявителя</h3>
            <div class="reason-text" style="background: #f8f9fa; padding: 15px; border-radius: 6px; white-space: pre-wrap;">
                <?= $app['comment'] ? htmlspecialchars($app['comment']) : '<span class="text-muted">Комментарий не указан</span>' ?>
            </div>
        </div>

        <!-- ОТЗЫВ (Вместо документов) -->
        <div class="detail-card full-width">
            <h3>⭐ Отзыв о рассмотрении заявки</h3>
            <?php if (!empty($app['review_text'])): ?>
                <div style="background: #f8f9fa; padding: 20px; border-radius: 6px; border-left: 4px solid #ffc107;">
                    <div style="font-size: 1.2em; color: #ffc107; margin-bottom: 10px; letter-spacing: 1px;">
                        <?= str_repeat('★', $app['rating']) ?><?= str_repeat('☆', 5 - $app['rating']) ?> 
                        <span style="color: #666; font-size: 0.8em; vertical-align: middle;">(<?= $app['rating'] ?>/5)</span>
                    </div>
                    <p style="color: #333; font-size: 1.05em; line-height: 1.5; font-style: italic; margin: 0;">
                        "<?= htmlspecialchars($app['review_text']) ?>"
                    </p>
                </div>
            <?php else: ?>
                <p class="text-muted" style="padding: 20px; background: #f8f9fa; border-radius: 6px; font-style: italic;">
                    📭 Отзыв к этой заявке ещё не оставлен.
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
                        <div class="history-item" style="border-left: 3px solid #007bff; padding-left: 15px; margin-bottom: 15px;">
                            <div class="history-date" style="font-size: 0.9em; color: #666; margin-bottom: 5px;">
                                <?= date('d.m.Y H:i', strtotime($item['changed_at'] ?? 'now')) ?>
                            </div>
                            <div class="history-content">
                                <span class="badge badge-<?= $item['status_name'] === 'Одобрена' ? 'success' : ($item['status_name'] === 'Отклонена' ? 'danger' : 'warning') ?>">
                                    <?= htmlspecialchars($item['status_name']) ?>
                                </span>
                                <span class="history-author" style="font-weight: bold; margin-left: 10px;">
                                    <?= htmlspecialchars($item['changed_by_name']) ?>
                                </span>
                                <p class="history-comment" style="margin-top: 8px; color: #333;">
                                    <?= htmlspecialchars($item['comment']) ?>
                                </p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Смена статуса -->
        <div class="detail-card full-width">
            <h3>⚙️ Изменить статус заявки</h3>
            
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
                    <label for="comment">Комментарий (сохраняется в таблицу начислений):</label>
                    <textarea id="comment" name="comment" rows="4" placeholder="Например: Документы проверены, стипендия назначена."><?= htmlspecialchars($accrual_comment) ?></textarea>
                    <small class="form-text text-muted">
                        При смене статуса на "Одобрена" или "Отклонена" этот комментарий будет сохранён в таблицу <code>accruals</code>.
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