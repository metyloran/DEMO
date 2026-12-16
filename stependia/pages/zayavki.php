<?php
// pages/zayavki.php
require_once __DIR__ . '/../helpers/db.php';

// Проверка авторизации
if (!isset($_SESSION['user'])) {
    header('Location: auth.php');
    exit;
}

$user = $_SESSION['user'];
$page_title = 'Мои заявки';
$success_msg = '';
$error_msg = '';

// 1. Обработка отправки отзыва
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    $app_id = (int)$_POST['application_id'];
    $rating = (int)$_POST['rating'];
    $review_text = trim($_POST['review_text']);

    if ($rating >= 1 && $rating <= 5 && !empty($review_text)) {
        // Проверка: заявка должна быть рассмотрена (не "Новая") и отзыв ещё не оставлен
        $check = $pdo->prepare("
            SELECT a.id_application 
            FROM applicatons a
            LEFT JOIN reviews r ON a.id_application = r.application_id AND r.user_id = ?
            WHERE a.id_application = ? 
              AND a.status_id != 1
              AND a.user_id = ?
              AND r.id_reviews IS NULL
        ");
        $check->execute([$user['id_user'], $app_id, $user['id_user']]);
        
        if ($check->fetch()) {
            $stmt = $pdo->prepare("INSERT INTO reviews (user_id, application_id, review_text, rating) VALUES (?, ?, ?, ?)");
            $stmt->execute([$user['id_user'], $app_id, $review_text, $rating]);
            $success_msg = 'Спасибо! Ваш отзыв успешно добавлен.';
        } else {
            $error_msg = 'Не удалось оставить отзыв. Возможно, заявка ещё не рассмотрена или отзыв уже существует.';
        }
    } else {
        $error_msg = 'Пожалуйста, поставьте оценку и напишите текст отзыва.';
    }
}

// 2. Получение списка заявок пользователя
$stmt = $pdo->prepare("
    SELECT 
        a.id_application, 
        a.status_id,
        t.name AS type_name, 
        a.start_date, 
        a.end_date, 
        s.name AS status_name,
        acc.accrual_status, 
        acc.comment AS accrual_comment,
        r.id_reviews AS has_review,
        r.review_text,
        r.rating
    FROM applicatons a
    LEFT JOIN types t ON a.type_id = t.id_type
    LEFT JOIN statuses s ON a.status_id = s.id_statuses
    LEFT JOIN accruals acc ON a.id_application = acc.application_id
    LEFT JOIN reviews r ON a.id_application = r.application_id AND r.user_id = ?
    WHERE a.user_id = ?
    ORDER BY a.id_application DESC
");
$stmt->execute([$user['id_user'], $user['id_user']]);
$applications = $stmt->fetchAll();

ob_start();
?>

<section class="dashboard-section">
    <div class="dashboard-header">
        <h2>Мои заявки на стипендию</h2>
        <a href="./application_formation.php" class="btn btn-primary" style="width: auto;">+ Создать новую заявку</a>
    </div>

    <?php if ($success_msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success_msg) ?></div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <?php if (empty($applications)): ?>
        <p class="empty-state">У вас пока нет поданных заявок.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="applications-table">
                <thead>
                    <tr>
                        <th>№</th>
                        <th>Тип стипендии</th>
                        <th>Период</th>
                        <th>Статус</th>
                        <th>Комментарий администратора</th>
                        <th style="min-width: 300px;">Отзыв</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td><?= $app['id_application'] ?></td>
                            <td><?= htmlspecialchars($app['type_name']) ?></td>
                            <td><?= date('d.m.Y', strtotime($app['start_date'])) ?> – <?= date('d.m.Y', strtotime($app['end_date'])) ?></td>
                            <td>
                                <span class="badge badge-<?= $app['status_name'] === 'Одобрена' ? 'success' : ($app['status_name'] === 'Отклонена' ? 'danger' : 'warning') ?>">
                                    <?= htmlspecialchars($app['status_name']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($app['accrual_comment'])): ?>
                                    <small class="text-muted"><?= htmlspecialchars($app['accrual_comment']) ?></small>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php 
                                // Логика отображения отзыва
                                $is_reviewed = ($app['status_id'] != 1); // Статус не "Новая"
                                $has_review = !empty($app['has_review']);
                                ?>

                                <?php if ($has_review): ?>
                                    <!-- Отзыв уже оставлен -->
                                    <div class="review-display">
                                        <div class="review-stars">
                                            <?= str_repeat('⭐', $app['rating']) ?><?= str_repeat('☆', 5 - $app['rating']) ?>
                                            <span class="review-rating-num">(<?= $app['rating'] ?>/5)</span>
                                        </div>
                                        <p class="review-text-display"><?= htmlspecialchars($app['review_text']) ?></p>
                                    </div>
                                
                                <?php elseif ($is_reviewed): ?>
    <!-- Заявка рассмотрена, но отзыв ещё не оставлен -> Показываем форму со звёздами -->
                                    <form method="POST" class="review-form">
                                        <input type="hidden" name="application_id" value="<?= $app['id_application'] ?>">
                                        <input type="hidden" name="rating" id="rating_<?= $app['id_application'] ?>" value="5" required>

                                        <div class="form-group" style="margin-bottom: 8px;">
                                            <label style="font-size: 0.85rem; font-weight: 500; display: block; margin-bottom: 6px;">Ваша оценка:</label>
                                            <div class="star-rating" data-app="<?= $app['id_application'] ?>">
                                                <span class="star" data-value="1">★</span>
                                                <span class="star" data-value="2">★</span>
                                                <span class="star" data-value="3">★</span>
                                                <span class="star" data-value="4">★</span>
                                                <span class="star active" data-value="5">★</span>
                                            </div>
                                            <small class="rating-text" id="rating_text_<?= $app['id_application'] ?>">5 - Отлично</small>
                                        </div>

                                        <div class="form-group" style="margin-bottom: 8px;">
                                            <textarea name="review_text" rows="2" placeholder="Напишите отзыв о работе администрации..." required class="review-textarea"></textarea>
                                        </div>

                                        <button type="submit" name="submit_review" class="btn btn-sm btn-primary">Отправить отзыв</button>
                                    </form>

                                <?php else: ?>
                                    <!-- Заявка ещё не рассмотрена -->
                                    <span class="text-muted" style="font-style: italic;">
                                        Отзыв будет доступен после рассмотрения заявки
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<script>
// Интерактивные звёзды для оценки
document.addEventListener('DOMContentLoaded', function() {
    const ratingLabels = {
        1: '1 - Ужасно',
        2: '2 - Плохо',
        3: '3 - Нормально',
        4: '4 - Хорошо',
        5: '5 - Отлично'
    };

    document.querySelectorAll('.star-rating').forEach(ratingBlock => {
        const stars = ratingBlock.querySelectorAll('.star');
        const appId = ratingBlock.dataset.app;
        const hiddenInput = document.getElementById('rating_' + appId);
        const ratingText = document.getElementById('rating_text_' + appId);

        // Функция обновления отображения звёзд
        function updateStars(value) {
            stars.forEach(star => {
                const starValue = parseInt(star.dataset.value);
                if (starValue <= value) {
                    star.classList.add('active');
                } else {
                    star.classList.remove('active');
                }
            });
        }

        // Обработка клика по звезде
        stars.forEach(star => {
            star.addEventListener('click', function() {
                const value = parseInt(this.dataset.value);
                hiddenInput.value = value;
                updateStars(value);
                
                if (ratingText) {
                    ratingText.textContent = ratingLabels[value];
                }
            });

            // Эффект при наведении
            star.addEventListener('mouseenter', function() {
                const value = parseInt(this.dataset.value);
                stars.forEach(s => {
                    const sValue = parseInt(s.dataset.value);
                    if (sValue <= value) {
                        s.classList.add('hover');
                    } else {
                        s.classList.remove('hover');
                    }
                });
            });

            // Убрать эффект при уходе мыши
            star.addEventListener('mouseleave', function() {
                stars.forEach(s => {
                    s.classList.remove('hover');
                });
            });
        });
    });
});
</script>
<?php 
$page_content = ob_get_clean(); 
require_once __DIR__ . '/layout.php'; 
?>