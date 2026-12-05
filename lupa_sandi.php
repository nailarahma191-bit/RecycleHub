<?php
// Atur ulang kata sandi tanpa email: verifikasi email akun + nomor telepon terdaftar.
define('RH_ROLE', 'kurir');
require_once __DIR__ . '/session_boot.php';
rh_session_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Lupa Kata Sandi Kurir — ReCycleHub</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="auth.css">
</head>
<body>
<div class="login-card">
    <div class="brand"><img src="img/logo.png" alt="ReCycleHub"><span class="role-pill">Kurir</span></div>
    <h2>Lupa Kata Sandi</h2>
    <p class="subtitle">Tidak ada email yang dikirim. Isi email akun dan nomor telepon yang terdaftar, lalu buat kata sandi baru.</p>
    <p id="msg" class="auth-alert" style="display:none"></p>
    <form id="f">
        <div class="field"><label>Email Kurir</label><input type="email" id="email" autocomplete="username" required></div>
        <div class="field"><label>Nomor Telepon Terdaftar</label><input type="tel" id="phone" inputmode="tel" placeholder="Contoh: 081234567890" required></div>
        <div class="field"><label>Kata Sandi Baru</label><input type="password" id="pw" minlength="6" autocomplete="new-password" required></div>
        <div class="field"><label>Ulangi Kata Sandi Baru</label><input type="password" id="pw2" minlength="6" autocomplete="new-password" required></div>
        <button type="submit" id="btn">Atur Ulang Kata Sandi</button>
    </form>
    <a class="back" href="kurir_login.php">Kembali ke Login Kurir</a>
</div>
<script>
const msg = document.getElementById('msg');
function show(t, ok) { msg.textContent = t; msg.style.display = 'block'; msg.style.color = ok ? '#14744f' : '#b3382f'; }
document.getElementById('f').addEventListener('submit', async e => {
  e.preventDefault();
  const g = id => document.getElementById(id).value;
  if (g('pw') !== g('pw2')) { show('Konfirmasi kata sandi baru tidak sama.', false); return; }
  const btn = document.getElementById('btn'); btn.disabled = true;
  try {
    const r = await fetch('api.php?role=kurir&action=password_reset', { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: g('email').trim(), phone: g('phone').trim(), password: g('pw'), confirm: g('pw2') }) });
    const j = await r.json();
    if (!j.ok) { show(j.error || 'Gagal mengatur ulang kata sandi.', false); return; }
    e.target.reset(); show('Kata sandi berhasil diubah. Silakan masuk kembali.', true);
    setTimeout(() => location.href = 'kurir_login.php', 1800);
  } catch (err) { show('Tidak bisa terhubung ke server.', false); }
  finally { btn.disabled = false; }
});
</script>
</body>
</html>
