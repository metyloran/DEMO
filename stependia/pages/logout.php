<?php
// pages/logout.php

// 1. Запускаем сессию, если она еще не активна
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. Очищаем все переменные сессии
$_SESSION = array();

// 3. Если сессионная кука существует, удаляем её на стороне клиента
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 4. Полностью уничтожаем сессию на сервере
session_destroy();

// 5. Перенаправляем на главную страницу (ОТНОСИТЕЛЬНЫЙ ПУТЬ, без слэша в начале!)
header('Location: index.php');
exit;