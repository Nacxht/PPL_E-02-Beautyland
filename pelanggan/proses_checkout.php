<?php
session_start();
require_once __DIR__ . '/../includes/conn.php';
require_once __DIR__ . '/../includes/ongkir_service.php';
require_once __DIR__ . '/../includes/stock_reservation.php';

if (!isset($_SESSION['user']) || ($_SESSION['role'] ?? '') !== 'pelanggan' || !isset($_SESSION['id_pelanggan'])) {
    header("Location: ../login.php");
    exit;
}

$id_pelanggan = (int)$_SESSION['id_pelanggan'];
if ($id_pelanggan <= 0) {
    header("Location: ../login.php");
    exit;
}

function redirectCheckoutError(string $message, array $old = []): void
{
    $_SESSION['checkout_error'] = $message;
    if (!empty($old)) {
        $_SESSION['checkout_old'] = $old;
    }

    if (isset($_SESSION['checkout_selection']) && is_array($_SESSION['checkout_selection'])) {
        header("Location: check_out.php");
    } else {
        header("Location: keranjang.php");
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isset($_SESSION['checkout_selection']) && is_array($_SESSION['checkout_selection'])) {
        header("Location: check_out.php");
    } else {
        header("Location: keranjang.php");
    }
    exit;
}

$metode = "Midtrans";

if (!isset($_POST['id_produk']) || !is_array($_POST['id_produk']) || count($_POST['id_produk']) === 0) {
    redirectCheckoutError("Checkout gagal: tidak ada produk yang dipilih.");
}

if (!isset($_POST['jumlah']) || !is_array($_POST['jumlah'])) {
    redirectCheckoutError("Checkout gagal: data jumlah produk tidak valid.");
}

$qty_by_id = [];

foreach ($_POST['id_produk'] as $key => $raw_id) {
    $id  = filter_var($raw_id, FILTER_VALIDATE_INT);
    $qty = filter_var($_POST['jumlah'][$key] ?? 0, FILTER_VALIDATE_INT);

    if ($id === false || $id <= 0) {
        redirectCheckoutError("Checkout gagal: ID produk tidak valid.");
    }
    if ($qty === false || $qty <= 0) {
        redirectCheckoutError("Checkout gagal: jumlah produk harus minimal 1.");
    }

    $id = (int)$id;
    $qty_by_id[$id] = ($qty_by_id[$id] ?? 0) + (int)$qty;
}

if (empty($qty_by_id)) {
    redirectCheckoutError("Checkout gagal: tidak ada produk yang dipilih.");
}

$alamat = trim((string)($_POST['alamat'] ?? ''));
$old_input = [
    'jumlah' => $qty_by_id,
    'alamat' => $alamat,
];

if ($alamat === '' || mb_strlen($alamat) < 5) {
    redirectCheckoutError("Alamat pengiriman harus diisi dengan lengkap (minimal 5 karakter).", $old_input);
}

$destination      = filter_input(INPUT_POST, 'ongkir_destination_id', FILTER_VALIDATE_INT);
$destinationLabel = trim((string)($_POST['ongkir_destination_label'] ?? ''));
$ongkirKurir      = strtolower(trim((string)($_POST['ongkir_kurir'] ?? '')));
$ongkirService = trim((string)($_POST['ongkir_service'] ?? ''));
$ongkirHarga   = filter_input(INPUT_POST, 'ongkir_harga', FILTER_VALIDATE_INT);
$ongkirEtd     = trim((string)($_POST['ongkir_etd'] ?? '-'));

if (
    $destination === false || $destination === null || $destination <= 0 ||
    $ongkirKurir === '' || $ongkirService === '' ||
    $ongkirHarga === false || $ongkirHarga === null || $ongkirHarga < 0
) {
    redirectCheckoutError("Checkout gagal: pilih lokasi tujuan dan layanan pengiriman terlebih dahulu.", $old_input);
}

try {
    $ongkirValid = validasiTarifOngkirTerpilih((int)$destination, $ongkirKurir, $ongkirService, (int)$ongkirHarga);
} catch (InvalidArgumentException $e) {
    redirectCheckoutError("Checkout gagal: " . $e->getMessage(), $old_input);
} catch (Throwable $e) {
    error_log('PPL-11 validasi ongkir checkout: ' . $e->getMessage());
    redirectCheckoutError("Checkout gagal: ongkir tidak dapat diverifikasi. Silakan cek ongkir kembali.", $old_input);
}

expire_stale_reservations($conn);

$id_produk_list = array_keys($qty_by_id);
$placeholders   = implode(',', array_fill(0, count($id_produk_list), '?'));
$types          = str_repeat('i', count($id_produk_list));

$stmt = $conn->prepare("SELECT id_produk, nama_produk, harga, stok, stok_direservasi FROM produk WHERE id_produk IN ($placeholders)");
if (!$stmt) {
    redirectCheckoutError("Checkout gagal: terjadi kendala saat memeriksa data produk.", $old_input);
}
$stmt->bind_param($types, ...$id_produk_list);
$stmt->execute();
$result = $stmt->get_result();

$produk_map = [];
while ($row = $result->fetch_assoc()) {
    $produk_map[(int)$row['id_produk']] = $row;
}
$stmt->close();

$items        = [];
$total_produk = 0;

foreach ($qty_by_id as $id_produk => $qty) {
    if (!isset($produk_map[$id_produk])) {
        redirectCheckoutError("Checkout gagal: produk dengan ID {$id_produk} tidak ditemukan.", $old_input);
    }

    $produk         = $produk_map[$id_produk];
    $stok_aktual    = (int)$produk['stok'];
    $stok_reservasi = (int)($produk['stok_direservasi'] ?? 0);
    $stok_tersedia  = max(0, $stok_aktual - $stok_reservasi);

    if ($stok_tersedia < $qty) {
        redirectCheckoutError(
            "Mohon maaf, stok tersedia untuk produk {$produk['nama_produk']} tidak mencukupi (sisa tersedia: {$stok_tersedia}).",
            $old_input
        );
    }

    $harga_satuan = (int)$produk['harga'];
    $subtotal     = $qty * $harga_satuan;

    $items[] = [
        'id_produk'    => $id_produk,
        'jumlah'       => $qty,
        'harga_satuan' => $harga_satuan,
        'subtotal'     => $subtotal,
    ];

    $total_produk += $subtotal;
}

$ongkir          = (int)$ongkirValid['ongkir'];
$total_harga     = $total_produk + $ongkir;
$kode            = "BL-" . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
$idempotency_key = bin2hex(random_bytes(16));

$_SESSION['pending_order'] = [
    'id_pelanggan'             => $id_pelanggan,
    'total_produk'             => $total_produk,
    'total_harga'              => $total_harga,
    'metode_pembayaran'        => $metode,
    'kode_pembayaran'          => $kode,
    'checkout_idempotency_key' => $idempotency_key,
    'alamat'                   => $alamat,
    'items'                    => $items,
    'ongkir' => [
        'destination_id'    => (int)$destination,
        'destination_label' => $destinationLabel,
        'kurir'             => (string)$ongkirValid['kode'],
        'service'        => (string)$ongkirValid['service'],
        'etd'            => (string)($ongkirValid['estimasi'] ?? $ongkirEtd),
        'harga'          => $ongkir,
        'label'          => (string)($ongkirValid['kurir'] ?? $ongkirKurir),
    ],
];

unset($_SESSION['checkout_error'], $_SESSION['checkout_old']);

header("Location: pembayaran.php");
exit;
