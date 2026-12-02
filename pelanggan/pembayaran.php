<?php
session_start();
require_once __DIR__ . '/../includes/conn.php';
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/midtrans.php';

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'pelanggan') {
    header("Location: ../login.php");
    exit;
}

$id_pelanggan = (int)$_SESSION['id_pelanggan'];
$existing_snap_token = '';
$order_id = '';
$ongkir_info = null;
$total_produk_display = null;

if (isset($_SESSION['pending_order'])) {
    if ((int)($_SESSION['pending_order']['id_pelanggan'] ?? 0) !== $id_pelanggan) {
        unset($_SESSION['pending_order']);
        header("Location: keranjang.php");
        exit;
    }
    $total_harga = (int)$_SESSION['pending_order']['total_harga'];
    $kode_pembayaran = $_SESSION['pending_order']['kode_pembayaran'];
    $ongkir_info = $_SESSION['pending_order']['ongkir'] ?? null;
    $total_produk_display = isset($_SESSION['pending_order']['total_produk'])
        ? (int)$_SESSION['pending_order']['total_produk']
        : null;
    $id_transaksi = 0;
} elseif (isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $stmt = $conn->prepare("SELECT * FROM transaksi WHERE id_transaksi = ? AND id_pelanggan = ?");
    $stmt->bind_param("ii", $id, $id_pelanggan);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$data) {
        header("Location: pesanan_user.php");
        exit;
    }

    if ($data['status_pembayaran'] === 'Lunas') {
        header("Location: pesanan_user.php?status=success");
        exit;
    }

    if (in_array($data['status_pembayaran'], ['Dibatalkan', 'Refund'], true)) {
        header("Location: pesanan_user.php?status=cancelled");
        exit;
    }

    $total_harga = (int)$data['total_harga'];
    $kode_pembayaran = $data['kode_pembayaran'] ?: ('TRX-00' . $data['id_transaksi']);
    $id_transaksi = (int)$data['id_transaksi'];
    $order_id = (string)($data['midtrans_order_id'] ?? '');
    $existing_snap_token = (string)($data['snap_token'] ?? '');
} else {
    header("Location: keranjang.php");
    exit;
}

$snapJsUrl = \Midtrans\Config::$isProduction
    ? 'https://app.midtrans.com/snap/snap.js'
    : 'https://app.sandbox.midtrans.com/snap/snap.js';
$clientKey = \Midtrans\Config::$clientKey;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembayaran Midtrans - Beautyland</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css">
    <script src="<?= $snapJsUrl ?>" data-client-key="<?= htmlspecialchars($clientKey) ?>"></script>
    <style>
        body {
            font-family: 'DM Sans', sans-serif;
            background: #fbf6f8;
            padding: 40px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }
        .card {
            max-width: 480px;
            width: 100%;
            background: white;
            padding: 35px 30px;
            border-radius: 24px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
            border: 1px solid rgba(240, 221, 229, 0.6);
            text-align: center;
        }
        .header-badge {
            display: inline-block;
            background: #fff0f5;
            color: #ff4f81;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 12px;
        }
        h2 {
            font-family: 'Playfair Display', serif;
            color: #1a0a12;
            font-size: 24px;
            margin-bottom: 8px;
        }
        .subtitle {
            color: #8a6070;
            font-size: 14px;
            margin-bottom: 24px;
        }
        .total-box {
            background: #faf7f8;
            border: 1px dashed #f0dde5;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 24px;
        }
        .total-label {
            font-size: 13px;
            color: #8a6070;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .total-amount {
            font-size: 32px;
            font-weight: 700;
            color: #ff4f81;
            margin-bottom: 10px;
        }
        .order-code {
            font-size: 13px;
            color: #666;
            background: white;
            padding: 6px 12px;
            border-radius: 8px;
            display: inline-block;
            border: 1px solid #eee;
        }
        .methods-info {
            background: #fff9fa;
            border-left: 4px solid #ff4f81;
            padding: 12px 14px;
            border-radius: 0 10px 10px 0;
            text-align: left;
            margin-bottom: 24px;
            font-size: 13px;
            color: #555;
            line-height: 1.5;
        }
        .btn-pay {
            width: 100%;
            background: #ff4f81;
            color: white;
            padding: 15px;
            border: none;
            border-radius: 14px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
            box-shadow: 0 6px 18px rgba(255, 79, 129, 0.28);
        }
        .btn-pay:hover {
            background: #e63e6f;
            transform: translateY(-1px);
        }
        .btn-pay:disabled {
            background: #f0a8be;
            cursor: not-allowed;
            box-shadow: none;
            transform: none;
        }
        .btn-cancel {
            width: 100%;
            background: transparent;
            color: #a08892;
            padding: 12px;
            border: 1px solid #eedde4;
            border-radius: 14px;
            font-size: 14px;
            margin-top: 10px;
            cursor: pointer;
            transition: 0.2s;
        }
        .btn-cancel:hover {
            background: #fff0f5;
            color: #ff4f81;
            border-color: #ffccd9;
        }
        .alert-box {
            display: none;
            padding: 12px;
            border-radius: 10px;
            font-size: 13px;
            margin-bottom: 15px;
            text-align: left;
        }
        .alert-error {
            background: #fde8e8;
            color: #9b1c1c;
            border: 1px solid #f8b4b4;
        }
        .alert-info {
            background: #e1effe;
            color: #1e429f;
            border: 1px solid #b3c5ff;
        }
    </style>
</head>
<body>

<div class="card">
    <div class="header-badge">Midtrans Sandbox</div>
    <h2>Konfirmasi Pembayaran</h2>
    <p class="subtitle">Selesaikan pesanan Anda dengan sistem pembayaran instan & aman</p>

    <div id="alertBox" class="alert-box"></div>

    <div class="total-box">
        <div class="total-label">Total Pembayaran</div>
        <div class="total-amount">Rp <?= number_format($total_harga, 0, ',', '.') ?></div>
        <?php if (is_array($ongkir_info) && $total_produk_display !== null): ?>
            <div style="font-size:12px; color:#8a6070; margin-bottom:10px; line-height:1.6;">
                Produk: <b>Rp <?= number_format($total_produk_display, 0, ',', '.') ?></b>
                &bull;
                Ongkir (<?= htmlspecialchars(strtoupper((string)($ongkir_info['kurir'] ?? '')) . ' ' . (string)($ongkir_info['service'] ?? '')) ?>):
                <b>Rp <?= number_format((int)($ongkir_info['harga'] ?? 0), 0, ',', '.') ?></b>
            </div>
        <?php endif; ?>
        <div class="order-code">Kode: <strong><?= htmlspecialchars($kode_pembayaran) ?></strong></div>
    </div>

    <div class="methods-info">
        <strong>Metode Pembayaran Tersedia:</strong><br>
        QRIS, Virtual Account (BCA, BNI, BRI, Mandiri), GoPay, ShopeePay, dan Kartu Kredit/Debit.
    </div>

    <button id="btnPay" class="btn-pay" onclick="triggerPayment()">
        Bayar Sekarang
    </button>

    <form action="proses_pembayaran.php" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan transaksi ini? Stok yang direservasi akan dilepaskan.');">
        <input type="hidden" name="id_transaksi" value="<?= $id_transaksi ?>">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="redirect_to" value="pesanan_user.php?status=cancelled">
        <button type="submit" class="btn-cancel">Batalkan Pesanan</button>
    </form>
</div>

<script>
let snapToken = <?= json_encode($existing_snap_token) ?>;
const idTransaksi = <?= (int)$id_transaksi ?>;

function showAlert(message, type = 'error') {
    const box = document.getElementById('alertBox');
    box.className = 'alert-box ' + (type === 'info' ? 'alert-info' : 'alert-error');
    box.innerText = message;
    box.style.display = 'block';
}

function handleSnapCallback(result, status) {
    const orderId = (result && result.order_id) ? result.order_id : '';
    window.location.href = 'pesanan_user.php?status=' + encodeURIComponent(status) + '&order_id=' + encodeURIComponent(orderId);
}

function payWithToken(token) {
    if (!window.snap || typeof window.snap.pay !== 'function') {
        showAlert('Midtrans Snap SDK gagal dimuat. Periksa koneksi internet Anda lalu refresh halaman.');
        const btn = document.getElementById('btnPay');
        btn.disabled = false;
        btn.innerText = 'Bayar Sekarang';
        return;
    }

    window.snap.pay(token, {
        onSuccess: function(result) {
            handleSnapCallback(result, 'success');
        },
        onPending: function(result) {
            handleSnapCallback(result, 'pending');
        },
        onError: function(result) {
            showAlert('Terjadi kendala saat memproses pembayaran melalui Midtrans.');
            const btn = document.getElementById('btnPay');
            btn.disabled = false;
            btn.innerText = 'Coba Bayar Lagi';
        },
        onClose: function() {
            showAlert('Jendela pembayaran ditutup sebelum transaksi tuntas. Klik "Lanjutkan Pembayaran" untuk menyelesaikan.', 'info');
            const btn = document.getElementById('btnPay');
            btn.disabled = false;
            btn.innerText = 'Lanjutkan Pembayaran';
        }
    });
}

function triggerPayment() {
    const btn = document.getElementById('btnPay');
    btn.disabled = true;
    btn.innerText = 'Memuat Pembayaran...';

    if (snapToken && snapToken.trim() !== '') {
        payWithToken(snapToken);
        return;
    }

    fetch('create_snap_token.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify({ id_transaksi: idTransaksi })
    })
    .then(async function(response) {
        const data = await response.json().catch(function() { return null; });
        if (!response.ok || !data || !data.success) {
            const msg = (data && data.message) ? data.message : 'Gagal menginisiasi sesi pembayaran. Silakan coba kembali.';
            throw new Error(msg);
        }
        return data;
    })
    .then(function(data) {
        snapToken = data.snap_token;
        payWithToken(data.snap_token);
    })
    .catch(function(err) {
        showAlert(err.message || 'Terjadi kesalahan sistem.');
        btn.disabled = false;
        btn.innerText = 'Coba Bayar Lagi';
    });
}

document.addEventListener('DOMContentLoaded', function() {
    triggerPayment();
});
</script>
</body>
</html>
