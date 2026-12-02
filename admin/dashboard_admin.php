<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../includes/conn.php';

// 1. Statistik Global

$q_penjualan = mysqli_query($conn, "
    SELECT SUM(total_harga) as total 
    FROM transaksi 
    WHERE status_pembayaran = 'Lunas'
");

$total_penjualan = mysqli_fetch_assoc($q_penjualan)['total'] ?? 0;

$q_pesanan = mysqli_query($conn, "
    SELECT COUNT(*) as total 
    FROM transaksi
");

$total_pesanan = mysqli_fetch_assoc($q_pesanan)['total'];

$q_pelanggan = mysqli_query($conn, "
    SELECT COUNT(*) as total 
    FROM pelanggan
");

$total_pelanggan = mysqli_fetch_assoc($q_pelanggan)['total'];

$q_konsul = mysqli_query($conn, "
    SELECT COUNT(*) as total 
    FROM booking
");

$total_konsul = mysqli_fetch_assoc($q_konsul)['total'];

// 2. Pesanan Terbaru

$q_pesanan_baru = mysqli_query($conn, "
    SELECT t.*, p.nama 
    FROM transaksi t
    JOIN pelanggan p 
    ON t.id_pelanggan = p.id_pelanggan
    ORDER BY t.tgl_transaksi DESC
    LIMIT 4
");

// 3. Stok Menipis

$q_stok = mysqli_query($conn, "
    SELECT * 
    FROM produk
    WHERE stok <= 5
    ORDER BY stok ASC
");

$ada_stok_menipis = mysqli_num_rows($q_stok) > 0;

// 4. Booking Konsultasi

$q_jadwal_hari_ini = mysqli_query($conn, "
    SELECT b.*, p.nama, j.jam_mulai
    FROM booking b
    JOIN jadwal j 
    ON b.id_jadwal = j.id_jadwal
    JOIN pelanggan p
    ON b.id_pelanggan = p.id_pelanggan
    WHERE b.status = 'Menunggu'
");

$total_booking = mysqli_num_rows($q_jadwal_hari_ini);
$ada_jadwal = $total_booking > 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Dashboard Admin - Beautyland</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/sidebar.css">

<style>

body{
    font-family:'DM Sans',sans-serif;
    background:#fbf6f8;
    display:flex;
}

.main{
    flex:1;
    padding:40px;
    height:100vh;
    overflow-y:auto;
}

.topbar-modern{
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:30px;
}

.header-text h1{
    font-family:'Playfair Display',serif;
    font-size:32px;
    color:#1a0a12;
    margin-bottom:6px;
}

.header-text p{
    color:#8a6070;
    font-size:14px;
}

.stats-grid{
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:20px;
    margin-bottom:30px;
}

.stat-card{
    background:white;
    padding:25px;
    border-radius:20px;
    border:1px solid rgba(240,221,229,.4);
    box-shadow:0 4px 15px rgba(0,0,0,.03);
}

.icon-box{
    width:40px;
    height:40px;
    border-radius:10px;
    display:flex;
    align-items:center;
    justify-content:center;
    margin-bottom:15px;
    font-size:18px;
}

.bg-yellow{ background:#fff5e6; }
.bg-pink{ background:#ffe5ec; }
.bg-purple{ background:#f3e8ff; }
.bg-green{ background:#eaffea; }

.stat-card h4{
    color:#8a6070;
    font-size:11px;
    text-transform:uppercase;
    margin-bottom:8px;
}

.stat-card p{
    font-size:24px;
    font-weight:700;
    color:#1a0a12;
}

.content-grid{
    display:grid;
    grid-template-columns:2fr 1fr;
    gap:25px;
}

.content-card{
    background:white;
    padding:25px;
    border-radius:20px;
    border:1px solid rgba(240,221,229,.4);
    box-shadow:0 4px 15px rgba(0,0,0,.03);
}

.card-header{
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:20px;
}

.card-header h3{
    font-family:'Playfair Display',serif;
    font-size:20px;
}

.card-header a{
    color:#ff4f81;
    text-decoration:none;
    font-size:13px;
}

.order-list{
    display:flex;
    flex-direction:column;
    gap:15px;
}

.order-item{
    display:flex;
    justify-content:space-between;
    align-items:center;
    border-bottom:1px solid #f5f5f5;
    padding-bottom:15px;
}

.order-item:last-child{
    border:none;
    padding-bottom:0;
}

.order-info h5{
    font-size:14px;
}

.order-info p{
    font-size:12px;
    color:#8a6070;
}

.order-price{
    color:#ff4f81;
    font-weight:600;
}

.stok-item{
    display:flex;
    justify-content:space-between;
    margin-bottom:15px;
}

.stok-sisa{
    background:#fef2f2;
    color:#ef4444;
    padding:2px 8px;
    border-radius:6px;
    font-size:12px;
    font-weight:600;
}

.empty-state{
    text-align:center;
    padding:25px 10px;
}

.empty-icon{
    font-size:35px;
    margin-bottom:10px;
}

.notif-booking{
    color:#ff4f81;
    font-weight:600;
    font-size:15px;
}

</style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_admin.php'; ?>

<div class="main">

    <div class="topbar-modern">
        <div class="header-text">
            <h1>Dashboard</h1>
            <p>Selamat datang kembali, Admin</p>
        </div>
    </div>

    <div class="stats-grid">

        <div class="stat-card">
            <div class="icon-box bg-yellow">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
            </div>
            <h4>Total Penjualan</h4>
            <p>Rp <?= number_format($total_penjualan,0,',','.'); ?></p>
        </div>

        <div class="stat-card">
            <div class="icon-box bg-pink">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
            </div>
            <h4>Total Pesanan</h4>
            <p><?= $total_pesanan; ?></p>
        </div>

        <div class="stat-card">
            <div class="icon-box bg-purple">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
            </div>
            <h4>Total Pelanggan</h4>
            <p><?= $total_pelanggan; ?></p>
        </div>

        <div class="stat-card">
            <div class="icon-box bg-green">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
            </div>
            <h4>Konsultasi</h4>
            <p><?= $total_konsul; ?></p>
        </div>

    </div>

    <div class="content-grid">
        <div class="content-card" style="grid-row: span 2;">
            <div class="card-header">
                <h3>Pesanan Terbaru</h3>
                <a href="<?= BASE_URL ?>/admin/pesanan.php">Lihat semua →</a>
            </div>

            <?php if(mysqli_num_rows($q_pesanan_baru) > 0): ?>

                <div class="order-list">

                    <?php while($row = mysqli_fetch_assoc($q_pesanan_baru)): ?>

                        <div class="order-item">

                            <div class="order-info">
                                <h5><?= $row['nama']; ?></h5>
                                <p><?= date('d M Y H:i', strtotime($row['tgl_transaksi'])); ?></p>
                            </div>

                            <div class="order-price">
                                Rp <?= number_format($row['total_harga'],0,',','.'); ?>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="content-card">

            <div class="card-header">
                <h3>Stok Menipis</h3>
                <a href="<?= BASE_URL ?>/admin/produk.php">Kelola &rarr;</a>
            </div>

            <?php if($ada_stok_menipis): ?>

                <?php while($row = mysqli_fetch_assoc($q_stok)): ?>

                    <div class="stok-item">
                        <span><?= $row['nama_produk']; ?></span>

                        <span class="stok-sisa">
                            Sisa <?= $row['stok']; ?>
                        </span>
                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="empty-state">
                    <div class="empty-icon">
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#2ecc71" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                    </div>
                    Stok aman semua
                </div>

            <?php endif; ?>

        </div>

        <div class="content-card">

            <div class="card-header">
                <h3>Konsultasi Hari Ini</h3>
                <a href="<?= BASE_URL ?>/admin/konsultasi.php">Lihat &rarr;</a>
            </div>

            <?php if($ada_jadwal): ?>

                <div class="empty-state">

                    <div class="empty-icon">
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#ff4f81" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                    </div>

                    <div class="notif-booking">
                        Ada <?= $total_booking; ?> pelanggan yang booking konsultasi
                    </div>

                </div>

            <?php else: ?>

                <div class="empty-state">

                    <div class="empty-icon">
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#8a6070" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                    </div>
                    Belum ada booking konsultasi

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

</body>
</html>