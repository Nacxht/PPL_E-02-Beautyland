<?php
session_start();

// Proteksi halaman pelanggan
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'pelanggan') {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../includes/conn.php';
require_once __DIR__ . '/../includes/stock_reservation.php';
expire_stale_reservations($conn);

$id_pelanggan = (int)$_SESSION['id_pelanggan'];

$filter_status = trim($_GET['filter'] ?? '');
$search = trim($_GET['search'] ?? '');

$sql = "SELECT * FROM transaksi WHERE id_pelanggan = ?";
$params = [$id_pelanggan];
$types = "i";

if ($filter_status === 'menunggu') {
    $sql .= " AND (status_pembayaran LIKE '%menunggu%' OR status_pembayaran LIKE '%belum%' OR status_pembayaran IS NULL)";
} elseif ($filter_status === 'lunas') {
    $sql .= " AND status_pembayaran LIKE '%lunas%'";
} elseif ($filter_status === 'dibatalkan' || $filter_status === 'batal') {
    $sql .= " AND (status_pembayaran LIKE '%batal%' OR status_pembayaran LIKE '%dibatalkan%')";
}

if ($search !== '') {
    $sql .= " AND (id_transaksi LIKE ? OR CONCAT('TRX-00', id_transaksi) LIKE ? OR metode_pembayaran LIKE ? OR kode_pembayaran LIKE ?)";
    $like_search = '%' . $search . '%';
    $params[] = $like_search;
    $params[] = $like_search;
    $params[] = $like_search;
    $params[] = $like_search;
    $types .= "ssss";
}

$sql .= " ORDER BY tgl_transaksi DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$query = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Pesanan Saya - MAARS Beauty</title>
  
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/sidebar.css">

  <style>
    body { font-family: 'DM Sans', sans-serif; background-color: #fbf6f8; display: flex; }
    .main { flex: 1; padding: 40px; height: 100vh; overflow-y: auto; }
    .topbar-modern {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 25px;
      gap: 20px;
    }
    .header-text h1 { font-family: 'Playfair Display', serif; font-size: 28px; color: #1a0a12; margin-bottom: 6px; }
    .header-text p { color: #8a6070; font-size: 14px; }

    .search-form {
      display: flex;
      align-items: center;
      background: white;
      border-radius: 16px;
      padding: 6px;
      width: 320px;
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
      border: 1px solid rgba(240, 221, 229, 0.6);
    }
    .search-form input {
      flex: 1;
      border: none;
      outline: none;
      padding: 10px 14px;
      font-size: 14px;
      background: transparent;
      font-family: 'DM Sans', sans-serif;
      color: #1a0a12;
    }
    .search-form button {
      width: 40px;
      height: 40px;
      border: none;
      border-radius: 12px;
      background: #ff4f81;
      color: white;
      font-size: 16px;
      cursor: pointer;
      transition: 0.2s;
    }
    .search-form button:hover {
      background: #e63e6f;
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

    .card-box {
      background: white;
      border-radius: 20px;
      padding: 30px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.02);
      border: 1px solid rgba(240, 221, 229, 0.4);
    }

    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; padding: 15px 10px; color: #a08892; font-size: 12px; text-transform: uppercase; border-bottom: 2px solid #f0f0f0; }
    td { padding: 18px 10px; border-bottom: 1px solid #f5f5f5; font-size: 14px; color: #444; }

    .badge-status {
      padding: 6px 12px;
      border-radius: 8px;
      font-size: 12px;
      font-weight: 600;
      display: inline-block;
    }

    /* Penyesuaian warna badge status */
    .status-menunggu { background: #fff5e6; color: #f39c12; }
    .status-lunas { background: #eaffea; color: #2ecc71; }
    .status-batal { background: #fef2f2; color: #ef4444; }
    .status-refund { background: #e0f2fe; color: #0284c7; }

    .btn-action-pay {
      display: inline-block;
      background: #ff4f81;
      color: white;
      padding: 6px 14px;
      border-radius: 8px;
      font-size: 13px;
      font-weight: 600;
      text-decoration: none;
      transition: 0.2s;
    }
    .btn-action-pay:hover {
      background: #e63e6f;
    }
    .btn-action-cancel {
      display: inline-block;
      background: #fff;
      color: #ef4444;
      border: 1px solid #fca5a5;
      padding: 5px 10px;
      border-radius: 8px;
      font-size: 12px;
      font-weight: 500;
      cursor: pointer;
      margin-left: 6px;
      transition: 0.2s;
    }
    .btn-action-cancel:hover {
      background: #fef2f2;
    }
    .alert-banner {
      padding: 14px 18px;
      border-radius: 12px;
      margin-bottom: 25px;
      font-size: 14px;
      font-weight: 500;
    }
    .alert-success { background: #def7ec; color: #03543f; border: 1px solid #bcf0da; }
    .alert-warning { background: #fef08a; color: #713f12; border: 1px solid #fde047; }
    .alert-danger { background: #fde8e8; color: #9b1c1c; border: 1px solid #f8b4b4; }
  </style>
</head>
<body>

  <?php require_once __DIR__ . '/../includes/sidebar_user.php'; ?>

  <div class="main">
    <div class="topbar-modern">
      <div class="header-text">
        <h1>Pesanan Saya</h1>
        <p>Pantau status transaksi dan riwayat belanja kamu di sini 🛍️</p>
      </div>
      <form method="GET" class="search-form">
        <?php if (!empty($filter_status)): ?>
          <input type="hidden" name="filter" value="<?= htmlspecialchars($filter_status); ?>">
        <?php endif; ?>
        <input type="text" name="search" placeholder="Cari ID transaksi..." value="<?= htmlspecialchars($search); ?>">
        <button type="submit">🔍</button>
      </form>
    </div>

    <div class="filter-tabs">
      <a href="pesanan_user.php<?= !empty($search) ? '?search=' . urlencode($search) : '' ?>" class="tab-item <?= $filter_status === '' ? 'active' : '' ?>">Semua</a>
      <a href="pesanan_user.php?filter=menunggu<?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="tab-item <?= $filter_status === 'menunggu' ? 'active' : '' ?>">Menunggu Pembayaran</a>
      <a href="pesanan_user.php?filter=lunas<?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="tab-item <?= $filter_status === 'lunas' ? 'active' : '' ?>">Lunas</a>
      <a href="pesanan_user.php?filter=dibatalkan<?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="tab-item <?= ($filter_status === 'dibatalkan' || $filter_status === 'batal') ? 'active' : '' ?>">Dibatalkan</a>
    </div>

    <?php if (isset($_GET['status'])): ?>
      <?php if ($_GET['status'] === 'success'): ?>
        <div class="alert-banner alert-success">
          Pembayaran Anda telah berhasil diterima! Pesanan Anda akan segera diproses oleh admin.
        </div>
      <?php elseif ($_GET['status'] === 'pending'): ?>
        <div class="alert-banner alert-warning">
          Pembayaran sedang diproses oleh sistem Midtrans. Silakan selesaikan pembayaran sesuai petunjuk pada channel pembayaran yang Anda pilih.
        </div>
      <?php elseif ($_GET['status'] === 'cancelled'): ?>
        <div class="alert-banner alert-danger">
          Pesanan telah dibatalkan dan stok produk telah dikembalikan.
        </div>
      <?php elseif ($_GET['status'] === 'error'): ?>
        <div class="alert-banner alert-danger">
          Terjadi kendala saat pembayaran. Anda dapat mencoba melakukan pembayaran kembali melalui tombol di bawah.
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <div class="card-box">
      <table>
        <thead>
          <tr>
            <th>ID Pesanan</th>
            <th>Tanggal Pembelian</th>
            <th>Metode Pembayaran</th>
            <th>Total Tagihan</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php
          if(mysqli_num_rows($query) > 0) {
            while($row = mysqli_fetch_assoc($query)) {

              $status = !empty($row['status_pembayaran'])
                  ? strtolower($row['status_pembayaran'])
                  : 'belum bayar';
          
              if (strpos($status, 'lunas') !== false) {
                  $badge = 'status-lunas';
              } elseif (strpos($status, 'batal') !== false) {
                  $badge = 'status-batal';
              } elseif (strpos($status, 'refund') !== false) {
                  $badge = 'status-refund';
              } else {
                  $badge = 'status-menunggu';
              }
          
              $tanggal = !empty($row['tgl_transaksi'])
                  ? date('d M Y', strtotime($row['tgl_transaksi']))
                  : '-';

              $is_expired = (!empty($row['snap_expires_at']) && strtotime((string)$row['snap_expires_at']) <= time());
              $is_waiting = (strpos($status, 'menunggu') !== false || strpos($status, 'belum') !== false);
          
              echo "<tr>";
              echo "<td><strong style='color:#1a0a12;'>TRX-00{$row['id_transaksi']}</strong></td>";
              echo "<td>{$tanggal}</td>";
              echo "<td>" . htmlspecialchars($row['metode_pembayaran'] ?? 'Midtrans') . "</td>";
              echo "<td style='font-weight:600; color:#ff4f81;'>Rp " . number_format($row['total_harga'], 0, ',', '.') . "</td>";
              echo "<td><span class='badge-status {$badge}'>{$row['status_pembayaran']}</span></td>";
              echo "<td>";

              if ($is_waiting) {
                  if ($is_expired) {
                      echo "<span style='color:#ef4444; font-size:12px; font-weight:600;'>Kedaluwarsa</span>";
                  } else {
                      echo "<a href='pembayaran.php?id={$row['id_transaksi']}' class='btn-action-pay'>Bayar Sekarang</a>";
                      echo "<form action='proses_pembayaran.php' method='POST' style='display:inline;' onsubmit=\"return confirm('Yakin membatalkan transaksi ini? Stok yang direservasi akan dilepaskan.');\">";
                      echo "<input type='hidden' name='id_transaksi' value='{$row['id_transaksi']}'>";
                      echo "<input type='hidden' name='action' value='cancel'>";
                      echo "<input type='hidden' name='redirect_to' value='pesanan_user.php?status=cancelled'>";
                      echo "<button type='submit' class='btn-action-cancel'>Batal</button>";
                      echo "</form>";
                  }
              } elseif (strpos($status, 'lunas') !== false) {
                  echo "<span style='color:#2ecc71; font-weight:600; font-size:13px;'>Terbayar</span>";
              } else {
                  echo "<span style='color:#a08892; font-size:13px;'>-</span>";
              }

              echo "</td>";
              echo "</tr>";
          }
          } else {
            $pesan_kosong = (!empty($filter_status) || !empty($search)) ? 'Tidak ada pesanan yang sesuai filter pencarian.' : 'Kamu belum pernah melakukan pesanan.';
            echo "<tr><td colspan='6' style='text-align:center; padding:40px; color:#888;'>{$pesan_kosong} <br><br> <a href='" . BASE_URL . "/pelanggan/produk_user.php' style='color:#ff4f81; text-decoration:none; font-weight:600;'>Mulai Belanja</a></td></tr>";
          }
          ?>
        </tbody>
      </table>
    </div>
  </div>

</body>
</html>