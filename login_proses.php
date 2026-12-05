<?php
require_once __DIR__ . '/session_boot.php';
$__lt = $_POST['login_type'] ?? 'user';
rh_session_start(in_array($__lt, ['admin', 'kurir'], true) ? $__lt : 'user');
require_once 'koneksi.php';
require_once __DIR__ . '/flash.php';

// Halaman login asal -> ke sanalah pengguna dikembalikan bila login gagal.
$loginPages = [
    'admin' => 'admin_login.php',
    'kurir' => 'kurir_login.php',
    'user'  => 're_user.php?page=login',
];
$loginType = $_POST['login_type'] ?? 'user';
if (!isset($loginPages[$loginType])) $loginType = 'user';
$backUrl = $loginPages[$loginType];

// Kembali ke halaman login dengan peringatan yang tampil di halaman (bukan alert browser).
function login_gagal(string $type, string $title, string $message, string $url, string $email = ''): void {
    flash_set($type, $title, $message, ['scope' => 'login', 'email' => $email]);
    header('Location: ' . $url);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $backUrl);
    exit();
}

$email    = trim($_POST['email'] ?? '');
$password = trim($_POST['password'] ?? '');

if ($email === '' || $password === '') {
    login_gagal('warning', 'Data belum lengkap', 'Email dan kata sandi wajib diisi.', $backUrl, $email);
}

$stmt = mysqli_prepare($conn, 'SELECT * FROM users WHERE email = ?');
if (!$stmt) {
    login_gagal('error', 'Sistem sedang bermasalah', 'Data akun belum dapat diperiksa. Silakan coba lagi sebentar lagi.', $backUrl, $email);
}

mysqli_stmt_bind_param($stmt, 's', $email);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$user) {
    login_gagal('error', 'Akun tidak ditemukan', 'Email ' . $email . ' belum terdaftar. Periksa kembali penulisan email atau daftar akun baru.', $backUrl, $email);
}

if (!(password_verify($password, $user['pass']) || $password === $user['pass'])) {
    login_gagal('error', 'Kata sandi salah', 'Kata sandi yang kamu masukkan tidak sesuai. Silakan coba lagi.', $backUrl, $email);
}

// Halaman login Admin hanya untuk admin, halaman login Kurir hanya untuk kurir.
if ($loginType === 'admin' && $user['role'] !== 'admin') {
    login_gagal('error', 'Bukan akun administrator', 'Akun ini tidak memiliki akses admin. Gunakan halaman login yang sesuai dengan akunmu.', $backUrl, $email);
}
if ($loginType === 'kurir' && $user['role'] !== 'kurir') {
    login_gagal('error', 'Bukan akun kurir', 'Akun ini bukan akun kurir. Gunakan halaman login yang sesuai dengan akunmu.', $backUrl, $email);
}

// Status akun kurir (diblokir / dinonaktifkan).
$courierStatus = null;
if ($user['role'] === 'kurir') {
    $cs = mysqli_prepare($conn, 'SELECT status FROM couriers WHERE user_id = ?');
    mysqli_stmt_bind_param($cs, 'i', $user['id']);
    mysqli_stmt_execute($cs);
    $crow = mysqli_fetch_assoc(mysqli_stmt_get_result($cs));
    mysqli_stmt_close($cs);
    $courierStatus = $crow['status'] ?? null;

    if ($courierStatus === 'Diblokir') {
        login_gagal('error', 'Akun kurir diblokir', 'Akun diblokir permanen karena pelanggaran. Identitas ini tidak dapat digunakan untuk mendaftar kembali.', $loginPages['kurir'], $email);
    }
}

if (($user['status'] ?? 'Aktif') !== 'Aktif') {
    login_gagal('warning', 'Akun dinonaktifkan', 'Akunmu sedang dinonaktifkan. Hubungi admin untuk mengaktifkannya kembali.', $backUrl, $email);
}

if ($user['role'] === 'kurir' && $courierStatus !== null && $courierStatus !== 'Aktif') {
    login_gagal('warning', 'Akun kurir dinonaktifkan', 'Akun kurirmu sedang dinonaktifkan. Hubungi admin untuk mengaktifkannya kembali.', $backUrl, $email);
}

rh_session_switch($user['role']); // simpan di sesi sesuai peran akun
session_regenerate_id(true);
$_SESSION['email'] = $user['email'];
$_SESSION['name']  = $user['name'];
$_SESSION['role']  = $user['role'];

if ($user['role'] === 'admin') {
    header('Location: re_admin.php');
} elseif ($user['role'] === 'kurir') {
    header('Location: re_kurir.php');
} else {
    header('Location: re_user.php');
}
exit();
