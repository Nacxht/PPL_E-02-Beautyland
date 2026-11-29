# Masalah Belum Tuntas dan Rekomendasi Solusi — PPL-12 (Integrasi Midtrans)

Dokumen ini merangkum inventaris masalah teknis yang belum tuntas pada pengujian end-to-end fitur pembayaran Midtrans Snap (PPL-12 / Issue #12), analisis akar masalah berdasarkan pengujian nyata di lingkungan lokal/tunnel, serta rekomendasi langkah konkret untuk mengatasinya.

---

## 1. Daftar Masalah Belum Tuntas

### Masalah 1: Status Pesanan Tetap "Menunggu" Setelah Sukses di Midtrans Simulator (Webhook Mismatch Signature)
* **Gejala:** 
  Pelanggan melakukan checkout, pop-up Snap terbuka, lalu pembayaran diselesaikan via simulator Midtrans (BCA VA / QRIS / GoPay) dengan status sukses (`settlement`). Ketika user diarahkan kembali ke halaman **Pesanan Saya** (`pelanggan/pesanan_user.php`), status transaksi masih tetap **"Menunggu Pembayaran"** (atau berubah menjadi "Dibatalkan").
* **Akar Masalah (Berdasarkan `midtrans_debug.log` baris 40–47):**
  1. Notifikasi webhook HTTP POST dari Midtrans sebenarnya berhasil masuk ke tunnel dan diterima oleh endpoint `midtrans_notification.php`.
  2. Endpoint webhook melakukan verifikasi integritas data menggunakan SHA-512 sesuai spesifikasi resmi Midtrans:
     $$\text{Signature} = \text{hash('sha512', } \text{order\_id} + \text{status\_code} + \text{gross\_amount} + \text{ServerKey}\text{)}$$
  3. Namun nilai signature yang dikirimkan oleh Midtrans tidak cocok dengan hasil kalkulasi lokal:
     - Signature dari Midtrans: `51bcd6c893bf1163620d49ce7db55d4edc42debd096a4360133fa86ea1b01fa52a05ffb61f4554fb9ebbe6834035a8a494ab984fa8c45561d1587fc8b0a26b5b`
     - Signature lokal yang dihitung dengan `MIDTRANS_SERVER_KEY` di file `.env`: `ff5e6c0893531e39ff357fc8f6858e47...`
  4. Akibat mismatch tersebut, `midtrans_notification.php:96` menolak payload dengan kode respon **HTTP 401 Unauthorized (`Invalid signature key`)** dan melakukan rollback database.
  5. Karena webhook ditolak, query update status ke `Lunas` serta konversi reservasi stok ke stok fisik (`convert_stock_reservation()`) **tidak pernah tereksekusi**.
* **Penyebab Utama:**
  Sesuai pembaruan arsitektur Midtrans (sejak 28 Oktober 2026), verifikasi webhook kini menggunakan **Signature Secret Key** terpisah, bukan Server Key:
  $$\text{Signature} = \text{SHA-512}(\text{order\_id} + \text{status\_code} + \text{gross\_amount} + \text{SignatureSecretKey})$$
  Sebelumnya, konfigurasi `.env` hanya memiliki `MIDTRANS_SERVER_KEY` dan `MIDTRANS_CLIENT_KEY`, tanpa variabel `MIDTRANS_SIGNATURE_KEY`. Akibatnya, kalkulasi verifikasi menggunakan Server Key yang nilainya berbeda dengan Signature Secret Key akun Sandbox Midtrans.

---

### Masalah 2: Asynchronous Race Condition antara Redirect Browser Frontend vs Webhook
* **Gejala:**
  Setelah pembayaran selesai pada antarmuka Snap, callback Snap.js (`onSuccess`) langsung memicu `window.location.href = 'pesanan_user.php?status=success&order_id=...'`. Jika webhook Midtrans melalui tunnel internet mengalami jeda beberapa detik (latency), pelanggan akan membuka halaman pesanan sebelum webhook tiba di server, sehingga tampilan seketika masih "Menunggu Pembayaran".
* **Akar Masalah:**
  Desain keamanan Midtrans mensyaratkan status transaksi hanya boleh diubah secara definitif oleh webhook server-to-server (karena callback browser rentan manipulasi). Tidak adanya indikasi visual proses sinkronisasi di frontend membuat pengguna mengira pembayaran gagal atau macet.

---

### Masalah 3: Risiko Auto-Expire Menimpa Transaksi yang Sedang Diproses
* **Gejala:**
  Transaksi yang sudah dibayar namun tertunda sinkronisasi webhook-nya dapat terbatalkan secara otomatis jika `expire_stale_reservations()` dieksekusi saat halaman dibuka.
* **Akar Masalah:**
  Pada pengujian live transaksi `BL-64-1795769154`, status akhir database sempat menjadi `Dibatalkan` karena logika expiry mengevaluasi batas waktu reservasi jika terjadi desinkronisasi jam server lokal dengan jam database/Midtrans.

---

### Masalah 4: Ketergantungan URL Webhook pada Domain Tunnelling Sementara
* **Gejala:**
  Webhook hanya dapat diterima selama URL publik tunnel (`cloudflared` / `ngrok`) aktif.
* **Akar Masalah:**
  Pengujian lokal menggunakan URL tunnel dinamis yang akan berganti alamat setiap kali sesi tunnel di-restart, mengharuskan konfigurasi ulang manual pada menu **Settings > Configuration** di Midtrans Dashboard Sandbox.

---

## 2. Panduan Langkah Demi Langkah Rekomendasi Solusi

Untuk menyelesaikan Masalah 1 dan menuntaskan Acceptance Criteria PPL-12, ikuti tahapan berikut:

### Langkah 1: Sinkronisasi Kredensial Midtrans Sandbox di File `.env`
1. Buka browser dan login ke **[Midtrans Dashboard (Sandbox)](https://dashboard.sandbox.midtrans.com/)**.
2. Pastikan tombol di kiri atas bertuliskan **Sandbox** (latar abu-abu/kuning, bukan hijau Production).
3. Buka menu **Settings** $\rightarrow$ **Access Keys**.
4. Periksa **Merchant ID**: pastikan sesuai dengan yang muncul pada transaksi Anda (misal `M874190547`).
5. Salin nilai dari tab Payment:
   - **Client Key** (format: `Mid-client-...` atau `SB-Mid-client-...`)
   - **Server Key** (format: `SB-Mid-server-...`)
   - **Signature Secret Key** (klik ikon mata pada baris Signature Secret Key)
6. Buka file `.env` di root project (`/var/www/html/Beautyland/.env`) dan perbarui isinya:
   ```env
   # Midtrans Sandbox Credentials
   MIDTRANS_CLIENT_KEY=SALIN_DARI_DASHBOARD
   MIDTRANS_SERVER_KEY=SALIN_DARI_DASHBOARD
   MIDTRANS_SIGNATURE_KEY=SALIN_SIGNATURE_SECRET_KEY_DARI_DASHBOARD
   MIDTRANS_IS_PRODUCTION=false
   MIDTRANS_EXPIRY_DURATION=86400
   ```
7. Simpan file `.env`.

---

### Langkah 2: Verifikasi URL Notifikasi di Dashboard Midtrans
1. Di Dashboard Midtrans Sandbox, buka **Settings** $\rightarrow$ **Configuration**.
2. Pada field **Payment Notification URL**, pastikan terisi URL tunnel aktif Anda dengan path:
   ```
   https://<subdomain-tunnel-anda>/beautyland/midtrans_notification.php
   ```
3. Klik **Update**.
4. Tekan tombol **Test Notification URL** di sampingnya untuk memastikan muncul popup respon **HTTP 200 OK**.

---

### Langkah 3: Uji Coba Transaksi Penuh (End-to-End Simulation)
1. Buka aplikasi Beautyland di browser: `http://localhost/Beautyland/pelanggan/produk_user.php`.
2. Masukkan produk ke keranjang $\rightarrow$ Lanjut ke Checkout $\rightarrow$ Pilih pengiriman $\rightarrow$ Konfirmasi Pesanan.
3. Di halaman `pelanggan/pembayaran.php`, klik **Bayar Sekarang**.
4. Pada pop-up Midtrans Snap:
   - **Contoh Virtual Account:** Pilih Bank BCA $\rightarrow$ Salin nomor Virtual Account.
   - Buka tab baru: **[Midtrans Payment Simulator](https://simulator.sandbox.midtrans.com/bca/va/index)**.
   - Tempel nomor VA dan klik **Inquire & Pay**.
   - **Contoh QRIS / GoPay:** Pilih QRIS / GoPay $\rightarrow$ scan atau klik bayar via simulator simulator/gopay.
5. Kembali ke tab Beautyland.
6. Periksa halaman **Pesanan Saya** (`pelanggan/pesanan_user.php`):
   - Status pembayaran kini harus berubah menjadi badge hijau **"Lunas"**.
7. Verifikasi stok produk:
   - Buka database atau halaman admin $\rightarrow$ Stok fisik berkurang sesuai jumlah pembelian, dan kolom `stok_direservasi` kembali ke 0.

---

### Langkah 4: Penyempurnaan Frontend untuk UX Race-Condition (Rekomendasi Tambahan)
Pada `pelanggan/pesanan_user.php`, saat parameter `?status=success` diterima dari Snap, tampilkan alert/banner:
> *"Pembayaran Anda berhasil diverifikasi. Jika status belum berubah secara instan, silakan refresh halaman dalam 3–5 detik sementara webhook Midtrans disinkronkan."*

---

## 3. Checklist Kesiapan Penyelesaian PPL-12 (DoD)

| Kriteria | Status Saat Ini | Tindakan Penyelesaian |
|---|---|---|
| **AC 1:** Pelanggan dapat memulai pembayaran via payment gateway terintegrasi | Selesai | Pop-up Snap berhasil menampilkan channel pembayaran |
| **AC 2:** Sistem mengirimkan data pembayaran sesuai transaksi | Selesai | Parameter payload Snap (order_id, amount, customer_details) sesuai |
| **AC 3:** Sistem menerima konfirmasi webhook & update status transaksi | Menunggu sinkronisasi `.env` | Update Server Key di `.env` agar SHA-512 signature valid (HTTP 200) |
| **DoD 1:** Semua Acceptance Criteria terpenuhi | Menunggu uji simulator sukses | Ikuti Langkah 1–3 di atas |
| **DoD 2:** Kode di-merge ke `main` via Pull Request & di-review | Pending | Buat PR dari `PPL-12` ke `main` |
| **DoD 3:** Fitur diuji QA/Tester tanpa error | Pending | Pengujian fungsional modul pembayaran |
| **DoD 4:** Kartu di GitHub Projects sudah "Done" | Pending | Pindahkan kartu issue #12 ke Done |
