<?php
$host = "localhost";
$username = "komiklokal_user";
$password = getenv("DB_PASSWORD") ?: ((@parse_ini_file(__DIR__ . "/../.env")["DB_PASSWORD"] ?? (@parse_ini_file(__DIR__ . "/.env")["DB_PASSWORD"] ?? "")));
$dbname = "komiklokal";

$conn = new mysqli($host, $username, $password, $dbname);

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    die("Terjadi kesalahan sistem. Silakan coba lagi nanti.");
}
if (!defined('ALLOW_GUEST_ACCESS')) {
    define('ALLOW_GUEST_ACCESS', false);
}
if (!function_exists('auth_bootstrap')) {
    function auth_bootstrap()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'httponly' => true,
                'samesite' => 'Strict',
                'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
            ]);
            @session_start();
        }
        if (defined('ALLOW_GUEST_ACCESS') && ALLOW_GUEST_ACCESS) {
            if (!isset($_SESSION['username']) || $_SESSION['username'] === '') {
                $_SESSION['username'] = 'Guest';
                $_SESSION['is_guest'] = true;
            }
        }
    }
}
if (!function_exists('is_guest')) {
    function is_guest()
    {
        return !empty($_SESSION['is_guest']);
    }
}
auth_bootstrap();
?>
