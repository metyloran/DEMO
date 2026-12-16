<?php
// pages/application_formation.php
require_once __DIR__ . '/../helpers/db.php';

// 1. Проверка авторизации
if (!isset($_SESSION['user'])) {
    header('Location: auth.php');
    exit;
}

$user = $_SESSION['user'];
$page_title = 'Новая заявка';
$error = '';
$success = '';

// 2. Получаем список филиалов из таблицы types
$branches = $pdo->query("SELECT id_branch, branch_name FROM types ORDER BY id_branch")->fetchAll();

// 3. Обработка отправки формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $branch_id = (int)($_POST['branch_id'] ?? 0);
    $phone = trim($_POST['phone'] ?? '');
    $parent_fio = trim($_POST['parent_fio'] ?? '');
    $child_fio = trim($_POST['child_fio'] ?? '');
    $child_age = (int)($_POST['child_age'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');

    // Валидация данных
    if (!$branch_id) {
        $error = 'Пожалуйста, выберите филиал.';
    } elseif (empty($phone) || !preg_match('/^\+?[0-9\s\-\(\)]{10,20}$/', $phone)) {
        $error = 'Укажите корректный номер телефона (от 10 до 20 символов).';
    } elseif (mb_strlen($parent_fio, 'UTF-8') < 5) {
        $error = 'Укажите ваше полное ФИО.';
    } elseif (mb_strlen($child_fio, 'UTF-8') < 3) {
        $error = 'Укажите ФИО ребенка.';
    } elseif ($child_age <= 0 || $child_age > 18) {
        $error = 'Укажите корректный возраст ребенка (от 1 до 18 лет).';
    } 

    // Если ошибок нет, сохраняем данные
    if (empty($error)) {
        try {
            $pdo->beginTransaction();

            // 3.1. Создаем заявку в таблице applicatons (с опечаткой, как в оригинале)
            $stmt = $pdo->prepare("
                INSERT INTO applicatons (user_id, branch_id, contact_phone, parent_fio, child_fio, child_age, comment, status_id, admin_id) 
                VALUES (?, ?, ?, ?, ?, ?, ?, 1, NULL)
            ");
            $stmt->execute([$user['id_user'], $branch_id, $phone, $parent_fio, $child_fio, $child_age, $comment]);
            $app_id = $pdo->lastInsertId();

            

            
            // 3.4. Добавляем запись в историю изменений
            $hist_comment = 'Заявка создана. Загружено файлов: ';
            $stmt_hist = $pdo->prepare("
                INSERT INTO history (application_id, status_id, comment, changed_by) 
                VALUES (?, 1, ?, ?)
            ");
            $stmt_hist->execute([$app_id, $hist_comment, $user['id_user']]);

            $pdo->commit();
            $success = "Заявка успешно создана! ";
            
            // Очищаем POST, чтобы форма не показывала старые данные
            $_POST = []; 
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Ошибка при сохранении заявки: ' . $e->getMessage();
        }
    }
}

ob_start();
?>

<section class="auth-section">
    <div class="auth-card" style="max-width: 600px;">
        <h2>Формирование новой заявки</h2>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($success) ?> <br>
                <a href="zayavki.php" style="color: inherit; text-decoration: underline;">Перейти к моим заявкам</a>
            </div>
        <?php else: ?>
            <form method="POST" action="" class="auth-form" enctype="multipart/form-data">
                
                <!-- Выбор филиала -->
                <div class="form-group">
                    <label for="branch_id">Филиал *</label>
                    <select id="branch_id" name="branch_id" required>
                        <option value="">-- Выберите филиал --</option>
                        <?php foreach ($branches as $branch): ?>
                            <option value="<?= $branch['id_branch'] ?>" <?= (($_POST['branch_id'] ?? '') == $branch['id_branch']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($branch['branch_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Контактный телефон -->
                <div class="form-group">
                    <label for="phone">Номер телефона *</label>
                    <input type="tel" id="phone" name="phone" placeholder="+7 (999) 000-00-00" 
                           value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" required>
                </div>

                <!-- ФИО Заявителя -->
                <div class="form-group">
                    <label for="parent_fio">Ваше ФИО (полностью) *</label>
                    <input type="text" id="parent_fio" name="parent_fio" placeholder="Иванов Иван Иванович" 
                           value="<?= htmlspecialchars($_POST['parent_fio'] ?? '') ?>" required>
                </div>

                <!-- ФИО Ребенка -->
                <div class="form-group">
                    <label for="child_fio">ФИО ребенка *</label>
                    <input type="text" id="child_fio" name="child_fio" placeholder="Иванова Мария Ивановна" 
                           value="<?= htmlspecialchars($_POST['child_fio'] ?? '') ?>" required>
                </div>

                <!-- Возраст ребенка -->
                <div class="form-group">
                    <label for="child_age">Возраст ребенка (полных лет) *</label>
                    <input type="number" id="child_age" name="child_age" min="1" max="18" 
                           value="<?= htmlspecialchars($_POST['child_age'] ?? '') ?>" required>
                </div>

                <!-- Дополнительный комментарий -->
                <div class="form-group">
                    <label for="comment">Дополнительная информация</label>
                    <textarea id="comment" name="comment" rows="3" placeholder="Особые примечания, если есть..."><?= htmlspecialchars($_POST['comment'] ?? '') ?></textarea>
                </div>

                <!-- Документы -->
                

                <button type="submit" class="btn btn-primary">Отправить заявку</button>
                <a href="zayavki.php" class="btn btn-secondary" style="display: block; text-align: center; margin-top: 10px; text-decoration: none;">Отмена</a>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php 
$page_content = ob_get_clean(); 
require_once __DIR__ . '/layout.php'; 
?>