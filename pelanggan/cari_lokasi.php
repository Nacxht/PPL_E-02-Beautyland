<?php
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isset($_SESSION['id_pelanggan']) || ($_SESSION['role'] ?? '') !== 'pelanggan') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Silakan login terlebih dahulu.'], JSON_UNESCAPED_UNICODE);
    exit;
}

session_write_close();

require_once __DIR__ . '/../includes/ongkir_service.php';

$keyword = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($keyword) < 3 || mb_strlen($keyword) > 60) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Masukkan minimal 3 karakter.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $lokasi = cariLokasiOngkir($keyword);
    echo json_encode(['success' => true, 'data' => $lokasi], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    error_log('PPL-11 lokasi: ' . $e->getMessage());
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('PPL-11 lokasi: ' . $e->getMessage());
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Gagal mencari lokasi pengiriman.'], JSON_UNESCAPED_UNICODE);
}
