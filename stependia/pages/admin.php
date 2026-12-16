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

// Обработка смены статуса заявки
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_status'])) {
    $app_id = (int)$_POST['application_id'];
    $new_status = (int)$_POST['new_status'];
    
    if (in_array($new_status, [1, 2, 3])) {
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("UPDATE applicatons SET status_id = ?, admin_id = ? WHERE id_application = ?");
            $stmt->execute([$new_status, $_SESSION['user']['id_user'], $app_id]);
            
            $status_names = [1 => 'Новая', 2 => 'Одобрена', 3 => 'Отклонена'];
            $stmt_hist = $pdo->prepare("INSERT INTO history (application_id, status_id, comment, changed_by) VALUES (?, ?, ?, ?)");
            $stmt_hist->execute([$app_id, $new_status, "Статус изменён на '{$status_names[$new_status]}'", $_SESSION['user']['id_user']]);
            
            $pdo->commit();
            $success = "Статус заявки №$app_id изменён на '{$status_names[$new_status]}'";
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Ошибка: ' . $e->getMessage();
        }
    }
}

// Получаем все заявки
$stmt = $pdo->query("
    SELECT a.*, u.full_name, t.name AS type_name, s.name AS status_name
    FROM applicatons a
    JOIN users u ON a.user_id = u.id_user
    JOIN types t ON a.type_id = t.id_type
    JOIN statuses s ON a.status_id = s.id_statuses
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
                        <th>Студент</th>
                        <th>Тип</th>
                        <th>Основание</th>
                        <th>Период</th>
                        <th>Статус</th>
                        <th>Документ</th>
                        <th>Действие</th>
                        <th>Удалить</th>
                        <th>Инфо</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($applications as $app): ?>
                        <?php
                        // ✅ ИСПРАВЛЕНО: получаем ВСЕ документы заявки
                        $stmt_doc = $pdo->prepare("
                            SELECT * FROM documents 
                            WHERE application_id = ? 
                            ORDER BY id_documents ASC
                        ");
                        $stmt_doc->execute([$app['id_application']]);
                        $documents = $stmt_doc->fetchAll();
                        ?>
                        <tr>
                            <td><?= $app['id_application'] ?></td>
                            <td><?= htmlspecialchars($app['full_name']) ?></td>
                            <td><?= htmlspecialchars($app['type_name']) ?></td>
                            <td><small><?= htmlspecialchars(mb_substr($app['reason'], 0, 50)) ?>...</small></td>
                            <td><?= date('d.m.Y', strtotime($app['start_date'])) ?> – <?= date('d.m.Y', strtotime($app['end_date'])) ?></td>
                            <td>
                                <span class="badge badge-<?= $app['status_name'] === 'Одобрена' ? 'success' : ($app['status_name'] === 'Отклонена' ? 'danger' : 'warning') ?>">
                                    <?= htmlspecialchars($app['status_name']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($documents)): ?>
                                    <?php foreach ($documents as $doc): ?>
                                        <div class="doc-action-row">
                                            <a href="view_document.php?doc_id=<?= $doc['id_documents'] ?>&app_id=<?= $app['id_application'] ?>" 
                                               target="_blank" class="btn-doc-view" title="Просмотреть">
                                                👁️ <?= htmlspecialchars(mb_substr($doc['file_name'], 0, 20)) ?>
                                            </a>
                                            <a href="download_document.php?doc_id=<?= $doc['id_documents'] ?>&app_id=<?= $app['id_application'] ?>" 
                                               class="btn-doc-download" title="Скачать">
                                                ⬇️
                                            </a>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="text-muted">Нет документов</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form class="ajax-status-form" data-app-id="<?= $app['id_application'] ?>" style="display: flex; gap: 5px; flex-direction: column;">
                                    <div style="display: flex; gap: 5px;">
                                        <select name="new_status" class="review-select ajax-status-select">
                                            <option value="1" <?= $app['status_id'] == 1 ? 'selected' : '' ?>>Новая</option>
                                            <option value="2" <?= $app['status_id'] == 2 ? 'selected' : '' ?>>Одобрена</option>
                                            <option value="3" <?= $app['status_id'] == 3 ? 'selected' : '' ?>>Отклонена</option>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-primary ajax-submit-btn">
                                            <span class="btn-text">Применить</span>
                                            <span class="btn-loader" style="display: none;">⏳</span>
                                        </button>
                                    </div>
                                    <div class="ajax-message" style="font-size: 0.8rem; margin-top: 5px; min-height: 18px;"></div>
                                </form>
                            </td>
                            <td>
                                <a href="delete_application.php?id=<?= $app['id_application'] ?>" 
                                   class="btn btn-sm btn-danger"
                                   onclick="return confirm('Вы уверены, что хотите удалить заявку №<?= $app['id_application'] ?>? Это действие необратимо.');">
                                    🗑️ Удалить
                                </a>
                            </td>
                            <td>
                                <!-- ✅ Исправлено: ссылка всегда ведёт на заявку -->
                                <a href="view_application.php?app_id=<?= $app['id_application'] ?>" class="btn btn-sm btn-info">
                                    📋 Подробнее
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php 
$page_content = ob_get_clean(); 
require_once __DIR__ . '/layout.php'; 
?>