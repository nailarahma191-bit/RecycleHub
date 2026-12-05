<?php
require_once __DIR__ . '/session_boot.php';
rh_session_start('user');
require_once 'koneksi.php';
require_once __DIR__ . '/flash.php';

// Kembali ke form daftar dengan peringatan di halaman (bukan alert browser); isian tidak hilang.
function kembali($pesan) {
    flash_set('warning', 'Pendaftaran belum berhasil', $pesan, [
        'scope' => 'register',
        'name'  => trim($_POST['name'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
    ]);
    header('Location: re_user.php?page=register');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: re_user.php");
    exit();
}

$name     = trim($_POST['name'] ?? '');
$email    = strtolower(trim($_POST['email'] ?? ''));
$phone    = trim($_POST['phone'] ?? '');
$password = $_POST['password'] ?? '';

if ($name === '' || $email === '' || $phone === '' || $password === '') {
    kembali('Semua kolom wajib diisi!');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    kembali('Format email tidak valid!');
}
if (!preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) {
    kembali('Nomor telepon tidak valid!');
}
if (strlen($password) < 6) {
    kembali('Kata sandi minimal 6 karakter!');
}

// Cek email sudah terdaftar atau belum
$cek = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ?");
mysqli_stmt_bind_param($cek, "s", $email);
mysqli_stmt_execute($cek);
mysqli_stmt_store_result($cek);
if (mysqli_stmt_num_rows($cek) > 0) {
    mysqli_stmt_close($cek);
    kembali('Email sudah terdaftar. Silakan masuk.');
}
mysqli_stmt_close($cek);

// Simpan akun baru (role selalu 'user'; password di-hash)
$hash = password_hash($password, PASSWORD_DEFAULT);
$role = 'user';
$stmt = mysqli_prepare($conn,
    "INSERT INTO users (name, email, phone, pass, role) VALUES (?, ?, ?, ?, ?)");
mysqli_stmt_bind_param($stmt, "sssss", $name, $email, $phone, $hash, $role);

if (!mysqli_stmt_execute($stmt)) {
    kembali('Pendaftaran gagal, coba lagi.');
}
mysqli_stmt_close($stmt);

// Langsung login otomatis, lalu ke dashboard user
session_regenerate_id(true);
$_SESSION['email'] = $email;
$_SESSION['name']  = $name;
$_SESSION['role']  = $role;

header("Location: re_user.php");
exit();
?>