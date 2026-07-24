<?php
$host = "localhost";
$username = "komiklokal_user";

if (!defined('DB_PASSWORD')) {
    $envData = @parse_ini_file(__DIR__ . "/../.env") 
            ?: @parse_ini_file(__DIR__ . "/.env") 
            ?: [];
    define('DB_PASSWORD', getenv("DB_PASSWORD") ?: ($envData['DB_PASSWORD'] ?? ''));
}
$password = DB_PASSWORD;
$dbname = "komiklokal"; 

$conn = new mysqli($host, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

if (!defined('ALLOW_GUEST_ACCESS')) {
    define('ALLOW_GUEST_ACCESS', false);
}

if (!function_exists('auth_bootstrap')) {
    function auth_bootstrap()
    {
        if (session_status() === PHP_SESSION_NONE) {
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
