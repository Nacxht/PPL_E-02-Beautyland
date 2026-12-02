<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../includes/conn.php';
require_once __DIR__ . '/../includes/stock_reservation.php';
expire_stale_reservations($conn);

function formatMetodePembayaran(?string $metode, ?string $paymentType): string
{
    $type = strtolower(trim((string)$paymentType));
    $map = [
        'qris'          => 'QRIS',
        'gopay'         => 'GoPay',
        'shopeepay'     => 'ShopeePay',
        'dana'          => 'DANA',
        'ovo'           => 'OVO',
        'bank_transfer' => 'Bank VA',
        'echannel'      => 'Mandiri Bill',
        'permata'       => 'Permata VA',
        'bca_va'        => 'BCA VA',
        'bni_va'        => 'BNI VA',
        'bri_va'        => 'BRI VA',
        'cimb_va'       => 'CIMB VA',
        'cstore'        => 'Convenience Store',
        'credit_card'   => 'Kartu Kredit',
        'akulaku'       => 'Akulaku',
        'kredivo'       => 'Kredivo',
    ];
    if ($type !== '') {
        return $map[$type] ?? strtoupper(str_replace('_', ' ', $type));
    }
    $m = trim((string)$metode);
    return $m !== '' ? $m : 'Midtrans';
}

$filter_status = trim((string)($_GET['filter'] ?? ''));
$search = trim((string)($_GET['search'] ?? ''));

$sql = "
    SELECT
        t.*,
        p.nama,
        p.no_hp
    FROM transaksi t
    JOIN pelanggan p ON t.id_pelanggan = p.id_pelanggan
    WHERE 1=1
";
$params = [];
$types = "";

if ($filter_status === 'menunggu') {
    $sql .= " AND (t.status_pembayaran LIKE '%menunggu%' OR t.status_pembayaran LIKE '%belum%' OR t.status_pembayaran IS NULL)";
} elseif ($filter_status === 'lunas') {
    $sql .= " AND LOWER(t.status_pembayaran) = 'lunas'";
} elseif ($filter_status === 'dibatalkan' || $filter_status === 'batal') {
    $sql .= " AND (LOWER(t.status_pembayaran) LIKE '%batal%')";
} elseif ($filter_status === 'refund') {
    $sql .= " AND LOWER(t.status_pembayaran) = 'refund'";
}

if ($search !== '') {
    $sql .= " AND (
        p.nama LIKE ?
        OR CONCAT('TRX-00', t.id_transaksi) LIKE ?
        OR CAST(t.id_transaksi AS CHAR) LIKE ?
        OR t.kode_pembayaran LIKE ?
        OR t.status_pembayaran LIKE ?
    )";
    $like_search = '%' . $search . '%';
    $params = [$like_search, $like_search, $like_search, $like_search, $like_search];
    $types = "sssss";
}

$sql .= " ORDER BY t.id_transaksi DESC";

$stmt = $conn->prepare($sql);
if ($types !== "") {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$query = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pesanan Masuk - Beautyland</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/sidebar.css">

<style>
body{
    font-family:'DM Sans',sans-serif;
    background-color:#fbf6f8;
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

.topbar-modern{
    display:flex;
    justify-content:space-between;
    align-items:flex-start;
    margin-bottom:25px;
    gap:20px;
}

.header-text h1{
    font-family:'Playfair Display',serif;
    font-size:28px;
    color:#1a0a12;
    margin-bottom:6px;
    margin-top: 0;
}

.header-text p{
    color:#8a6070;
    font-size:14px;
    margin:0;
}

.search-form{
    display:flex;
    align-items:center;
    background:white;
    border-radius:16px;
    padding:6px;
    width:380px;
    box-shadow:0 4px 15px rgba(0,0,0,0.04);
    border:1px solid rgba(240,221,229,0.6);
}

.search-form input{
    flex:1;
    border:none;
    outline:none;
    padding:12px 16px;
    font-size:14px;
    background:transparent;
    font-family:'DM Sans',sans-serif;
    color:#1a0a12;
}

.search-form button{
    width:44px;
    height:44px;
    border:none;
    border-radius:12px;
    background:#ff4f81;
    color:white;
    display:flex;
    align-items:center;
    justify-content:center;
    cursor:pointer;
    transition:0.3s;
}

.search-form button:hover{
    background:#e63e6d;
}

.filter-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 25px;
    flex-wrap: wrap;
}

.tab-item {
    padding: 10px 20px;
    border-radius: 14px;
    background: white;
    color: #8a6070;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
    border: 1px solid rgba(240, 221, 229, 0.6);
    transition: 0.2s;
}

.tab-item:hover {
    background: #fff0f5;
    color: #ff4f81;
    border-color: #ffccd9;
}

.tab-item.active {
    background: #ff4f81;
    color: white;
    border-color: #ff4f81;
    box-shadow: 0 4px 12px rgba(255, 79, 129, 0.25);
}

.card-box{
    background:#ffffff;
    border-radius:20px;
    padding:30px;
    box-shadow:0 4px 15px rgba(0,0,0,0.02);
    border:1px solid rgba(240,221,229,0.4);
}

.card-header{
    margin-bottom:20px;
}

.card-header h3{
    font-family:'Playfair Display',serif;
    font-size:18px;
    color:#1a0a12;
    margin: 0;
}

table{
    width:100%;
    border-collapse:collapse;
}

th{
    text-align:left;
    padding:15px 10px;
    color:#a08892;
    font-size:12px;
    text-transform:uppercase;
    letter-spacing:0.5px;
    border-bottom:2px solid #f0f0f0;
}

td{
    padding:15px 10px;
    border-bottom:1px solid #f5f5f5;
    font-size:14px;
    color:#444;
    vertical-align:middle;
}

tbody tr:hover{
    background-color:#fcfcfc;
}

.badge-status{
    padding:6px 12px;
    border-radius:8px;
    font-size:12px;
    font-weight:600;
    display:inline-block;
}

.status-belum{
    background:#fff5e6;
    color:#f39c12;
}

.status-lunas{
    background:#eaffea;
    color:#2ecc71;
}

.status-batal{
    background:#fef2f2;
    color:#ef4444;
}

.status-refund{
    background:#e0f2fe;
    color:#0284c7;
}
</style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_admin.php'; ?>

<div class="main">

    <div class="topbar-modern">
        <div class="header-text">
            <h1>Pesanan Masuk</h1>
            <p>Pantau semua transaksi pelanggan Beautyland</p>
        </div>

        <form method="GET" class="search-form">
            <?php if ($filter_status !== ''): ?>
                <input type="hidden" name="filter" value="<?= htmlspecialchars($filter_status, ENT_QUOTES, 'UTF-8'); ?>">
            <?php endif; ?>
            <input
                type="text"
                name="search"
                placeholder="Cari ID transaksi / nama pelanggan..."
                value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
            <button type="submit" aria-label="Cari transaksi">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
            </button>
        </form>
    </div>

    <div class="filter-tabs">
        <?php $q_search = $search !== '' ? '&search=' . urlencode($search) : ''; ?>
        <a href="pesanan.php<?= $search !== '' ? '?search=' . urlencode($search) : '' ?>" class="tab-item <?= $filter_status === '' ? 'active' : '' ?>">Semua</a>
        <a href="pesanan.php?filter=menunggu<?= $q_search ?>" class="tab-item <?= $filter_status === 'menunggu' ? 'active' : '' ?>">Menunggu Pembayaran</a>
        <a href="pesanan.php?filter=lunas<?= $q_search ?>" class="tab-item <?= $filter_status === 'lunas' ? 'active' : '' ?>">Lunas</a>
        <a href="pesanan.php?filter=dibatalkan<?= $q_search ?>" class="tab-item <?= ($filter_status === 'dibatalkan' || $filter_status === 'batal') ? 'active' : '' ?>">Dibatalkan</a>
        <a href="pesanan.php?filter=refund<?= $q_search ?>" class="tab-item <?= $filter_status === 'refund' ? 'active' : '' ?>">Refund</a>
    </div>

    <div class="card-box">
        <div class="card-header">
            <h3>Riwayat Transaksi</h3>
        </div>

        <table>
            <thead>
                <tr>
                    <th width="14%">ID Transaksi</th>
                    <th width="18%">Tanggal</th>
                    <th width="26%">Nama Pelanggan</th>
                    <th width="14%">Metode</th>
                    <th width="15%">Total Tagihan</th>
                    <th width="13%">Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($query->num_rows > 0): ?>
                <?php while ($row = $query->fetch_assoc()):
                    $status_pembayaran = strtolower((string)($row['status_pembayaran'] ?? ''));
                    if ($status_pembayaran === 'lunas') {
                        $badge_class = 'status-lunas';
                    } elseif ($status_pembayaran === 'batal' || $status_pembayaran === 'dibatalkan') {
                        $badge_class = 'status-batal';
                    } elseif ($status_pembayaran === 'refund') {
                        $badge_class = 'status-refund';
                    } else {
                        $badge_class = 'status-belum';
                    }

                    $tanggal = !empty($row['tgl_transaksi'])
                        ? date('d M Y, H:i', strtotime($row['tgl_transaksi']))
                        : '-';
                    $metode_label = formatMetodePembayaran($row['metode_pembayaran'] ?? null, $row['midtrans_payment_type'] ?? null);
                ?>
                <tr>
                    <td>
                        <strong style="color:#1a0a12;">TRX-00<?= (int)$row['id_transaksi']; ?></strong>
                        <?php if (!empty($row['kode_pembayaran'])): ?>
                            <div style="font-size:12px; color:#8a6070;"><?= htmlspecialchars((string)$row['kode_pembayaran'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($tanggal, ENT_QUOTES, 'UTF-8'); ?></td>
                    <td>
                        <span style="display:block; font-weight:600; color:#1a0a12;">
                            <?= htmlspecialchars((string)$row['nama'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                        <span style="font-size:12px; color:#888;">
                            <?= htmlspecialchars((string)$row['no_hp'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </td>
                    <td><?= htmlspecialchars($metode_label, ENT_QUOTES, 'UTF-8'); ?></td>
                    <td style="font-weight:600; color:#ff4f81;">
                        Rp <?= number_format((int)$row['total_harga'], 0, ',', '.'); ?>
                    </td>
                    <td>
                        <span class="badge-status <?= $badge_class; ?>">
                            <?= htmlspecialchars((string)($row['status_pembayaran'] ?? 'Belum Bayar'), ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" style="text-align:center; color:#888; padding:30px;">
                        Data transaksi tidak ditemukan.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
