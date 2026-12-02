<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/produk_terlaris.php';

class MockTopProdukResult
{
    private array $rows;
    private int $pointer = 0;

    public function __construct(array $rows)
    {
        $this->rows = array_values($rows);
    }

    public function fetch_assoc(): ?array
    {
        if ($this->pointer < count($this->rows)) {
            return $this->rows[$this->pointer++];
        }
        return null;
    }
}

class MockTopProdukStmt
{
    private MockTopProdukConn $conn;
    private int $limit = 5;
    private ?MockTopProdukResult $result = null;

    public function __construct(MockTopProdukConn $conn)
    {
        $this->conn = $conn;
    }

    public function bind_param(string $types, mixed &...$vars): bool
    {
        if (isset($vars[0])) {
            $this->limit = (int)$vars[0];
        }
        return true;
    }

    public function execute(): bool
    {
        $rows = $this->conn->computeTopProducts($this->limit);
        $this->result = new MockTopProdukResult($rows);
        return true;
    }

    public function get_result(): MockTopProdukResult
    {
        return $this->result ?? new MockTopProdukResult([]);
    }

    public function close(): bool
    {
        return true;
    }
}

class MockTopProdukConn
{
    public array $produk = [];
    public array $transaksi = [];
    public array $detail_transaksi = [];

    public function prepare(string $sql): MockTopProdukStmt|false
    {
        if (str_contains($sql, 'FROM produk pr') && str_contains($sql, "LOWER(t.status_pembayaran) = 'lunas'")) {
            return new MockTopProdukStmt($this);
        }
        return false;
    }

    public function computeTopProducts(int $limit): array
    {
        $aggregated = [];

        foreach ($this->detail_transaksi as $dt) {
            $trx = $this->transaksi[$dt['id_transaksi']] ?? null;
            if (!$trx || strtolower((string)$trx['status_pembayaran']) !== 'lunas') {
                continue;
            }

            $pid = (int)$dt['id_produk'];
            if (!isset($this->produk[$pid])) {
                continue;
            }

            if (!isset($aggregated[$pid])) {
                $p = $this->produk[$pid];
                $aggregated[$pid] = [
                    'id_produk'        => $pid,
                    'nama_produk'      => $p['nama_produk'],
                    'harga'            => (int)$p['harga'],
                    'stok'             => (int)$p['stok'],
                    'gambar'           => (string)($p['gambar'] ?? ''),
                    'total_terjual'    => 0,
                    'total_pendapatan' => 0,
                ];
            }

            $aggregated[$pid]['total_terjual'] += (int)$dt['jumlah'];
            $aggregated[$pid]['total_pendapatan'] += (int)$dt['subtotal'];
        }

        $filtered = array_values(array_filter($aggregated, fn(array $r): bool => $r['total_terjual'] > 0));

        usort($filtered, function (array $a, array $b): int {
            if ($a['total_terjual'] !== $b['total_terjual']) {
                return $b['total_terjual'] <=> $a['total_terjual'];
            }
            if ($a['total_pendapatan'] !== $b['total_pendapatan']) {
                return $b['total_pendapatan'] <=> $a['total_pendapatan'];
            }
            return $a['id_produk'] <=> $b['id_produk'];
        });

        return array_slice($filtered, 0, max(1, $limit));
    }
}

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

// Setup mock data
$conn = new MockTopProdukConn();
for ($i = 1; $i <= 7; $i++) {
    $conn->produk[$i] = [
        'id_produk'   => $i,
        'nama_produk' => "Produk {$i}",
        'harga'       => 30000 + ($i * 1000),
        'stok'        => 20,
        'gambar'      => "img{$i}.jpg",
    ];
}

// Test 1: Belum ada transaksi Lunas
$conn->transaksi = [
    1 => ['id_transaksi' => 1, 'status_pembayaran' => 'Menunggu Pembayaran'],
    2 => ['id_transaksi' => 2, 'status_pembayaran' => 'Dibatalkan'],
    3 => ['id_transaksi' => 3, 'status_pembayaran' => 'Refund'],
];
$conn->detail_transaksi = [
    ['id_transaksi' => 1, 'id_produk' => 1, 'jumlah' => 10, 'subtotal' => 310000],
    ['id_transaksi' => 2, 'id_produk' => 2, 'jumlah' => 8,  'subtotal' => 256000],
    ['id_transaksi' => 3, 'id_produk' => 3, 'jumlah' => 5,  'subtotal' => 165000],
];

$resEmpty = get_produk_terlaris($conn, 5);
assertTrue(count($resEmpty) === 0, 'Mengembalikan array kosong jika belum ada transaksi Lunas');

// Test 2: Transaksi Lunas ditambahkan untuk 7 produk (harus tampil maksimal 5, terurut DESC, non-Lunas diabaikan)
$conn->transaksi[4] = ['id_transaksi' => 4, 'status_pembayaran' => 'Lunas'];
$conn->transaksi[5] = ['id_transaksi' => 5, 'status_pembayaran' => 'Lunas'];
$conn->detail_transaksi = array_merge($conn->detail_transaksi, [
    ['id_transaksi' => 4, 'id_produk' => 1, 'jumlah' => 2,  'subtotal' => 62000],  // Produk 1: 2 (10 Menunggu diabaikan)
    ['id_transaksi' => 4, 'id_produk' => 2, 'jumlah' => 9,  'subtotal' => 288000], // Produk 2: 9
    ['id_transaksi' => 4, 'id_produk' => 3, 'jumlah' => 4,  'subtotal' => 132000], // Produk 3: 4
    ['id_transaksi' => 4, 'id_produk' => 4, 'jumlah' => 12, 'subtotal' => 408000], // Produk 4: 12
    ['id_transaksi' => 5, 'id_produk' => 5, 'jumlah' => 7,  'subtotal' => 245000], // Produk 5: 7
    ['id_transaksi' => 5, 'id_produk' => 6, 'jumlah' => 15, 'subtotal' => 540000], // Produk 6: 15
    ['id_transaksi' => 5, 'id_produk' => 7, 'jumlah' => 3,  'subtotal' => 111000], // Produk 7: 3
]);

$resTop5 = get_produk_terlaris($conn, 5);
assertTrue(count($resTop5) === 5, 'Menampilkan maksimal 5 produk meskipun 7 produk terjual');
$topIds = array_column($resTop5, 'id_produk');
assertTrue($topIds === [6, 4, 2, 5, 3], 'Urutan 5 produk terlaris sesuai jumlah terjual terbanyak [6, 4, 2, 5, 3]');
assertTrue($resTop5[0]['total_terjual'] === 15, 'Produk teratas memiliki total_terjual = 15 (transaksi non-Lunas tidak terhitung)');

// Test 3: Transaksi #1 (Produk 1, jumlah 10) berubah status menjadi Lunas -> daftar otomatis terbarui
$conn->transaksi[1]['status_pembayaran'] = 'Lunas';
$resUpdated = get_produk_terlaris($conn, 5);
$updatedIds = array_column($resUpdated, 'id_produk');
assertTrue($updatedIds === [6, 4, 1, 2, 5], 'Daftar otomatis terbarui saat transaksi baru berstatus Lunas ([6, 4, 1, 2, 5])');
assertTrue($resUpdated[2]['total_terjual'] === 12, 'Total terjual Produk 1 menjadi 2 + 10 = 12 setelah transaksi Lunas');

echo "\nRingkasan: {$passed} lulus, {$failed} gagal.\n";
exit($failed > 0 ? 1 : 0);
