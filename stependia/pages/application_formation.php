<?php
// pages/application_formation.php
require_once __DIR__ . '/../helpers/db.php';

if (!isset($_SESSION['user'])) {
    header('Location: auth.php');
    exit;
}

$user = $_SESSION['user'];
$page_title = 'Новая заявка';
$error = '';
$success = '';

// Получаем типы стипендий
$types = $pdo->query("SELECT id_type, name FROM types ORDER BY id_type")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type_id = (int)($_POST['type_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    
    // Валидация полей
    if (!$type_id) {
        $error = 'Выберите тип стипендии.';
    } elseif (empty($reason)) {
        $error = 'Укажите основание для назначения.';
    } elseif (empty($start_date) || empty($end_date)) {
        $error = 'Укажите период назначения.';
    } elseif ($start_date > $end_date) {
        $error = 'Дата начала не может быть позже даты окончания.';
    } elseif (!isset($_FILES['documents']) || empty($_FILES['documents']['name'][0])) {
        $error = 'Необходимо загрузить хотя бы один подтверждающий документ.';
    } else {
        $files = $_FILES['documents'];
        $allowed_types = ['application/pdf', 'image/jpeg', 'image/jpg'];
        $allowed_ext = ['pdf', 'jpg', 'jpeg'];
        $max_size = 10 * 1024 * 1024;
        $max_files = 5;
        
        $file_count = count($files['name']);
        if ($file_count > $max_files) {
            $error = "Можно загрузить не более $max_files файлов. Вы выбрали: $file_count.";
        } else {
            $valid_files = true;
            $file_errors = [];
            
            for ($i = 0; $i < $file_count; $i++) {
                if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                    $upload_errors = [
                        UPLOAD_ERR_INI_SIZE   => 'Файл превышает upload_max_filesize',
                        UPLOAD_ERR_FORM_SIZE  => 'Файл превышает MAX_FILE_SIZE',
                        UPLOAD_ERR_PARTIAL    => 'Файл загружен частично',
                        UPLOAD_ERR_NO_FILE    => 'Файл не был загружен',
                        UPLOAD_ERR_NO_TMP_DIR => 'Отсутствует временная папка',
                        UPLOAD_ERR_CANT_WRITE => 'Не удалось записать файл',
                    ];
                    $file_errors[] = 'Файл "' . $files['name'][$i] . '": ' . ($upload_errors[$files['error'][$i]] ?? 'Неизвестная ошибка');
                    $valid_files = false;
                } else {
                    $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
                    if (!in_array($files['type'][$i], $allowed_types) && !in_array($ext, $allowed_ext)) {
                        $file_errors[] = 'Файл "' . $files['name'][$i] . '": недопустимый формат.';
                        $valid_files = false;
                    } elseif ($files['size'][$i] > $max_size) {
                        $file_errors[] = 'Файл "' . $files['name'][$i] . '": слишком большой (макс. 10 МБ).';
                        $valid_files = false;
                    }
                }
            }
            
            if (!$valid_files) {
                $error = implode('<br>', $file_errors);
            } else {
                try {
                    $pdo->beginTransaction();

                    // 1. Создаем заявку
                    $stmt = $pdo->prepare("
                        INSERT INTO applicatons (user_id, type_id, reason, start_date, end_date, status_id, admin_id) 
                        VALUES (?, ?, ?, ?, ?, 1, NULL)
                    ");
                    $stmt->execute([$user['id_user'], $type_id, $reason, $start_date, $end_date]);
                    $app_id = $pdo->lastInsertId();

                    // 2. Подготавливаем папку
                    $upload_dir = __DIR__ . '/../media/docs/';
                    if (!is_dir($upload_dir)) {
                        if (!mkdir($upload_dir, 0755, true)) {
                            throw new Exception("Не удалось создать папку $upload_dir");
                        }
                    }

                    // 3. Обрабатываем каждый файл
                    $uploaded_count = 0;
                    for ($i = 0; $i < $file_count; $i++) {
                        $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
                        $new_filename = 'doc_' . $app_id . '_' . $i . '_' . time() . '.' . $ext;
                        $file_path = '/media/docs/' . $new_filename;
                        $full_path = $upload_dir . $new_filename;

                        if (move_uploaded_file($files['tmp_name'][$i], $full_path)) {
                            $stmt_doc = $pdo->prepare("
                                INSERT INTO documents (application_id, file_name, file_path, file_size, upload_at) 
                                VALUES (?, ?, ?, ?, NOW())
                            ");
                            $stmt_doc->execute([$app_id, $files['name'][$i], $file_path, $files['size'][$i]]);
                            $uploaded_count++;
                        }
                    }

                    // 4. ✅ ИСПРАВЛЕНО: Добавляем запись в историю
                    $hist_comment = 'Заявка создана. Загружено файлов: ' . $uploaded_count;
                    $stmt_hist = $pdo->prepare("
                        INSERT INTO history (application_id, status_id, comment, changed_by) 
                        VALUES (?, 1, ?, ?)
                    ");
                    $stmt_hist->execute([$app_id, $hist_comment, $user['id_user']]);

                    $pdo->commit();
                    $success = "Заявка успешно создана! Загружено файлов: $uploaded_count.";
                    $_POST = []; 
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = 'Ошибка при сохранении заявки: ' . $e->getMessage();
                }
            }
        }
    }
}

ob_start();
?>

<section class="auth-section">
    <div class="auth-card" style="max-width: 600px;">
        <h2>Формирование новой заявки</h2>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= $error ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success">
                <?= $success ?> <br>
                <a href="zayavki.php" style="color: inherit; text-decoration: underline;">Перейти к моим заявкам</a>
            </div>
        <?php else: ?>
            <form method="POST" action="" class="auth-form" enctype="multipart/form-data">
                <div class="form-group">
                    <label for="type_id">Тип стипендии *</label>
                    <select id="type_id" name="type_id" required>
                        <option value="">-- Выберите тип --</option>
                        <?php foreach ($types as $type): ?>
                            <option value="<?= $type['id_type'] ?>" <?= (($_POST['type_id'] ?? '') == $type['id_type']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($type['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="reason">Основание для назначения *</label>
                    <textarea id="reason" name="reason" rows="4" required placeholder="Опишите причину"><?= htmlspecialchars($_POST['reason'] ?? '') ?></textarea>
                </div>

                <div class="form-group" style="display: flex; gap: 15px;">
                    <div style="flex: 1;">
                        <label for="start_date">Дата начала *</label>
                        <input type="date" id="start_date" name="start_date" value="<?= htmlspecialchars($_POST['start_date'] ?? '') ?>" required>
                    </div>
                    <div style="flex: 1;">
                        <label for="end_date">Дата окончания *</label>
                        <input type="date" id="end_date" name="end_date" value="<?= htmlspecialchars($_POST['end_date'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="documents">Подтверждающие документы (PDF/JPG, до 10 МБ, макс. 5 файлов) *</label>
                    <input type="file" id="documents" name="documents[]" accept=".pdf,.jpg,.jpeg" multiple required>
                    <small style="color: #666; display: block; margin-top: 5px;">
                        Можно выбрать несколько файлов одновременно. Допустимые форматы: PDF, JPG. Максимум 5 файлов по 10 МБ каждый.
                    </small>
                </div>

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