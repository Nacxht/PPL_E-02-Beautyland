<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../includes/conn.php';

$limit = 6;
$page_keu = max(1, (int)($_GET['page_keu'] ?? 1));
$page_trx = max(1, (int)($_GET['page_trx'] ?? 1));
$page_prd = max(1, (int)($_GET['page_prd'] ?? 1));
$page_ksl = max(1, (int)($_GET['page_ksl'] ?? 1));

function buildLaporanUrl(array $overrides): string
{
    $params = [
        'page_keu' => (int)($_GET['page_keu'] ?? 1),
        'page_trx' => (int)($_GET['page_trx'] ?? 1),
        'page_prd' => (int)($_GET['page_prd'] ?? 1),
        'page_ksl' => (int)($_GET['page_ksl'] ?? 1),
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = (int)$v;
    }
    return 'laporan.php?' . http_build_query($params);
}

function renderPagination(int $currentPage, int $totalPages, string $paramKey, string $anchor): void
{
    if ($totalPages <= 1) {
        return;
    }
    echo '<div class="pagination">';
    if ($currentPage > 1) {
        echo '<a class="page-link" href="' . htmlspecialchars(buildLaporanUrl([$paramKey => $currentPage - 1]) . '#' . $anchor, ENT_QUOTES, 'UTF-8') . '">&laquo; Sebelumnya</a>';
    }
    for ($i = 1; $i <= $totalPages; $i++) {
        $active = $i === $currentPage ? ' active' : '';
        echo '<a class="page-link' . $active . '" href="' . htmlspecialchars(buildLaporanUrl([$paramKey => $i]) . '#' . $anchor, ENT_QUOTES, 'UTF-8') . '">' . $i . '</a>';
    }
    if ($currentPage < $totalPages) {
        echo '<a class="page-link" href="' . htmlspecialchars(buildLaporanUrl([$paramKey => $currentPage + 1]) . '#' . $anchor, ENT_QUOTES, 'UTF-8') . '">Berikutnya &raquo;</a>';
    }
    echo '</div>';
}

// ==========================
// TOTAL DATA
// ==========================
$produk = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total_produk FROM produk"));
$pelanggan = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total_pelanggan FROM pelanggan"));
$transaksi = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total_transaksi FROM transaksi"));
$pendapatan = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(total_harga), 0) as total_pendapatan FROM transaksi WHERE status_pembayaran='Lunas'"));
$booking = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total_booking FROM booking"));

// ==========================
// LAPORAN KEUANGAN (Lunas)
// ==========================
$total_keu_row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM transaksi WHERE status_pembayaran='Lunas'"));
$total_pages_keu = max(1, (int)ceil(((int)$total_keu_row['total']) / $limit));
$page_keu = min($page_keu, $total_pages_keu);
$offset_keu = ($page_keu - 1) * $limit;

$laporan_keuangan = mysqli_query($conn, "
    SELECT kode_pembayaran, total_harga, tgl_transaksi
    FROM transaksi
    WHERE status_pembayaran='Lunas'
    ORDER BY tgl_transaksi DESC
    LIMIT $limit OFFSET $offset_keu
");

// ==========================
// DATA TRANSAKSI
// ==========================
$total_pages_trx = max(1, (int)ceil(((int)$transaksi['total_transaksi']) / $limit));
$page_trx = min($page_trx, $total_pages_trx);
$offset_trx = ($page_trx - 1) * $limit;

$data_transaksi = mysqli_query($conn, "
    SELECT t.*, p.nama
    FROM transaksi t
    JOIN pelanggan p ON t.id_pelanggan = p.id_pelanggan
    ORDER BY t.id_transaksi DESC
    LIMIT $limit OFFSET $offset_trx
");

// ==========================
// LAPORAN PRODUK
// ==========================
$total_pages_prd = max(1, (int)ceil(((int)$produk['total_produk']) / $limit));
$page_prd = min($page_prd, $total_pages_prd);
$offset_prd = ($page_prd - 1) * $limit;

$produk_terlaris = mysqli_query($conn, "
    SELECT
        pr.nama_produk,
        COALESCE(SUM(CASE WHEN t.status_pembayaran = 'Lunas' THEN dt.jumlah ELSE 0 END), 0) as total_terjual,
        pr.stok as sisa_stok,
        (pr.stok + COALESCE(SUM(CASE WHEN t.status_pembayaran = 'Lunas' THEN dt.jumlah ELSE 0 END), 0)) as stok_awal
    FROM produk pr
    LEFT JOIN detail_transaksi dt ON pr.id_produk = dt.id_produk
    LEFT JOIN transaksi t ON dt.id_transaksi = t.id_transaksi
    GROUP BY pr.id_produk
    ORDER BY total_terjual DESC
    LIMIT $limit OFFSET $offset_prd
");

// ==========================
// DATA KONSULTASI
// ==========================
$total_ksl_row = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COUNT(*) as total
    FROM booking b
    JOIN pelanggan p ON b.id_pelanggan = p.id_pelanggan
    JOIN jadwal j ON b.id_jadwal = j.id_jadwal
"));
$total_pages_ksl = max(1, (int)ceil(((int)$total_ksl_row['total']) / $limit));
$page_ksl = min($page_ksl, $total_pages_ksl);
$offset_ksl = ($page_ksl - 1) * $limit;

$konsultasi = mysqli_query($conn, "
    SELECT
        b.*,
        p.nama as nama_pelanggan,
        j.tanggal,
        j.konsultan
    FROM booking b
    JOIN pelanggan p ON b.id_pelanggan = p.id_pelanggan
    JOIN jadwal j ON b.id_jadwal = j.id_jadwal
    ORDER BY b.id_booking DESC
    LIMIT $limit OFFSET $offset_ksl
");

$grand_total = (int)($pendapatan['total_pendapatan'] ?? 0);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laporan Admin - Beautyland</title>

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

.header-container {
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 1px solid #f0dde5;
    padding-bottom: 20px;
    margin-bottom: 10px;
}

.header h1{
    font-family:'Playfair Display',serif;
    font-size:30px;
    color:#1a0a12;
    margin: 0;
}

.header p{
    color:#8a6070;
    margin-top:5px;
    margin-bottom: 0;
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.btn-print-sub {
    background: #fdf2f6;
    color: #ff4f81;
    border: 1px solid #f0dde5;
    padding: 8px 14px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: 0.2s;
}

.btn-print-sub:hover {
    background: #ff4f81;
    color: white;
}

.stats-grid{
    display:grid;
    grid-template-columns:repeat(5,1fr);
    gap:20px;
    margin-top:30px;
}

.stat-card{
    background:white;
    border-radius:20px;
    padding:25px;
    box-shadow:0 4px 15px rgba(0,0,0,0.03);
}

.stat-card h3{
    font-size:14px;
    color:#8a6070;
    margin-bottom:10px;
    margin-top: 0;
}

.stat-card h1{
    font-size:24px;
    color:#ff4f81;
    margin: 0;
}

.card-box{
    background:white;
    border-radius:20px;
    padding:30px;
    margin-top:30px;
    box-shadow:0 4px 15px rgba(0,0,0,0.03);
    page-break-inside: avoid;
}

.section-title{
    font-size:22px;
    font-weight:700;
    color:#1a0a12;
    margin: 0;
}

table{
    width:100%;
    border-collapse:collapse;
}

th{
    padding:15px 10px;
    text-align:left;
    font-size:12px;
    color:#999;
    text-transform:uppercase;
    border-bottom:2px solid #f0f0f0;
}

td{
    padding:16px 10px;
    border-bottom:1px solid #f5f5f5;
    font-size:14px;
}

.badge{
    padding:6px 12px;
    border-radius:8px;
    font-size:12px;
    font-weight:600;
}

.lunas{ background:#eaffea; color:#2ecc71; }
.menunggu{ background:#fff4e5; color:#f39c12; }
.batal{ background:#fef2f2; color:#ef4444; }
.refund{ background:#e0f2fe; color:#0284c7; }

.pagination {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 6px;
    margin-top: 18px;
    flex-wrap: wrap;
}

.page-link {
    padding: 7px 12px;
    border-radius: 8px;
    background: #fdf2f6;
    color: #8a6070;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
    border: 1px solid #f0dde5;
    transition: 0.2s;
}

.page-link:hover {
    background: #ffe3ec;
    color: #ff4f81;
}

.page-link.active {
    background: #ff4f81;
    color: #ffffff;
    border-color: #ff4f81;
}

@media print {
    .sidebar,
    .btn-print-sub,
    .pagination {
        display: none !important;
    }

    body {
        background: white !important;
        color: black !important;
    }

    .main {
        padding: 0 !important;
        margin: 0 !important;
        width: 100% !important;
        height: auto !important;
        overflow: visible !important;
    }

    .card-box {
        box-shadow: none !important;
        padding: 20px 0 !important;
        margin-top: 20px !important;
        border-bottom: 1px dashed #ccc;
    }

    .stat-card {
        border: 1px solid #eee !important;
        box-shadow: none !important;
    }

    .header-container {
        border-bottom: 3px double #1a0a12 !important;
    }
}
</style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_admin.php'; ?>

<div class="main">

    <div class="header-container">
        <div class="header">
            <h1>Laporan Admin</h1>
            <p>Data penjualan dan konsultasi Beautyland</p>
        </div>
    </div>

    <!-- STATISTIK -->
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Total Produk</h3>
            <h1><?= (int)$produk['total_produk']; ?></h1>
        </div>

        <div class="stat-card">
            <h3>Total Pelanggan</h3>
            <h1><?= (int)$pelanggan['total_pelanggan']; ?></h1>
        </div>

        <div class="stat-card">
            <h3>Total Transaksi</h3>
            <h1><?= (int)$transaksi['total_transaksi']; ?></h1>
        </div>

        <div class="stat-card">
            <h3>Total Booking</h3>
            <h1><?= (int)$booking['total_booking']; ?></h1>
        </div>

        <div class="stat-card">
            <h3>Pendapatan</h3>
            <h1 style="color: #2ecc71;">
                Rp <?= number_format($grand_total, 0, ',', '.'); ?>
            </h1>
        </div>
    </div>

    <!-- LAPORAN KEUANGAN -->
    <div class="card-box" id="print-keuangan">
        <div class="section-header">
            <div class="section-title">Rincian Laporan Keuangan (Lunas)</div>
            <button class="btn-print-sub" onclick="printSpesifik('print-keuangan')">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                <span>Cetak</span>
            </button>
        </div>
        <table>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Kode Pembayaran</th>
                    <th>Jumlah</th>
                </tr>
            </thead>
            <tbody>
            <?php while ($keu = mysqli_fetch_assoc($laporan_keuangan)): ?>
                <tr>
                    <td><?= !empty($keu['tgl_transaksi']) ? date('d M Y', strtotime($keu['tgl_transaksi'])) : '-'; ?></td>
                    <td><?= htmlspecialchars((string)$keu['kode_pembayaran'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><strong>Rp <?= number_format((int)$keu['total_harga'], 0, ',', '.'); ?></strong></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
            <tfoot>
                <tr style="background:#fff8fb;">
                    <td colspan="2" style="text-align:right;"><strong>TOTAL PENDAPATAN:</strong></td>
                    <td><strong style="color:#ff4f81; font-size:16px;">Rp <?= number_format($grand_total, 0, ',', '.'); ?></strong></td>
                </tr>
            </tfoot>
        </table>
        <?php renderPagination($page_keu, $total_pages_keu, 'page_keu', 'print-keuangan'); ?>
    </div>

    <!-- LAPORAN TRANSAKSI -->
    <div class="card-box" id="print-transaksi">
        <div class="section-header">
            <div class="section-title">Laporan Transaksi</div>
            <button class="btn-print-sub" onclick="printSpesifik('print-transaksi')">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                <span>Cetak</span>
            </button>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Pelanggan</th>
                    <th>Total</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php while ($t = mysqli_fetch_assoc($data_transaksi)):
                $st = strtolower((string)($t['status_pembayaran'] ?? ''));
                if ($st === 'lunas') {
                    $badge = 'lunas';
                } elseif ($st === 'refund') {
                    $badge = 'refund';
                } elseif ($st === 'batal' || $st === 'dibatalkan') {
                    $badge = 'batal';
                } else {
                    $badge = 'menunggu';
                }
            ?>
                <tr>
                    <td><strong>TRX-00<?= (int)$t['id_transaksi']; ?></strong></td>
                    <td><?= htmlspecialchars((string)$t['nama'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td>Rp <?= number_format((int)$t['total_harga'], 0, ',', '.'); ?></td>
                    <td><span class="badge <?= $badge; ?>"><?= htmlspecialchars((string)$t['status_pembayaran'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
        <?php renderPagination($page_trx, $total_pages_trx, 'page_trx', 'print-transaksi'); ?>
    </div>

    <!-- LAPORAN PRODUK -->
    <div class="card-box" id="print-produk">
        <div class="section-header">
            <div class="section-title">Laporan Produk</div>
            <button class="btn-print-sub" onclick="printSpesifik('print-produk')">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                <span>Cetak</span>
            </button>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Produk</th>
                    <th>Stok Awal</th>
                    <th>Total Terjual</th>
                    <th>Sisa Stok</th>
                </tr>
            </thead>
            <tbody>
            <?php while ($p = mysqli_fetch_assoc($produk_terlaris)): ?>
                <tr>
                    <td><?= htmlspecialchars((string)$p['nama_produk'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?= (int)$p['stok_awal']; ?> pcs</td>
                    <td><span class="badge lunas"><?= (int)$p['total_terjual']; ?> terjual</span></td>
                    <td><span class="badge menunggu"><?= (int)$p['sisa_stok']; ?> tersedia</span></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
        <?php renderPagination($page_prd, $total_pages_prd, 'page_prd', 'print-produk'); ?>
    </div>

    <!-- LAPORAN KONSULTASI -->
    <div class="card-box" id="print-konsultasi">
        <div class="section-header">
            <div class="section-title">Laporan Konsultasi</div>
            <button class="btn-print-sub" onclick="printSpesifik('print-konsultasi')">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                <span>Cetak</span>
            </button>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Pelanggan</th>
                    <th>Konsultan</th>
                    <th>Tanggal</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php while ($k = mysqli_fetch_assoc($konsultasi)):
                $badge = strtolower((string)$k['status']) == 'selesai' ? 'lunas' : 'menunggu';
            ?>
                <tr>
                    <td><?= htmlspecialchars((string)$k['nama_pelanggan'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?= htmlspecialchars((string)$k['konsultan'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?= date('d M Y', strtotime($k['tanggal'])); ?></td>
                    <td><span class="badge <?= $badge; ?>"><?= htmlspecialchars((string)$k['status'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
        <?php renderPagination($page_ksl, $total_pages_ksl, 'page_ksl', 'print-konsultasi'); ?>
    </div>

</div>

<script>
function printSpesifik(idElemen) {
    var isiAsliHtml = document.body.innerHTML;
    var elemenCetak = document.getElementById(idElemen).innerHTML;

    document.body.innerHTML = `
        <div style="padding:30px; font-family:'DM Sans',sans-serif;">
            <h2 style="text-align:center; color:#1a0a12; font-family:'Playfair Display',serif; border-bottom:2px solid #ff4f81; padding-bottom:10px;">
                BEAUTYLAND - DOKUMEN LAPORAN RESMI
            </h2>
            ${elemenCetak}
        </div>
    `;

    window.print();

    document.body.innerHTML = isiAsliHtml;
    window.location.reload();
}
</script>

</body>
</html>
