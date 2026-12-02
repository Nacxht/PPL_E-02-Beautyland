<?php
session_start();

require_once __DIR__ . '/../includes/conn.php';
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

expire_stale_reservations($conn);

if (isset($_GET['hapus_item'])) {
    $hapus_id = (int)$_GET['hapus_item'];
    if ($hapus_id > 0 && isset($_SESSION['checkout_selection']) && is_array($_SESSION['checkout_selection'])) {
        $saved = $_SESSION['checkout_selection'];
        if (($saved['mode'] ?? '') === 'direct' && (int)($saved['id_produk'] ?? 0) === $hapus_id) {
            unset($_SESSION['checkout_selection']);
            header("Location: keranjang.php");
            exit;
        } elseif (($saved['mode'] ?? '') === 'cart' && is_array($saved['pilih_produk'] ?? null)) {
            $sisa = array_values(array_filter(
                array_map('intval', $saved['pilih_produk']),
                fn($pid) => $pid > 0 && $pid !== $hapus_id
            ));
            if (empty($sisa)) {
                unset($_SESSION['checkout_selection']);
                header("Location: keranjang.php");
                exit;
            }
            $_SESSION['checkout_selection']['pilih_produk'] = $sisa;
        }
    }
    header("Location: check_out.php");
    exit;
}

$checkout_error = $_SESSION['checkout_error'] ?? null;
unset($_SESSION['checkout_error']);
$checkout_old = is_array($_SESSION['checkout_old'] ?? null) ? $_SESSION['checkout_old'] : [];
unset($_SESSION['checkout_old']);

$stmt_user = $conn->prepare("SELECT * FROM pelanggan WHERE id_pelanggan = ?");
$stmt_user->bind_param("i", $id_pelanggan);
$stmt_user->execute();
$data_user = $stmt_user->get_result()->fetch_assoc();
$stmt_user->close();

if (!$data_user) {
    header("Location: ../login.php");
    exit;
}

$items = [];
$total_bayar = 0;

$selection_mode = '';
$selected_direct_id = 0;
$selected_cart_ids = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_produk'])) {
    $selected_direct_id = (int)$_POST['id_produk'];
    if ($selected_direct_id > 0) {
        $selection_mode = 'direct';
        $_SESSION['checkout_selection'] = [
            'mode' => 'direct',
            'id_produk' => $selected_direct_id,
        ];
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pilih_produk']) && is_array($_POST['pilih_produk'])) {
    foreach ($_POST['pilih_produk'] as $raw_id) {
        $pid = (int)$raw_id;
        if ($pid > 0 && !in_array($pid, $selected_cart_ids, true)) {
            $selected_cart_ids[] = $pid;
        }
    }
    if (!empty($selected_cart_ids)) {
        $selection_mode = 'cart';
        $_SESSION['checkout_selection'] = [
            'mode' => 'cart',
            'pilih_produk' => $selected_cart_ids,
        ];
    }
} elseif (isset($_SESSION['checkout_selection']) && is_array($_SESSION['checkout_selection'])) {
    $saved = $_SESSION['checkout_selection'];
    if (($saved['mode'] ?? '') === 'direct' && (int)($saved['id_produk'] ?? 0) > 0) {
        $selection_mode = 'direct';
        $selected_direct_id = (int)$saved['id_produk'];
    } elseif (($saved['mode'] ?? '') === 'cart' && is_array($saved['pilih_produk'] ?? null)) {
        foreach ($saved['pilih_produk'] as $raw_id) {
            $pid = (int)$raw_id;
            if ($pid > 0 && !in_array($pid, $selected_cart_ids, true)) {
                $selected_cart_ids[] = $pid;
            }
        }
        if (!empty($selected_cart_ids)) {
            $selection_mode = 'cart';
        }
    }
}

if ($selection_mode === 'direct' && $selected_direct_id > 0) {
    $stmt_prod = $conn->prepare("SELECT id_produk, nama_produk, harga, stok, stok_direservasi, gambar FROM produk WHERE id_produk = ?");
    $stmt_prod->bind_param("i", $selected_direct_id);
    $stmt_prod->execute();
    $produk = $stmt_prod->get_result()->fetch_assoc();
    $stmt_prod->close();

    if ($produk) {
        $stok_tersedia = max(0, (int)$produk['stok'] - (int)$produk['stok_direservasi']);
        $qty_awal = isset($checkout_old['jumlah'][$selected_direct_id])
            ? max(1, (int)$checkout_old['jumlah'][$selected_direct_id])
            : 1;
        if ($stok_tersedia > 0 && $qty_awal > $stok_tersedia) {
            $qty_awal = $stok_tersedia;
        }

        $items[] = [
            'id_produk'     => (int)$produk['id_produk'],
            'nama_produk'   => $produk['nama_produk'],
            'harga'         => (int)$produk['harga'],
            'jumlah'        => $qty_awal,
            'stok_tersedia' => $stok_tersedia,
            'gambar'        => $produk['gambar']
        ];
    }
} elseif ($selection_mode === 'cart' && !empty($selected_cart_ids)) {
    foreach ($selected_cart_ids as $id_produk) {
        $stmt_cart = $conn->prepare("
            SELECT
                k.*,
                p.nama_produk,
                p.harga,
                p.stok,
                p.stok_direservasi,
                p.gambar
            FROM keranjang k
            JOIN produk p
            ON k.id_produk = p.id_produk
            WHERE
                k.id_pelanggan = ?
                AND k.id_produk = ?
        ");
        $stmt_cart->bind_param("ii", $id_pelanggan, $id_produk);
        $stmt_cart->execute();
        $row = $stmt_cart->get_result()->fetch_assoc();
        $stmt_cart->close();

        if ($row) {
            $stok_tersedia = max(0, (int)$row['stok'] - (int)$row['stok_direservasi']);
            $qty_awal = isset($checkout_old['jumlah'][$id_produk])
                ? max(1, (int)$checkout_old['jumlah'][$id_produk])
                : max(1, (int)$row['jumlah']);
            if ($stok_tersedia > 0 && $qty_awal > $stok_tersedia) {
                $qty_awal = $stok_tersedia;
            }
            $row['jumlah'] = $qty_awal;
            $row['stok_tersedia'] = $stok_tersedia;
            $items[] = $row;
        }
    }
}

if (count($items) === 0) {
    unset($_SESSION['checkout_selection']);
    header("Location: keranjang.php");
    exit;
}

$alamat_default = trim((string)($checkout_old['alamat'] ?? $data_user['alamat'] ?? ''));

// ======================================
// TOTAL
// ======================================
foreach ($items as $item) {
    $total_bayar += ((int)$item['harga'] * (int)$item['jumlah']);
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - Beautyland</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/sidebar.css">

    <style>
        body{
            font-family:'DM Sans',sans-serif;
            background:#fbf6f8;
            display:flex;
            margin: 0;
        }

        .main{
            flex:1;
            padding:40px;
            height:100vh;
            overflow-y:auto;
            box-sizing: border-box;
        }

        .header-text h1{
            font-family:'Playfair Display',serif;
            font-size:34px;
            color:#1a0a12;
            margin-bottom:8px;
            margin-top: 0;
        }

        .header-text p{
            color:#8a6070;
            margin-bottom:30px;
            font-size:14px;
        }

        .checkout-grid{
            display:grid;
            grid-template-columns:1.5fr 1.1fr;
            gap:30px;
            align-items: start;
        }

        .card{
            background:white;
            border-radius:24px;
            padding:30px;
            box-shadow:0 6px 18px rgba(0,0,0,0.02);
            border:1px solid rgba(240,221,229,0.6);
            box-sizing: border-box;
        }

        .card-title{
            font-family:'Playfair Display',serif;
            font-size:22px;
            margin-bottom:25px;
            color:#1a0a12;
            font-weight: 700;
        }

        .product-item{
            display:flex;
            align-items:center;
            gap:18px;
            padding:20px 0;
            border-bottom:1px solid #f6edf0;
        }

        .product-item:first-child{
            padding-top: 0;
        }

        .product-item:last-child{
            border-bottom:none;
            padding-bottom: 0;
        }

        .product-item img{
            width:85px;
            height:85px;
            border-radius:16px;
            object-fit:cover;
            border:1px solid #f0f0f0;
        }

        .product-info{
            flex:1;
        }

        .product-info h4{
            font-size:16px;
            color:#1a0a12;
            margin: 0 0 8px 0;
            font-weight:700;
        }

        .product-price{
            font-weight:700;
            color:#ff4f81;
            font-size:16px;
            white-space: nowrap;
        }

        /* --- STYLING NOTA / STRUK BELANJA --- */
        .nota-box {
            background: white;
            padding: 30px;
            border-radius: 24px;
            border: 1px solid rgba(240,221,229,0.7);
            box-shadow: 0 8px 24px rgba(0,0,0,0.02);
            box-sizing: border-box;
        }

        .nota-title {
            font-family: 'Playfair Display', serif;
            font-size: 20px;
            color: #1a0a12;
            font-weight: 700;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px dashed #f0dde5;
            text-align: center;
        }

        .section-title {
            font-size: 13px;
            font-weight: 700;
            color: #ff4f81;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 12px;
            margin-top: 5px;
        }

        /* Data Penerima */
        .customer-details {
            font-size: 14px;
            color: #1a0a12;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .customer-details div span {
            color: #8a6070;
            display: inline-block;
            width: 70px;
        }

        /* Item List Struk */
        .nota-item-container {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .nota-item-row {
            font-size: 14px;
        }

        .nota-item-main {
            display: flex;
            justify-content: space-between;
            color: #1a0a12;
            font-weight: 600;
        }

        .nota-item-name {
            flex: 1;
            padding-right: 10px;
        }

        .nota-item-subtotal-calc {
            font-size: 13px;
            color: #8a6070;
            margin-top: 4px;
            display: flex;
            justify-content: space-between;
        }

        .divider-nota {
            height: 1px;
            border-top: 1px dashed #f0dde5;
            margin: 20px 0;
        }

        /* Ringkasan Biaya */
        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 12px;
            font-size: 14px;
            color: #8a6070;
        }

        .total-row-box {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 16px;
            font-weight: 700;
            background: #ff4f81;
            color: white;
            padding: 14px 20px;
            border-radius: 14px;
            margin: 15px 0;
            box-shadow: 0 6px 16px rgba(255, 79, 129, 0.15);
        }

        .total-row-box .price-grand {
            font-size: 18px;
        }

        .payment-box {
            background: #fdf2f6;
            border: 1px solid #ffd4e1;
            padding: 14px;
            border-radius: 14px;
            margin-bottom: 20px;
        }

        .payment-box h5 {
            color: #ff4f81;
            margin: 0 0 6px 0;
            font-size: 14px;
            font-weight: 700;
        }

        .payment-box p {
            font-size: 13px;
            color: #8a6070;
            line-height: 1.5;
            margin: 0;
        }

        .btn-checkout {
            width: 100%;
            padding: 16px;
            border: none;
            border-radius: 16px;
            background: #ff4f81;
            color: white;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.3s;
            box-shadow: 0 6px 14px rgba(255, 79, 129, 0.2);
        }

        .btn-checkout:hover:not(:disabled) {
            background: #e63e6d;
            transform: translateY(-2px);
        }

        .btn-checkout:disabled {
            background: #f0a8be;
            cursor: not-allowed;
            box-shadow: none;
            transform: none;
        }

        .checkout-alert-error {
            background: #fde8e8;
            color: #9b1c1c;
            border: 1px solid #f8b4b4;
            padding: 14px 18px;
            border-radius: 14px;
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 24px;
        }

        .form-field {
            width: 100%;
            padding: 11px 14px;
            border: 1.5px solid #f0dde5;
            border-radius: 12px;
            font-family: 'DM Sans', sans-serif;
            font-size: 14px;
            color: #1a0a12;
            background: #fffafb;
            box-sizing: border-box;
            outline: none;
            transition: 0.2s;
        }

        .form-field:focus {
            border-color: #ff4f81;
            background: #ffffff;
            box-shadow: 0 0 0 3px rgba(255, 79, 129, 0.1);
        }

        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #1a0a12;
            margin-bottom: 6px;
        }

        .btn-cek-ongkir {
            margin-top: 10px;
            padding: 10px 16px;
            border: none;
            border-radius: 10px;
            background: #fff0f5;
            color: #ff4f81;
            border: 1px solid #ffccd9;
            font-family: 'DM Sans', sans-serif;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn-cek-ongkir:hover:not(:disabled) {
            background: #ff4f81;
            color: #ffffff;
        }

        .btn-cek-ongkir:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .status-text {
            font-size: 13px;
            color: #8a6070;
            margin: 6px 0 0 0;
        }

        .lokasi-autocomplete {
            position: relative;
        }

        .lokasi-suggestions {
            position: absolute;
            top: calc(100% + 4px);
            left: 0;
            right: 0;
            z-index: 30;
            background: #ffffff;
            border: 1.5px solid #f0dde5;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(26, 10, 18, 0.1);
            max-height: 220px;
            overflow-y: auto;
        }

        .lokasi-suggestion-item {
            display: block;
            width: 100%;
            text-align: left;
            padding: 10px 14px;
            border: none;
            border-bottom: 1px solid #f7edf1;
            background: transparent;
            font-family: 'DM Sans', sans-serif;
            font-size: 13px;
            color: #1a0a12;
            cursor: pointer;
            transition: background 0.15s;
        }

        .lokasi-suggestion-item:last-child {
            border-bottom: none;
        }

        .lokasi-suggestion-item:hover,
        .lokasi-suggestion-item.active {
            background: #fff0f5;
            color: #ff4f81;
        }

        .quick-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
        }

        .quick-chip {
            border: 1px solid #f0dde5;
            background: #fffafb;
            color: #8a6070;
            border-radius: 999px;
            padding: 4px 10px;
            font-size: 12px;
            font-family: 'DM Sans', sans-serif;
            cursor: pointer;
            transition: 0.15s;
        }

        .quick-chip:hover {
            border-color: #ff4f81;
            color: #ff4f81;
            background: #fff0f5;
        }

        .empty {
            text-align: center;
            color: #8a6070;
            padding: 30px;
        }

        @media (max-width: 992px) {
            .checkout-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Custom Modal */
        .custom-modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(26, 10, 18, 0.45);
            backdrop-filter: blur(3px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            z-index: 9999;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.2s ease, visibility 0.2s ease;
        }

        .custom-modal-overlay.is-open {
            opacity: 1;
            visibility: visible;
        }

        .custom-modal-card {
            background: #ffffff;
            border: 1px solid rgba(240, 221, 229, 0.9);
            border-radius: 22px;
            padding: 28px;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 20px 50px rgba(26, 10, 18, 0.18);
            transform: scale(0.95);
            transition: transform 0.2s ease;
            text-align: center;
            box-sizing: border-box;
        }

        .custom-modal-overlay.is-open .custom-modal-card {
            transform: scale(1);
        }

        .custom-modal-icon {
            width: 48px;
            height: 48px;
            margin: 0 auto 14px;
            border-radius: 14px;
            background: #fff0f5;
            color: #ff4f81;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            font-weight: 700;
        }

        .custom-modal-title {
            font-family: 'Playfair Display', serif;
            font-size: 20px;
            font-weight: 700;
            color: #1a0a12;
            margin: 0 0 8px 0;
        }

        .custom-modal-message {
            font-size: 14px;
            color: #8a6070;
            line-height: 1.5;
            margin: 0 0 22px 0;
            word-break: break-word;
        }

        .custom-modal-actions {
            display: flex;
            gap: 10px;
            justify-content: center;
        }

        .custom-modal-btn {
            flex: 1;
            padding: 11px 18px;
            border-radius: 12px;
            border: none;
            font-family: 'DM Sans', sans-serif;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s ease;
        }

        .custom-modal-btn-primary {
            background: #ff4f81;
            color: #ffffff;
        }

        .custom-modal-btn-primary:hover {
            background: #e63e6d;
        }

        .custom-modal-btn-secondary {
            background: #fbf6f8;
            color: #8a6070;
            border: 1px solid #f0dde5;
        }

        .custom-modal-btn-secondary:hover {
            background: #f5eaf0;
            color: #1a0a12;
        }
    </style>

    <script>
        let harga = [
            <?php foreach ($items as $item): ?>
                <?= (int)$item['harga']; ?>,
            <?php endforeach; ?>
        ];

        let maxStok = [
            <?php foreach ($items as $item): ?>
                <?= (int)$item['stok_tersedia']; ?>,
            <?php endforeach; ?>
        ];

        function formatRupiah(angka) {
            return new Intl.NumberFormat('id-ID').format(angka);
        }

        function updateSubtotal(input, hargaItem, index) {
            let jumlah = parseInt(input.value);
            let subtotal = jumlah * hargaItem;
            document.getElementById('subtotal' + index).innerHTML = 'Rp ' + formatRupiah(subtotal);
            document.getElementById('calcRow' + index).innerHTML = '<span>' + jumlah + 'x @ Rp ' + formatRupiah(hargaItem) + '</span> <b>Rp ' + formatRupiah(subtotal) + '</b>';
            updateTotal();
        }

        let daftarTarif = [];
        let ongkirTerpilih = null;

        function hitungTotalProduk() {
            const inputs = document.getElementsByName('jumlah[]');
            let total = 0;
            for (let i = 0; i < inputs.length; i++) {
                total += Number(inputs[i].value) * Number(harga[i]);
            }
            return total;
        }

        function setCheckoutReady(ready) {
            const btn = document.getElementById('btnCheckout');
            if (btn) btn.disabled = !ready;
        }

        function tampilkanTotal() {
            const grandTotal = document.getElementById('grandTotal');
            const totalInput = document.getElementById('totalHargaInput');
            if (ongkirTerpilih === null) {
                grandTotal.textContent = 'Belum dihitung';
                totalInput.value = '';
                setCheckoutReady(false);
                return;
            }
            const total = hitungTotalProduk() + ongkirTerpilih;
            grandTotal.textContent = 'Rp ' + formatRupiah(total);
            totalInput.value = String(total);
            setCheckoutReady(true);
        }

        function updateTotal() {
            const inputs = document.getElementsByName('jumlah[]');
            let totalItem = 0;
            for (const input of inputs) totalItem += Number(input.value);
            document.getElementById('totalItemCount').textContent = totalItem;
            tampilkanTotal();
        }

        function tambahJumlah(index, hargaItem) {
            let input = document.getElementById('jumlah' + index);
            let current = parseInt(input.value);
            let batas = maxStok[index] ?? 0;
            if (batas > 0 && current >= batas) {
                showAlertModal('Stok Terbatas', 'Jumlah melebihi stok tersedia (' + batas + ').');
                return;
            }
            input.value = current + 1;
            updateSubtotal(input, hargaItem, index);
        }

        function kurangJumlah(index, hargaItem) {
            let input = document.getElementById('jumlah' + index);
            let jumlah = parseInt(input.value);
            if (jumlah > 1) {
                input.value = jumlah - 1;
                updateSubtotal(input, hargaItem, index);
            } else {
                showAlertModal('Jumlah Minimal', 'Minimal 1');
            }
        }

        function hapusItemCheckout(idProduk, namaProduk) {
            showConfirmModal(
                'Hapus Produk',
                'Yakin ingin menghapus "' + namaProduk + '" dari daftar checkout?',
                function () {
                    window.location.href = 'check_out.php?hapus_item=' + encodeURIComponent(idProduk);
                }
            );
        }
    </script>
</head>

<body>

    <?php require_once __DIR__ . '/../includes/sidebar_user.php'; ?>

    <div class="main">
        <div class="header-text">
            <h1>Checkout Pesanan</h1>
            <p>Periksa kembali produk sebelum melanjutkan pembayaran</p>
        </div>

        <?php if (!empty($checkout_error)): ?>
            <div class="checkout-alert-error" role="alert">
                <?= htmlspecialchars((string)$checkout_error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form action="proses_checkout.php" method="POST" id="formCheckout">
            <div class="checkout-grid">

                <!-- KOLOM KIRI: UPDATE PRODUK -->
                <div class="card">
                    <div class="card-title">Produk Dipilih</div>

                    <?php if(count($items) > 0): ?>
                        <?php foreach($items as $key => $item): ?>
                        <div class="product-item">
                            <img src="<?= BASE_URL ?>/assets/gambar/<?= htmlspecialchars((string)$item['gambar'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars((string)$item['nama_produk'], ENT_QUOTES, 'UTF-8'); ?>">

                            <div class="product-info">
                                <h4><?= htmlspecialchars((string)$item['nama_produk'], ENT_QUOTES, 'UTF-8'); ?></h4>
                                <div style="font-size: 12px; color: <?= (int)$item['stok_tersedia'] > 0 ? '#8a6070' : '#dc2626'; ?>;">
                                    Sisa stok tersedia: <?= (int)$item['stok_tersedia']; ?>
                                </div>

                                <div style="display:flex; align-items:center; gap:10px; margin-top:10px;">
                                    <!-- MINUS -->
                                    <button type="button" onclick="kurangJumlah(<?= $key; ?>, <?= $item['harga']; ?>)" style="width:32px; height:32px; border:none; border-radius:8px; background:#ffe8ee; color:#ff4f81; font-size:18px; cursor:pointer; font-weight:bold;">-</button>

                                    <!-- INPUT QUANTITY -->
                                    <input type="text" name="jumlah[]" id="jumlah<?= $key; ?>" value="<?= $item['jumlah']; ?>" readonly style="width:45px; text-align:center; border:none; background:#fbf6f8; border-radius:8px; padding:8px; font-weight:600; box-sizing: border-box;">

                                    <!-- PLUS -->
                                    <button type="button" onclick="tambahJumlah(<?= $key; ?>, <?= $item['harga']; ?>)" style="width:32px; height:32px; border:none; border-radius:8px; background:#ff4f81; color:white; font-size:18px; cursor:pointer; font-weight:bold;">+</button>

                                    <span style="font-size: 13px; color: #8a6070; margin-left: 5px;">
                                        x Rp <?= number_format($item['harga'],0,',','.'); ?>
                                    </span>
                                </div>
                            </div>

                            <div style="display:flex; flex-direction:column; align-items:flex-end; gap:8px;">
                                <div class="product-price" id="subtotal<?= $key; ?>">
                                    Rp <?= number_format($item['harga'] * $item['jumlah'], 0, ',', '.'); ?>
                                </div>
                                <button type="button" onclick='hapusItemCheckout(<?= (int)$item["id_produk"]; ?>, <?= json_encode((string)$item["nama_produk"]); ?>)' style="background:#ffe8ee; color:#ff4f81; border:none; border-radius:8px; padding:6px 12px; font-size:12px; font-weight:600; cursor:pointer; font-family:'DM Sans',sans-serif;">Hapus</button>
                            </div>
                        </div>

                        <!-- HIDDEN DATA PER ITEM -->
                        <input type="hidden" name="id_produk[]" value="<?= $item['id_produk']; ?>">
                        <?php endforeach; ?>

                    <?php else: ?>
                        <div class="empty">Tidak ada produk dipilih</div>
                    <?php endif; ?>
                </div>

                <!-- KOLOM KANAN: SATU BOX NOTA / STRUK INTEGRASI -->
                <div class="nota-box">
                    <div class="nota-title">Struk Belanja Anda</div>

                    <!-- DATA PENERIMA -->
                    <div class="section-title">Tujuan Pengiriman</div>
                    <div class="customer-details">
                        <div><span>Nama :</span> <b><?= htmlspecialchars((string)($data_user['nama'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></b></div>
                        <div><span>No HP :</span> <?= htmlspecialchars((string)($data_user['no_hp'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                        <div style="margin-top:10px;">
                            <label for="alamatPengiriman" class="form-label">Alamat Lengkap Pengiriman</label>
                            <textarea name="alamat" id="alamatPengiriman" class="form-field" rows="2" required minlength="5" placeholder="Contoh: Jl. Melati No. 12, RT 02/RW 03, Surabaya"><?= htmlspecialchars($alamat_default, ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                    </div>

                    <!-- PILIH LOKASI TUJUAN -->
                    <div class="section-title">Cek Ongkos Kirim</div>
                    <div style="margin-bottom:15px;">
                        <label for="cariTujuan" class="form-label">Cari Kecamatan / Kelurahan</label>
                        <div class="lokasi-autocomplete">
                            <input type="text" id="cariTujuan" class="form-field" placeholder="Ketik kecamatan/kelurahan, misal: Kamal atau Surabaya" autocomplete="off" maxlength="60" aria-autocomplete="list" aria-controls="saranLokasi">
                            <div id="saranLokasi" class="lokasi-suggestions" role="listbox" hidden aria-label="Saran lokasi pengiriman"></div>
                        </div>
                        <div class="quick-chips" aria-label="Contoh kata kunci lokasi">
                            <button type="button" class="quick-chip" data-lokasi-q="Kamal">Kamal</button>
                            <button type="button" class="quick-chip" data-lokasi-q="Bangkalan">Bangkalan</button>
                            <button type="button" class="quick-chip" data-lokasi-q="Surabaya">Surabaya</button>
                            <button type="button" class="quick-chip" data-lokasi-q="Sidoarjo">Sidoarjo</button>
                            <button type="button" class="quick-chip" data-lokasi-q="Jakarta">Jakarta</button>
                            <button type="button" class="quick-chip" data-lokasi-q="Bandung">Bandung</button>
                        </div>
                        <input type="hidden" id="idTujuan" value="">
                        <p id="statusLokasi" role="status" class="status-text">Ketik minimal 3 karakter untuk melihat saran lokasi.</p>
                    </div>
                    <div style="margin-bottom:10px;">
                        <label for="pilihanOngkir" class="form-label">Layanan Pengiriman</label>
                        <select id="pilihanOngkir" disabled class="form-field">
                            <option value="">Pilih layanan pengiriman</option>
                        </select>
                    </div>
                    <p id="pesanOngkir" role="status" class="status-text">Cari dan pilih lokasi tujuan untuk melihat ongkir.</p>

                    <div class="divider-nota"></div>

                    <!-- DAFTAR BARANG -->
                    <div class="section-title">Produk Belanja</div>
                    <div class="nota-item-container">
                        <?php
                        $jumlah_item = 0;
                        foreach($items as $key => $item):
                            $subtotal = $item['harga'] * $item['jumlah'];
                            $jumlah_item += $item['jumlah'];
                        ?>
                        <div class="nota-item-row">
                            <div class="nota-item-main">
                                <span class="nota-item-name"><?= $item['nama_produk']; ?></span>
                                <span>Rp <?= number_format($item['harga'], 0, ',', '.'); ?></span>
                            </div>

                            <div class="nota-item-subtotal-calc" id="calcRow<?= $key; ?>">
                                <span><?= $item['jumlah']; ?>x @ Rp <?= number_format($item['harga'], 0, ',', '.'); ?></span>
                                <b>Rp <?= number_format($subtotal, 0, ',', '.'); ?></b>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="divider-nota"></div>

                    <!-- RINGKASAN METODE, ONGKIR, & TOTAL -->
                    <div class="summary-row">
                        <span>Total Qty</span>
                        <span id="totalItemCount" style="font-weight: 600; color: #1a0a12;"><?= $jumlah_item; ?></span>
                    </div>

                    <div class="summary-row">
                        <span>Ongkos Kirim</span>
                        <span style="font-weight: 600; color: #1a0a12;" id="ongkirDisplay">Belum dipilih</span>
                    </div>

                    <div class="summary-row">
                        <span>Metode Pembayaran</span>
                        <span style="font-weight: 600; color: #ff4f81;">Midtrans (QRIS, VA, E-Wallet)</span>
                    </div>

                    <div class="total-row-box">
                        <span>Total Bayar</span>
                        <span id="grandTotal" class="price-grand">Belum dihitung</span>
                    </div>

                    <input type="hidden" name="metode_pembayaran" value="Midtrans">
                    <input type="hidden" name="total_harga" id="totalHargaInput" value="">
                    <input type="hidden" name="ongkir_destination_id" id="ongkirDestinationId" value="">
                    <input type="hidden" name="ongkir_destination_label" id="ongkirDestinationLabel" value="">
                    <input type="hidden" name="ongkir_kurir" id="ongkirKurir" value="">
                    <input type="hidden" name="ongkir_service" id="ongkirService" value="">
                    <input type="hidden" name="ongkir_etd" id="ongkirEtd" value="">
                    <input type="hidden" name="ongkir_harga" id="ongkirHarga" value="">

                    <div class="payment-box">
                        <h5>Pembayaran Instan & Aman</h5>
                        <p>Pilih lokasi dan layanan pengiriman terlebih dahulu. Total bayar dihitung setelah ongkir dipilih, lalu pembayaran diproses via Midtrans Snap.</p>
                    </div>

                    <button type="submit" class="btn-checkout" id="btnCheckout" disabled>Lanjut ke Pembayaran</button>
                </div>

            </div>
        </form>

        <script>
            const inputTujuan = document.getElementById('idTujuan');
            const pilihan = document.getElementById('pilihanOngkir');
            const pesan = document.getElementById('pesanOngkir');
            const formCheckout = document.getElementById('formCheckout');

            function resetOngkir() {
                ongkirTerpilih = null;
                daftarTarif = [];
                pilihan.innerHTML = '<option value="">Pilih layanan pengiriman</option>';
                pilihan.disabled = true;
                document.getElementById('ongkirDisplay').textContent = 'Belum dipilih';
                document.getElementById('ongkirKurir').value = '';
                document.getElementById('ongkirService').value = '';
                document.getElementById('ongkirEtd').value = '';
                document.getElementById('ongkirHarga').value = '';
                tampilkanTotal();
            }

            async function parseJsonResponse(response, fallbackMessage) {
                const rawText = await response.text();
                let result = null;

                try {
                    result = rawText ? JSON.parse(rawText) : null;
                } catch (e) {
                    const isHtml = /^\s*</.test(rawText);
                    if (response.status === 401) {
                        throw new Error('Sesi login Anda telah berakhir. Silakan login kembali.');
                    }
                    if (isHtml) {
                        throw new Error(`Server mengembalikan halaman HTML, bukan data JSON (HTTP ${response.status}). Silakan muat ulang halaman atau coba beberapa saat lagi.`);
                    }
                    throw new Error(fallbackMessage || `Respons server tidak valid (HTTP ${response.status}).`);
                }

                if (!response.ok || !result || !result.success) {
                    throw new Error((result && result.message) || fallbackMessage || 'Permintaan gagal diproses.');
                }

                return result;
            }

            async function cekOngkirUntukTujuan(destination) {
                const dest = String(destination || '').trim();
                resetOngkir();
                if (!/^[1-9]\d*$/.test(dest)) {
                    pesan.textContent = 'Pilih lokasi tujuan pengiriman terlebih dahulu.';
                    return;
                }
                pesan.textContent = 'Mengambil tarif ongkos kirim...';
                try {
                    const response = await fetch('cek_ongkir.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                            'Accept': 'application/json'
                        },
                        body: new URLSearchParams({ destination: dest })
                    });
                    const result = await parseJsonResponse(response, 'Gagal mengambil ongkir.');
                    if (inputTujuan.value.trim() !== dest) return;
                    daftarTarif = (result.data || []).filter(item => Number.isSafeInteger(Number(item.ongkir)) && Number(item.ongkir) >= 0);
                    if (daftarTarif.length === 0) throw new Error('Tidak ada tarif tersedia.');
                    daftarTarif.forEach((item, index) => {
                        const option = document.createElement('option');
                        option.value = String(index);
                        option.textContent = `${item.kurir} - ${item.service} | Rp ${formatRupiah(item.ongkir)} | ${item.estimasi}`;
                        pilihan.appendChild(option);
                    });
                    pilihan.disabled = false;
                    pesan.textContent = 'Silakan pilih layanan pengiriman.';
                } catch (error) {
                    pesan.textContent = error.message;
                }
            }

            inputTujuan.addEventListener('input', () => {
                resetOngkir();
                pesan.textContent = inputTujuan.value.trim() !== ''
                    ? 'Memuat ongkos kirim...'
                    : 'Cari dan pilih lokasi tujuan untuk melihat ongkir.';
            });

            pilihan.addEventListener('change', function () {
                if (this.value === '') {
                    ongkirTerpilih = null;
                    document.getElementById('ongkirDisplay').textContent = 'Belum dipilih';
                    document.getElementById('ongkirKurir').value = '';
                    document.getElementById('ongkirService').value = '';
                    document.getElementById('ongkirEtd').value = '';
                    document.getElementById('ongkirHarga').value = '';
                    tampilkanTotal();
                    return;
                }
                const item = daftarTarif[Number(this.value)];
                if (!item) return;
                ongkirTerpilih = Number(item.ongkir);
                document.getElementById('ongkirDisplay').textContent = 'Rp ' + formatRupiah(ongkirTerpilih);
                document.getElementById('ongkirKurir').value = String(item.kode || item.kurir || '').toLowerCase();
                document.getElementById('ongkirService').value = String(item.service || '');
                document.getElementById('ongkirEtd').value = String(item.estimasi || '-');
                document.getElementById('ongkirHarga').value = String(ongkirTerpilih);
                tampilkanTotal();
            });

            if (formCheckout) {
                formCheckout.addEventListener('submit', function (e) {
                    const alamatVal = (document.getElementById('alamatPengiriman')?.value || '').trim();
                    const destVal = (document.getElementById('ongkirDestinationId')?.value || '').trim();
                    const hargaVal = (document.getElementById('ongkirHarga')?.value || '').trim();
                    if (alamatVal.length < 5) {
                        e.preventDefault();
                        showAlertModal(
                            'Alamat Belum Lengkap',
                            'Alamat pengiriman harus diisi dengan lengkap (minimal 5 karakter).',
                            function () {
                                document.getElementById('alamatPengiriman')?.focus();
                            }
                        );
                        return;
                    }
                    if (!destVal || hargaVal === '' || ongkirTerpilih === null) {
                        e.preventDefault();
                        showAlertModal(
                            'Pengiriman Belum Dipilih',
                            'Silakan pilih lokasi tujuan dan layanan pengiriman terlebih dahulu.'
                        );
                    }
                });
            }
        </script>

        <script>
            (() => {
                const cari = document.getElementById('cariTujuan');
                const saran = document.getElementById('saranLokasi');
                const idTujuan = document.getElementById('idTujuan');
                const status = document.getElementById('statusLokasi');
                const chips = document.querySelectorAll('.quick-chip[data-lokasi-q]');
                let timer; let controller; let versiPencarian = 0; let activeIndex = -1;

                function resetTujuan() {
                    idTujuan.value = '';
                    const destInput = document.getElementById('ongkirDestinationId');
                    if (destInput) destInput.value = '';
                    const labelInput = document.getElementById('ongkirDestinationLabel');
                    if (labelInput) labelInput.value = '';
                    idTujuan.dispatchEvent(new Event('input', { bubbles: true }));
                }

                function tutupSaran() {
                    saran.replaceChildren();
                    saran.hidden = true;
                    activeIndex = -1;
                }

                function pilihSaranLokasi(id, label) {
                    cari.value = label;
                    tutupSaran();
                    idTujuan.value = String(id);
                    const destInput = document.getElementById('ongkirDestinationId');
                    if (destInput) destInput.value = String(id);
                    const labelInput = document.getElementById('ongkirDestinationLabel');
                    if (labelInput) labelInput.value = label;
                    idTujuan.dispatchEvent(new Event('input', { bubbles: true }));
                    status.textContent = 'Lokasi terpilih: ' + label;
                    cekOngkirUntukTujuan(String(id));
                }

                function updateActiveItem(items) {
                    items.forEach((btn, idx) => {
                        btn.classList.toggle('active', idx === activeIndex);
                    });
                    if (activeIndex >= 0 && items[activeIndex]) {
                        items[activeIndex].scrollIntoView({ block: 'nearest' });
                    }
                }

                function jalankanPencarianLokasi(keywordRaw) {
                    clearTimeout(timer);
                    if (controller) controller.abort();
                    const versi = ++versiPencarian;
                    const keyword = keywordRaw.trim();
                    resetTujuan();
                    tutupSaran();
                    if (keyword.length < 3) {
                        status.textContent = 'Ketik minimal 3 karakter untuk melihat saran lokasi.';
                        return;
                    }
                    status.textContent = 'Mencari saran lokasi...';
                    timer = setTimeout(async () => {
                        controller = new AbortController();
                        try {
                            const response = await fetch('cari_lokasi.php?q=' + encodeURIComponent(keyword), {
                                signal: controller.signal,
                                cache: 'no-store',
                                headers: { 'Accept': 'application/json' }
                            });
                            const result = await parseJsonResponse(response, 'Pencarian gagal.');
                            if (versi !== versiPencarian) return;
                            const lokasi = result.data || [];
                            if (!Array.isArray(lokasi) || lokasi.length === 0) {
                                status.textContent = 'Lokasi tidak ditemukan. Coba kata kunci kecamatan/kota lain.';
                                return;
                            }
                            saran.replaceChildren();
                            lokasi.forEach(item => {
                                const id = Number(item.id);
                                const label = String(item.label || '').trim();
                                if (!Number.isSafeInteger(id) || id <= 0 || !label) return;
                                const btn = document.createElement('button');
                                btn.type = 'button';
                                btn.className = 'lokasi-suggestion-item';
                                btn.setAttribute('role', 'option');
                                btn.textContent = label;
                                btn.addEventListener('click', () => pilihSaranLokasi(id, label));
                                saran.appendChild(btn);
                            });
                            if (saran.children.length > 0) {
                                saran.hidden = false;
                                activeIndex = -1;
                                status.textContent = 'Pilih salah satu saran lokasi di bawah.';
                            } else {
                                status.textContent = 'Lokasi tidak ditemukan.';
                            }
                        } catch (error) {
                            if (error.name === 'AbortError') return;
                            if (versi === versiPencarian) {
                                status.textContent = error.message || 'Gagal mencari lokasi. Coba lagi.';
                            }
                        }
                    }, 300);
                }

                cari.addEventListener('input', () => jalankanPencarianLokasi(cari.value));

                cari.addEventListener('keydown', (e) => {
                    if (saran.hidden) return;
                    const items = Array.from(saran.querySelectorAll('.lokasi-suggestion-item'));
                    if (items.length === 0) return;
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        activeIndex = (activeIndex + 1) % items.length;
                        updateActiveItem(items);
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        activeIndex = (activeIndex - 1 + items.length) % items.length;
                        updateActiveItem(items);
                    } else if (e.key === 'Enter' && activeIndex >= 0 && items[activeIndex]) {
                        e.preventDefault();
                        items[activeIndex].click();
                    } else if (e.key === 'Escape') {
                        tutupSaran();
                    }
                });

                chips.forEach(chip => {
                    chip.addEventListener('click', () => {
                        const q = chip.getAttribute('data-lokasi-q') || '';
                        cari.value = q;
                        cari.focus();
                        jalankanPencarianLokasi(q);
                    });
                });

                document.addEventListener('click', (e) => {
                    if (!e.target.closest('.lokasi-autocomplete') && !e.target.closest('.quick-chips')) {
                        saran.hidden = true;
                    }
                });
            })();
        </script>
    </div>

    <div id="customModal" class="custom-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="customModalTitle" aria-describedby="customModalMessage" hidden>
        <div class="custom-modal-card">
            <div class="custom-modal-icon" id="customModalIcon" aria-hidden="true">!</div>
            <h3 class="custom-modal-title" id="customModalTitle">Pemberitahuan</h3>
            <p class="custom-modal-message" id="customModalMessage"></p>
            <div class="custom-modal-actions">
                <button type="button" class="custom-modal-btn custom-modal-btn-secondary" id="customModalCancel" hidden>Batal</button>
                <button type="button" class="custom-modal-btn custom-modal-btn-primary" id="customModalConfirm">OK</button>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const overlay = document.getElementById('customModal');
            const iconEl = document.getElementById('customModalIcon');
            const titleEl = document.getElementById('customModalTitle');
            const msgEl = document.getElementById('customModalMessage');
            const btnCancel = document.getElementById('customModalCancel');
            const btnConfirm = document.getElementById('customModalConfirm');

            let onConfirmCb = null;
            let onCloseCb = null;
            let lastFocusedEl = null;

            function closeModal(confirmed) {
                overlay.classList.remove('is-open');
                overlay.hidden = true;
                const confirmFn = onConfirmCb;
                const closeFn = onCloseCb;
                const prevFocus = lastFocusedEl;
                onConfirmCb = null;
                onCloseCb = null;
                lastFocusedEl = null;

                if (confirmed && typeof confirmFn === 'function') {
                    confirmFn();
                    return;
                }
                if (typeof closeFn === 'function') {
                    closeFn();
                } else if (prevFocus && typeof prevFocus.focus === 'function') {
                    prevFocus.focus();
                }
            }

            window.showAlertModal = function (title, message, onClose) {
                lastFocusedEl = document.activeElement;
                iconEl.textContent = '!';
                titleEl.textContent = String(title || 'Pemberitahuan');
                msgEl.textContent = String(message || '');
                btnCancel.hidden = true;
                btnConfirm.textContent = 'OK';
                onConfirmCb = null;
                onCloseCb = typeof onClose === 'function' ? onClose : null;
                overlay.hidden = false;
                requestAnimationFrame(() => overlay.classList.add('is-open'));
                btnConfirm.focus();
            };

            window.showConfirmModal = function (title, message, onConfirm) {
                lastFocusedEl = document.activeElement;
                iconEl.textContent = '?';
                titleEl.textContent = String(title || 'Konfirmasi');
                msgEl.textContent = String(message || '');
                btnCancel.hidden = false;
                btnConfirm.textContent = 'Ya, Hapus';
                onConfirmCb = typeof onConfirm === 'function' ? onConfirm : null;
                onCloseCb = null;
                overlay.hidden = false;
                requestAnimationFrame(() => overlay.classList.add('is-open'));
                btnCancel.focus();
            };

            btnConfirm.addEventListener('click', () => closeModal(true));
            btnCancel.addEventListener('click', () => closeModal(false));

            overlay.addEventListener('click', (e) => {
                if (e.target === overlay) closeModal(false);
            });

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && !overlay.hidden) {
                    closeModal(false);
                }
            });
        })();
    </script>

</body>
</html>
