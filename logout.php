<?php
session_start();

// Hapus semua data session
$_SESSION = [];

// Hapus session cookie dari browser (bukan hanya dari server)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

session_destroy();
header("Location: login/login.php");
exit();
?>
