<?php
// pages/auth.php
require_once __DIR__ . '/../helpers/db.php';

$page_title = 'Вход в систему';
$error = '';

// Если уже вошёл — редирект
if (isset($_SESSION['user'])) {
    if (($_SESSION['user']['role'] ?? 0) == 1) {
        header('Location: admin.php');
    } else {
        header('Location: zayavki.php');
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($login) || empty($password)) {
        $error = 'Заполните все поля';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE login = ?");
        $stmt->execute([$login]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user'] = $user;
            
            if ($user['role'] == 1) {
                header('Location: admin.php');
            } else {
                header('Location: zayavki.php');
            }
            exit;
        } else {
            $error = 'Неверный логин или пароль';
        }
    }
}

ob_start();
?>

<section class="auth-section">
    <div class="auth-card">
        <h2>Вход в систему</h2>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="" class="auth-form">
            <div class="form-group">
                <label for="login">Логин</label>
                <input type="text" id="login" name="login" value="<?= htmlspecialchars($_POST['login'] ?? '') ?>" required autofocus>
            </div>

            <div class="form-group">
                <label for="password">Пароль</label>
                <input type="password" id="password" name="password" required>
            </div>

            <button type="submit" class="btn btn-primary">Войти</button>
        </form>

        <p class="auth-link">
            Еще не зарегистрированы? <a href="./register.php">Регистрация</a>
        </p>
    </div>
</section>

<?php 
$page_content = ob_get_clean(); 
require_once __DIR__ . '/layout.php'; 
?>