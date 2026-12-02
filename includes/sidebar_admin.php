<?php
$current = basename($_SERVER['PHP_SELF']);
?>

<style>
  .sidebar { display: flex; flex-direction: column; height: 100vh; box-sizing: border-box; overflow-x: hidden; }
  .sidebar .menu { flex: 1; overflow-x: hidden; overflow-y: auto; margin-bottom: 16px; padding-right: 4px; }
  .sidebar-footer { margin-top: auto; padding-top: 16px; border-top: 1px solid #f4e2ea; display: flex; align-items: center; flex-shrink: 0; }
  .sidebar-logout-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; height: 44px; padding: 0 14px; border-radius: 14px; text-decoration: none; color: #e11d48; background: #fff1f2; border: 1px solid #fecdd3; font-size: 14px; font-weight: 600; transition: all 0.25s ease; }
  .sidebar-logout-btn:hover { background: #e11d48; border-color: #e11d48; color: #ffffff; }
  .sidebar-logout-full { width: 100%; justify-content: center; }
</style>
<div class="sidebar">
  <h2>Beautyland</h2>

  <ul class="menu">
    <li>
      <a href="<?= BASE_URL ?>/admin/dashboard_admin.php" <?= $current == 'dashboard_admin.php' ? 'class="active"' : '' ?>>
        Dashboard
      </a>
    </li>

    <li>
      <a href="<?= BASE_URL ?>/admin/produk.php" <?= $current == 'produk.php' ? 'class="active"' : '' ?>>
        Produk
      </a>
    </li>

    <li>
      <a href="<?= BASE_URL ?>/admin/pesanan.php" <?= $current == 'pesanan.php' ? 'class="active"' : '' ?>>
        Pesanan
      </a>
    </li>

    <li>
      <a href="<?= BASE_URL ?>/admin/konsultasi.php" <?= $current == 'konsultasi.php' ? 'class="active"' : '' ?>>
        Konsultasi
      </a>
    </li>

    <li>
      <a href="<?= BASE_URL ?>/admin/pengiriman.php" <?= $current == 'pengiriman.php' ? 'class="active"' : '' ?>>
        Pengiriman
      </a>
    </li>

    <li>
      <a href="<?= BASE_URL ?>/admin/laporan.php" <?= $current == 'laporan.php' ? 'class="active"' : '' ?>>
        Laporan
      </a>
    </li>
  </ul>

  <div class="sidebar-footer">
    <a href="<?= BASE_URL ?>/logout.php" class="sidebar-logout-btn sidebar-logout-full" title="Logout" aria-label="Logout">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
        <polyline points="16 17 21 12 16 7"></polyline>
        <line x1="21" y1="12" x2="9" y2="12"></line>
      </svg>
      <span>Logout</span>
    </a>
  </div>
</div>
