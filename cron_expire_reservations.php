<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/conn.php';
require_once __DIR__ . '/includes/stock_reservation.php';

$res = expire_stale_reservations($conn);

if (php_sapi_name() === 'cli') {
    echo "Stale reservations cleanup completed.\n";
    echo "Expired & released: {$res['expired_count']}\n";
    echo "Failed: {$res['failed_count']}\n";
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($res);
}
