<?php require_once __DIR__ . '/auth.php'; require_once __DIR__ . '/helpers.php';

require_auth();
$user = app_current_user();
if ((int)$user['role_id'] !== 1) {
    http_response_code(403);
    echo 'Доступ только для администратора.';
    exit;
}

$db = get_db_connection();
$message = '';
$error = '';

// Обработка действий
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $name = trim($_POST['name'] ?? '');
        $login = trim($_POST['login'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $roleId = (int)($_POST['role_id'] ?? 2);
        $photo = trim($_POST['photo_path'] ?? '');

        if ($name === '' || $login === '' || $password === '' || !in_array($roleId, [1, 2, 3], true)) {
            $error = 'Заполните все обязательные поля пользователя.';
        } else {
            $stmt = $db->prepare('INSERT INTO users (name, login, password_hash, photo_path, role_id, active) VALUES (?, ?, ?, ?, ?, 1)');
            if ($stmt) {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $photoPath = $photo !== '' ? $photo : null;
                $stmt->bind_param('ssssi', $name, $login, $passwordHash, $photoPath, $roleId);
                if ($stmt->execute()) {
                    $message = 'Пользователь успешно создан.';
                } else {
                    $error = 'Ошибка при создании пользователя: ' . $db->error;
                }
                $stmt->close();
            } else {
                $error = 'Ошибка подготовки запроса: ' . $db->error;
            }
        }
    } elseif ($action === 'fire_user') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId > 0) {
            $stmt = $db->prepare('UPDATE users SET active = 0 WHERE id = ?');
            if ($stmt) {
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $stmt->close();
            }
            $message = 'Сотрудник уволен (отмечен как неактивный).';
        }
    } elseif ($action === 'create_shift') {
        $start = trim($_POST['start_time'] ?? '');
        $end = trim($_POST['end_time'] ?? '');
        if ($start === '' || $end === '') {
            $error = 'Укажите дату и время начала и конца смены.';
        } else {
            $stmt = $db->prepare('INSERT INTO shifts (start_time, end_time, status) VALUES (?, ?, "open")');
            if ($stmt) {
                $stmt->bind_param('ss', $start, $end);
                $stmt->execute();
                $stmt->close();
            }
            $message = 'Смена создана и открыта.';
        }
    } elseif ($action === 'close_shift') {
        $shiftId = (int)($_POST['shift_id'] ?? 0);
        if ($shiftId > 0) {
            $stmt = $db->prepare('UPDATE shifts SET status = "closed" WHERE id = ? AND status = "open"');
            if ($stmt) {
                $stmt->bind_param('i', $shiftId);
                $stmt->execute();
                $stmt->close();
            }
            $message = 'Смена закрыта.';
        }
    } elseif ($action === 'assign_user_to_shift') {
        $shiftId = (int)($_POST['shift_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($shiftId > 0 && $userId > 0) {
            $stmt = $db->prepare('INSERT IGNORE INTO shift_users (shift_id, user_id) VALUES (?, ?)');
            if ($stmt) {
                $stmt->bind_param('ii', $shiftId, $userId);
                $stmt->execute();
                $stmt->close();
            }
            $message = 'Сотрудник назначен на смену.';
        }
    } elseif ($action === 'remove_user_from_shift') {
        $shiftId = (int)($_POST['shift_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($shiftId > 0 && $userId > 0) {
            $stmt = $db->prepare('DELETE FROM shift_users WHERE shift_id = ? AND user_id = ?');
            if ($stmt) {
                $stmt->bind_param('ii', $shiftId, $userId);
                $stmt->execute();
                $stmt->close();
            }
            $message = 'Сотрудник снят со смены.';
        }
    }
}

// Данные для отображения
$users = [];
$res = $db->query('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON u.role_id = r.id ORDER BY u.id DESC');
if ($res) {
    $users = $res->fetch_all(MYSQLI_ASSOC);
    $res->free();
}

$shifts = [];
$res = $db->query('SELECT * FROM shifts ORDER BY id DESC');
if ($res) {
    $shifts = $res->fetch_all(MYSQLI_ASSOC);
    $res->free();
}

$activeUsers = [];
$res = $db->query('SELECT id, name, role_id FROM users WHERE active = 1 ORDER BY name');
if ($res) {
    $activeUsers = $res->fetch_all(MYSQLI_ASSOC);
    $res->free();
}

$selectedShiftId = isset($_GET['orders_shift_id']) ? (int)$_GET['orders_shift_id'] : 0;
$orders = [];
if ($selectedShiftId > 0) {
    $stmt = $db->prepare('
        SELECT o.*, u.name AS waiter_name
        FROM orders o
        JOIN users u ON o.waiter_id = u.id
        WHERE o.shift_id = ?
        ORDER BY o.id DESC
    ');
    if ($stmt) {
        $stmt->bind_param('i', $selectedShiftId);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            $orders = $res->fetch_all(MYSQLI_ASSOC);
            $res->free();
        }
        $stmt->close();
    }
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Администратор - Ресторан</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        /* Только минимальные изменения для исправления кнопки */
        .table td {
            vertical-align: middle;
        }
        .btn-small {
            white-space: nowrap;
        }
        form {
            margin: 0;
        }
    </style>
</head>
<body>
<div class="layout">
    <div class="layout-header">
        <div>
            <div class="layout-header-title">Панель администратора</div>
            <div class="layout-header-subtitle">Управление сотрудниками, сменами и заказами</div>
        </div>
        <div class="layout-header-user">
            <span><?= h($user['name']) ?> (администратор)</span>
            <a href="index.php?action=logout" class="btn btn-secondary btn-small">Выйти</a>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= h($error) ?></div>
    <?php endif; ?>
    <?php if ($message): ?>
        <div class="alert alert-success"><?= h($message) ?></div>
    <?php endif; ?>

    <div class="grid">
        <div class="stack">
            <div class="card">
                <div class="section-title">Регистрация нового пользователя</div>
                <form method="post" class="stack">
                    <input type="hidden" name="action" value="create_user">
                    <label>
                        Имя
                        <input type="text" name="name" required>
                    </label>
                    <label>
                        Логин
                        <input type="text" name="login" required>
                    </label>
                    <label>
                        Пароль
                        <input type="password" name="password" required>
                    </label>
                    <label>
                        Фото (путь к файлу, не обязательно)
                        <input type="text" name="photo_path" placeholder="uploads/photo.jpg">
                    </label>
                    <label>
                        Роль
                        <select name="role_id">
                            <option value="1">Администратор</option>
                            <option value="2">Официант</option>
                            <option value="3">Повар</option>
                        </select>
                    </label>
                    <button type="submit" class="btn btn-primary">Создать пользователя</button>
                </form>
            </div>

            <div class="card">
                <div class="section-title">Смены</div>
                <form method="post" class="stack">
                    <input type="hidden" name="action" value="create_shift">
                    <div class="stack-row">
                        <label>
                            Начало
                            <input type="datetime-local" name="start_time" required>
                        </label>
                        <label>
                            Конец
                            <input type="datetime-local" name="end_time" required>
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-small">Создать смену</button>
                </form>

                <div class="mt-3">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>ID</th>
                            <th>Начало</th>
                            <th>Конец</th>
                            <th>Статус</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($shifts as $shift): ?>
                            <tr>
                                <td><?= (int)$shift['id'] ?></td>
                                <td><?= h($shift['start_time']) ?></td>
                                <td><?= h($shift['end_time']) ?></td>
                                <td><?= $shift['status'] === 'open' ? 'Открыта' : 'Закрыта' ?></td>
                                <td>
                                    <?php if ($shift['status'] === 'open'): ?>
                                        <form method="post" style="display:inline-block">
                                            <input type="hidden" name="action" value="close_shift">
                                            <input type="hidden" name="shift_id" value="<?= (int)$shift['id'] ?>">
                                            <button type="submit" class="btn btn-secondary btn-small">Закрыть</button>
                                        </form>
                                    <?php else: ?>
                                        
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="section-title">Назначение сотрудников на смены</div>
                <form method="post" class="stack-row">
                    <input type="hidden" name="action" value="assign_user_to_shift">
                    <select name="shift_id" required>
                        <option value="">Смена...</option>
                        <?php foreach ($shifts as $shift): ?>
                            <option value="<?= (int)$shift['id'] ?>">
                                #<?= (int)$shift['id'] ?> (<?= h($shift['start_time']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select name="user_id" required>
                        <option value="">Сотрудник...</option>
                        <?php foreach ($activeUsers as $u): ?>
                            <option value="<?= (int)$u['id'] ?>">
                                <?= h($u['name']) ?> (роль <?= (int)$u['role_id'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary btn-small">Назначить</button>
                </form>

                <form method="post" class="stack-row mt-2">
                    <input type="hidden" name="action" value="remove_user_from_shift">
                    <select name="shift_id" required>
                        <option value="">Смена...</option>
                        <?php foreach ($shifts as $shift): ?>
                            <option value="<?= (int)$shift['id'] ?>">
                                #<?= (int)$shift['id'] ?> (<?= h($shift['start_time']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select name="user_id" required>
                        <option value="">Сотрудник...</option>
                        <?php foreach ($activeUsers as $u): ?>
                            <option value="<?= (int)$u['id'] ?>"><?= h($u['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-secondary btn-small">Снять со смены</button>
                </form>
            </div>

            <div class="card">
                <div class="section-title">Сотрудники</div>
                <table class="table">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Имя</th>
                        <th>Логин</th>
                        <th>Роль</th>
                        <th>Активен</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><?= (int)$u['id'] ?></td>
                            <td><?= h($u['name']) ?></td>
                            <td><?= h($u['login']) ?></td>
                            <td><?= h($u['role_name']) ?></td>
                            <td><?= (int)$u['active'] === 1 ? 'Да' : 'Нет' ?></td>
                            <td>
                                <?php if ((int)$u['active'] === 1 && (int)$u['id'] !== (int)$user['id']): ?>
                                    <form method="post" style="display:inline-block">
                                        <input type="hidden" name="action" value="fire_user">
                                        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-small">Уволить</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="card">
                <div class="section-title">Заказы по смене</div>
                <form method="get" class="stack-row">
                    <input type="hidden" name="page" value="admin">
                    <select name="orders_shift_id">
                        <option value="0">Выберите смену...</option>
                        <?php foreach ($shifts as $shift): ?>
                            <option value="<?= (int)$shift['id'] ?>" <?= $selectedShiftId === (int)$shift['id'] ? 'selected' : '' ?>>
                                #<?= (int)$shift['id'] ?> (<?= h($shift['start_time']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-secondary btn-small">Показать</button>
                </form>

                <?php if ($selectedShiftId > 0): ?>
                    <div class="mt-3">
                        <?php if (empty($orders)): ?>
                            <div class="layout-header-subtitle">Заказов для выбранной смены нет.</div>
                        <?php else: ?>
                            <table class="table">
                                <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Официант</th>
                                    <th>Создан</th>
                                    <th>Статус</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($orders as $order): ?>
                                    <tr>
                                        <td>#<?= (int)$order['id'] ?></td>
                                        <td><?= h($order['waiter_name']) ?></td>
                                        <td><?= h($order['created_at']) ?></td>
                                        <td>
                                            <span class="badge <?= order_status_badge_class((int)$order['status']) ?>">
                                                <?= order_status_label((int)$order['status']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>