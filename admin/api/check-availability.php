<?php
/**
 * admin/api/check-availability.php
 * Cek ketersediaan username dan email untuk form pendaftaran akun umat.
 * Hanya mengembalikan status tersedia atau tidak, tanpa data akun.
 */
ob_start();
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/SupabaseClient.php';
require_once __DIR__ . '/../includes/UserManager.php';
adminBoot();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    apiJson(['error' => 'Metode tidak didukung'], 405);
}

// Rate limiting ringan: maks 60 cek per IP per 10 menit.
$ipKey     = 'ca_' . md5($_SERVER['REMOTE_ADDR'] ?? 'x');
$cacheFile = sys_get_temp_dir() . '/' . $ipKey . '.json';
$now       = time();
$attempts  = [];
if (file_exists($cacheFile)) {
    $attempts = json_decode(file_get_contents($cacheFile), true) ?: [];
}
$attempts = array_values(array_filter($attempts, fn($t) => $now - $t < 600));
if (count($attempts) >= 60) {
    apiJson(['error' => 'Terlalu banyak permintaan. Coba lagi nanti.'], 429);
}
$attempts[] = $now;
@file_put_contents($cacheFile, json_encode($attempts));

$body   = jsonBody();
$result = [];

try {
    $um = new UserManager(new SupabaseClient());

    if (isset($body['username'])) {
        $username = strtolower(trim((string) $body['username']));
        $valid    = strlen($username) >= 3 && strlen($username) <= 64
            && !preg_match('/\s/', $username);
        $result['username'] = [
            'valid'     => $valid,
            'available' => $valid ? $um->findByUsername($username) === null : false,
        ];
    }

    if (isset($body['email'])) {
        $email = strtolower(trim((string) $body['email']));
        $valid = (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
        $result['email'] = [
            'valid'     => $valid,
            'available' => $valid ? $um->findByEmail($email) === null : false,
        ];
    }
} catch (Throwable $e) {
    error_log('[check-availability.php] ' . $e->getMessage());
    apiJson(['error' => 'Gagal memeriksa ketersediaan.'], 500);
}

apiJson(['success' => true, 'data' => $result]);
