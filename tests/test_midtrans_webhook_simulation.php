<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/conn.php';
require_once __DIR__ . '/../includes/stock_reservation.php';
require_once __DIR__ . '/../includes/midtrans.php';

$server_key = \Midtrans\Config::$serverKey ?? ($_ENV['MIDTRANS_SERVER_KEY'] ?? '');
$sig_key = trim($_ENV['MIDTRANS_SIGNATURE_KEY'] ?? ($_ENV['MIDTRANS_SIGNATURE_SECRET_KEY'] ?? ''));
if ($sig_key === '') {
    $sig_key = $server_key;
}
$webhook_url = rtrim(BASE_URL, '/') . '/midtrans_notification.php';

$passed = 0;
$failed = 0;

function run_test(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo " [PASS] {$name} - {$detail}\n";
    } else {
        $failed++;
        echo " [FAIL] {$name} - {$detail}\n";
    }
}

function send_webhook(string $url, array $payload): array
{
    $ch = curl_init($url);
    $data_string = json_encode($payload);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data_string);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($data_string)
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'code' => $http_code,
        'body' => json_decode((string)$response, true)
    ];
}

echo "=== Memulai Pengujian Integrasi Midtrans Webhook & Concurrency Live ===\n\n";

$conn->query("INSERT INTO pelanggan (nama, email, no_hp, alamat) VALUES ('Test Midtrans', 'test_midtrans@beautyland.local', '081299998888', 'Jl. Testing Webhook')");
$id_pelanggan = (int)$conn->insert_id;

$conn->query("INSERT INTO produk (nama_produk, deskripsi, harga, stok, stok_direservasi) VALUES ('Produk Test Webhook', 'Deskripsi Test', 50000, 10, 0)");
$id_produk = (int)$conn->insert_id;

$items = [['id_produk' => $id_produk, 'jumlah' => 2]];
$total_harga = 100000;

$order_id_1 = "TEST-MIDTRANS-" . time() . "-1";
$conn->query("INSERT INTO transaksi (id_pelanggan, total_harga, metode_pembayaran, status_pembayaran, midtrans_order_id, snap_status) VALUES ($id_pelanggan, $total_harga, 'Midtrans', 'Menunggu Pembayaran', '$order_id_1', 'Berhasil')");
$id_trx_1 = (int)$conn->insert_id;

$conn->begin_transaction();
$res1 = reserve_stock($conn, $id_trx_1, $items);
$conn->commit();

run_test("1. Setup reservasi stok live", $res1['success'] === true, "id_trx={$id_trx_1}, order_id={$order_id_1}");

$res_prod_after_res = $conn->query("SELECT stok, stok_direservasi FROM produk WHERE id_produk = $id_produk")->fetch_assoc();
run_test("2. Stok produk tereservasi dengan benar", (int)$res_prod_after_res['stok'] === 10 && (int)$res_prod_after_res['stok_direservasi'] === 2, "stok=10, stok_direservasi=2");

$bad_payload = [
    'order_id'           => $order_id_1,
    'status_code'        => '200',
    'gross_amount'       => '100000.00',
    'signature_key'      => 'invalidsignaturedummy1234567890',
    'transaction_status' => 'settlement'
];
$resp_bad = send_webhook($webhook_url, $bad_payload);
run_test("3. Webhook menolak invalid signature", $resp_bad['code'] === 401, "HTTP code=" . $resp_bad['code']);

$wrong_amount_sig = hash('sha512', $order_id_1 . '200' . '50000.00' . $sig_key);
$wrong_amount_payload = [
    'order_id'           => $order_id_1,
    'status_code'        => '200',
    'gross_amount'       => '50000.00',
    'signature_key'      => $wrong_amount_sig,
    'transaction_status' => 'settlement'
];
$resp_wrong_amt = send_webhook($webhook_url, $wrong_amount_payload);
run_test("4. Webhook menolak gross amount mismatch", $resp_wrong_amt['code'] === 400, "HTTP code=" . $resp_wrong_amt['code']);

$valid_sig_settle = hash('sha512', $order_id_1 . '200' . '100000.00' . $sig_key);
$valid_settle_payload = [
    'order_id'           => $order_id_1,
    'status_code'        => '200',
    'gross_amount'       => '100000.00',
    'signature_key'      => $valid_sig_settle,
    'transaction_status' => 'settlement',
    'payment_type'       => 'qris',
    'transaction_id'     => 'trx-midtrans-dummy-001'
];
$resp_settle = send_webhook($webhook_url, $valid_settle_payload);
run_test("5. Webhook memproses settlement valid", $resp_settle['code'] === 200, "HTTP code=" . $resp_settle['code']);

$res_trx_settle = $conn->query("SELECT status_pembayaran, stok_dikurangi, midtrans_status FROM transaksi WHERE id_transaksi = $id_trx_1")->fetch_assoc();
$res_prod_settle = $conn->query("SELECT stok, stok_direservasi FROM produk WHERE id_produk = $id_produk")->fetch_assoc();
$res_item_settle = $conn->query("SELECT status_reservasi FROM reservasi_stok WHERE id_transaksi = $id_trx_1")->fetch_assoc();

run_test(
    "6. Transaksi terkonversi ke Lunas & stok fisik berkurang",
    $res_trx_settle['status_pembayaran'] === 'Lunas' &&
    (int)$res_trx_settle['stok_dikurangi'] === 1 &&
    (int)$res_prod_settle['stok'] === 8 &&
    (int)$res_prod_settle['stok_direservasi'] === 0 &&
    $res_item_settle['status_reservasi'] === 'Dikonversi',
    "status={$res_trx_settle['status_pembayaran']}, stok={$res_prod_settle['stok']}, reserved={$res_prod_settle['stok_direservasi']}, res_status={$res_item_settle['status_reservasi']}"
);

$resp_settle_duplicate = send_webhook($webhook_url, $valid_settle_payload);
run_test("7. Webhook menangani settlement duplikat (Idempotensi)", $resp_settle_duplicate['code'] === 200, "HTTP code=" . $resp_settle_duplicate['code']);

$res_prod_dup = $conn->query("SELECT stok, stok_direservasi FROM produk WHERE id_produk = $id_produk")->fetch_assoc();
run_test("8. Stok tidak berkurang dua kali pada payload duplikat", (int)$res_prod_dup['stok'] === 8, "stok tetap 8");

$order_id_2 = "TEST-MIDTRANS-" . time() . "-2";
$conn->query("INSERT INTO transaksi (id_pelanggan, total_harga, metode_pembayaran, status_pembayaran, midtrans_order_id, snap_status) VALUES ($id_pelanggan, $total_harga, 'Midtrans', 'Menunggu Pembayaran', '$order_id_2', 'Berhasil')");
$id_trx_2 = (int)$conn->insert_id;

$conn->begin_transaction();
reserve_stock($conn, $id_trx_2, $items);
$conn->commit();

$res_prod_before_cancel = $conn->query("SELECT stok, stok_direservasi FROM produk WHERE id_produk = $id_produk")->fetch_assoc();
run_test("9. Reservasi order 2 berhasil", (int)$res_prod_before_cancel['stok'] === 8 && (int)$res_prod_before_cancel['stok_direservasi'] === 2, "stok=8, res=2");

$valid_sig_cancel = hash('sha512', $order_id_2 . '200' . '100000.00' . $sig_key);
$valid_cancel_payload = [
    'order_id'           => $order_id_2,
    'status_code'        => '200',
    'gross_amount'       => '100000.00',
    'signature_key'      => $valid_sig_cancel,
    'transaction_status' => 'cancel',
    'payment_type'       => 'bank_transfer',
    'transaction_id'     => 'trx-midtrans-dummy-002'
];
$resp_cancel = send_webhook($webhook_url, $valid_cancel_payload);
run_test("10. Webhook memproses pembatalan (cancel)", $resp_cancel['code'] === 200, "HTTP code=" . $resp_cancel['code']);

$res_trx_cancel = $conn->query("SELECT status_pembayaran, midtrans_status FROM transaksi WHERE id_transaksi = $id_trx_2")->fetch_assoc();
$res_prod_after_cancel = $conn->query("SELECT stok, stok_direservasi FROM produk WHERE id_produk = $id_produk")->fetch_assoc();
$res_item_cancel = $conn->query("SELECT status_reservasi FROM reservasi_stok WHERE id_transaksi = $id_trx_2")->fetch_assoc();

run_test(
    "11. Reservasi dilepas saat cancel tanpa merubah stok fisik",
    $res_trx_cancel['status_pembayaran'] === 'Dibatalkan' &&
    (int)$res_prod_after_cancel['stok'] === 8 &&
    (int)$res_prod_after_cancel['stok_direservasi'] === 0 &&
    $res_item_cancel['status_reservasi'] === 'Dilepas',
    "status={$res_trx_cancel['status_pembayaran']}, stok={$res_prod_after_cancel['stok']}, reserved={$res_prod_after_cancel['stok_direservasi']}"
);

$order_id_3 = "TEST-MIDTRANS-" . time() . "-3";
$expired_time = date('Y-m-d H:i:s', time() - 3600);
$conn->query("INSERT INTO transaksi (id_pelanggan, total_harga, metode_pembayaran, status_pembayaran, midtrans_order_id, snap_status, snap_expires_at) VALUES ($id_pelanggan, $total_harga, 'Midtrans', 'Menunggu Pembayaran', '$order_id_3', 'Berhasil', '$expired_time')");
$id_trx_3 = (int)$conn->insert_id;

$conn->begin_transaction();
reserve_stock($conn, $id_trx_3, $items);
$conn->commit();

$cleanup_res = expire_stale_reservations($conn);
$res_trx_auto_expire = $conn->query("SELECT status_pembayaran, snap_status FROM transaksi WHERE id_transaksi = $id_trx_3")->fetch_assoc();
$res_prod_after_auto = $conn->query("SELECT stok, stok_direservasi FROM produk WHERE id_produk = $id_produk")->fetch_assoc();

run_test(
    "12. Auto-expire melepaskan transaksi kedaluwarsa secara otomatis",
    $cleanup_res['expired_count'] >= 1 &&
    $res_trx_auto_expire['status_pembayaran'] === 'Dibatalkan' &&
    $res_trx_auto_expire['snap_status'] === 'Kedaluwarsa' &&
    (int)$res_prod_after_auto['stok_direservasi'] === 0,
    "expired_count={$cleanup_res['expired_count']}, status={$res_trx_auto_expire['status_pembayaran']}, reserved={$res_prod_after_auto['stok_direservasi']}"
);

$conn->query("DELETE FROM reservasi_stok WHERE id_transaksi IN ($id_trx_1, $id_trx_2, $id_trx_3)");
$conn->query("DELETE FROM detail_transaksi WHERE id_transaksi IN ($id_trx_1, $id_trx_2, $id_trx_3)");
$conn->query("DELETE FROM pengiriman WHERE id_transaksi IN ($id_trx_1, $id_trx_2, $id_trx_3)");
$conn->query("DELETE FROM transaksi WHERE id_transaksi IN ($id_trx_1, $id_trx_2, $id_trx_3)");
$conn->query("DELETE FROM produk WHERE id_produk = $id_produk");
$conn->query("DELETE FROM pelanggan WHERE id_pelanggan = $id_pelanggan");

echo "\n=== Rangkuman Pengujian Integrasi Live ===\n";
$total = $passed + $failed;
echo "Total: {$total}, PASS: {$passed}, FAIL: {$failed}\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
