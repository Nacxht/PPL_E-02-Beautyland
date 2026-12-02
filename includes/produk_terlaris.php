<?php

declare(strict_types=1);

/**
 * Mengambil daftar produk terlaris berdasarkan jumlah unit terjual
 * dari transaksi yang pembayarannya telah berhasil (status_pembayaran = 'Lunas').
 *
 * @param object $conn  Koneksi database (mysqli atau mock yang kompatibel)
 * @param int    $limit Maksimal jumlah produk yang ditampilkan (default 5)
 * @return array<int, array{
 *   id_produk: int,
 *   nama_produk: string,
 *   harga: int,
 *   stok: int,
 *   gambar: string,
 *   total_terjual: int,
 *   total_pendapatan: int
 * }>
 */
function get_produk_terlaris(object $conn, int $limit = 5): array
{
    $limit = max(1, $limit);

    $sql = "
        SELECT
            pr.id_produk,
            pr.nama_produk,
            pr.harga,
            pr.stok,
            pr.gambar,
            COALESCE(SUM(dt.jumlah), 0) AS total_terjual,
            COALESCE(SUM(dt.subtotal), 0) AS total_pendapatan
        FROM produk pr
        INNER JOIN detail_transaksi dt ON pr.id_produk = dt.id_produk
        INNER JOIN transaksi t ON dt.id_transaksi = t.id_transaksi
        WHERE LOWER(t.status_pembayaran) = 'lunas'
        GROUP BY pr.id_produk, pr.nama_produk, pr.harga, pr.stok, pr.gambar
        HAVING SUM(dt.jumlah) > 0
        ORDER BY total_terjual DESC, total_pendapatan DESC, pr.id_produk ASC
        LIMIT ?
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }

    $stmt->bind_param('i', $limit);
    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }

    $result = $stmt->get_result();
    $produk_terlaris = [];

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $produk_terlaris[] = [
                'id_produk'        => (int)($row['id_produk'] ?? 0),
                'nama_produk'      => (string)($row['nama_produk'] ?? ''),
                'harga'            => (int)($row['harga'] ?? 0),
                'stok'             => (int)($row['stok'] ?? 0),
                'gambar'           => (string)($row['gambar'] ?? ''),
                'total_terjual'    => (int)($row['total_terjual'] ?? 0),
                'total_pendapatan' => (int)($row['total_pendapatan'] ?? 0),
            ];
        }
    }

    $stmt->close();
    return $produk_terlaris;
}
