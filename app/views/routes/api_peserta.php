<?php
// api_peserta.php

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store");

require_once APP_ROOT . '/config.php';

$apiIdentity = (string)($_SERVER['PHP_AUTH_USER'] ?? '');
if (LoginRateLimiter::isBlocked('api', $apiIdentity)) {
    http_response_code(429);
    header('Retry-After: 900');
    echo json_encode(['error' => 'Terlalu banyak percobaan autentikasi. Coba kembali beberapa saat lagi.']);
    exit();
}

// 1. Validasi Basic Authentication
$isValidAuth = false;
if (isset($_SERVER['PHP_AUTH_USER']) && isset($_SERVER['PHP_AUTH_PW'])) {
    // Menggunakan hash_equals untuk mencegah Timing Attack
    if (hash_equals(USER_API, $_SERVER['PHP_AUTH_USER']) && hash_equals(PASSWORD_API, $_SERVER['PHP_AUTH_PW'])) {
        $isValidAuth = true;
    }
}

if (!$isValidAuth) {
    LoginRateLimiter::recordFailure('api', $apiIdentity);
    header('WWW-Authenticate: Basic realm="HPII API"');
    http_response_code(401);
    echo json_encode(["error" => "Unauthorized. Kredensial tidak valid."]);
    exit();
}
LoginRateLimiter::clear('api', $apiIdentity);

function apiResponse(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

// 2. Koneksi Database PDO terpusat
try {
    $participants = new ParticipantRepository(getDbConnection());
} catch (RuntimeException $e) {
    apiResponse(500, ["error" => "Koneksi database gagal."]);
}

$method = $_SERVER['REQUEST_METHOD'];

// ==========================================
// METODE GET: TARIK DATA UNTUK WABOT GOLANG
// ==========================================
if ($method === 'GET') {
    
    try {
        $peserta_arr = array();
        
        foreach ($participants->findPendingApiSync() as $row) {
            // Format Waktu & Tanggal
            $jamMulai = !empty($row['jam_mulai']) ? date('H:i', strtotime($row['jam_mulai'])) : '00:00';
            $jamSelesai = !empty($row['jam_selesai']) ? date('H:i', strtotime($row['jam_selesai'])) : 'Selesai';
            
            // Format Nomor HP ke Awalan 62 untuk API WA
            $nomor = preg_replace('/\D/', '', $row['no_hp']);
            if (strpos($nomor, '0') === 0) {
                $nomor = '62' . substr($nomor, 1);
            }

            $statusKirim = strtoupper($row['status_pembayaran']);
            if ($statusKirim === 'SUDAH') {
                $statusKirim = 'LUNAS';
            }
            $peserta_arr[] = array(
                "id"            => (int) $row['id'],
                "kode_acara"    => $row['kode_acara'],
                "no_hp"         => $nomor,
                "nama"          => $row['nama'],
                "nama_acara"    => $row['nama_acara'],
                "tanggal_acara" => AppFormatters::indonesianDate((string)$row['tanggal_acara']),
                "jam_mulai"     => $jamMulai,
                "jam_selesai"   => $jamSelesai,
                "status"   => $statusKirim
            );
        }
        
        apiResponse(200, $peserta_arr);
    } catch (PDOException $e) {
        error_log("API peserta GET gagal: " . $e->getMessage());
        apiResponse(500, ["error" => "Permintaan gagal diproses."]);
    }
} 
// ==========================================
// METODE POST: UPDATE IS_SYNC MENJADI 1
// ==========================================
elseif ($method === 'POST') {
    try {
        $data = json_decode(file_get_contents("php://input"), false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        apiResponse(400, ["error" => "JSON tidak valid."]);
    }

    $id = is_object($data) ? filter_var($data->id ?? null, FILTER_VALIDATE_INT) : false;
    if ($id === false || $id < 1) {
        apiResponse(400, ["error" => "ID tidak valid."]);
    }

    try {
        $participants->markApiSyncComplete((int)$id);
        apiResponse(200, ["success" => true]);
    } catch (PDOException $e) {
        error_log("API peserta POST gagal: " . $e->getMessage());
        apiResponse(500, ["error" => "Gagal memperbarui status sinkronisasi."]);
    }
} else {
    apiResponse(405, ["error" => "Metode tidak diizinkan."]);
}
