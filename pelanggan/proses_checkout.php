<?php
session_start();
require_once __DIR__ . '/../includes/conn.php';
require_once __DIR__ . '/../includes/ongkir_service.php';

if (!isset($_SESSION['id_pelanggan'])) {
    header("Location: ../login.php");
    exit;
}

$id_pelanggan = (int)$_SESSION['id_pelanggan'];
$metode = "Midtrans";

if (!isset($_POST['id_produk']) || !is_array($_POST['id_produk']) || count($_POST['id_produk']) === 0) {
    die("Checkout gagal: tidak ada produk yang dipilih.");
}

if (!isset($_POST['jumlah']) || !is_array($_POST['jumlah'])) {
    die("Checkout gagal: data jumlah tidak valid.");
}

$id_produk_list = [];
$jumlah_list    = [];

foreach ($_POST['id_produk'] as $key => $raw_id) {
    $id = filter_var($raw_id, FILTER_VALIDATE_INT);
    $qty = filter_var($_POST['jumlah'][$key] ?? 0, FILTER_VALIDATE_INT);

    if ($id === false || $id <= 0) {
        die("Checkout gagal: ID produk tidak valid.");
    }
    if ($qty === false || $qty <= 0) {
        die("Checkout gagal: jumlah produk harus minimal 1.");
    }

    $id_produk_list[] = (int)$id;
    $jumlah_list[]    = (int)$qty;
}

$destination = filter_input(INPUT_POST, 'ongkir_destination_id', FILTER_VALIDATE_INT);
$ongkirKurir = strtolower(trim((string)($_POST['ongkir_kurir'] ?? '')));
$ongkirService = trim((string)($_POST['ongkir_service'] ?? ''));
$ongkirHarga = filter_input(INPUT_POST, 'ongkir_harga', FILTER_VALIDATE_INT);
$ongkirEtd = trim((string)($_POST['ongkir_etd'] ?? '-'));

if ($destination === false || $destination === null || $destination <= 0 || $ongkirKurir === '' || $ongkirService === '' || $ongkirHarga === false || $ongkirHarga === null || $ongkirHarga < 0) {
    die('Checkout gagal: pilih lokasi dan layanan pengiriman terlebih dahulu.');
}

try {
    $ongkirValid = validasiTarifOngkirTerpilih((int)$destination, $ongkirKurir, $ongkirService, (int)$ongkirHarga);
} catch (InvalidArgumentException $e) {
    die('Checkout gagal: ' . $e->getMessage());
} catch (Throwable $e) {
    error_log('PPL-11 validasi ongkir checkout: ' . $e->getMessage());
    die('Checkout gagal: ongkir tidak dapat diverifikasi. Silakan coba lagi.');
}

$placeholders = implode(',', array_fill(0, count($id_produk_list), '?'));
$types        = str_repeat('i', count($id_produk_list));

$stmt = $conn->prepare("SELECT id_produk, nama_produk, harga, stok FROM produk WHERE id_produk IN ($placeholders)");
$stmt->bind_param($types, ...$id_produk_list);
$stmt->execute();
$result = $stmt->get_result();

$produk_map = [];
while ($row = $result->fetch_assoc()) {
    $produk_map[(int)$row['id_produk']] = $row;
}
$stmt->close();

$items       = [];
$total_produk = 0;

foreach ($id_produk_list as $idx => $id_produk) {
    $qty = $jumlah_list[$idx];

    if (!isset($produk_map[$id_produk])) {
        die("Checkout gagal: produk dengan ID $id_produk tidak ditemukan.");
    }

    $produk = $produk_map[$id_produk];

    if ((int)$produk['stok'] < $qty) {
        $nama_prod = htmlspecialchars((string)$produk['nama_produk'], ENT_QUOTES, 'UTF-8');
        echo "<script>alert('Mohon maaf, stok untuk produk " . $nama_prod . " tidak mencukupi (sisa stok: " . (int)$produk['stok'] . ").'); window.history.back();</script>";
        exit;
    }

    $harga_satuan = (int)$produk['harga'];
    $subtotal     = $qty * $harga_satuan;

    $items[] = [
        'id_produk'    => $id_produk,
        'jumlah'       => $qty,
        'harga_satuan' => $harga_satuan,
        'subtotal'     => $subtotal
    ];

    $total_produk += $subtotal;
}

$ongkir = (int)$ongkirValid['ongkir'];
$total_harga = $total_produk + $ongkir;
$kode   = "MB-" . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
$alamat = trim((string)($_POST['alamat'] ?? ''));
if ($alamat === '') {
    $alamat = 'Alamat belum diisi';
}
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
        'destination_id' => (int)$destination,
        'kurir' => (string)$ongkirValid['kode'],
        'service' => (string)$ongkirValid['service'],
        'etd' => (string)($ongkirValid['estimasi'] ?? $ongkirEtd),
        'harga' => $ongkir,
        'label' => (string)($ongkirValid['kurir'] ?? $ongkirKurir),
    ],
];

header("Location: pembayaran.php");
exit;
