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
?>
