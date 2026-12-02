<?php
session_start();

// PROTEKSI HALAMAN
if (
    !isset($_SESSION['user']) ||
    $_SESSION['role'] !== 'pelanggan'
){
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../includes/conn.php';

$id_pelanggan = $_SESSION['id_pelanggan'];


// ======================================
// TAMBAH KE KERANJANG
// ======================================
if(isset($_POST['id_produk'])){

    $id_produk = $_POST['id_produk'];

    // CEK PRODUK SUDAH ADA ATAU BELUM
    $cek = mysqli_query($conn, "
        SELECT *
        FROM keranjang
        WHERE
            id_pelanggan='$id_pelanggan'
            AND id_produk='$id_produk'
    ");

    // JIKA SUDAH ADA → TAMBAH JUMLAH
    if(mysqli_num_rows($cek) > 0){

        mysqli_query($conn, "
            UPDATE keranjang
            SET jumlah = jumlah + 1
            WHERE
                id_pelanggan='$id_pelanggan'
                AND id_produk='$id_produk'
        ");

    }else{

        // JIKA BELUM ADA → INSERT
        mysqli_query($conn, "
            INSERT INTO keranjang
            (
                id_pelanggan,
                id_produk,
                jumlah
            )
            VALUES
            (
                '$id_pelanggan',
                '$id_produk',
                1
            )
        ");
    }

    header("Location: keranjang.php");
    exit;
}

// ======================================
// TAMBAH JUMLAH
// ======================================
if(isset($_GET['tambah'])){

    $id_keranjang = $_GET['tambah'];

    mysqli_query($conn, "
        UPDATE keranjang
        SET jumlah = jumlah + 1
        WHERE id_keranjang='$id_keranjang'
    ");

    header("Location: keranjang.php");
    exit;
}


// ======================================
// KURANG JUMLAH
// ======================================
if(isset($_GET['kurang'])){

    $id_keranjang = (int)$_GET['kurang'];

    if ($id_keranjang > 0) {
        $stmt_cek = $conn->prepare("
            SELECT jumlah
            FROM keranjang
            WHERE id_keranjang = ? AND id_pelanggan = ?
        ");
        $stmt_cek->bind_param("ii", $id_keranjang, $id_pelanggan);
        $stmt_cek->execute();
        $dataJumlah = $stmt_cek->get_result()->fetch_assoc();
        $stmt_cek->close();

        if ($dataJumlah && (int)$dataJumlah['jumlah'] > 1) {
            $stmt_upd = $conn->prepare("
                UPDATE keranjang
                SET jumlah = jumlah - 1
                WHERE id_keranjang = ? AND id_pelanggan = ?
            ");
            $stmt_upd->bind_param("ii", $id_keranjang, $id_pelanggan);
            $stmt_upd->execute();
            $stmt_upd->close();
        }
    }

    header("Location: keranjang.php");
    exit;
}

// ======================================
// HAPUS ITEM
// ======================================
if(isset($_GET['hapus'])){

    $id_keranjang = $_GET['hapus'];

    mysqli_query($conn, "
        DELETE FROM keranjang
        WHERE id_keranjang='$id_keranjang'
    ");

    header("Location: keranjang.php");
    exit;
}


// ======================================
// AMBIL DATA KERANJANG
// ======================================
$data = mysqli_query($conn, "
    SELECT
        k.*,
        p.nama_produk,
        p.harga,
        p.gambar
    FROM keranjang k
    JOIN produk p
    ON k.id_produk = p.id_produk
    WHERE k.id_pelanggan='$id_pelanggan'
    ORDER BY k.id_keranjang DESC
");
?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Keranjang Saya - Beautyland</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/sidebar.css">

<style>

body{
    font-family:'DM Sans',sans-serif;
    background-color:#fbf6f8;
    display:flex;
}

.main{
    flex:1;
    padding:40px;
    height:100vh;
    overflow-y:auto;
}

.topbar-modern{
    margin-bottom:35px;
}

.header-text h1{
    font-family:'Playfair Display',serif;
    font-size:28px;
    color:#1a0a12;
    margin-bottom:6px;
}

.header-text p{
    color:#8a6070;
    font-size:14px;
}

.cart-container{
    display:grid;
    grid-template-columns:2fr 1fr;
    gap:30px;
    align-items:start;
}

.cart-items{
    display:flex;
    flex-direction:column;
    gap:15px;
}

.cart-item{
    background:white;
    padding:20px;
    border-radius:20px;
    display:flex;
    align-items:center;
    gap:20px;
    box-shadow:0 4px 15px rgba(0,0,0,0.02);
    border:1px solid rgba(240,221,229,0.4);
}

.checkbox-item{
    width:20px;
    height:20px;
    accent-color:#ff4f81;
    cursor:pointer;
}

.cart-item img{
    width:80px;
    height:80px;
    object-fit:cover;
    border-radius:12px;
    border:1px solid #f0dde5;
}

.cart-info{
    flex:1;
}

.cart-info h4{
    font-size:16px;
    color:#1a0a12;
    margin-bottom:5px;
    font-weight:600;
}

.cart-info p{
    color:#8a6070;
    font-size:14px;
}

.cart-qty{
    font-weight:600;
    color:#1a0a12;
    background:#fbf6f8;
    padding:8px 16px;
    border-radius:10px;
    font-size:14px;
}

.cart-subtotal{
    font-weight:700;
    color:#ff4f81;
    font-size:16px;
    min-width:120px;
    text-align:right;
}

.btn-hapus{
    background:#ffe8ee;
    color:#ff4f81;
    padding:10px 14px;
    border-radius:10px;
    text-decoration:none;
    font-size:13px;
    font-weight:600;
}

.summary-box{
    background:white;
    padding:30px;
    border-radius:20px;
    box-shadow:0 4px 15px rgba(0,0,0,0.02);
    border:1px solid rgba(240,221,229,0.4);
    position:sticky;
    top:40px;
}

.summary-box h3{
    font-family:'Playfair Display',serif;
    font-size:20px;
    margin-bottom:25px;
    color:#1a0a12;
}

.summary-row{
    display:flex;
    justify-content:space-between;
    margin-bottom:15px;
    color:#444;
    font-size:14px;
}

.summary-total{
    display:flex;
    justify-content:space-between;
    margin-top:20px;
    padding-top:20px;
    border-top:2px dashed #f0dde5;
    font-weight:700;
    font-size:18px;
    color:#ff4f81;
}

.btn-checkout{
    width:100%;
    background:#ff4f81;
    color:white;
    padding:15px;
    border-radius:12px;
    border:none;
    font-size:15px;
    font-weight:600;
    cursor:pointer;
    margin-top:25px;
}

.btn-checkout:hover{
    background:#e63e6d;
}

.empty-cart{
    text-align:center;
    padding:50px;
    background:white;
    border-radius:20px;
    color:#8a6070;
    border:1px dashed #f0dde5;
}

/* Custom Modal */
.custom-modal-overlay{
    position:fixed;
    inset:0;
    background:rgba(26,10,18,0.45);
    backdrop-filter:blur(3px);
    display:flex;
    align-items:center;
    justify-content:center;
    padding:20px;
    z-index:9999;
    opacity:0;
    visibility:hidden;
    transition:opacity 0.2s ease, visibility 0.2s ease;
}

.custom-modal-overlay.is-open{
    opacity:1;
    visibility:visible;
}

.custom-modal-card{
    background:#ffffff;
    border:1px solid rgba(240,221,229,0.9);
    border-radius:22px;
    padding:28px;
    width:100%;
    max-width:400px;
    box-shadow:0 20px 50px rgba(26,10,18,0.18);
    transform:scale(0.95);
    transition:transform 0.2s ease;
    text-align:center;
    box-sizing:border-box;
}

.custom-modal-overlay.is-open .custom-modal-card{
    transform:scale(1);
}

.custom-modal-icon{
    width:48px;
    height:48px;
    margin:0 auto 14px;
    border-radius:14px;
    background:#fff0f5;
    color:#ff4f81;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:22px;
    font-weight:700;
}

.custom-modal-title{
    font-family:'Playfair Display',serif;
    font-size:20px;
    font-weight:700;
    color:#1a0a12;
    margin:0 0 8px 0;
}

.custom-modal-message{
    font-size:14px;
    color:#8a6070;
    line-height:1.5;
    margin:0 0 22px 0;
    word-break:break-word;
}

.custom-modal-actions{
    display:flex;
    gap:10px;
    justify-content:center;
}

.custom-modal-btn{
    flex:1;
    padding:11px 18px;
    border-radius:12px;
    border:none;
    font-family:'DM Sans',sans-serif;
    font-size:14px;
    font-weight:600;
    cursor:pointer;
    transition:background 0.2s ease;
}

.custom-modal-btn-primary{
    background:#ff4f81;
    color:#ffffff;
}

.custom-modal-btn-primary:hover{
    background:#e63e6d;
}

.custom-modal-btn-secondary{
    background:#fbf6f8;
    color:#8a6070;
    border:1px solid #f0dde5;
}

.custom-modal-btn-secondary:hover{
    background:#f5eaf0;
    color:#1a0a12;
}

</style>

</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_user.php'; ?>

<div class="main">

    <div class="topbar-modern">

        <div class="header-text">

            <h1>Keranjang Belanja</h1>

            <p>
                Pilih produk yang ingin kamu checkout
            </p>

        </div>

    </div>

<?php if(mysqli_num_rows($data) > 0): ?>

<form action="check_out.php" method="POST" id="formCheckout">

<div class="cart-container">

    <!-- LIST PRODUK -->
    <div class="cart-items">

        <?php while($row = mysqli_fetch_assoc($data)): ?>

        <?php
            $subtotal = $row['harga'] * $row['jumlah'];
        ?>

        <div class="cart-item">

            <!-- CHECKBOX -->
            <input
                type="checkbox"
                name="pilih_produk[]"
                value="<?= $row['id_produk']; ?>"
                class="checkbox-item pilih-item"
                data-harga="<?= $subtotal; ?>"
                data-jumlah="<?= $row['jumlah']; ?>"
            >

            <!-- GAMBAR -->
            <img src="<?= BASE_URL ?>/assets/gambar/<?= $row['gambar']; ?>">

            <!-- INFO -->
            <div class="cart-info">

                <h4><?= $row['nama_produk']; ?></h4>

                <p>
                    Rp <?= number_format($row['harga'],0,',','.'); ?>
                    / pcs
                </p>

            </div>

            <!-- JUMLAH -->
            <div class="cart-qty" style="
                display:flex;
                align-items:center;
                gap:10px;
            ">

                <!-- MINUS -->
                <a href="<?= BASE_URL ?>/pelanggan/keranjang.php?kurang=<?= $row['id_keranjang']; ?>"
                onclick="if (<?= (int)$row['jumlah']; ?> <= 1) { showAlertModal('Jumlah Minimal', 'Minimal 1'); return false; }"
                style="
                background:#ffe8ee;
                color:#ff4f81;
                width:30px;
                height:30px;
                display:flex;
                align-items:center;
                justify-content:center;
                border-radius:8px;
                text-decoration:none;
                font-weight:bold;
                ">
                    -
                </a>

                <!-- JUMLAH -->
                <span style="
                    min-width:20px;
                    text-align:center;
                    font-weight:600;
                ">
                    <?= $row['jumlah']; ?>
                </span>

                <!-- PLUS -->
                <a href="<?= BASE_URL ?>/pelanggan/keranjang.php?tambah=<?= $row['id_keranjang']; ?>"
                style="
                background:#ff4f81;
                color:white;
                width:30px;
                height:30px;
                display:flex;
                align-items:center;
                justify-content:center;
                border-radius:8px;
                text-decoration:none;
                font-weight:bold;
                ">
                    +
                </a>

            </div>

            <!-- SUBTOTAL -->
            <div class="cart-subtotal">

                Rp <?= number_format($subtotal,0,',','.'); ?>

            </div>

            <!-- HAPUS -->
            <a
                href="<?= BASE_URL ?>/pelanggan/keranjang.php?hapus=<?= $row['id_keranjang']; ?>"
                class="btn-hapus"
                onclick="const url = this.href; showConfirmModal('Hapus Produk', 'Yakin ingin menghapus item ini dari keranjang?', function() { window.location.href = url; }); return false;"
            >
                Hapus
            </a>

        </div>

        <?php endwhile; ?>

    </div>



    <!-- RINGKASAN -->
    <div class="summary-box">

        <h3>Ringkasan Belanja</h3>

        <div class="summary-row">

            <span>Total Barang</span>

            <span id="total-item">
                0 item
            </span>

        </div>

        <div class="summary-row">

            <span>Biaya Pengiriman</span>

            <span style="color:#2ecc71; font-weight:600;">
                Gratis
            </span>

        </div>

        <div class="summary-total">

            <span>Total Bayar</span>

            <span id="total-harga">
                Rp 0
            </span>

        </div>

        <button class="btn-checkout">
            Lanjut ke Pembayaran
        </button>

    </div>

</div>

</form>

<?php else: ?>

<div class="empty-cart">

    <h3 style="
        font-family:'Playfair Display',serif;
        color:#1a0a12;
        font-size:22px;
        margin-bottom:10px;
    ">
        Keranjangmu masih kosong 
    </h3>

    <p style="margin-bottom:20px;">
        Yuk lihat produk skincare favoritmu!
    </p>

    <a href="<?= BASE_URL ?>/pelanggan/produk_user.php"
       style="
       background:#ff4f81;
       color:white;
       padding:10px 20px;
       border-radius:10px;
       text-decoration:none;
       font-weight:500;
    ">
        Mulai Belanja
    </a>

</div>

<?php endif; ?>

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

<!-- JAVASCRIPT -->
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

const checkbox = document.querySelectorAll('.pilih-item');

const totalHarga = document.getElementById('total-harga');

const totalItem = document.getElementById('total-item');

const formCheckout = document.getElementById('formCheckout');


// HITUNG TOTAL
function hitungTotal(){

    let total = 0;

    let item = 0;

    checkbox.forEach(function(box){

        if(box.checked){

            total += parseInt(box.dataset.harga);

            item += parseInt(box.dataset.jumlah);

        }

    });

    totalHarga.innerHTML =
        'Rp ' + total.toLocaleString('id-ID');

    totalItem.innerHTML =
        item + ' item';
}


// EVENT CHECKBOX
checkbox.forEach(function(box){

    box.addEventListener('change', hitungTotal);

});


// VALIDASI SUBMIT
if (formCheckout) {
    formCheckout.addEventListener('submit', function(e){

        let adaDipilih = false;

        checkbox.forEach(function(box){

            if(box.checked){

                adaDipilih = true;

            }

        });

        if(!adaDipilih){

            e.preventDefault();

            showAlertModal('Belum Ada Produk', 'Pilih minimal 1 produk terlebih dahulu!');

        }

    });
}

</script>

</body>
</html>