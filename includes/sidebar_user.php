<?php
$current = basename($_SERVER['PHP_SELF']);
?>

<style>
  .sidebar { display: flex; flex-direction: column; height: 100vh; box-sizing: border-box; overflow-x: hidden; }
  .sidebar .menu { flex: 1; overflow-x: hidden; overflow-y: auto; margin-bottom: 16px; padding-right: 4px; }
  .sidebar-footer { margin-top: auto; padding-top: 16px; border-top: 1px solid #f4e2ea; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-shrink: 0; }
  .sidebar-profile-link { flex: 1; display: flex; align-items: center; gap: 10px; padding: 11px 14px; border-radius: 14px; text-decoration: none; background: #fff7fa; border: 1px solid #f5dde7; color: #5c3a47; font-size: 14px; font-weight: 600; transition: all 0.25s ease; }
  .sidebar-profile-link:hover { background: #fff0f5; border-color: #ff9ebb; color: #ff4f81; }
  .sidebar-profile-link.active { background: linear-gradient(135deg, #ff7aa2, #ff4f81); border-color: transparent; color: #ffffff; box-shadow: 0 6px 16px rgba(255, 79, 129, 0.25); }
  .sidebar-logout-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-width: 44px; height: 44px; padding: 0 12px; border-radius: 14px; text-decoration: none; color: #e11d48; background: #fff1f2; border: 1px solid #fecdd3; font-size: 14px; font-weight: 600; transition: all 0.25s ease; }
  .sidebar-logout-btn:hover { background: #e11d48; border-color: #e11d48; color: #ffffff; }
</style>
<div class="sidebar">
  <h2>Beautyland</h2>

  <ul class="menu">
    <li>
      <a href="<?= BASE_URL ?>/pelanggan/dashboard.php" <?= $current == 'dashboard.php' ? 'class="active"' : '' ?>>
        Dashboard
      </a>
    </li>

    <li>
      <a href="<?= BASE_URL ?>/pelanggan/produk_user.php" <?= $current == 'produk_user.php' ? 'class="active"' : '' ?>>
        Produk
      </a>
    </li>

    <li>
      <a href="<?= BASE_URL ?>/pelanggan/keranjang.php" <?= $current == 'keranjang.php' ? 'class="active"' : '' ?>>
        Keranjang
      </a>
    </li>

    <li>
      <a href="<?= BASE_URL ?>/pelanggan/pesanan_user.php" <?= $current == 'pesanan_user.php' ? 'class="active"' : '' ?>>
        Pesanan Saya
      </a>
    </li>

    <li>
      <a href="<?= BASE_URL ?>/pelanggan/booking_konsul.php" <?= $current == 'booking_konsul.php' ? 'class="active"' : '' ?>>
        Booking Konsultasi
      </a>
    </li>

    <li>
      <a href="<?= BASE_URL ?>/pelanggan/riwayat_konsul.php" <?= $current == 'riwayat_konsul.php' ? 'class="active"' : '' ?>>
        Riwayat Konsultasi
      </a>
    </li>
  </ul>

  <div class="sidebar-footer">
    <a href="<?= BASE_URL ?>/pelanggan/profil.php" class="sidebar-profile-link <?= $current == 'profil.php' ? 'active' : '' ?>">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
        <circle cx="12" cy="7" r="4"></circle>
      </svg>
      <span>Profil</span>
    </a>
    <a href="<?= BASE_URL ?>/logout.php" class="sidebar-logout-btn" title="Logout" aria-label="Logout">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
        <polyline points="16 17 21 12 16 7"></polyline>
        <line x1="21" y1="12" x2="9" y2="12"></line>
      </svg>
    </a>
  </div>
</div>
