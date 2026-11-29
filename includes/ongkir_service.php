<?php

require_once __DIR__ . '/config.php';

function muatKonfigurasiOngkir(): array
{
    $apiKey = trim((string)($_ENV['RAJAONGKIR_API_KEY'] ?? ''));
    $originId = filter_var($_ENV['RAJAONGKIR_ORIGIN_ID'] ?? 0, FILTER_VALIDATE_INT);
    $weightGram = filter_var($_ENV['RAJAONGKIR_WEIGHT_GRAM'] ?? 1000, FILTER_VALIDATE_INT);
    $courier = strtolower(trim((string)($_ENV['RAJAONGKIR_COURIER'] ?? 'jne')));

    if ($apiKey === '' || $apiKey === 'ISI_API_KEY_RAJAONGKIR') {
        throw new RuntimeException('RAJAONGKIR_API_KEY belum dikonfigurasi di .env.');
    }

    if ($originId === false || $originId <= 0) {
        throw new RuntimeException('RAJAONGKIR_ORIGIN_ID belum dikonfigurasi dengan benar di .env.');
    }

    if ($weightGram === false || $weightGram <= 0) {
        $weightGram = 1000;
    }

    if ($courier === '' || !preg_match('/^[a-z:]+$/', $courier)) {
        $courier = 'jne';
    }

    return [
        'api_key' => $apiKey,
        'origin_id' => (int)$originId,
        'berat_uji_gram' => (int)$weightGram,
        'courier' => $courier,
    ];
}

function normalisasiLayananOngkir(array $item): ?array
{
    $cost = $item['cost'] ?? null;
    if (!is_numeric($cost) || (int)$cost < 0) {
        return null;
    }

    $kurir = trim((string)($item['name'] ?? $item['code'] ?? ''));
    $kode = strtolower(trim((string)($item['code'] ?? '')));
    $service = trim((string)($item['service'] ?? ''));
    $etd = trim((string)($item['etd'] ?? '-'));

    if ($kurir === '' || $kode === '' || $service === '') {
        return null;
    }

    return [
        'kurir' => $kurir,
        'kode' => $kode,
        'service' => $service,
        'ongkir' => (int)$cost,
        'estimasi' => $etd !== '' ? $etd : '-',
    ];
}

function hitungOngkir($origin, $destination, $weight, $courier = 'jne')
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('Ekstensi cURL belum aktif.');
    }

    $origin = filter_var($origin, FILTER_VALIDATE_INT);
    $destination = filter_var($destination, FILTER_VALIDATE_INT);
    $weight = filter_var($weight, FILTER_VALIDATE_INT);
    $courier = strtolower(trim((string)$courier));

    if ($origin === false || $destination === false || $weight === false || $origin <= 0 || $destination <= 0 || $weight <= 0) {
        throw new InvalidArgumentException('Data pengiriman tidak valid.');
    }

    if (!preg_match('/^[a-z:]+$/', $courier)) {
        throw new InvalidArgumentException('Kode kurir tidak valid.');
    }

    $config = muatKonfigurasiOngkir();
    $apiKey = trim((string)$config['api_key']);

    $url = 'https://rajaongkir.komerce.id/api/v1/calculate/domestic-cost';

    $data = [
        'origin' => (int)$origin,
        'destination' => (int)$destination,
        'weight' => (int)$weight,
        'courier' => $courier,
    ];

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($data),
        CURLOPT_HTTPHEADER => [
            'key: ' . $apiKey,
            'Content-Type: application/x-www-form-urlencoded',
        ],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($curl);
    $httpCode = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    if ($response === false) {
        error_log('RajaOngkir cURL: ' . $error);
        throw new RuntimeException('Gagal menghubungi layanan ongkir.');
    }

    if ($httpCode !== 200) {
        error_log('RajaOngkir HTTP: ' . $httpCode . ' body: ' . substr((string)$response, 0, 300));
        throw new RuntimeException('Layanan ongkir tidak berhasil menghitung tarif.');
    }

    $result = json_decode($response, true);
    if (!is_array($result) || ($result['meta']['status'] ?? '') !== 'success' || !is_array($result['data'] ?? null)) {
        throw new RuntimeException('Respons ongkir tidak valid.');
    }

    $layanan = [];
    foreach ($result['data'] as $item) {
        if (!is_array($item)) {
            continue;
        }
        $normalized = normalisasiLayananOngkir($item);
        if ($normalized !== null) {
            $layanan[] = $normalized;
        }
    }

    return $layanan;
}


function cariLokasiOngkir($keyword)
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('Ekstensi cURL belum aktif.');
    }

    $keyword = trim((string)$keyword);
    if ($keyword === '' || mb_strlen($keyword) < 3 || mb_strlen($keyword) > 60) {
        throw new InvalidArgumentException('Kata kunci lokasi tidak valid.');
    }

    $config = muatKonfigurasiOngkir();
    $apiKey = trim((string)$config['api_key']);

    $url = 'https://rajaongkir.komerce.id/api/v1/destination/domestic-destination?' . http_build_query([
        'search' => $keyword,
        'limit' => 10,
        'offset' => 0,
    ]);

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['key: ' . $apiKey],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($curl);
    $httpCode = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    if ($response === false) {
        error_log('RajaOngkir lokasi cURL: ' . $error);
        throw new RuntimeException('Gagal mencari lokasi pengiriman.');
    }

    if ($httpCode !== 200) {
        error_log('RajaOngkir lokasi HTTP: ' . $httpCode . ' body: ' . substr((string)$response, 0, 300));
        throw new RuntimeException('Gagal mencari lokasi pengiriman.');
    }

    $result = json_decode($response, true);
    if (!is_array($result) || ($result['meta']['status'] ?? '') !== 'success' || !is_array($result['data'] ?? null)) {
        throw new RuntimeException('Respons lokasi tidak valid.');
    }

    $lokasi = [];
    foreach ($result['data'] as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT);
        $label = trim((string)($item['label'] ?? ''));
        if ($id !== false && $id > 0 && $label !== '') {
            $lokasi[] = ['id' => (int)$id, 'label' => $label];
        }
        if (count($lokasi) >= 10) {
            break;
        }
    }

    return $lokasi;
}

function validasiTarifOngkirTerpilih(int $destination, string $courier, string $service, int $ongkir): array
{
    $config = muatKonfigurasiOngkir();
    $origin = filter_var($config['origin_id'] ?? 0, FILTER_VALIDATE_INT);
    $weight = filter_var($config['berat_uji_gram'] ?? 0, FILTER_VALIDATE_INT);
    $defaultCourier = strtolower(trim((string)($config['courier'] ?? 'jne')));

    if ($origin === false || $origin <= 0 || $weight === false || $weight <= 0) {
        throw new RuntimeException('Konfigurasi pengiriman belum lengkap.');
    }

    $courier = strtolower(trim($courier));
    if ($courier === '' || !preg_match('/^[a-z:]+$/', $courier)) {
        $courier = $defaultCourier !== '' ? $defaultCourier : 'jne';
    }

    $service = trim($service);
    if ($destination <= 0 || $service === '' || $ongkir < 0) {
        throw new InvalidArgumentException('Data ongkir tidak lengkap.');
    }

    $layanan = hitungOngkir($origin, $destination, $weight, $courier);
    foreach ($layanan as $item) {
        $sameService = strcasecmp((string)$item['service'], $service) === 0;
        $sameCourier = strcasecmp((string)$item['kode'], $courier) === 0 || strcasecmp((string)$item['kurir'], $courier) === 0;
        $sameCost = (int)$item['ongkir'] === $ongkir;
        if ($sameService && $sameCourier && $sameCost) {
            return $item;
        }
    }

    throw new InvalidArgumentException('Tarif ongkir tidak valid atau sudah berubah. Silakan cek ongkir ulang.');
}
