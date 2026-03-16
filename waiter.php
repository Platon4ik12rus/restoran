<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';

require_auth();
$user = app_current_user();
if ((int)$user['role_id'] !== 2) {
    http_response_code(403);
    echo 'Доступ только для официанта.';
    exit;
}

$db = get_db_connection();
$message = '';
$error = '';

// Получаем открытые смены, к которым привязан официант
$shifts = [];
$stmt = $db->prepare('
    SELECT s.*
    FROM shifts s
    JOIN shift_users su ON su.shift_id = s.id
    WHERE su.user_id = ? AND s.status = "open"
    ORDER BY s.start_time DESC
');
if ($stmt) {
    $stmt->bind_param('i', $user['id']);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        $shifts = $res->fetch_all(MYSQLI_ASSOC);
        $res->free();
    }
    $stmt->close();
}

$currentShiftId = isset($_GET['shift_id']) ? (int)$_GET['shift_id'] : 0;
if ($currentShiftId === 0 && !empty($shifts)) {
    $currentShiftId = (int)$shifts[0]['id'];
}

// Обработка действий официанта
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_order' && $currentShiftId > 0) {
        $titles = $_POST['item_title'] ?? [];
        $quantities = $_POST['item_qty'] ?? [];

        $items = [];
        for ($i = 0, $len = count($titles); $i < $len; $i++) {
            $title = trim($titles[$i]);
            $qty = (int)($quantities[$i] ?? 1);
            if ($title !== '' && $qty > 0) {
                $items[] = ['title' => $title, 'qty' => $qty];
            }
        }

        if (empty($items)) {
            $error = 'Добавьте хотя бы одну позицию в заказ.';
        } else {
            $db->begin_transaction();
            $ok = true;

            $stmt = $db->prepare('INSERT INTO orders (shift_id, waiter_id, status) VALUES (?, ?, 1)');
            if ($stmt) {
                $stmt->bind_param('ii', $currentShiftId, $user['id']);
                $ok = $stmt->execute();
                $orderId = $db->insert_id;
                $stmt->close();
            } else {
                $ok = false;
            }

            if ($ok) {
                $itemStmt = $db->prepare('INSERT INTO order_items (order_id, title, quantity) VALUES (?, ?, ?)');
                if ($itemStmt) {
                    foreach ($items as $it) {
                        $title = $it['title'];
                        $qty = $it['qty'];
                        $itemStmt->bind_param('isi', $orderId, $title, $qty);
                        if (!$itemStmt->execute()) {
                            $ok = false;
                            break;
                        }
                    }
                    $itemStmt->close();
                } else {
                    $ok = false;
                }
            }

            if ($ok) {
                $db->commit();
                $message = 'Заказ #' . $orderId . ' создан и принят.';
            } else {
                $db->rollback();
                $error = 'Ошибка при создании заказа.';
            }
        }
    } elseif ($action === 'update_status') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $newStatus = (int)($_POST['status'] ?? 0);

        if ($orderId > 0 && in_array($newStatus, [4, 5], true)) {
            // Проверяем, что заказ принадлежит этому официанту и смене
            $stmt = $db->prepare('SELECT * FROM orders WHERE id = ? AND waiter_id = ? AND shift_id = ?');
            $order = null;
            if ($stmt) {
                $stmt->bind_param('iii', $orderId, $user['id'], $currentShiftId);
                $stmt->execute();
                $res = $stmt->get_result();
                $order = $res ? $res->fetch_assoc() : null;
                if ($res) {
                    $res->free();
                }
                $stmt->close();
            }

            if ($order) {
                $currentStatus = (int)$order['status'];
                // Правила: официант может: 1 -> 5 (отмена), 3 -> 4 (оплачен)
                $allowed = false;
                if ($newStatus === 5 && $currentStatus === 1) {
                    $allowed = true;
                }
                if ($newStatus === 4 && $currentStatus === 3) {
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
                    $error = 'Недопустимая смена статуса заказа.';
                }
            }
        }
    }
}

// Заказы этого официанта по текущей смене
$orders = [];
if ($currentShiftId > 0) {
    $stmt = $db->prepare('SELECT * FROM orders WHERE shift_id = ? AND waiter_id = ? ORDER BY id DESC');
    if ($stmt) {
        $stmt->bind_param('ii', $currentShiftId, $user['id']);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            $orders = $res->fetch_all(MYSQLI_ASSOC);
            $res->free();
        }
        $stmt->close();
    }
}

// Детали конкретного заказа
$orderDetails = null;
if (isset($_GET['order_id'])) {
    $orderId = (int)$_GET['order_id'];
    if ($orderId > 0) {
        $stmt = $db->prepare('SELECT * FROM orders WHERE id = ? AND waiter_id = ?');
        if ($stmt) {
            $stmt->bind_param('ii', $orderId, $user['id']);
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
    <title>Официант - Ресторан</title>
    <link rel="stylesheet" href="assets/style.css">
    <script src="assets/waiter.js" defer></script>
</head>
<body>
<div class="layout">
    <div class="layout-header">
        <div>
            <div class="layout-header-title">Панель официанта</div>
            <div class="layout-header-subtitle">Создание и управление заказами</div>
        </div>
        <div class="layout-header-user">
            <span><?= h($user['name']) ?> (официант)</span>
            <a href="index.php?action=logout" class="btn btn-secondary btn-small">Выйти</a>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= h($error) ?></div>
    <?php endif; ?>
    <?php if ($message): ?>
        <div class="alert alert-success"><?= h($message) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="stack-row">
            <div>
                <span class="layout-header-subtitle">Текущая смена:</span>
                <form method="get" style="display:inline-block; margin-left:8px;">
                    <select name="shift_id" onchange="this.form.submit()">
                        <?php foreach ($shifts as $s): ?>
                            <option value="<?= (int)$s['id'] ?>" <?= $currentShiftId === (int)$s['id'] ? 'selected' : '' ?>>
                                #<?= (int)$s['id'] ?> (<?= h($s['start_time']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
        </div>
    </div>

    <div class="grid mt-3">
        <div class="card">
            <div class="section-title">Новый заказ</div>
            <?php if ($currentShiftId === 0): ?>
                <div class="layout-header-subtitle">Нет открытых смен, к которым вы назначены.</div>
            <?php else: ?>
                <form method="post" class="stack" id="order-form">
                    <input type="hidden" name="action" value="create_order">
                    <div id="order-items" class="stack">
                        <div class="stack-row order-item-row">
                            <input type="text" name="item_title[]" placeholder="Название блюда" required>
                            <input type="number" name="item_qty[]" min="1" value="1" required>
                        </div>
                    </div>
                    <button type="button" class="btn btn-secondary btn-small" id="add-item-btn">Добавить позицию</button>
                    <button type="submit" class="btn btn-primary">Создать заказ</button>
                </form>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="section-title">Мои заказы за смену</div>
            <?php if (empty($orders)): ?>
                <div class="layout-header-subtitle">Заказов пока нет.</div>
            <?php else: ?>
                <table class="table">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Создан</th>
                        <th>Статус</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($orders as $o): ?>
                        <tr>
                            <td>
                                <a href="?shift_id=<?= $currentShiftId ?>&order_id=<?= (int)$o['id'] ?>">#<?= (int)$o['id'] ?></a>
                            </td>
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
                                        <input type="hidden" name="status" value="5">
                                        <button type="submit" class="btn btn-danger btn-small">Отменить</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($st === 3): ?>
                                    <form method="post" style="display:inline-block">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                        <input type="hidden" name="status" value="4">
                                        <button type="submit" class="btn btn-primary btn-small">Оплачен</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($orderDetails): ?>
        <div class="card mt-3">
            <div class="section-title">Детали заказа #<?= (int)$orderDetails['id'] ?></div>
            <div class="layout-header-subtitle">Создан: <?= h($orderDetails['created_at']) ?>, статус: <?= order_status_label((int)$orderDetails['status']) ?></div>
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
</body>
</html>

