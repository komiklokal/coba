<?php
session_start();
include("config.php");

if (!function_exists('login_oauth_setting')) {
    function login_oauth_setting($key, $default = '')
    {
        $value = getenv($key);
        if ($value !== false && $value !== '') {
            return $value;
        }

        $paths = [
            __DIR__ . '/../.env',
            __DIR__ . '/.env',
        ];

        foreach ($paths as $path) {
            if (!is_file($path)) {
                continue;
            }

            $settings = @parse_ini_file($path, false, INI_SCANNER_TYPED);
            if (is_array($settings) && array_key_exists($key, $settings) && $settings[$key] !== '') {
                return (string) $settings[$key];
            }
        }

        return $default;
    }
}

if (!function_exists('login_google_redirect_uri')) {
    function login_google_redirect_uri()
    {
        $configured = trim((string)login_oauth_setting('GOOGLE_REDIRECT_URI', ''));
        if ($configured !== '') {
            return $configured;
        }

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . '/belajar%202/login/login_action.php?action=google_callback';
    }
}

if (!function_exists('login_http_json_request')) {
    function login_http_json_request($url, $method = 'GET', array $headers = [], $payload = null)
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $curlHeaders = [];
            foreach ($headers as $headerName => $headerValue) {
                $curlHeaders[] = $headerName . ': ' . $headerValue;
            }

            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
            if (!empty($curlHeaders)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $curlHeaders);
            }
            if ($payload !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            }

            $responseBody = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($responseBody === false || $curlError !== '') {
                return [null, 0, $curlError !== '' ? $curlError : 'HTTP request failed'];
            }

            return [$responseBody, $httpCode, null];
        }

        $headerLines = [];
        foreach ($headers as $headerName => $headerValue) {
            $headerLines[] = $headerName . ': ' . $headerValue;
        }

        $contextOptions = [
            'http' => [
                'method' => strtoupper($method),
                'timeout' => 20,
                'ignore_errors' => true,
                'header' => implode("\r\n", $headerLines),
            ],
        ];

        if ($payload !== null) {
            $contextOptions['http']['content'] = is_string($payload) ? $payload : http_build_query($payload);
        }

        $context = stream_context_create($contextOptions);
        $responseBody = @file_get_contents($url, false, $context);
        $statusLine = $http_response_header[0] ?? '';
        preg_match('/\s(\d{3})\s/', $statusLine, $matches);
        $httpCode = isset($matches[1]) ? (int)$matches[1] : 0;

        if ($responseBody === false) {
            return [null, $httpCode, 'HTTP request failed'];
        }

        return [$responseBody, $httpCode, null];
    }
}

if (!function_exists('login_redirect_error')) {
    function login_redirect_error($errorType, $message)
    {
        $_SESSION['login_error'] = $errorType;
        $_SESSION['login_error_message'] = $message;
        header('Location: login.php');
        exit();
    }
}

if (!function_exists('login_redirect_otp')) {
    function login_redirect_otp($message)
    {
        $_SESSION['login_otp_message'] = $message;
        header('Location: login.php?status=otp');
        exit();
    }
}

if (!function_exists('login_google_mode')) {
    function login_google_mode()
    {
        return strtolower(trim((string)login_oauth_setting('GOOGLE_MODE', 'oauth')));
    }
}

if (!function_exists('login_user_email_column')) {
    function login_user_email_column($conn)
    {
        static $cachedColumn = null;

        if ($cachedColumn !== null) {
            return $cachedColumn;
        }

        $columnCandidates = ['user_email', 'email'];
        foreach ($columnCandidates as $columnName) {
            $result = $conn->query("SHOW COLUMNS FROM user LIKE '" . $conn->real_escape_string($columnName) . "'");
            if ($result && $result->num_rows > 0) {
                $cachedColumn = $columnName;
                return $cachedColumn;
            }
        }

        $cachedColumn = '';
        return $cachedColumn;
    }
}

if (!function_exists('login_user_password_column')) {
    function login_user_password_column($conn)
    {
        static $cachedColumn = null;

        if ($cachedColumn !== null) {
            return $cachedColumn;
        }

        $columnCandidates = ['user_password', 'password'];
        foreach ($columnCandidates as $columnName) {
            $result = $conn->query("SHOW COLUMNS FROM user LIKE '" . $conn->real_escape_string($columnName) . "'");
            if ($result && $result->num_rows > 0) {
                $cachedColumn = $columnName;
                return $cachedColumn;
            }
        }

        $cachedColumn = '';
        return $cachedColumn;
    }
}

if (!function_exists('login_google_unique_username')) {
    function login_google_unique_username($conn, $baseName)
    {
        $baseName = trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', (string)$baseName));

        if ($baseName === '') {
            $baseName = 'googleuser';
        }

        $candidate = $baseName;
        $suffix = 1;

        while (true) {
            $stmt = $conn->prepare('SELECT 1 FROM user WHERE user_nama = ? LIMIT 1');
            $stmt->bind_param('s', $candidate);
            $stmt->execute();
            $result = $stmt->get_result();
            $exists = $result && $result->num_rows > 0;
            $stmt->close();

            if (!$exists) {
                return $candidate;
            }

            $candidate = $baseName . ' ' . $suffix;
            $suffix++;
        }
    }
}

if (!function_exists('login_google_resolve_user')) {
    function login_google_resolve_user($conn, $googleEmail, $displayName = '')
    {
        $emailColumn = login_user_email_column($conn);
        if ($emailColumn === '') {
            login_redirect_error('google_email_column_missing', 'Kolom email akun tidak ditemukan di database.');
        }

        $passwordColumn = login_user_password_column($conn);
        if ($passwordColumn === '') {
            login_redirect_error('google_password_column_missing', 'Kolom password akun tidak ditemukan di database.');
        }

        $sql = "SELECT user_nama FROM user WHERE {$emailColumn} = ? LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('s', $googleEmail);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $stmt->close();
            return (string)($row['user_nama'] ?? '');
        }

        $stmt->close();

        return '';
    }
}

if (!function_exists('login_google_create_user')) {
    function login_google_create_user($conn, $googleEmail, $displayName = '')
    {
        $emailColumn = login_user_email_column($conn);
        if ($emailColumn === '') {
            login_redirect_error('google_email_column_missing', 'Kolom email akun tidak ditemukan di database.');
        }

        $passwordColumn = login_user_password_column($conn);
        if ($passwordColumn === '') {
            login_redirect_error('google_password_column_missing', 'Kolom password akun tidak ditemukan di database.');
        }

        $usernameSeed = trim((string)$displayName);
        if ($usernameSeed === '') {
            $usernameSeed = strtok($googleEmail, '@') ?: 'googleuser';
        }

        $newUsername = login_google_unique_username($conn, $usernameSeed);
        $randomPasswordHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

        $insertSql = "INSERT INTO user (user_nama, {$emailColumn}, {$passwordColumn}) VALUES (?, ?, ?)";
        $insertStmt = $conn->prepare($insertSql);
        $insertStmt->bind_param('sss', $newUsername, $googleEmail, $randomPasswordHash);

        if (!$insertStmt->execute()) {
            $insertStmt->close();
            login_redirect_error('google_user_create_failed', 'Gagal membuat akun Google. Coba lagi.');
        }

        $insertStmt->close();
        return $newUsername;
    }
}

if (!function_exists('login_google_test_login')) {
    function login_google_test_login($conn)
    {
        $testEmail = trim((string)login_oauth_setting('GOOGLE_TEST_EMAIL', ''));
        if ($testEmail === '') {
            login_redirect_error('google_test_not_configured', 'Mode testing Google belum dikonfigurasi. Isi GOOGLE_TEST_EMAIL di .env.');
        }

        $emailColumn = login_user_email_column($conn);
        if ($emailColumn === '') {
            login_redirect_error('google_email_column_missing', 'Kolom email akun tidak ditemukan di database.');
        }

        $testName = trim((string)login_oauth_setting('GOOGLE_TEST_NAME', 'Komik lokal'));

        $sql = "SELECT user_nama FROM user WHERE {$emailColumn} = ? LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('s', $testEmail);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $_SESSION['login_attempts'] = 0;
            $_SESSION['username'] = (string)($row['user_nama'] ?? '');
            unset($_SESSION['pending_google_login']);
            session_regenerate_id(true);
            $stmt->close();
            header('Location: ../dashboard/dashboard.php');
            exit();
        }

        $stmt->close();

        $otpCode = (string) random_int(100000, 999999);
        $_SESSION['pending_google_login'] = [
            'email' => $testEmail,
            'name' => $testName,
            'otp_code' => $otpCode,
            'otp_expires_at' => time() + 10,
            'otp_attempts' => 0,
        ];

        login_redirect_otp('Mode testing aktif. Kode OTP Anda: ' . $otpCode . '. Masukkan kode ini dalam 10 detik.');
    }
}

if (!function_exists('login_google_test_verify')) {
    function login_google_test_verify($conn)
    {
        $pendingGoogleLogin = $_SESSION['pending_google_login'] ?? null;
        if (empty($pendingGoogleLogin) || empty($pendingGoogleLogin['otp_code']) || empty($pendingGoogleLogin['email'])) {
            login_redirect_error('google_test_not_started', 'Silakan klik Masuk dengan Google terlebih dahulu.');
        }

        $otpInput = preg_replace('/\D+/', '', (string)($_POST['otp_code'] ?? ''));
        if ($otpInput === '') {
            login_redirect_otp('Masukkan kode OTP 6 digit yang tampil saat login Google.');
        }

        if (time() > (int)($pendingGoogleLogin['otp_expires_at'] ?? 0)) {
            unset($_SESSION['pending_google_login']);
            login_redirect_otp('Kode OTP sudah kedaluwarsa. Silakan klik Masuk dengan Google lagi.');
        }

        $_SESSION['pending_google_login']['otp_attempts'] = (int)($_SESSION['pending_google_login']['otp_attempts'] ?? 0) + 1;
        if ($_SESSION['pending_google_login']['otp_attempts'] > 5) {
            unset($_SESSION['pending_google_login']);
            login_redirect_otp('Terlalu banyak percobaan. Silakan klik Masuk dengan Google lagi.');
        }

        if ($otpInput !== (string)$pendingGoogleLogin['otp_code']) {
            login_redirect_otp('Kode OTP salah. Coba lagi.');
        }

        $username = login_google_resolve_user($conn, $pendingGoogleLogin['email'], $pendingGoogleLogin['name'] ?? 'Komik Lokal');
        if ($username === '') {
            $username = login_google_create_user($conn, $pendingGoogleLogin['email'], $pendingGoogleLogin['name'] ?? 'Komik Lokal');
        }

        if ($username === '') {
            login_redirect_error('google_user_resolution_failed', 'Gagal memproses akun Google. Coba lagi.');
        }

        $_SESSION['login_attempts'] = 0;
        $_SESSION['username'] = $username;
        unset($_SESSION['pending_google_login']);
        session_regenerate_id(true);
        header('Location: ../dashboard/dashboard.php');
        exit();
    }
}

if (!function_exists('login_google_start')) {
    function login_google_start($conn)
    {
        $clientId = trim((string)login_oauth_setting('GOOGLE_CLIENT_ID', ''));
        $redirectUri = login_google_redirect_uri();

        if ($clientId === '') {
            if (login_google_mode() === 'test') {
                login_google_test_login($conn);
            }

            login_redirect_error('google_not_configured', 'Login Google belum dikonfigurasi. Isi GOOGLE_CLIENT_ID di .env.');
        }

        $state = bin2hex(random_bytes(16));
        $_SESSION['google_oauth_state'] = $state;
        $_SESSION['google_oauth_state_time'] = time();

        $authParams = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account consent',
            'max_age' => '0',
            'access_type' => 'online',
            'include_granted_scopes' => 'true',
        ];

        header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($authParams, '', '&', PHP_QUERY_RFC3986));
        exit();
    }
}

if (!function_exists('login_google_callback')) {
    function login_google_callback($conn)
    {
        if (!empty($_GET['error'])) {
            login_redirect_error('google_denied', 'Login Google dibatalkan atau ditolak.');
        }

        $state = (string)($_GET['state'] ?? '');
        $code = trim((string)($_GET['code'] ?? ''));
        $sessionState = (string)($_SESSION['google_oauth_state'] ?? '');
        $sessionStateTime = (int)($_SESSION['google_oauth_state_time'] ?? 0);

        if ($state === '' || $code === '' || $sessionState === '' || !hash_equals($sessionState, $state)) {
            login_redirect_error('google_state_error', 'Permintaan Login Google tidak valid. Coba lagi.');
        }

        if ($sessionStateTime > 0 && (time() - $sessionStateTime) > 600) {
            unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_state_time']);
            login_redirect_error('google_state_expired', 'Sesi Login Google kedaluwarsa. Coba lagi.');
        }

        $clientId = trim((string)login_oauth_setting('GOOGLE_CLIENT_ID', ''));
        $clientSecret = trim((string)login_oauth_setting('GOOGLE_CLIENT_SECRET', ''));
        $redirectUri = login_google_redirect_uri();

        if ($clientId === '' || $clientSecret === '') {
            login_redirect_error('google_not_configured', 'Login Google belum dikonfigurasi. Isi GOOGLE_CLIENT_ID dan GOOGLE_CLIENT_SECRET di .env.');
        }

        $tokenPayload = http_build_query([
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
        ], '', '&', PHP_QUERY_RFC3986);

        [$tokenBody, $tokenHttpCode, $tokenError] = login_http_json_request(
            'https://oauth2.googleapis.com/token',
            'POST',
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            $tokenPayload
        );

        if ($tokenBody === null || $tokenHttpCode < 200 || $tokenHttpCode >= 300) {
            login_redirect_error('google_token_error', 'Gagal memverifikasi Login Google. Coba lagi.');
        }

        $tokenData = json_decode($tokenBody, true);
        if (!is_array($tokenData) || empty($tokenData['access_token'])) {
            login_redirect_error('google_token_invalid', 'Respons Login Google tidak valid.');
        }

        [$userBody, $userHttpCode, $userError] = login_http_json_request(
            'https://openidconnect.googleapis.com/v1/userinfo',
            'GET',
            ['Authorization' => 'Bearer ' . $tokenData['access_token']]
        );

        if ($userBody === null || $userHttpCode < 200 || $userHttpCode >= 300) {
            login_redirect_error('google_userinfo_error', 'Gagal mengambil data akun Google. Coba lagi.');
        }

        $userData = json_decode($userBody, true);
        $googleEmail = trim((string)($userData['email'] ?? ''));
        $emailVerified = !empty($userData['email_verified']);

        if ($googleEmail === '' || !$emailVerified) {
            login_redirect_error('google_email_invalid', 'Akun Google harus memiliki email yang terverifikasi.');
        }

        $username = login_google_resolve_user($conn, $googleEmail, $userData['name'] ?? 'Komik Lokal');
        if ($username !== '') {
            $_SESSION['login_attempts'] = 0;
            $_SESSION['username'] = $username;
            unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_state_time']);
            session_regenerate_id(true);
            header('Location: ../dashboard/dashboard.php');
            exit();
        }

        $otpCode = (string) random_int(100000, 999999);
        $_SESSION['pending_google_login'] = [
            'email' => $googleEmail,
            'name' => $userData['name'] ?? 'Komik Lokal',
            'otp_code' => $otpCode,
            'otp_expires_at' => time() + 10,
            'otp_attempts' => 0,
            'needs_account' => true,
        ];

        unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_state_time']);
        login_redirect_otp('Email Google Anda belum terdaftar. Masukkan kode OTP untuk melanjutkan. Kode OTP Anda: ' . $otpCode . '.');
    }
}

$action = $_GET['action'] ?? ($_POST['action'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'google_start') {
    login_google_start($conn);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'google_callback') {
    login_google_callback($conn);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'google_verify_test_otp') {
    login_google_test_verify($conn);
}

if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['login_attempts_time'] = time();
}

if (time() - $_SESSION['login_attempts_time'] > 900) {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['login_attempts_time'] = time();
}
if ($_SESSION['login_attempts'] >= 5) {
    $_SESSION['login_error'] = 'rate_limit';
    $_SESSION['login_error_message'] = 'Terlalu banyak percobaan login gagal. Tunggu 15 menit dan coba lagi.';
    header("Location: login.php");
    exit();
}

if (
    !isset($_POST['csrf_token']) ||
    !isset($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    $_SESSION['login_error'] = 'csrf_error';
    $_SESSION['login_error_message'] = 'Permintaan tidak valid. Silakan refresh halaman dan coba lagi.';
    header("Location: login.php");
    exit();
}

unset($_SESSION['csrf_token']);

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
if (empty($username) || empty($password)) {
    $_SESSION['login_error'] = 'empty_fields';
    $_SESSION['login_error_message'] = 'Username dan password tidak boleh kosong.';
    header("Location: login.php");
    exit();
}

$redirect = '../dashboard/dashboard.php';

$sql = "SELECT user_nama, user_password FROM user WHERE user_nama = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    if (isset($_SESSION['reset_passwords'][$username])) {
        $old_password_hash = $_SESSION['reset_passwords'][$username];
        if (password_verify($password, $old_password_hash)) {
            $_SESSION['login_attempts']++;
            $_SESSION['login_error'] = 'password_reset';
            $_SESSION['login_error_message'] = 'Password Anda telah direset sebelumnya. Silakan gunakan password baru Anda.';
            header("Location: login.php");
            exit();
        }
    }
    if (password_verify($password, $row['user_password'])) {
        $_SESSION['login_attempts'] = 0;
        $_SESSION['username'] = $username;
        if (isset($_SESSION['reset_passwords'][$username])) {
            unset($_SESSION['reset_passwords'][$username]);
        }
        session_regenerate_id(true);
        header("Location: " . $redirect);
        exit();
    } else {
        $_SESSION['login_attempts']++;
        $_SESSION['login_error'] = 'password_wrong';
        $_SESSION['login_error_message'] = 'Password anda salah coba masukan kembali password yang benar';
        header("Location: login.php");
        exit();
    }
} else {
    $emailCheckSql = "SELECT user_email FROM user WHERE user_email = ?";
    $emailStmt = $conn->prepare($emailCheckSql);
    $emailStmt->bind_param("s", $username);
    $emailStmt->execute();
    $emailResult = $emailStmt->get_result();
    if ($emailResult->num_rows > 0) {
        $_SESSION['login_attempts']++;
        $_SESSION['login_error'] = 'username_not_found';
        $_SESSION['login_error_message'] = 'Username tidak ditemukan. Silakan coba lagi.';
    } else {
        $_SESSION['login_attempts']++;
        $_SESSION['login_error'] = 'not_registered';
        $_SESSION['login_error_message'] = 'Username tidak ditemukan. Silakan daftar terlebih dahulu.';
    }
    $emailStmt->close();
    header("Location: login.php");
    exit();
}

$stmt->close();
$conn->close();
?>
