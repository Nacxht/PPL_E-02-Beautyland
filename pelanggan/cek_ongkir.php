<?php
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode tidak diizinkan.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['id_pelanggan']) || ($_SESSION['role'] ?? '') !== 'pelanggan') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Silakan login terlebih dahulu.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/../includes/ongkir_service.php';

try {
    $destination = filter_input(INPUT_POST, 'destination', FILTER_VALIDATE_INT);
    if ($destination === false || $destination === null || $destination <= 0) {
        throw new InvalidArgumentException('ID tujuan tidak valid.');
    }

    $config = muatKonfigurasiOngkir();
    $origin = filter_var($config['origin_id'] ?? 0, FILTER_VALIDATE_INT);
    $weight = filter_var($config['berat_uji_gram'] ?? 0, FILTER_VALIDATE_INT);
    $courier = strtolower(trim((string)($config['courier'] ?? 'jne')));

    if ($origin === false || $origin <= 0) {
        throw new RuntimeException('Konfigurasi origin pengiriman belum lengkap.');
    }
    if ($weight === false || $weight <= 0) {
        throw new RuntimeException('Konfigurasi berat pengiriman belum lengkap.');
    }
    if ($courier === '' || !preg_match('/^[a-z0-9:&_-]+$/', $courier)) {
        $courier = 'jne';
    }

    $layanan = hitungOngkir($origin, $destination, $weight, $courier);
    if (empty($layanan)) {
        throw new RuntimeException('Tidak ada tarif pengiriman tersedia.');
    }

    simpanCacheTarifOngkir((int)$origin, (int)$destination, (int)$weight, $layanan);

    echo json_encode(['success' => true, 'data' => $layanan], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('PPL-11 ongkir: ' . $e->getMessage());
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Tarif tidak tersedia. Periksa tujuan atau coba lagi.'], JSON_UNESCAPED_UNICODE);
}
