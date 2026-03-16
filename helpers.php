<?php

require_once __DIR__ . '/db.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function order_status_label(int $status): string
{
    return match ($status) {
        1 => 'Принят',
        2 => 'Готовится',
        3 => 'Готов',
        4 => 'Оплачен',
        5 => 'Отменен',
        default => 'Неизвестно',
    };
}

function order_status_badge_class(int $status): string
{
    return 'badge-status-' . $status;
}

