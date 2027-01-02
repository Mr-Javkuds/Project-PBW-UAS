<?php
date_default_timezone_set("Asia/Jakarta");

// Muat konfigurasi lokal jika tersedia
$localConfigPath = __DIR__ . '/config.local.php';
if (is_file($localConfigPath)) {
    require_once $localConfigPath;
}

// Ambil kredensial database dari konstanta atau environment variable
$servername = defined('DB_HOST') ? DB_HOST : (getenv('DB_HOST') !== false ? getenv('DB_HOST') : '');
$username   = defined('DB_USER') ? DB_USER : (getenv('DB_USER') !== false ? getenv('DB_USER') : '');
$password   = defined('DB_PASS') ? DB_PASS : (getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
$db         = defined('DB_NAME') ? DB_NAME : (getenv('DB_NAME') !== false ? getenv('DB_NAME') : '');

if ($servername === '' || $username === '' || $db === '') {
    http_response_code(500);
    error_log('[Dino\'sJEPRET] Database configuration is incomplete.');
    die('Layanan database sedang tidak tersedia. Silakan coba lagi nanti.');
}

$logDbFailure = static function (string $stage, int $code, string $detail = '') use ($password): void {
    // Error database tidak semestinya memuat password, tetapi redaksi memastikan
    // nilai konfigurasi itu tidak ikut masuk ke log jika server menggemakannya.
    if ($password !== '') {
        $detail = str_replace((string) $password, '[REDACTED]', $detail);
    }

    error_log(sprintf(
        '[Dino\'sJEPRET] Database %s failed (code %d): %s',
        $stage,
        $code,
        $detail !== '' ? $detail : 'no additional details'
    ));
};

// Pertahankan perilaku MySQLi yang digunakan aplikasi sebelumnya.
mysqli_report(MYSQLI_REPORT_OFF);

try {
    $conn = @new mysqli($servername, $username, $password, $db);
} catch (Throwable $error) {
    $logDbFailure('connection', (int) $error->getCode(), $error->getMessage());
    http_response_code(500);
    die('Layanan database sedang tidak tersedia. Silakan coba lagi nanti.');
}

if ($conn->connect_errno !== 0) {
    $logDbFailure('connection', (int) $conn->connect_errno, (string) $conn->connect_error);
    http_response_code(500);
    die('Layanan database sedang tidak tersedia. Silakan coba lagi nanti.');
}

// Aplikasi membutuhkan utf8mb4; jangan lanjut jika charset gagal diterapkan.
try {
    $charsetSet = $conn->set_charset('utf8mb4');
} catch (Throwable $error) {
    $logDbFailure('charset setup', (int) $error->getCode(), $error->getMessage());
    $conn->close();
    http_response_code(500);
    die('Layanan database sedang tidak tersedia. Silakan coba lagi nanti.');
}

if (!$charsetSet) {
    $logDbFailure('charset setup', (int) $conn->errno, (string) $conn->error);
    $conn->close();
    http_response_code(500);
    die('Layanan database sedang tidak tersedia. Silakan coba lagi nanti.');
}
