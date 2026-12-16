<?php
// pages/register.php

// 1. Подключаем базу данных и включаем ошибки для отладки
require_once __DIR__ . '/../helpers/db.php';

$page_title = 'Регистрация — Портал «Стипендия»';
$errors = [];
$success = '';

// 2. Обработка формы при отправке
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login     = trim($_POST['login'] ?? '');
    $password  = $_POST['password'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $email     = trim($_POST['email'] ?? '');

    // --- КОНКРЕТНЫЕ ПРОВЕРКИ ПОЛЕЙ ---
    if (empty($login)) {
        $errors[] = 'Поле "Логин" обязательно для заполнения.';
    } elseif (!preg_match('/^[a-zA-Z0-9]{6,}$/', $login)) {
        $errors[] = 'Логин должен содержать только латинские буквы и цифры (минимум 6 символов).';
    }

    if (empty($password)) {
        $errors[] = 'Поле "Пароль" обязательно для заполнения.';
    } elseif (strlen($password) < 8) {
        $errors[] = 'Пароль должен содержать минимум 8 символов.';
    }

    if (empty($full_name)) {
        $errors[] = 'Поле "ФИО" обязательно для заполнения.';
    } elseif (!preg_match('/^[а-яА-ЯёЁ\s\-]+$/u', $full_name)) {
        $errors[] = 'ФИО должно содержать только кириллицу и пробелы.';
    }

    if (empty($email)) {
        $errors[] = 'Поле "Email" обязательно для заполнения.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Введите корректный адрес электронной почты.';
    }

    // Проверка телефона (если заполнен): строгий формат 8(XXX)XXX-XX-XX
    if (!empty($phone) && !preg_match('/^8\(\d{3}\)\d{3}-\d{2}-\d{2}$/', $phone)) {
        $errors[] = 'Неверный формат телефона. Используйте строгий формат: 8(XXX)XXX-XX-XX';
    }

    // 3. Если ошибок валидации нет, пытаемся сохранить в БД
    if (empty($errors)) {
        try {
            // Проверяем уникальность логина
            $check = $pdo->prepare("SELECT id_user FROM users WHERE login = ?");
            $check->execute([$login]);
            
            if ($check->fetch()) {
                $errors[] = 'Пользователь с таким логином уже существует.';
            } else {
                // Хэшируем пароль и сохраняем
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    "INSERT INTO users (login, password, full_name, phone, email, role) 
                     VALUES (?, ?, ?, ?, ?, 0)"
                );
                $stmt->execute([$login, $hash, $full_name, $phone, $email]);

                $success = 'Регистрация успешна! Теперь вы можете <a href="auth.php">войти в систему</a>.';
                
                // Очищаем POST, чтобы форма стала пустой после успеха
                $_POST = []; 
            }
        } catch (PDOException $e) {
            $errors[] = 'Ошибка базы данных: ' . $e->getMessage();
        }
    }
}

// 4. Начинаем буферизацию контента для layout.php
ob_start();
?>

<section class="auth-section">
    <div class="auth-card">
        <h2>Регистрация</h2>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <ul style="margin: 0; padding-left: 20px;">
                    <?php foreach ($errors as $err): ?>
                        <li><?= htmlspecialchars($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?= $success ?></div>
        <?php else: ?>
            <form method="POST" action="" class="auth-form" id="registerForm">
                <div class="form-group">
                    <label for="login">Логин (латиница и цифры, мин. 6 симв.) *</label>
                    <input type="text" id="login" name="login" value="<?= htmlspecialchars($_POST['login'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="password">Пароль (мин. 8 симв.) *</label>
                    <input type="password" id="password" name="password" required>
                </div>

                <div class="form-group">
                    <label for="full_name">ФИО (кириллица и пробелы) *</label>
                    <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label for="phone">Телефон (формат: 8(XXX)XXX-XX-XX)</label>
                    <input type="tel" id="phone" name="phone" placeholder="8(900)123-45-67" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                </div>

                <button type="submit" class="btn btn-primary">Создать пользователя</button>
            </form>
        <?php endif; ?>

        <p class="auth-link">
            Уже есть аккаунт? <a href="./auth.php">Войти</a>
        </p>
    </div>
</section>

<!-- Скрипт для маски телефона -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const phoneInput = document.getElementById('phone');
    if (phoneInput) {
        phoneInput.addEventListener('input', function(e) {
            // Удаляем всё, кроме цифр
            let x = e.target.value.replace(/\D/g, '').match(/(\d{0,1})(\d{0,3})(\d{0,3})(\d{0,2})(\d{0,2})/);
            if (!x[2] && x[1] !== '') {
                e.target.value = x[1] === '8' ? '8(' : x[1];
            } else {
                e.target.value = !x[2] ? x[1] : '8(' + x[2] + (x[3] ? ')' + x[3] : '') + (x[4] ? '-' + x[4] : '') + (x[5] ? '-' + x[5] : '');
            }
        });
    }
});
</script>

<?php 
// 5. Сохраняем контент и подключаем единый layout
$page_content = ob_get_clean(); 
require_once __DIR__ . '/layout.php'; 
?>