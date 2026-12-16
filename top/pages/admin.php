<?php
// pages/admin.php
require_once __DIR__ . '/../helpers/db.php';

// Проверка: только админ
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] ?? 0) != 1) {
    header('Location: auth.php');
    exit;
}

$page_title = 'Панель администратора';
$success = '';
$error = '';

if (isset($_GET['deleted']) && $_GET['deleted'] == 1) {
    $success = 'Заявка успешно удалена';
}

// Обработка смены статуса заявки (поддерживает и обычный POST, и AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_status'])) {
    $app_id = (int)$_POST['application_id'];
    $new_status = (int)$_POST['new_status'];
    
    if (in_array($new_status, [1, 2, 3])) {
        try {
            $pdo->beginTransaction();
            
            // Обновляем статус и назначаем текущего админа
            $stmt = $pdo->prepare("UPDATE applicatons SET status_id = ?, admin_id = ? WHERE id_application = ?");
            $stmt->execute([$new_status, $_SESSION['user']['id_user'], $app_id]);
            
            // Добавляем запись в историю с указанием времени (changed_at)
            $status_names = [1 => 'Новая', 2 => 'Одобрена', 3 => 'Отклонена'];
            $stmt_hist = $pdo->prepare("
                INSERT INTO history (application_id, status_id, comment, changed_by, changed_at) 
                VALUES (?, ?, ?, ?, NOW())
            ");
            $stmt_hist->execute([
                $app_id, 
                $new_status, 
                "Статус изменён на '{$status_names[$new_status]}'", 
                $_SESSION['user']['id_user']
            ]);
            
            $pdo->commit();
            
            // Если это AJAX-запрос, возвращаем JSON
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => "Статус изменён на '{$status_names[$new_status]}'"]);
                exit;
            }
            
            $success = "Статус заявки №$app_id изменён на '{$status_names[$new_status]}'";
        } catch (Exception $e) {
            $pdo->rollBack();
            
            // Если это AJAX-запрос и произошла ошибка
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Ошибка: ' . $e->getMessage()]);
                exit;
            }
            
            $error = 'Ошибка: ' . $e->getMessage();
        }
    }
}

// Получаем все заявки С ОТЗЫВАМИ (добавлен LEFT JOIN reviews)
$stmt = $pdo->query("
    SELECT 
        a.id_application,
        a.parent_fio,
        a.child_fio,
        a.child_age,
        a.contact_phone,
        a.created_at,
        a.status_id,
        t.branch_name,
        s.name AS status_name,
        u.full_name AS user_full_name,
        r.review_text,
        r.rating
    FROM applicatons a
    JOIN users u ON a.user_id = u.id_user
    JOIN types t ON a.branch_id = t.id_branch
    JOIN statuses s ON a.status_id = s.id_statuses
    LEFT JOIN reviews r ON a.id_application = r.application_id
    ORDER BY a.id_application DESC
");
$applications = $stmt->fetchAll();

ob_start();
?>

<section class="dashboard-section">
    <h2>Панель администратора — Все заявки</h2>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (empty($applications)): ?>
        <p class="empty-state">Заявок пока нет.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="applications-table">
                <thead>
                    <tr>
                        <th>№</th>
                        <th>Дата создания</th>
                        <th>Филиал</th>
                        <th>Заявитель и Ребенок</th>
                        <th>Телефон</th>
                        <th>Статус</th>
                        <th>Отзыв</th> <!-- ЗАМЕНЕНО: было "Документы" -->
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td><strong><?= $app['id_application'] ?></strong></td>
                            <td><?= date('d.m.Y H:i', strtotime($app['created_at'])) ?></td>
                            <td><?= htmlspecialchars($app['branch_name']) ?></td>
                            <td>
                                <div style="font-weight: 600;"><?= htmlspecialchars($app['parent_fio']) ?></div>
                                <small class="text-muted">
                                    Реб: <?= htmlspecialchars($app['child_fio']) ?> 
                                    (<?= htmlspecialchars($app['child_age']) ?> лет)
                                </small>
                            </td>
                            <td><?= htmlspecialchars($app['contact_phone']) ?></td>
                            <td>
                                <span class="badge badge-<?= $app['status_name'] === 'Одобрена' ? 'success' : ($app['status_name'] === 'Отклонена' ? 'danger' : 'warning') ?>">
                                    <?= htmlspecialchars($app['status_name']) ?>
                                </span>
                            </td>
                            
                            <!-- ЗАМЕНЕНО: Отображение отзыва вместо документов -->
                            <td>
                                <?php if (!empty($app['review_text'])): ?>
                                    <div style="font-size: 0.9em; max-width: 250px;">
                                        <div style="color: #ffc107; margin-bottom: 4px; letter-spacing: 1px;">
                                            <?= str_repeat('★', $app['rating']) ?><?= str_repeat('☆', 5 - $app['rating']) ?> 
                                            <span style="color: #666; font-size: 0.85em;">(<?= $app['rating'] ?>/5)</span>
                                        </div>
                                        <div style="color: #333; background: #f8f9fa; padding: 8px; border-radius: 4px; font-style: italic; border-left: 3px solid #ffc107;">
                                            "<?= htmlspecialchars($app['review_text']) ?>"
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.9em; font-style: italic;">Отзыв не оставлен</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <!-- Форма смены статуса (AJAX) -->
                                <form class="ajax-status-form" data-app-id="<?= $app['id_application'] ?>" style="display: flex; gap: 5px; flex-direction: column; margin-bottom: 8px;">
                                    <div style="display: flex; gap: 5px;">
                                        <select name="new_status" class="review-select ajax-status-select" style="padding: 4px; border-radius: 4px; border: 1px solid #ccc;">
                                            <option value="1" <?= $app['status_id'] == 1 ? 'selected' : '' ?>>Новая</option>
                                            <option value="2" <?= $app['status_id'] == 2 ? 'selected' : '' ?>>Одобрена</option>
                                            <option value="3" <?= $app['status_id'] == 3 ? 'selected' : '' ?>>Отклонена</option>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-primary ajax-submit-btn" style="padding: 4px 8px;">
                                            <span class="btn-text">OK</span>
                                            <span class="btn-loader" style="display: none;">⏳</span>
                                        </button>
                                    </div>
                                    <div class="ajax-message" style="font-size: 0.75rem; margin-top: 3px; min-height: 16px;"></div>
                                </form>

                                <!-- Кнопки действий -->
                                <div style="display: flex; gap: 5px; flex-wrap: wrap;">
                                    <a href="view_application.php?app_id=<?= $app['id_application'] ?>" class="btn btn-sm btn-info" style="text-decoration: none; padding: 4px 8px; font-size: 0.85em;">
                                        📋 Подробнее
                                    </a>
                                    <a href="delete_application.php?id=<?= $app['id_application'] ?>" 
                                       class="btn btn-sm btn-danger" style="text-decoration: none; padding: 4px 8px; font-size: 0.85em;"
                                       onclick="return confirm('Вы уверены, что хотите удалить заявку №<?= $app['id_application'] ?>? Это действие необратимо.');">
                                        🗑️
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Скрипт для AJAX-обновления статуса без перезагрузки страницы -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.ajax-status-form').forEach(form => {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const btn = this.querySelector('.ajax-submit-btn');
            const btnText = this.querySelector('.btn-text');
            const btnLoader = this.querySelector('.btn-loader');
            const messageDiv = this.querySelector('.ajax-message');
            
            // Блокируем кнопку на время запроса
            btn.disabled = true;
            btnText.style.display = 'none';
            btnLoader.style.display = 'inline';
            messageDiv.textContent = '';
            messageDiv.style.color = '#666';

            const formData = new FormData(this);
            formData.append('change_status', '1');

            fetch(window.location.href, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    messageDiv.textContent = data.message;
                    messageDiv.style.color = 'green';
                    // Обновляем бейдж статуса визуально
                    const row = this.closest('tr');
                    const badge = row.querySelector('.badge');
                    badge.className = 'badge badge-' + (data.message.includes('Одобрена') ? 'success' : (data.message.includes('Отклонена') ? 'danger' : 'warning'));
                    badge.textContent = data.message.replace('Статус изменён на ', '');
                } else {
                    messageDiv.textContent = data.message;
                    messageDiv.style.color = 'red';
                }
            })
            .catch(err => {
                messageDiv.textContent = 'Ошибка сети';
                messageDiv.style.color = 'red';
            })
            .finally(() => {
                btn.disabled = false;
                btnText.style.display = 'inline';
                btnLoader.style.display = 'none';
            });
        });
    });
});
</script>

<?php 
$page_content = ob_get_clean(); 
require_once __DIR__ . '/layout.php'; 
?>