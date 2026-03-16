<?php
session_start();
require_once __DIR__ . '/db.php';

function find_user_by_credentials(string $login, string $password): ?array
{
    $db = get_db_connection();
    $stmt = $db->prepare('SELECT * FROM users WHERE login = ? AND active = 1 LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $login);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if (!$user) {
        return null;
    }

    if (!password_verify($password, $user['password_hash'])) {
        return null;
    }

    return $user;
}

function require_auth(): void
{
    if (empty($_SESSION['user'])) {
        header('Location: index.php');
        exit;
    }
}

function require_role(int $roleId): void
{
    require_auth();
    if ((int)$_SESSION['user']['role_id'] !== $roleId) {
        http_response_code(403);
        echo 'Доступ запрещен';
        exit;
    }
}

function app_current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function logout(): void
{
    $_SESSION = [];
    session_destroy();
    header('Location: index.php');
    exit;
}

