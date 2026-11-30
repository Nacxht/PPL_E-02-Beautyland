# Panduan Tunnelling Webhook Midtrans Sandbox

**Proyek:** Beautyland (MAARS Beauty)  
**Tujuan:** Menghubungkan server Midtrans Sandbox ke endpoint webhook lokal (`midtrans_notification.php`) menggunakan reverse proxy tunneling.

---

## 1. Latar Belakang

Midtrans Sandbox mengirimkan notifikasi status pembayaran asinkron (HTTP POST) dari server publik Midtrans ke server aplikasi Beautyland. Karena aplikasi berjalan di lingkungan lokal (`http://localhost/Beautyland`), server Midtrans tidak dapat mengakses `localhost` secara langsung. 

Diperlukan *reverse proxy tunnel* untuk mengekspos port web server lokal (port 80) ke URL publik HTTPS yang dapat diakses oleh Midtrans.

---

## 2. Opsi Tool Tunnelling

Pilih salah satu tool berikut sesuai kebutuhan:

### Opsi A: Cloudflare Tunnel (`cloudflared`) — *Direkomendasikan*
Gratis, tanpa batasan sesi waktu, dan tidak memerlukan registrasi akun untuk pengujian cepat.

1. **Jalankan Tunnel:**
   ```bash
   cloudflared tunnel --url http://localhost:80
   ```
2. **Ambil URL Publik:**
   Cari baris output yang menampilkan URL tunnel:
   ```text
   +--------------------------------------------------------------------------------------------+
   |  Your quick Tunnel has been created! Visit it at (it may take some time to be reachable):  |
   |  https://contoh-random-subdomain.trycloudflare.com                                         |
   +--------------------------------------------------------------------------------------------+
   ```
3. **URL Webhook Anda:**
   ```text
   https://contoh-random-subdomain.trycloudflare.com/Beautyland/midtrans_notification.php
   ```

---

### Opsi B: Ngrok
Paling populer dan mudah dipantau melalui web inspector lokal (`http://127.0.0.1:4040`).

1. **Jalankan Tunnel:**
   ```bash
   ngrok http 80
   ```
2. **Ambil URL Publik:**
   Salin URL `Forwarding` bertipe `https`:
   ```text
   Forwarding   https://xxxx-xx-xxx-xx.ngrok-free.app -> http://localhost:80
   ```
3. **URL Webhook Anda:**
   ```text
   https://xxxx-xx-xxx-xx.ngrok-free.app/Beautyland/midtrans_notification.php
   ```

---

## 3. Konfigurasi di Portal Midtrans Sandbox

1. Login ke [Dashboard Midtrans Sandbox](https://dashboard.sandbox.midtrans.com).
2. Di pojok kiri atas, pastikan mode berada di **Sandbox Environment**.
3. Buka menu **Settings** > **Configuration**.
4. **Pilih dan Isi Kolom URL yang Tepat:**
   - **Payment Notification URL (Webhook Server-to-Server) -> PILIH INI:**
     Masukkan URL webhook tunnel untuk menerima callback notifikasi status pembayaran di background:
     ```text
     https://<subdomain-tunnel-anda>/Beautyland/midtrans_notification.php
     ```
   - **Finish Redirect URL (Frontend Browser Redirection):**
     *Bukan webhook.* Opsi ini mengatur ke mana browser user diarahkan setelah bayar. Biarkan kosong, atau isi dengan halaman riwayat pesanan (contoh: `http://localhost/Beautyland/pelanggan/pesanan_user.php`). **Jangan** isi dengan file `midtrans_notification.php`.
5. Pastikan konfigurasi pendukung:
   - **Notification Version:** `v2`
6. Klik tombol **Save Changes** / **Update** di bagian bawah halaman.

---

## 4. Pengujian End-to-End dengan Simulator Midtrans

1. **Buat Transaksi di Beautyland:**
   - Masuk sebagai pelanggan di `http://localhost/Beautyland/pelanggan/check_out.php`.
   - Pilih metode pembayaran **Midtrans (QRIS / Virtual Account / E-Wallet)**.
   - Klik **Buat Pesanan & Bayar**.
   - Pop-up Midtrans Snap akan muncul menampilkan opsi pembayaran (misal: BCA Virtual Account).
   - Salin nomor VA transaksi tersebut.

2. **Bayar di Simulator Sandbox:**
   - Kunjungi [Midtrans Payment Simulator](https://simulator.sandbox.midtrans.com).
   - Pilih tab metode bayar yang sesuai (misal: **BCA Virtual Account**).
   - Masukkan nomor VA, klik **Inquire**, lalu klik **Pay**.

3. **Verifikasi Notifikasi & Respon Sistem:**
   - Periksa terminal tunnelling (`cloudflared` atau `ngrok`):
     - Pastikan terdapat request incoming `POST /Beautyland/midtrans_notification.php` dengan status `HTTP 200 OK`.
   - Periksa status pesanan di Beautyland:
     - Pada `pelanggan/pesanan_user.php`, status pesanan berubah menjadi **Lunas**.
     - Pada database, stok yang awalnya direservasi (`stok_direservasi`) telah dikonversi dan mengurangi `stok` fisik produk.

---

## 5. Troubleshooting & Catatan Penting

- **Tunnel Berganti Subdomain:**  
  Setiap kali proses `cloudflared` atau `ngrok` (free tier) di-restart, URL publik akan berganti. Pastikan selalu memperbarui URL di menu **Settings > Configuration** Midtrans Sandbox jika tunnel dimulai ulang.
- **Error HTTP 401 Unauthorized:**  
  Menandakan perhitungan signature SHA-512 tidak cocok. Pastikan `MIDTRANS_SERVER_KEY` di `.env` Beautyland sama persis dengan Server Key di akun Midtrans Sandbox Anda.
- **Error HTTP 400 Bad Request (Gross Amount Mismatch):**  
  Menandakan gross amount di database lokal berbeda dengan nominal yang dibayar di Midtrans.
- **Error "Failed to send HTTP notification due to issues related to the URL":**  
  Muncul jika Midtrans menerima respon selain HTTP 200 saat menguji URL. Webhook `midtrans_notification.php` kini telah dilengkapi bypass penanganan otomatis untuk *test ping* dan *mock notification* Midtrans Dashboard sehingga langsung mengembalikan HTTP 200 OK.
- **Testing Lokal Tanpa Tunnel:**  
  Untuk pengujian otomatis di lingkungan CI/CD atau tanpa internet, gunakan test runner simulasi webhook:
  ```bash
  php tests/test_midtrans_webhook_simulation.php
  ```
