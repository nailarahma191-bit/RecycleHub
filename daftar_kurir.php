<?php
define('RH_ROLE', 'kurir');
require_once __DIR__ . '/session_boot.php';
rh_session_start();
if (($_SESSION['role'] ?? '') === 'kurir') { header('Location: re_kurir.php'); exit; }

require_once __DIR__ . '/lib.php';

$statusResult = null;
$statusError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'check_status') {
    $statusEmail = strtolower(trim($_POST['status_email'] ?? ''));
    $statusPassword = $_POST['status_password'] ?? '';

    if (!filter_var($statusEmail, FILTER_VALIDATE_EMAIL) || $statusPassword === '') {
        $statusError = 'Masukkan email dan kata sandi yang benar.';
    } else {
        try {
            $application = db_one(
                $conn,
                'SELECT name, email, pass_hash, status, rejection_reason FROM courier_applications WHERE email = ? LIMIT 1',
                's',
                [$statusEmail]
            );

            if (!$application || !password_verify($statusPassword, $application['pass_hash'] ?? '')) {
                $statusError = 'Email atau kata sandi tidak cocok dengan data pendaftaran.';
            } else {
                $statusResult = $application;
            }
        } catch (Throwable $e) {
            $statusError = 'Status pendaftaran belum dapat diperiksa. Silakan coba lagi.';
        }
    }
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pendaftaran Kurir — ReCycleHub</title><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"><style>
*{box-sizing:border-box}body{margin:0;padding:24px;background:#f1f6f2;color:#0e3b2e;font:14px 'Plus Jakarta Sans',sans-serif}.card{max-width:650px;margin:20px auto;background:#fff;border:1px solid #d8e5dc;border-radius:22px;padding:30px;box-shadow:0 12px 35px #0e3b2e0c}.brand{text-align:center;margin-bottom:20px}.brand img{width:155px;max-height:65px;object-fit:contain}h1{font-size:24px;text-align:center;margin:0 0 8px}.sub{text-align:center;color:#718078;margin:0 0 24px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.field{display:grid;gap:7px;margin-bottom:14px}.full{grid-column:1/-1}label{font-weight:700;font-size:12px}input,textarea{width:100%;padding:12px;border:1.5px solid #d8e5dc;border-radius:11px;font:inherit}input:focus,textarea:focus{outline:none;border-color:#159568;box-shadow:0 0 0 3px #15956818}small{color:#718078;line-height:1.5}
.modal-overlay{position:fixed;inset:0;z-index:9999;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(16,45,36,.58);backdrop-filter:blur(7px);-webkit-backdrop-filter:blur(7px)}
.modal-overlay.show{display:flex}.alert-modal{position:relative;width:min(100%,420px);overflow:hidden;background:#fff;border:1px solid #e2eee6;border-radius:25px;padding:30px 28px 26px;text-align:center;box-shadow:0 22px 65px #062c1f35;animation:modalIn .2s ease-out}
.alert-modal:before{content:"";position:absolute;left:0;right:0;top:0;height:6px;background:#9fe2bb}
.alert-icon{width:72px;height:72px;display:grid;place-items:center;margin:4px auto 18px;border-radius:22px;background:#fff1d5;border:1px solid #f2e3b9;font-size:34px}
.alert-modal h2{margin:0 0 9px;color:#123f30;font-size:21px;font-weight:800}
.alert-modal p{margin:0;color:#718078;font-size:13px;line-height:1.7}
.alert-list{margin:15px 0 20px;padding:12px 15px;text-align:left;background:#f1f8f3;border:1px solid #e0eee4;border-radius:12px;color:#315b47;font-size:12px;line-height:1.8}
.alert-modal button{max-width:190px;margin:0 auto;background:#11845e;box-shadow:0 8px 18px #11845e25}
@keyframes modalIn{from{opacity:0;transform:translateY(10px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
body.modal-open{overflow:hidden}
@media(max-width:560px){.alert-modal{padding:27px 20px 22px}}.hint{background:#eff8f2;padding:13px;border-radius:11px;color:#37664f;margin-bottom:16px;font-size:12px;line-height:1.6}button{width:100%;border:0;background:#0e3b2e;color:#fff;padding:14px;border-radius:11px;font-weight:800;cursor:pointer}.back{display:block;text-align:center;margin-top:16px;color:#12845c;text-decoration:none}@media(max-width:560px){.grid{grid-template-columns:1fr}.full{grid-column:auto}.card{padding:22px}}

.status-panel{max-width:650px;margin:0 auto 20px;background:#fff;border:1px solid #d8e5dc;border-radius:22px;padding:25px 30px;box-shadow:0 12px 35px #0e3b2e0c}
.status-panel h2{margin:0 0 7px;font-size:19px;text-align:center}
.status-panel .status-desc{text-align:center;color:#718078;margin:0 0 18px;line-height:1.6}
.status-form{display:grid;grid-template-columns:1fr 1fr auto;gap:10px;align-items:end}
.status-form .field{margin:0}
.status-form button{white-space:nowrap;padding:12px 16px}
.status-result{margin-top:18px;padding:17px;border-radius:15px;border:1px solid #dce9df;background:#f5faf6}
.status-result.pending{background:#fff9e9;border-color:#f1dfae}
.status-result.approved{background:#effaf3;border-color:#ccebd7}
.status-result.rejected,.status-result.blocked{background:#fff2f1;border-color:#f3ceca}
.status-heading{display:flex;align-items:center;gap:12px;margin-bottom:8px}
.status-symbol{width:42px;height:42px;flex:0 0 42px;display:grid;place-items:center;border-radius:13px;background:#fff;font-size:23px;font-weight:800}
.pending .status-symbol{color:#a56b00}.approved .status-symbol{color:#11845e}.rejected .status-symbol,.blocked .status-symbol{color:#d93636}
.status-heading strong{display:block;font-size:16px}
.status-heading small{display:block;margin-top:3px}
.status-result p{margin:8px 0 0;line-height:1.65;color:#456253}
.status-error{margin-top:14px;padding:12px 14px;border-radius:11px;background:#fff2f1;color:#b52f2f;border:1px solid #f3ceca;line-height:1.5}
.status-note{font-size:11px;color:#7a8980;margin-top:12px;line-height:1.5}
@media(max-width:560px){.status-panel{padding:22px}.status-form{grid-template-columns:1fr}.status-form button{width:100%}}
</style></head><body><main class="card"><div class="brand"><img src="img/logo.png" alt="ReCycleHub"></div><h1>Pendaftaran Kurir</h1><p class="sub">Lengkapi data diri dan dokumen untuk diperiksa admin.</p><div class="hint"><b>Informasi:</b> Akun belum dapat digunakan setelah formulir dikirim. Admin akan memeriksa data dan dokumen KTP serta KK terlebih dahulu. Kamu akan dapat login setelah pendaftaran disetujui.</div><form id="registrationForm" action="daftar_kurir_proses.php" method="post" enctype="multipart/form-data" novalidate><div class="grid"><div class="field full"><label>Nama lengkap sesuai KTP</label><input name="name" maxlength="100" required></div><div class="field"><label>Email aktif</label><input type="email" name="email" maxlength="120" autocomplete="off" required></div><div class="field"><label>Nomor HP</label><input name="phone" maxlength="20" required></div><div class="field full"><label>NIK (16 digit)</label><input name="nik" inputmode="numeric" pattern="[0-9]{16}" maxlength="16" required></div><div class="field full"><label>Alamat lengkap</label><textarea name="address" rows="2" maxlength="255" required></textarea></div><div class="field full"><label>Rekening untuk menerima ongkos penjemputan</label><small>Pelanggan membayar ongkos langsung ke nomor ini, jadi bank <b>dan</b> e-wallet wajib diisi dengan benar.</small></div><div class="field"><label>Nama bank (BCA, BRI, Mandiri, ...)</label><input name="bank_provider" maxlength="50" required></div><div class="field"><label>Nomor rekening bank</label><input name="bank_number" inputmode="numeric" maxlength="30" required></div><div class="field full"><label>Nama pemilik rekening bank</label><input name="bank_holder" maxlength="100" required></div><div class="field"><label>Nama e-wallet (DANA, OVO, GoPay, ...)</label><input name="ew_provider" maxlength="50" required></div><div class="field"><label>Nomor e-wallet</label><input name="ew_number" inputmode="numeric" maxlength="30" required></div><div class="field full"><label>Nama pemilik e-wallet</label><input name="ew_holder" maxlength="100" required></div><div class="field"><label>Kata sandi (min. 8 karakter)</label><input type="password" name="password" minlength="8" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')" required></div><div class="field"><label>Ulangi kata sandi</label><input type="password" name="password2" minlength="8" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')" required></div><div class="field"><label>Foto KTP</label><input type="file" name="ktp" accept="image/jpeg,image/png,image/webp" required><small>JPG, PNG, WEBP · Maksimal 5 MB</small></div><div class="field"><label>Foto Kartu Keluarga (KK)</label><input type="file" name="kk" accept="image/jpeg,image/png,image/webp" required><small>JPG, PNG, WEBP · Maksimal 5 MB</small></div></div><button type="submit">Kirim Pendaftaran</button></form><a class="back" href="kurir_login.php">Kembali ke Login Kurir</a></main>
<section class="status-panel" id="cek-status">
  <h2>Cek Status Pendaftaran</h2>
  <p class="status-desc">Sudah mengirim formulir? Masukkan email dan kata sandi yang digunakan saat mendaftar untuk melihat hasil pemeriksaan Admin.</p>
  <form class="status-form" method="post" action="daftar_kurir.php#cek-status" autocomplete="off">
    <input type="hidden" name="action" value="check_status">
    <div class="field">
      <label for="status_email">Email pendaftaran</label>
      <input id="status_email" type="email" name="status_email" maxlength="120" autocomplete="off" required value="<?= htmlspecialchars($_POST['status_email'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    </div>
    <div class="field">
      <label for="status_password">Kata sandi</label>
      <input id="status_password" type="password" name="status_password" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')" required>
    </div>
    <button type="submit">Cek Status</button>
  </form>
  <?php if ($statusError !== ''): ?>
    <div class="status-error"><?= htmlspecialchars($statusError, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>
  <?php if ($statusResult): ?>
    <?php
      $currentStatus = trim((string)($statusResult['status'] ?? 'Menunggu Verifikasi'));
      $isApproved = in_array($currentStatus, ['Disetujui', 'Disetujui Admin', 'Aktif'], true);
      $isRejected = in_array($currentStatus, ['Ditolak', 'Ditolak Admin'], true);
      $isBlocked = in_array($currentStatus, ['Diblokir', 'Diblokir Permanen', 'Diblokir Admin'], true);
      $statusClass = $isApproved ? 'approved' : (($isRejected) ? 'rejected' : (($isBlocked) ? 'blocked' : 'pending'));
      $statusIcon = $isApproved ? '✓' : (($isRejected || $isBlocked) ? '✕' : '◷');
      $statusTitle = $isApproved ? 'Pendaftaran Disetujui' : (($isRejected) ? 'Pendaftaran Ditolak' : (($isBlocked) ? 'Akun Diblokir' : $currentStatus));
      $statusDescription = $isApproved
        ? 'Pendaftaranmu telah disetujui. Silakan masuk melalui halaman Login Kurir.'
        : (($isRejected)
          ? 'Maaf, pendaftaranmu belum dapat diterima oleh Admin.'
          : (($isBlocked)
            ? 'Akun kurirmu sedang diblokir sehingga tidak dapat digunakan.'
            : 'Pendaftaranmu masih menunggu pemeriksaan Admin. Silakan cek kembali nanti.'));
    ?>
    <div class="status-result <?= $statusClass ?>">
      <div class="status-heading">
        <div class="status-symbol" aria-hidden="true"><?= $statusIcon ?></div>
        <div><strong><?= htmlspecialchars($statusTitle, ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars((string)$statusResult['name'], ENT_QUOTES, 'UTF-8') ?></small></div>
      </div>
      <p><?= htmlspecialchars($statusDescription, ENT_QUOTES, 'UTF-8') ?></p>
      <?php if (($isRejected || $isBlocked) && !empty($statusResult['rejection_reason'])): ?>
        <p><b>Catatan Admin:</b> <?= nl2br(htmlspecialchars((string)$statusResult['rejection_reason'], ENT_QUOTES, 'UTF-8')) ?></p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <p class="status-note">Kata sandi hanya digunakan untuk mencocokkan data pendaftaran dan tidak ditampilkan. Jangan bagikan kata sandimu kepada siapa pun.</p>
</section>

<div class="modal-overlay" id="validationModal" role="dialog" aria-modal="true" aria-labelledby="validationTitle">
  <div class="alert-modal">
    <div class="alert-icon" id="validationIcon">!</div>
    <h2 id="validationTitle">Data Belum Lengkap</h2>
    <p id="validationMessage">Periksa kembali formulir pendaftaranmu.</p>
    <div class="alert-list" id="validationList" hidden></div>
    <button type="button" id="closeValidationModal">Mengerti</button>
  </div>
</div>
<script>
(() => {
  const form = document.getElementById('registrationForm');
  const modal = document.getElementById('validationModal');
  const title = document.getElementById('validationTitle');
  const message = document.getElementById('validationMessage');
  const list = document.getElementById('validationList');
  const icon = document.getElementById('validationIcon');
  const closeButton = document.getElementById('closeValidationModal');

  function showModal(items, heading = 'Data Belum Lengkap', description = 'Lengkapi bagian berikut sebelum mengirim pendaftaran.') {
    title.textContent = heading;
    message.textContent = description;
    icon.textContent = '!';
    list.hidden = items.length === 0;
    list.replaceChildren();

    items.forEach(item => {
      const row = document.createElement('div');
      row.textContent = '• ' + item;
      list.appendChild(row);
    });

    modal.classList.add('show');
    document.body.classList.add('modal-open');
    closeButton.focus();
  }

  function hideModal() {
    modal.classList.remove('show');
    document.body.classList.remove('modal-open');
  }

  closeButton.addEventListener('click', hideModal);
  modal.addEventListener('click', event => {
    if (event.target === modal) hideModal();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && modal.classList.contains('show')) hideModal();
  });

  const nikInput = form.elements.nik;
  nikInput.addEventListener('input', () => {
    nikInput.value = nikInput.value.replace(/\\D/g, '').slice(0, 16);
  });

  form.addEventListener('submit', event => {
    event.preventDefault();

    const missing = [];
    const fields = [
      ['name', 'Nama lengkap sesuai KTP'],
      ['email', 'Email aktif'],
      ['phone', 'Nomor HP'],
      ['nik', 'NIK'],
      ['address', 'Alamat lengkap'],
      ['password', 'Kata sandi'],
      ['password2', 'Ulangi kata sandi'],
      ['ktp', 'Foto KTP'],
      ['kk', 'Foto Kartu Keluarga (KK)']
    ];

    fields.forEach(([name, label]) => {
      const field = form.elements[name];
      if (!field) return;
      const empty = field.type === 'file'
        ? !field.files || field.files.length === 0
        : !field.value.trim();
      if (empty) missing.push(label);
    });

    if (missing.length) {
      showModal(missing);
      return;
    }

    const email = form.elements.email;
    if (!email.checkValidity()) {
      showModal(['Email aktif'], 'Format Email Tidak Valid', 'Masukkan alamat email dengan format yang benar.');
      email.focus();
      return;
    }

    const nik = form.elements.nik.value.trim();
    if (!/^\d{16}$/.test(nik)) {
      showModal(['NIK harus terdiri dari tepat 16 angka.'], 'NIK Tidak Valid', 'Periksa kembali nomor NIK yang kamu masukkan.');
      form.elements.nik.focus();
      return;
    }

    if (form.elements.password.value.length < 8) {
      showModal(['Kata sandi minimal 8 karakter.'], 'Kata Sandi Belum Sesuai', 'Gunakan kata sandi dengan minimal 8 karakter.');
      form.elements.password.focus();
      return;
    }

    if (form.elements.password.value !== form.elements.password2.value) {
      showModal(['Kata sandi dan ulangi kata sandi harus sama.'], 'Kata Sandi Tidak Sama', 'Pastikan kedua kolom kata sandi berisi teks yang sama.');
      form.elements.password2.focus();
      return;
    }

    const maxSize = 5 * 1024 * 1024;
    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    const invalidFiles = [];

    [['ktp', 'Foto KTP'], ['kk', 'Foto Kartu Keluarga (KK)']].forEach(([name, label]) => {
      const file = form.elements[name].files[0];
      if (file && !allowedTypes.includes(file.type)) {
        invalidFiles.push(label + ' harus berformat JPG, PNG, atau WEBP.');
      } else if (file && file.size > maxSize) {
        invalidFiles.push(label + ' maksimal berukuran 5 MB.');
      }
    });

    if (invalidFiles.length) {
      showModal(invalidFiles, 'Dokumen Tidak Sesuai', 'Periksa format dan ukuran dokumen yang kamu unggah.');
      return;
    }

    form.submit();
  });
})();
</script>
<script>
/* Kolom kata sandi tidak boleh terisi otomatis oleh browser; cek status dikirim tanpa memuat ulang halaman
   supaya isian formulir pendaftaran (termasuk file KTP/KK) tidak hilang. */
(() => {
  const wipe = () => document.querySelectorAll('input[type="password"]').forEach(i => {
    if (document.activeElement !== i && !i.dataset.typed) i.value = '';
  });
  document.addEventListener('input', e => { if (e.target && e.target.type === 'password') e.target.dataset.typed = '1'; });
  [150, 600, 1500].forEach(ms => setTimeout(wipe, ms));
  window.addEventListener('pageshow', () => setTimeout(wipe, 100));

  document.addEventListener('submit', async e => {
    const f = e.target.closest ? e.target.closest('.status-form') : null;
    if (!f) return;
    e.preventDefault();
    const btn = f.querySelector('button[type="submit"]');
    const email = f.querySelector('[name="status_email"]').value;
    if (btn) { btn.disabled = true; btn.dataset.label = btn.textContent; btn.textContent = 'Memeriksa...'; }
    try {
      const r = await fetch('daftar_kurir.php', { method: 'POST', body: new FormData(f), credentials: 'same-origin' });
      const doc = new DOMParser().parseFromString(await r.text(), 'text/html');
      const fresh = doc.getElementById('cek-status'), cur = document.getElementById('cek-status');
      if (!fresh || !cur) throw new Error('bad response');
      cur.innerHTML = fresh.innerHTML;
      const em = cur.querySelector('[name="status_email"]'); if (em) em.value = email;
      cur.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } catch (err) {
      f.submit(); // cadangan: kirim biasa bila permintaan gagal
    } finally {
      if (btn && btn.isConnected) { btn.disabled = false; btn.textContent = btn.dataset.label || 'Cek Status'; }
    }
  });
})();
</script>
</body></html>