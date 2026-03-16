<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';

require_auth();
$user = app_current_user();
if ((int)$user['role_id'] !== 3) {
    http_response_code(403);
    echo 'Доступ только для повара.';
    exit;
}

$db = get_db_connection();
$message = '';
$error = '';

// Обработка смены статусов
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'update_status') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $newStatus = (int)($_POST['status'] ?? 0);

        if ($orderId > 0 && in_array($newStatus, [2, 3], true)) {
            $stmt = $db->prepare('SELECT * FROM orders WHERE id = ?');
            $order = null;
            if ($stmt) {
                $stmt->bind_param('i', $orderId);
                $stmt->execute();
                $res = $stmt->get_result();
                $order = $res ? $res->fetch_assoc() : null;
                if ($res) {
                    $res->free();
                }
                $stmt->close();
            }
            if ($order) {
                $current = (int)$order['status'];
                // Повар: 1 -> 2 (готовится), 2 -> 3 (готов)
                $allowed = false;
                if ($newStatus === 2 && $current === 1) {
                    $allowed = true;
                }
                if ($newStatus === 3 && $current === 2) {
                    $allowed = true;
                }
                if ($allowed) {
                    $stmt = $db->prepare('UPDATE orders SET status = ? WHERE id = ?');
                    if ($stmt) {
                        $stmt->bind_param('ii', $newStatus, $orderId);
                        $stmt->execute();
                        $stmt->close();
                    }
                    $message = 'Статус заказа #' . $orderId . ' обновлён.';
                } else {
                    $error = 'Недопустимая смена статуса.';
                }
            }
        }
    }
}

// Заказы для отображения: все, у которых статус 1, 2, 3 и смена открыта
$orders = [];
$sql = '
    SELECT o.*, u.name AS waiter_name
    FROM orders o
    JOIN users u ON o.waiter_id = u.id
    JOIN shifts s ON o.shift_id = s.id
    WHERE s.status = "open" AND o.status IN (1,2,3)
    ORDER BY o.id ASC
';
if ($res = $db->query($sql)) {
    $orders = $res->fetch_all(MYSQLI_ASSOC);
    $res->free();
}

// Детали конкретного заказа
$orderDetails = null;
if (isset($_GET['order_id'])) {
    $orderId = (int)$_GET['order_id'];
    if ($orderId > 0) {
        $stmt = $db->prepare('
            SELECT o.*, u.name AS waiter_name
            FROM orders o
            JOIN users u ON o.waiter_id = u.id
            WHERE o.id = ?
        ');
        if ($stmt) {
            $stmt->bind_param('i', $orderId);
            $stmt->execute();
            $res = $stmt->get_result();
            $orderDetails = $res ? $res->fetch_assoc() : null;
            if ($res) {
                $res->free();
            }
            $stmt->close();
        }
        if ($orderDetails) {
            $items = [];
            $itemStmt = $db->prepare('SELECT * FROM order_items WHERE order_id = ?');
            if ($itemStmt) {
                $itemStmt->bind_param('i', $orderId);
                $itemStmt->execute();
                $res = $itemStmt->get_result();
                if ($res) {
                    $items = $res->fetch_all(MYSQLI_ASSOC);
                    $res->free();
                }
                $itemStmt->close();
            }
            $orderDetails['items'] = $items;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Повар - Ресторан</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="layout">
    <div class="layout-header">
        <div>
            <div class="layout-header-title">Панель повара</div>
            <div class="layout-header-subtitle">Подготовка и готовность заказов</div>
        </div>
        <div class="layout-header-user">
            <span><?= h($user['name']) ?> (повар)</span>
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
        <div class="card">
            <div class="section-title">Заказы в работе</div>
            <?php if (empty($orders)): ?>
                <div class="layout-header-subtitle">Заказов пока нет.</div>
            <?php else: ?>
                <table class="table">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Официант</th>
                        <th>Создан</th>
                        <th>Статус</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($orders as $o): ?>
                        <tr>
                            <td>
                                <a href="?order_id=<?= (int)$o['id'] ?>">#<?= (int)$o['id'] ?></a>
                            </td>
                            <td><?= h($o['waiter_name']) ?></td>
                            <td><?= h($o['created_at']) ?></td>
                            <td>
                                <span class="badge <?= order_status_badge_class((int)$o['status']) ?>">
                                    <?= order_status_label((int)$o['status']) ?>
                                </span>
                            </td>
                            <td>
                                <?php $st = (int)$o['status']; ?>
                                <?php if ($st === 1): ?>
                                    <form method="post" style="display:inline-block">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                        <input type="hidden" name="status" value="2">
                                        <button type="submit" class="btn btn-secondary btn-small">В готовку</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($st === 2): ?>
                                    <form method="post" style="display:inline-block">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                        <input type="hidden" name="status" value="3">
                                        <button type="submit" class="btn btn-primary btn-small">Готов</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <?php if ($orderDetails): ?>
            <div class="card">
                <div class="section-title">Детали заказа #<?= (int)$orderDetails['id'] ?></div>
                <div class="layout-header-subtitle">
                    Официант: <?= h($orderDetails['waiter_name']) ?>,
                    статус: <?= order_status_label((int)$orderDetails['status']) ?>
                </div>
                <?php if (!empty($orderDetails['items'])): ?>
                    <table class="table mt-2">
                        <thead>
                        <tr>
                            <th>Блюдо</th>
                            <th>Количество</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($orderDetails['items'] as $it): ?>
                            <tr>
                                <td><?= h($it['title']) ?></td>
                                <td><?= (int)$it['quantity'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>