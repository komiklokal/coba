<?php
include "config.php";

if (!function_exists('register_redirect')) {
  function register_redirect($status, $title, $message, $extra = [])
  {
    $params = array_merge([
      'status' => $status,
      'title' => $title,
      'message' => $message,
    ], $extra);

    header('Location: register.php?' . http_build_query($params));
    exit;
  }
}

if (!function_exists('register_get_setting')) {
  function register_get_setting($key, $default = '')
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

if (!function_exists('register_is_test_mode')) {
  function register_is_test_mode()
  {
    return strtolower(trim((string)register_get_setting('REGISTER_OTP_MODE', 'test'))) === 'test';
  }
}

if (!function_exists('register_otp_prompt_message')) {
  function register_otp_prompt_message($otp)
  {
    if (register_is_test_mode()) {
      return 'Mode testing aktif. Kode OTP Anda: ' . $otp . '. Masukkan kode ini dalam 10 detik.';
    }

    return 'Masukkan kode OTP yang dikirim ke email Anda. Kode berlaku selama 10 detik.';
  }
}

if (!function_exists('register_send_otp_email')) {
  function register_send_otp_email($email, $username, $otp)
  {
    if (!register_is_test_mode()) {
      $_SESSION['register_mail_error'] = 'Mode OTP non-test sudah dinonaktifkan sementara. Aktifkan REGISTER_OTP_MODE=test untuk testing.';
      return false;
    }

    return true;
  }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header('Location: register.php');
  exit;
}

$action = $_POST['action'] ?? 'register';

if ($action === 'resend_otp') {
  $pendingRegistration = $_SESSION['pending_registration'] ?? null;
  if (empty($pendingRegistration) || empty($pendingRegistration['username']) || empty($pendingRegistration['email'])) {
    register_redirect('error', 'Gagal', 'Sesi OTP tidak ditemukan. Silakan daftar ulang.');
  }

  $otpCode = (string) random_int(100000, 999999);
  $_SESSION['pending_registration']['otp_code'] = $otpCode;
  $_SESSION['pending_registration']['otp_expires_at'] = time() + 10;
  $_SESSION['pending_registration']['otp_attempts'] = 0;
  $_SESSION['pending_registration']['otp_sent_at'] = time();

  if (!register_send_otp_email($pendingRegistration['email'], $pendingRegistration['username'], $otpCode)) {
    $mailError = $_SESSION['register_mail_error'] ?? 'Kode OTP gagal dikirim. Periksa konfigurasi Gmail SMTP.';
    unset($_SESSION['register_mail_error']);
    register_redirect('error', 'Gagal', $mailError);
  }

  register_redirect('otp', 'Kode OTP Terkirim', register_otp_prompt_message($otpCode));
}

if ($action === 'verify_otp') {
  $pendingRegistration = $_SESSION['pending_registration'] ?? null;
  if (empty($pendingRegistration) || empty($pendingRegistration['otp_code'])) {
    register_redirect('error', 'Gagal', 'Sesi OTP tidak ditemukan. Silakan daftar ulang.');
  }

  $otpInput = preg_replace('/\D+/', '', (string)($_POST['otp_code'] ?? ''));
  if ($otpInput === '') {
    register_redirect('otp', 'Kode OTP Tidak Valid', 'Masukkan kode OTP 6 digit yang dikirim ke email Anda.');
  }

  if (time() > (int)($pendingRegistration['otp_expires_at'] ?? 0)) {
    register_redirect('otp', 'Kode OTP Kedaluwarsa', 'Kode OTP sudah kedaluwarsa. Silakan kirim ulang kode OTP.');
  }

  $_SESSION['pending_registration']['otp_attempts'] = (int)($_SESSION['pending_registration']['otp_attempts'] ?? 0) + 1;
  if ($_SESSION['pending_registration']['otp_attempts'] > 5) {
    register_redirect('otp', 'Terlalu Banyak Percobaan', 'Silakan kirim ulang kode OTP untuk mencoba lagi.');
  }

  if ($otpInput !== (string)$pendingRegistration['otp_code']) {
    register_redirect('otp', 'Kode OTP Salah', 'Kode OTP yang Anda masukkan salah. Coba lagi.');
  }

  $username = trim((string)($pendingRegistration['username'] ?? ''));
  $email = trim((string)($pendingRegistration['email'] ?? ''));
  $password = (string)($pendingRegistration['password'] ?? '');

  if ($username === '' || $email === '' || $password === '') {
    register_redirect('error', 'Gagal', 'Data pendaftaran tidak lengkap. Silakan daftar ulang.');
  }

  $checkEmailQuery = "SELECT user_email FROM user WHERE user_email = ?";
  $emailStmt = mysqli_prepare($conn, $checkEmailQuery);
  mysqli_stmt_bind_param($emailStmt, "s", $email);
  mysqli_stmt_execute($emailStmt);
  $resultEmail = mysqli_stmt_get_result($emailStmt);
  if (mysqli_num_rows($resultEmail) > 0) {
    register_redirect('error', 'Gagal', 'Email sudah digunakan. Gunakan email lain.');
  }

  $checkUsernameQuery = "SELECT user_nama FROM user WHERE user_nama = ?";
  $usernameStmt = mysqli_prepare($conn, $checkUsernameQuery);
  mysqli_stmt_bind_param($usernameStmt, "s", $username);
  mysqli_stmt_execute($usernameStmt);
  $resultUsername = mysqli_stmt_get_result($usernameStmt);
  if (mysqli_num_rows($resultUsername) > 0) {
    register_redirect('error', 'Gagal', 'Username sudah digunakan. Gunakan username lain.');
  }

  $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
  $sql = "INSERT INTO user (user_nama, user_email, user_password) VALUES (?, ?, ?)";
  $stmt = mysqli_prepare($conn, $sql);
  mysqli_stmt_bind_param($stmt, "sss", $username, $email, $hashedPassword);

  if (mysqli_stmt_execute($stmt)) {
    unset($_SESSION['pending_registration']);
    header('Location: ../login/login.php');
    exit;
  }

  register_redirect('error', 'Gagal', 'Terjadi kesalahan. Coba lagi.');
}

$username = trim((string)($_POST['username'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$password = (string)($_POST['password'] ?? '');
$pass2 = (string)($_POST['password2'] ?? '');

if ($username === '' || $email === '' || $password === '' || $pass2 === '') {
  register_redirect('error', 'Gagal', 'Semua data registrasi harus diisi.');
}

$checkEmailQuery = "SELECT user_email FROM user WHERE user_email = ?";
$emailStmt = mysqli_prepare($conn, $checkEmailQuery);
mysqli_stmt_bind_param($emailStmt, "s", $email);
mysqli_stmt_execute($emailStmt);
$resultEmail = mysqli_stmt_get_result($emailStmt);
if (mysqli_num_rows($resultEmail) > 0) {
  register_redirect('error', 'Gagal', 'Email sudah digunakan. Gunakan email lain.');
}

$checkUsernameQuery = "SELECT user_nama FROM user WHERE user_nama = ?";
$usernameStmt = mysqli_prepare($conn, $checkUsernameQuery);
mysqli_stmt_bind_param($usernameStmt, "s", $username);
mysqli_stmt_execute($usernameStmt);
$resultUsername = mysqli_stmt_get_result($usernameStmt);
if (mysqli_num_rows($resultUsername) > 0) {
  register_redirect('error', 'Gagal', 'Username sudah digunakan. Gunakan username lain.');
}

if ($password !== $pass2) {
  register_redirect('error', 'Gagal', 'Password dan Konfirmasi Password tidak sama.');
}

$otpCode = (string) random_int(100000, 999999);
$_SESSION['pending_registration'] = [
  'username' => $username,
  'email' => $email,
  'password' => $password,
  'otp_code' => $otpCode,
  'otp_expires_at' => time() + 10,
  'otp_sent_at' => time(),
  'otp_attempts' => 0,
];

if (!register_send_otp_email($email, $username, $otpCode)) {
  unset($_SESSION['pending_registration']);
  $mailError = $_SESSION['register_mail_error'] ?? 'Kode OTP gagal dikirim. Periksa konfigurasi Gmail SMTP.';
  unset($_SESSION['register_mail_error']);
  register_redirect('error', 'Gagal', $mailError);
}

  register_redirect('otp', 'Kode OTP Terkirim', register_otp_prompt_message($otpCode));
