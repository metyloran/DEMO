<?php
// pages/layout.php
require_once __DIR__ . '/../helpers/db.php';

$page_title = $page_title ?? 'Портал «Стипендия»';
$current_user = $_SESSION['user'] ?? null;
$page_content = $page_content ?? '';

// Определяем текущую страницу для хлебных крошек
$current_page = basename($_SERVER['PHP_SELF']);

// Массив навигации: страница => [название, родительская страница]
$breadcrumbs_map = [
    'index.php' => ['Главная', null],
    'auth.php' => ['Вход в систему', 'index.php'],
    'register.php' => ['Регистрация', 'index.php'],
    'zayavki.php' => ['Мои заявки', 'index.php'],
    'application_formation.php' => ['Новая заявка', 'zayavki.php'],
    'admin.php' => ['Панель администратора', 'index.php'],
    'logout.php' => ['Выход', 'index.php'],
];

// Функция генерации хлебных крошек
function generate_breadcrumbs($current_page, $map) {
    $crumbs = [];
    $page = $current_page;
    
    // Собираем цепочку от текущей страницы к корню
    while ($page && isset($map[$page])) {
        array_unshift($crumbs, $map[$page]);
        $page = $map[$page][1]; // переходим к родителю
    }
    
    return $crumbs;
}

$breadcrumbs = generate_breadcrumbs($current_page, $breadcrumbs_map);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?></title>
    <link rel="stylesheet" href="../styles/style.css">
</head>
<body>

<!-- ===== ШАПКА ===== -->
<header class="site-header">
    <div class="header-top">
        <div class="logo">
            <img src="https://www.rbc.ru/courses/static-files/media/5371/conversions/sqspPXA4ZtQMSgm3rv100lvJy7uv09GJ7dpU3T8b-optimized.webp" alt="Логотип" class="logo-img">
        </div>

        <div class="header-title">
            <h1>Академия TOP</h1>
        </div>

        <nav class="header-nav">
            <?php if ($current_user): ?>
                <span class="user-greeting">Привет, <?= htmlspecialchars($current_user['full_name']) ?></span>
                <a href="zayavki.php" class="nav-link">Мои заявки</a>
                <?php if (($current_user['role'] ?? 0) == 1): ?>
                    <a href="admin.php" class="nav-link">Админка</a>
                <?php endif; ?>
                <a href="logout.php" class="nav-link">выйти</a>
            <?php else: ?>
                <a href="register.php" class="nav-link">регистрация</a>
                <a href="auth.php" class="nav-link">войти</a>
            <?php endif; ?>
            <span class="topic-label"></span>
        </nav>
    </div>

    <div class="header-search">
        <form action="#" method="GET" class="search-form">
            <input type="text" name="q" placeholder="Search" class="search-input">
            <button type="submit" class="search-btn">🔍</button>
        </form>
    </div>
</header>

<!-- ===== ХЛЕБНЫЕ КРОШКИ ===== -->
<?php if (!empty($breadcrumbs)): ?>
<nav class="breadcrumbs" aria-label="Навигация">
    <ol class="breadcrumbs-list">
        <?php foreach ($breadcrumbs as $index => $crumb): ?>
            <li class="breadcrumbs-item">
                <?php if ($index < count($breadcrumbs) - 1): ?>
                    <!-- Не последний элемент — делаем ссылкой -->
                    <?php 
                        // Если родитель пустой (это "Главная"), ссылка ведёт на index.php
                        $link = $crumb[1] ?: 'index.php';
                    ?>
                    <a href="<?= htmlspecialchars($link) ?>" class="breadcrumbs-link">
                        <?= htmlspecialchars($crumb[0]) ?>
                    </a>
                    <span class="breadcrumbs-separator">→</span>
                <?php else: ?>
                    <!-- Последний элемент — текущая страница, без ссылки -->
                    <span class="breadcrumbs-current" aria-current="page">
                        <?= htmlspecialchars($crumb[0]) ?>
                    </span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>
<?php endif; ?>

<!-- ===== ОСНОВНОЙ КОНТЕНТ ===== -->
<main class="site-main">
    <?= $page_content ?>
</main>

<!-- ===== ПОДВАЛ ===== -->
<footer class="site-footer">
    <div class="footer-content">
        <p>&copy; <?= date('Y') ?>  Все права защищены.</p>
    </div>
</footer>

<script src="../scripts/main.js"></script>
</body>
</html>