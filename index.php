<?php
require_once __DIR__ . '/auth.php';

if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    logout();
}

// Если уже авторизован — перекидываем на свою панель
if (!empty($_SESSION['user'])) {
    $roleId = (int)$_SESSION['user']['role_id'];
    if ($roleId === 1) {
        header('Location: admin.php');
    } elseif ($roleId === 2) {
        header('Location: waiter.php');
    } elseif ($roleId === 3) {
        header('Location: cook.php');
    } else {
        header('Location: index.php');
    }
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($login === '' || $password === '') {
        $error = 'Введите логин и пароль';
    } else {
        $user = find_user_by_credentials($login, $password);
        if ($user) {
            $_SESSION['user'] = [
                'id'      => $user['id'],
                'name'    => $user['name'],
                'login'   => $user['login'],
                'role_id' => $user['role_id'],
            ];
            if ($user['role_id'] == 1) {
                header('Location: admin.php');
            } elseif ($user['role_id'] == 2) {
                header('Location: waiter.php');
            } else {
                header('Location: cook.php');
            }
            exit;
        } else {
            $error = 'Неверный логин или пароль';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Ресторан - Вход</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="auth-container">
    <h1>Ресторан</h1>
    <h2>Авторизация</h2>
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <form method="post" class="card">
        <label>
            Логин
            <input type="text" name="login" required>
        </label>
        <label>
            Пароль
            <input type="password" name="password" required>
        </label>
        <button type="submit" class="btn btn-primary">Войти</button>
    </form>
</div>
</body>
</html>

