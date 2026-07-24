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
            @session_start();
        }

        if (!function_exists('rotate_session_id_if_needed')) {
            function rotate_session_id_if_needed($intervalSeconds = 300)
            {
                $now = time();
                if (!isset($_SESSION['__session_rotated_at'])) {
                    session_regenerate_id(true);
                    $_SESSION['__session_rotated_at'] = $now;
                    return;
                }
                if (($now - (int)$_SESSION['__session_rotated_at']) >= (int)$intervalSeconds) {
                    session_regenerate_id(true);
                    $_SESSION['__session_rotated_at'] = $now;
                }
            }
        }

        rotate_session_id_if_needed();

        if (defined('ALLOW_GUEST_ACCESS') && ALLOW_GUEST_ACCESS) {
            if (!isset($_SESSION['username']) || $_SESSION['username'] === '') {
                $_SESSION['username'] = 'Guest';
                $_SESSION['is_guest'] = true;
            }
        }
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token()
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (empty($_SESSION['__csrf_token'])) {
            $_SESSION['__csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['__csrf_token'];
    }
}

if (!function_exists('verify_csrf_token')) {
    function verify_csrf_token($token)
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $sessionToken = $_SESSION['__csrf_token'] ?? '';
        if (!is_string($token) || $token === '' || !is_string($sessionToken) || $sessionToken === '') {
            return false;
        }
        return hash_equals($sessionToken, $token);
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
