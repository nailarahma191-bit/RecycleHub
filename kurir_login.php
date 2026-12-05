<?php
define('RH_ROLE', 'kurir');
require_once __DIR__ . '/session_boot.php';
rh_session_start();
require_once __DIR__ . '/flash.php';
$flash = flash_take();
$oldEmail = htmlspecialchars((string)($flash['old']['email'] ?? ''), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login Kurir — ReCycleHub</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="auth.css">
</head>
<body>
<div class="login-card">
    <div class="brand">
        <img src="img/logo.png" alt="ReCycleHub">
        <span class="role-pill">Kurir</span>
    </div>

    <h2>Login Kurir</h2>
    <p class="subtitle">Silakan masuk menggunakan akun kurir.</p>

    <?= flash_alert_html($flash) ?>

    <form action="login_proses.php" method="POST">
        <input type="hidden" name="login_type" value="kurir">

        <div class="field">
            <label>Email Kurir</label>
            <input type="email" name="email" value="<?= $oldEmail ?>" autocomplete="username"
                   placeholder="Masukkan email kurir" required <?= $oldEmail === '' ? 'autofocus' : '' ?>>
        </div>

        <div class="field">
            <label>Kata Sandi</label>
            <input type="password" name="password" autocomplete="current-password"
                   placeholder="Masukkan kata sandi" required <?= $oldEmail !== '' ? 'autofocus' : '' ?>>
        </div>

        <button type="submit">Masuk sebagai Kurir</button>
    </form>

    <a class="back" href="lupa_sandi.php">Lupa kata sandi?</a>
    <a class="back" href="daftar_kurir.php">Belum punya akun kurir? Daftar di sini</a>
    <a class="back" href="re_user.php?page=login">
        Kembali ke Login User
    </a>
</div>
</body>
</html>
