-- =============================================================================
-- Migrasi: Tambah kolom tujuan_lokasi pada pengiriman & hapus bukti_pembayaran
-- Tanggal: 02 Desember 2026
-- Database: beautyland (MariaDB 12.2)
-- =============================================================================

ALTER TABLE `pengiriman`
  ADD COLUMN IF NOT EXISTS `tujuan_lokasi` VARCHAR(255) DEFAULT NULL AFTER `alamat_tujuan`;

ALTER TABLE `transaksi`
  DROP COLUMN IF EXISTS `bukti_pembayaran`;
