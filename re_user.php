<?php
define('RH_ROLE', 'user');
require_once __DIR__ . '/session_boot.php';
rh_session_start();
require_once 'koneksi.php';
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/flash.php';

// Endpoint akun pengguna: profil, foto, kata sandi, dan pindah akun.
function account_json($status, $payload) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}
function account_user($conn) {
    if (($_SESSION['role'] ?? '') !== 'user' || empty($_SESSION['email'])) {
        account_json(401, ['ok' => false, 'error' => 'Sesi login berakhir. Silakan masuk kembali.']);
    }
    $stmt = mysqli_prepare($conn, 'SELECT id, name, email, phone, pass, role, status, profile_photo FROM users WHERE email = ? LIMIT 1');
    if (!$stmt) account_json(500, ['ok' => false, 'error' => 'Tidak dapat memeriksa akun.']);
    mysqli_stmt_bind_param($stmt, 's', $_SESSION['email']);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$user) account_json(401, ['ok' => false, 'error' => 'Akun tidak ditemukan.']);
    return $user;
}
$action = $_GET['action'] ?? '';

// Penyimpanan ulasan publik ReCycleHub (tersimpan di database, bukan localStorage).
$reviewTableReady = mysqli_query($conn, "CREATE TABLE IF NOT EXISTS recyclehub_reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    user_name VARCHAR(100) NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    review_text TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_review_created (created_at),
    INDEX idx_review_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

if (($_GET['action'] ?? '') === 'review_list' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$reviewTableReady) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Data ulasan belum dapat dimuat.']);
        exit;
    }
    $result = mysqli_query($conn, "SELECT user_name, rating, review_text, created_at
        FROM recyclehub_reviews ORDER BY created_at DESC, id DESC LIMIT 30");
    $reviews = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $reviews[] = [
                'name' => $row['user_name'],
                'rating' => (int)$row['rating'],
                'text' => $row['review_text'],
                'date' => $row['created_at']
            ];
        }
    }
    echo json_encode(['ok' => true, 'reviews' => $reviews], JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_GET['action'] ?? '') === 'review_mine' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $user = account_user($conn);
    header('Content-Type: application/json; charset=utf-8');
    if (!$reviewTableReady) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Data ulasan belum dapat dimuat.']);
        exit;
    }
    $stmt = mysqli_prepare($conn, "SELECT rating, review_text, created_at FROM recyclehub_reviews WHERE user_id = ? ORDER BY created_at DESC, id DESC");
    mysqli_stmt_bind_param($stmt, 'i', $user['id']);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $reviews = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $reviews[] = ['rating' => (int)$row['rating'], 'text' => $row['review_text'], 'date' => $row['created_at']];
    }
    mysqli_stmt_close($stmt);
    echo json_encode(['ok' => true, 'reviews' => $reviews], JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_GET['action'] ?? '') === 'review_submit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = account_user($conn);
    header('Content-Type: application/json; charset=utf-8');
    if (!$reviewTableReady) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Tabel ulasan belum dapat disiapkan.']);
        exit;
    }
    $payload = json_decode(file_get_contents('php://input'), true) ?: [];
    $rating = (int)($payload['rating'] ?? 0);
    $reviewText = trim((string)($payload['text'] ?? ''));
    if ($rating < 1 || $rating > 5 || $reviewText === '' || mb_strlen($reviewText) > 1000) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Pilih bintang 1–5 dan tulis ulasan maksimal 1.000 karakter.']);
        exit;
    }
    $stmt = mysqli_prepare($conn, "INSERT INTO recyclehub_reviews (user_id, user_name, rating, review_text) VALUES (?, ?, ?, ?)");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Ulasan gagal disiapkan untuk disimpan.']);
        exit;
    }
    mysqli_stmt_bind_param($stmt, 'isis', $user['id'], $user['name'], $rating, $reviewText);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    if (!$ok) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Ulasan gagal disimpan.']);
        exit;
    }
    echo json_encode(['ok' => true, 'message' => 'Terima kasih! Ulasanmu berhasil dipublikasikan.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['update_profile', 'upload_profile_photo', 'change_password', 'switch_account'], true)) {
    if ($action === 'update_profile') {
        $user = account_user($conn);
        $payload = json_decode(file_get_contents('php://input'), true) ?: [];
        $name = trim((string)($payload['name'] ?? ''));
        $phone = trim((string)($payload['phone'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100 || !preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) {
            account_json(422, ['ok' => false, 'error' => 'Nama wajib diisi dan nomor telepon harus valid.']);
        }
        $stmt = mysqli_prepare($conn, 'UPDATE users SET name = ?, phone = ? WHERE id = ?');
        if (!$stmt) account_json(500, ['ok' => false, 'error' => 'Profil gagal disiapkan untuk disimpan.']);
        mysqli_stmt_bind_param($stmt, 'ssi', $name, $phone, $user['id']);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if (!$ok) account_json(500, ['ok' => false, 'error' => 'Profil gagal disimpan.']);
        $_SESSION['name'] = $name;
        account_json(200, ['ok' => true, 'name' => $name, 'phone' => $phone]);
    }
    if ($action === 'upload_profile_photo') {
        $user = account_user($conn);
        $url = save_profile_photo($conn, (int)$user['id'], $_FILES['photo'] ?? null);
        account_json(200, ['ok' => true, 'photo' => $url]);
    }
    if ($action === 'change_password') {
        $user = account_user($conn);
        $payload = json_decode(file_get_contents('php://input'), true) ?: [];
        $old = (string)($payload['old_password'] ?? '');
        $new = (string)($payload['new_password'] ?? '');
        $confirm = (string)($payload['confirm_password'] ?? '');
        if ($old === '' || $new === '' || $confirm === '') account_json(422, ['ok' => false, 'error' => 'Semua kolom kata sandi wajib diisi.']);
        if (!(password_verify($old, $user['pass']) || hash_equals((string)$user['pass'], $old))) account_json(422, ['ok' => false, 'error' => 'Kata sandi lama tidak sesuai.']);
        if (strlen($new) < 6) account_json(422, ['ok' => false, 'error' => 'Kata sandi baru minimal 6 karakter.']);
        if ($new !== $confirm) account_json(422, ['ok' => false, 'error' => 'Konfirmasi kata sandi baru tidak sama.']);
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn, 'UPDATE users SET pass = ? WHERE id = ?');
        if (!$stmt) account_json(500, ['ok' => false, 'error' => 'Kata sandi gagal disiapkan untuk diperbarui.']);
        mysqli_stmt_bind_param($stmt, 'si', $hash, $user['id']);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        account_json($ok ? 200 : 500, ['ok' => $ok, 'error' => $ok ? null : 'Kata sandi gagal diperbarui.']);
    }
    if ($action === 'switch_account') {
        $payload = json_decode(file_get_contents('php://input'), true) ?: [];
        $email = strtolower(trim((string)($payload['email'] ?? '')));
        $password = (string)($payload['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') account_json(422, ['ok' => false, 'error' => 'Email dan kata sandi akun tujuan wajib diisi.']);
        $stmt = mysqli_prepare($conn, "SELECT id, name, email, pass, role, status FROM users WHERE email = ? LIMIT 1");
        if (!$stmt) account_json(500, ['ok' => false, 'error' => 'Tidak dapat memeriksa akun tujuan.']);
        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
        $target = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$target || $target['role'] !== 'user' || !(password_verify($password, $target['pass']) || hash_equals((string)$target['pass'], $password))) account_json(422, ['ok' => false, 'error' => 'Email atau kata sandi akun tujuan salah.']);
        if (($target['status'] ?? 'Aktif') !== 'Aktif') account_json(403, ['ok' => false, 'error' => 'Akun tujuan sedang dinonaktifkan.']);
        session_regenerate_id(true);
        $_SESSION['email'] = $target['email'];
        $_SESSION['name'] = $target['name'];
        $_SESSION['role'] = $target['role'];
        account_json(200, ['ok' => true]);
    }
}
$serverUser = null;
$serverOrders = [];
$serverWallet = ['total' => 0, 'count' => 0, 'items' => []];
if (($_SESSION['role'] ?? '') === 'user' && !empty($_SESSION['email'])) {
    $q = mysqli_prepare($conn, "SELECT id, name, email, phone, total_weight, profile_photo FROM users WHERE email = ?");
    mysqli_stmt_bind_param($q, "s", $_SESSION['email']);
    mysqli_stmt_execute($q);
    $serverUser = mysqli_fetch_assoc(mysqli_stmt_get_result($q)) ?: null;
    if ($serverUser) $serverUser['profile_photo'] = photo_src($serverUser['profile_photo']);
}
if ($serverUser) {
    require_once 'lib.php';
    $serverOrders = user_orders_payload($conn, $serverUser['email']);
    auto_assign_pending($conn);
    $serverWallet = user_wallet($conn, (int)$serverUser['id']);
}
?>
<?php
$wastePrices = [];
foreach (db_all($conn, "SELECT name, price_per_kg FROM waste_types") as $r) $wastePrices[$r['name']] = (int)$r['price_per_kg'];
$wp = function ($name, $fallback) use ($wastePrices) { return (int)($wastePrices[$name] ?? $fallback); };
// Jenis sampah yang tampil di user SELALU mengikuti data admin (Jenis & Harga Sampah): hanya yang berstatus Aktif.
$wasteList = db_all($conn, "SELECT name, category, price_per_kg FROM waste_types WHERE status = 'Aktif' ORDER BY id");
function waste_icon($name, $category = '') {
    // Kata kunci -> berkas ikon. Dicocokkan ke NAMA dulu, baru ke kategori, supaya tiap jenis sampah mendapat ikon yang sesuai.
    $map = [
        'plastik' => 'plastik', 'botol' => 'plastik', 'gelas' => 'plastik', 'kresek' => 'plastik',
        'kardus' => 'kardus', 'karton' => 'kardus',
        'kertas' => 'kertas', 'koran' => 'kertas', 'buku' => 'kertas', 'majalah' => 'kertas',
        'kaca' => 'kaca', 'beling' => 'kaca',
        'logam' => 'logam', 'besi' => 'logam', 'kaleng' => 'logam', 'aluminium' => 'logam', 'alumunium' => 'logam', 'tembaga' => 'logam', 'seng' => 'logam',
        'elektronik' => 'elektronik', 'kabel' => 'elektronik', 'laptop' => 'elektronik', 'handphone' => 'elektronik', 'televisi' => 'elektronik',
        'baterai' => 'baterai', 'batre' => 'baterai', 'aki' => 'baterai', 'accu' => 'baterai',
        'organik' => 'organik', 'makanan' => 'organik', 'daun' => 'organik', 'kompos' => 'organik', 'sayur' => 'organik',
        'tekstil' => 'tekstil', 'kain' => 'tekstil', 'pakaian' => 'tekstil', 'baju' => 'tekstil',
        'minyak' => 'minyak', 'jelantah' => 'minyak',
        'karet' => 'karet', 'ban ' => 'karet',
        'kayu' => 'kayu', 'bambu' => 'kayu',
    ];
    foreach ([strtolower(' ' . $name . ' '), strtolower(' ' . $category . ' ')] as $text) {
        foreach ($map as $kw => $file) {
            if (strpos($text, $kw) !== false) return 'img/sampah-' . $file . '.svg';
        }
    }
    // Jenis baru yang belum punya ikon khusus: buat lencana unik (huruf awal + warna dari namanya), bukan ikon umum yang sama.
    $label = mb_strtoupper(mb_substr(trim($name) !== '' ? trim($name) : '?', 0, 1, 'UTF-8'), 'UTF-8');
    $hue = abs(crc32(strtolower(trim($name)))) % 360;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect x="6" y="6" width="52" height="52" rx="16" fill="hsl(' . $hue . ',55%,42%)"/><rect x="6" y="6" width="52" height="26" rx="16" fill="#fff" opacity=".12"/><text x="32" y="43" font-family="Arial,sans-serif" font-size="30" font-weight="700" text-anchor="middle" fill="#fff">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</text></svg>';
    return 'data:image/svg+xml;charset=utf-8,' . rawurlencode($svg);
}
function h_esc($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ReCycleHub | Layanan Penjemputan Sampah Daur Ulang</title>

<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--daun:#12845c;--hutan:#0e3b2e;--mint:#e3f3ea;--bg:#f1f6f2;--line:#d8e5dc;--muted:#5f766b;--kuning:#f4b72f;
--green:var(--daun);--dark:var(--hutan);--border:var(--line)}
*{box-sizing:border-box}
body{margin:0;font-family:"Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--hutan);}
button,input,select,textarea{font:inherit}button{cursor:pointer}
.hidden{display:none!important}
a{color:var(--daun)}
:focus-visible{outline:3px solid var(--kuning);outline-offset:2px}
h1,h2,h3{letter-spacing:-.01em}
p{color:var(--muted);line-height:1.7}
header{height:72px;background:#fff;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;padding:0 6%;position:sticky;top:0;z-index:10}
.logo{display:flex;align-items:center;justify-content:center;text-decoration:none}
.logo img{height:42px;width:auto;display:block}
nav{display:flex;gap:28px;align-items:center}
nav a{text-decoration:none;color:var(--muted);font-weight:600;font-size:15px}
nav a:hover{color:var(--daun)}

#navActions{display:flex;gap:12px;align-items:center}
.header-notification{width:48px;height:48px;border:1px solid var(--line);border-radius:13px;background:#fff;display:grid;place-items:center;position:relative;transition:.18s}
.header-notification:hover{background:var(--mint);border-color:#b9d9c8}
.header-notification img{width:21px;height:21px;object-fit:contain}
.notification-dot{position:absolute;right:9px;top:8px;width:8px;height:8px;border-radius:50%;background:#e65c5c;border:2px solid #fff}
.header-user{display:flex;align-items:center;gap:10px;padding:5px 12px 5px 6px;border:1px solid transparent;border-radius:14px;background:transparent;color:var(--hutan);text-align:left;transition:.18s}
.header-user:hover{background:var(--bg);border-color:var(--line)}
.header-avatar{width:40px;height:40px;padding:7px;object-fit:contain;border-radius:50%;background:var(--mint)}
.header-avatar.has-photo{padding:0;object-fit:cover}
.mini-av{width:22px;height:22px;border-radius:50%;object-fit:cover;vertical-align:middle;margin-right:4px;background:var(--mint)}
.pay-line{margin:10px 0 0;padding:10px 12px;border-radius:12px;background:var(--bg);font-size:12.5px;line-height:1.5}.pay-line.warn{background:#fff4df}.pay-line.bad{background:#fff0ed}.pay-line.ok{background:var(--mint)}.pay-line .btn{margin-top:8px}
.header-user-copy{display:flex;flex-direction:column;gap:1px;max-width:150px}
.header-user-copy strong{font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.header-user-copy small{font-size:11px;color:var(--muted)}

.profile-photo-row{display:flex;align-items:center;gap:18px;margin:8px 0 24px}
.profile-photo{width:92px;height:92px;border-radius:50%;object-fit:cover;border:3px solid var(--mint);background:var(--bg)}
.profile-photo-row p{margin:5px 0 10px}
.security-menu{display:grid;gap:9px;margin-top:18px}
.security-item{display:flex;align-items:center;gap:13px;width:100%;padding:14px;border:1px solid var(--line);border-radius:14px;background:#fff;color:var(--hutan);text-align:left}
.security-item:hover{background:var(--bg);border-color:#b9d9c8}
.security-icon{width:40px;height:40px;display:grid;place-items:center;background:var(--mint);border-radius:12px;font-size:20px;flex:none}
.security-item>span:nth-child(2){display:flex;flex-direction:column;gap:3px;flex:1}
.security-item small{font-size:12px;color:var(--muted)}
.security-arrow{font-size:25px;color:var(--muted)}
.danger-item .security-icon{background:#fff0ed}
.danger-item strong{color:#b44739}
.security-panel{margin-top:16px;padding:18px;border:1px solid var(--line);border-radius:14px;background:var(--bg);display:grid;gap:13px}
.security-panel h4{margin:0 0 3px;font-size:16px}
.photo-source-actions{display:grid;gap:9px;margin-top:16px}
.photo-source-cancel{border:0;background:transparent;color:var(--muted);padding:9px;font-weight:600}

.camera-permission-overlay{position:fixed;inset:0;z-index:100003;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(7,30,22,.62);backdrop-filter:blur(9px);-webkit-backdrop-filter:blur(9px)}
.camera-permission-overlay.active{display:flex;animation:noticeFade .18s ease}
.camera-permission-card{width:min(410px,100%);background:linear-gradient(180deg,#fff 0%,#f8fcf9 100%);border:1px solid rgba(255,255,255,.9);border-radius:25px;padding:30px 26px 24px;box-shadow:0 24px 75px rgba(8,45,29,.25);text-align:center;position:relative;overflow:hidden}
.camera-permission-card:before{content:"";position:absolute;inset:0 0 auto;height:5px;background:linear-gradient(90deg,#0e7651,#42b883,#b7e7c9)}
.camera-permission-icon{width:62px;height:62px;margin:0 auto 14px;border-radius:20px;background:#e8f6ee;display:grid;place-items:center;font-size:30px}
.camera-permission-card h3{margin:0 0 8px;color:#123e2d;font-size:20px;font-weight:800}
.camera-permission-card p{margin:0;color:#71857d;font-size:13px;line-height:1.6}
.camera-permission-actions{display:flex;gap:10px;margin-top:22px}
.camera-permission-actions button{flex:1;border:0;border-radius:13px;padding:13px 12px;font-weight:800;cursor:pointer}
.camera-permission-actions .allow{background:#12845c;color:#fff}
.camera-permission-actions .deny{background:#edf3ef;color:#315344}

.camera-capture-overlay{position:fixed;inset:0;z-index:100002;background:rgba(10,30,22,.72);backdrop-filter:blur(8px);display:none;align-items:center;justify-content:center;padding:18px}
.camera-capture-overlay.active{display:flex}
.camera-capture-card{width:min(440px,100%);background:#fff;border-radius:22px;padding:20px;box-shadow:0 20px 60px rgba(0,0,0,.25);text-align:center}
.camera-capture-card video{width:100%;max-height:55vh;aspect-ratio:4/3;object-fit:cover;background:#17251e;border-radius:15px;margin:12px 0}
.camera-capture-actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
.camera-capture-actions button{border:0;border-radius:12px;padding:12px 18px;font-weight:700;cursor:pointer}
.camera-capture-actions .take{background:#12845c;color:#fff}
.camera-capture-actions .cancel{background:#edf3ef;color:#315344}

@media(max-width:560px){.profile-photo-row{align-items:flex-start}.profile-photo{width:76px;height:76px}}

@media(max-width:560px){
  #navActions{gap:7px}
  .header-notification{width:40px;height:40px}
  .header-avatar{width:35px;height:35px}
  .header-user{gap:6px;padding-right:4px}
  .header-user-copy{max-width:86px}
  .header-user-copy strong{font-size:11px}
}
.btn{border:0;border-radius:12px;padding:12px 20px;font-weight:700;transition:transform .15s,background .15s}
.btn:active{transform:scale(.97)}
.primary{background:var(--daun);color:#fff}.primary:hover{background:#0f7050}
.outline{background:#fff;color:var(--daun);border:1.5px solid #b9d9c8}.outline:hover{background:var(--mint)}
.btn.small{padding:8px 14px;font-size:12px}
.container{width:92%;max-width:1200px;margin:auto}
.hero{padding:32px 0 48px}
.hero-panel{display:grid;grid-template-columns:1.05fr .95fr;gap:30px;align-items:center;background:var(--hutan);color:#fff;border-radius:28px;padding:52px 52px 44px;overflow:hidden}
.hero-panel p{color:#bfe0cf;max-width:46ch}
.tag{background:#ffffff1f;color:#d7f2e3;padding:8px 14px;border-radius:30px;display:inline-block;font-weight:600;font-size:13px}
h1{font-size:clamp(34px,4.4vw,58px);line-height:1.08;margin:20px 0;font-weight:800}
.hero-buttons{display:flex;gap:12px;flex-wrap:wrap;margin:28px 0 4px}
.hero .btn.primary{background:var(--kuning);color:var(--hutan)}.hero .btn.primary:hover{background:#ffc94d}
.hero .btn.outline{background:transparent;color:#fff;border-color:#ffffff66}.hero .btn.outline:hover{background:#ffffff1a}
.hero-art{position:relative;min-height:340px;display:flex;justify-content:center;align-items:center}
.hero-art::before{content:"";position:absolute;width:min(330px,85%);aspect-ratio:1;border-radius:50%;background:#d9f0e3}
.hero-art>img{position:relative;width:100%;height:auto}
.ticket{position:absolute;left:0;bottom:0;width:208px;background:#fff;color:var(--hutan);border-radius:14px;padding:14px 16px;font-size:13px;box-shadow:0 14px 30px #0e3b2e40}
.ticket b{display:block;margin-bottom:8px}
.trow{display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-top:2px dashed var(--line)}
.trow span:last-child{font-weight:800;color:var(--daun)}
.features{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:20px}
.feature,.card{background:#fff;border:1px solid var(--line);border-radius:18px;padding:22px}
.feature{display:flex;gap:16px;align-items:center}
.feature img{width:46px;height:46px;padding:10px;border-radius:14px;background:var(--mint);object-fit:contain;flex:none}
.feature h3{margin:0 0 4px;font-size:16px}.feature p{margin:0;font-size:13px;line-height:1.5}
.sec-title{font-size:26px;margin:46px 0 18px}
.steps{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(4,1fr);gap:16px;counter-reset:s}
.steps li{counter-increment:s;position:relative;background:#fff;border:1px solid var(--line);border-radius:18px;padding:22px 20px 20px}
.steps li::after{content:counter(s);position:absolute;top:16px;right:18px;width:28px;height:28px;border-radius:50%;background:var(--kuning);color:var(--hutan);font-weight:800;font-size:13px;display:grid;place-items:center}
.steps img{width:44px;height:44px;padding:9px;border-radius:13px;background:var(--mint);display:block;margin-bottom:14px}
.steps b{display:block;margin-bottom:4px}.steps span{font-size:13px;color:var(--muted)}
section.page{padding:34px 0 60px}
.page-title{margin-bottom:24px}.page-title h2{margin:0 0 4px;font-size:30px;font-weight:800}.page-title p{margin:0}
.layout{display:grid;grid-template-columns:260px minmax(0,1fr);gap:22px;align-items:start}
.sidebar{background:#fff;border:1px solid var(--line);border-radius:18px;padding:14px;position:sticky;top:88px}
.side-heading{color:var(--muted);font-size:13px;font-weight:700;margin:8px 10px 10px}
.side-link{display:flex;width:100%;align-items:center;gap:12px;border:0;background:transparent;padding:11px 12px;border-radius:12px;color:#456357;font-weight:600;font-size:14px;text-align:left;margin-bottom:2px;position:relative}
.side-link img{width:22px;height:22px;object-fit:contain;opacity:.75}
.side-link:hover{background:var(--bg)}
.side-link.active{background:var(--mint);color:var(--daun)}
.side-link.active img{opacity:1}
.side-link.active::before{content:"";position:absolute;left:-14px;top:10px;bottom:10px;width:4px;border-radius:4px;background:var(--daun)}
.content{min-width:0}
.welcome{padding:26px 30px;border-radius:20px;background:var(--hutan);color:#fff;display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:16px;overflow:hidden}
.welcome h2{margin:0 0 6px;font-size:26px}.welcome p{margin:0;color:#bfe0cf}
.welcome img{width:150px;height:auto;flex:none;background:#d9f0e3;border-radius:50%;padding:12px}
.stats{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-bottom:16px}
.stat{background:#fff;border:1px solid var(--line);padding:20px;border-radius:18px}
.stat img{width:46px;height:46px;padding:9px;border-radius:14px;background:var(--mint);object-fit:contain}
.stat:nth-child(2) img{background:#fdeec2}
.stat p{font-size:13px;margin:12px 0 2px}
.stat strong{font-size:28px;font-weight:800;color:var(--hutan)}
.card{margin-bottom:16px}.card h3{margin-top:0;display:flex;align-items:center;gap:10px}
.h-ico{width:26px;height:26px;object-fit:contain}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:15px}
.field{display:flex;flex-direction:column;gap:7px}.field.full{grid-column:1/-1}
.field label{font-size:13px;font-weight:700}
.field input,.field select,.field textarea,.chat-form input,.chat-top select{width:100%;padding:12px 14px;border:1.5px solid var(--line);border-radius:12px;background:#fff;outline:none;transition:border-color .15s,box-shadow .15s}
.field input:focus,.field select:focus,.field textarea:focus,.chat-form input:focus{border-color:var(--daun);box-shadow:0 0 0 4px #12845c1f}
.field input:disabled{background:var(--bg);color:var(--muted)}
.password-wrap{position:relative;width:100%}
.password-wrap>input{width:100%;padding-right:48px!important}
.password-toggle{position:absolute;right:8px;top:50%;transform:translateY(-50%);width:34px;height:34px;display:grid;place-items:center;border:0;border-radius:9px;background:transparent;color:var(--muted);padding:0;cursor:pointer}
.password-toggle:hover{background:var(--mint);color:var(--daun)}
.password-toggle svg{width:19px;height:19px;display:block}
.field textarea{min-height:90px;resize:vertical}
.map{width:100%;height:310px;border:0;border-radius:14px;margin-top:6px}
.map-actions{display:flex;gap:10px;flex-wrap:wrap;margin:12px 0}
.hint{font-size:12px;color:var(--muted);margin:8px 0 0}
.waste-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:10px}
.waste-option{display:flex;gap:12px;align-items:center;border:1.5px solid var(--line);padding:12px;border-radius:14px;cursor:pointer;transition:border-color .15s,background .15s}
.waste-option:hover{border-color:#9fcdb5}
.waste-option:has(input:checked){border-color:var(--daun);background:var(--mint)}
.waste-option input{accent-color:var(--daun);width:18px;height:18px;flex:none}
.waste-option img{width:42px;height:42px;object-fit:contain;flex:none}
.waste-option span{font-weight:700}
.waste-option small{display:block;color:var(--muted);font-weight:500;margin-top:2px}
.booking-summary{background:#f7fbf8;border:1px solid var(--line);border-radius:14px;padding:16px;margin:16px 0}.booking-summary .sumrow{display:flex;justify-content:space-between;gap:12px;padding:6px 0;font-size:13px}.booking-summary .sumrow strong{color:var(--hutan)}.booking-summary .sumtotal{border-top:1px dashed #a9c9b5;margin-top:8px;padding-top:12px;font-weight:800;font-size:16px}.booking-summary .free{color:#12845c}.total-box{background:var(--mint);padding:18px;border-radius:14px;margin:18px 0;border:2px dashed #9fcdb5}
.total-box p{margin:4px 0}.total-box strong{font-size:26px;color:var(--daun);font-weight:800}
.auth{width:min(460px,92%);margin:48px auto;background:#fff;border:1px solid var(--line);padding:32px;border-radius:22px}
.auth .logo{margin-bottom:22px}.auth .logo img{height:50px}
.auth .field{margin-bottom:15px}.auth h2{text-align:center;margin:0 0 6px}.auth .btn{width:100%}.auth-switch{text-align:center;font-size:14px}
.order{display:flex;gap:14px;align-items:center;padding:14px 0;border-bottom:1px solid var(--line)}
.order:last-child{border-bottom:0}
.order img{width:48px;height:48px;padding:7px;border-radius:14px;background:var(--bg);object-fit:contain}
.order div{flex:1}.order small{display:block;color:var(--muted);margin-top:3px}
.order>strong:last-child{font-size:17px;color:var(--daun)}
.status{border-radius:20px;padding:6px 12px;font-size:12px;font-weight:700;white-space:nowrap;background:#fff1d8;color:#94600c}
.status.wait{background:#fff1d8;color:#94600c}.status.go{background:#dcecff;color:#1f5da8}
.status.done{background:#dff5e6;color:#12683f}.status.bad{background:#fde4e4;color:#a12828}
.order-card{border:1px solid var(--line);border-radius:16px;padding:16px;margin-bottom:12px;background:#fff}
.order-head{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:12px}
.order-head strong{display:block;font-size:15px}
.order-types{display:block;color:var(--muted);font-size:13px;margin-top:3px;overflow-wrap:anywhere}
.order-meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:10px;padding:12px 0;border-top:2px dashed var(--line);border-bottom:2px dashed var(--line)}
.order-meta small{display:block;color:var(--muted);font-size:11px;margin-bottom:3px}
.order-meta b{display:block;font-size:14px}.order-meta span{display:block;color:var(--muted);font-size:11px;margin-top:2px}
.order-addr{margin:12px 0 8px;font-size:13px;color:#44594f;overflow-wrap:anywhere}
.order-foot{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;font-size:13px;color:var(--muted)}
.muted-note{color:var(--muted);font-size:14px}
.chat-card{padding:0;overflow:hidden}
.chat-top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;padding:20px 22px 14px}
.chat-top h3{margin:0 0 4px}.chat-top p{margin:0;font-size:13px}.chat-top select{width:auto;max-width:100%}
.chat-info{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding:10px 22px;background:var(--mint);font-size:13px}
.chat-box{height:360px;overflow-y:auto;padding:16px 22px;background:#f7fbf8;display:flex;flex-direction:column;gap:8px}
.chat-message{background:#fff;border:1px solid var(--line);padding:9px 13px;border-radius:16px 16px 16px 4px;max-width:80%;overflow-wrap:anywhere;align-self:flex-start}
.chat-message.mine{background:var(--daun);color:#fff;border-color:var(--daun);border-radius:16px 16px 4px 16px;align-self:flex-end}
.chat-message small{display:block;text-align:right;font-size:10px;opacity:.65;margin-top:3px}
.chat-empty{margin:auto;text-align:center;color:var(--muted);font-size:14px;line-height:1.6;padding:20px}
.chat-form{display:flex;gap:10px;padding:14px 22px;border-top:1px solid var(--line)}
.chat-form input{flex:1;min-width:0}
.rating-stars{display:flex;gap:6px;margin:10px 0 20px}
.rating-star{font-size:36px;color:#d6dfd9;background:none;border:none;padding:0;line-height:1;transition:transform .12s}
.rating-star:hover{transform:scale(1.15)}.rating-star.selected{color:var(--kuning)}
.notice{color:var(--daun);margin-top:12px;font-size:14px;font-weight:600}
footer{text-align:center;padding:30px;color:var(--muted);border-top:1px solid var(--line);background:#fff}
footer .logo img{height:44px}footer p{margin:8px 0}
/* ===== PENYESUAIAN VISUAL REFERENSI RECYCLEHUB ===== */
.hero{padding:0 0 48px}
.hero-panel{background:linear-gradient(105deg,#edf9ee 0%,#e4f4e6 55%,#d7efdf 100%);color:var(--hutan);border:1px solid #d6eadb;border-radius:0;min-height:560px;padding:58px 52px;position:relative}
.hero-panel p{color:#315f4d;max-width:52ch}
.tag{background:#cce8d4;color:#174d38}
.hero .btn.outline{background:transparent;color:var(--hutan);border-color:#568c70}
.hero .btn.outline:hover{background:#ffffffa8}
.hero-art{min-height:430px}
.hero-art::before{display:none}
.hero-art>img{width:100%;max-width:560px;height:430px;object-fit:contain}
.hero .ticket{display:none}
.features{margin-top:22px}
.feature,.card,.steps li{box-shadow:0 5px 18px #174d3808}
.sec-title{color:#34775b}
/* Banner sambutan dashboard dan halaman edukasi */
.welcome{position:relative;min-height:250px;padding:38px 44px;background:linear-gradient(90deg,#e9f7e9 0%,#e5f4e7 46%,#d8efdf 100%);color:var(--hutan);border:1px solid #d5eadb;border-radius:28px}
.welcome::after{content:"";position:absolute;inset:0;background:url('img/banner-sambutan.png') center right/cover no-repeat;pointer-events:none}
.welcome>div{position:relative;z-index:1;max-width:48%;}
.welcome h2{font-size:clamp(25px,3vw,36px);color:var(--hutan)}
.welcome p{color:#315f4d}
.welcome img{display:none}
#tab-impact .impact-banner{width:100%;height:390px;display:block;object-fit:cover;object-position:center;border-radius:18px;margin-top:18px}
#tab-impact .card{padding:28px}
.education-banner{position:relative;min-height:230px;border-radius:28px;overflow:hidden;margin:0 0 24px;background:#e6f5e8}
.education-banner img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.education-banner h2{position:relative;z-index:1;margin:0;padding:40px;color:#0e4935;font-size:clamp(28px,4vw,42px)}
#page-education .features{align-items:stretch;gap:16px}
#page-education .feature{display:block;padding:14px;border-radius:22px;overflow:hidden}
#page-education .feature>img{width:100%;height:250px;display:block;padding:0;margin-top:14px;border-radius:15px;object-fit:cover;background:#e6f5e8}
#page-education .feature>div{display:flex;gap:4px;flex-direction:column;padding:4px 2px 0}
#page-education .feature h3{font-size:18px}
@media(max-width:900px){
 .hero-panel{grid-template-columns:1fr;padding:36px 26px}
 .hero-art{min-height:300px}
 .welcome>div{max-width:60%}
}
@media(max-width:560px){
 .hero-panel{padding:32px 22px;border-radius:0}
 .hero-art{min-height:260px}
 .hero-art>img{height:270px}
 .welcome{min-height:190px;padding:22px}
 .welcome>div{max-width:70%}
 .welcome::after{opacity:.8;background-position:62% center}
 #tab-impact .impact-banner{height:230px}
 #page-education .feature>img{height:210px}
 .education-banner{min-height:170px}
 .education-banner h2{padding:28px}
}

@media(max-width:900px){
 .hero-panel{grid-template-columns:1fr;padding:36px 26px}
 .steps{grid-template-columns:1fr 1fr}.features,.stats{grid-template-columns:1fr}
 .layout{grid-template-columns:1fr}
 .sidebar{position:static;display:flex;gap:6px;overflow-x:auto;padding:10px;scrollbar-width:thin}
 .side-heading{display:none}
 .side-link{width:auto;flex:none;white-space:nowrap;margin:0}.side-link.active::before{display:none}
 nav{gap:14px}
}
@media(max-width:560px){
 header{padding:0 4%;height:64px}.logo img{height:34px}nav{display:none}
 .btn{padding:10px 14px;font-size:14px}
 .hero{padding-top:18px}.hero-art{min-height:290px}.ticket{width:180px;padding:11px 13px}
 .steps,.form-grid,.waste-grid{grid-template-columns:1fr}.field.full{grid-column:auto}
 .welcome{padding:20px}.welcome img{width:84px}.welcome h2{font-size:21px}
 .order{flex-wrap:wrap}.order-meta{grid-template-columns:1fr 1fr}
 .chat-top,.chat-info,.chat-form,.chat-box{padding-left:14px;padding-right:14px}
 .auth{padding:24px}
}
@media(prefers-reduced-motion:reduce){*{transition:none!important;scroll-behavior:auto!important}}


/* ===== HERO BERANDA: MENYAMAKAN REFERENSI DESAIN ===== */
.hero > .container{width:100%;max-width:none;margin:0}
.hero-panel{
  display:flex;
  align-items:center;
  min-height:566px;
  padding:58px clamp(28px,13.4vw,220px);
  background-color:#e7f5e8;
  background-image:url('img/hero-sebelum-login.png');
  background-repeat:no-repeat;
  background-position:center center;
  background-size:cover;
  border:0;
  border-radius:0;
  color:var(--hutan);
  position:relative;
  overflow:hidden;
}
.hero-copy{position:relative;z-index:2;width:min(100%,620px);max-width:620px}
.hero-copy h1{font-size:clamp(42px,4.1vw,64px);line-height:1.04;max-width:660px}
.hero-copy p{max-width:52ch;color:#315f4d}
.hero-art{display:none!important}
.hero .tag{background:#cce8d4;color:#174d38}
.hero .btn.outline{background:transparent;color:var(--hutan);border-color:#568c70}
@media(max-width:900px){
  .hero-panel{min-height:540px;padding:48px 7vw;background-position:62% center}
  .hero-copy{max-width:58%}
}
@media(max-width:560px){
  .hero{padding-top:0}
  .hero-panel{min-height:590px;padding:34px 22px;align-items:flex-start;background-position:68% center}
  .hero-panel::before{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(238,249,239,.97) 0%,rgba(238,249,239,.88) 58%,rgba(238,249,239,.12) 100%)}
  .hero-copy{max-width:100%}
  .hero-copy h1{font-size:clamp(38px,10vw,48px)}
}



/* ReCycleHub custom confirmation dialog */
.confirm-overlay{position:fixed;inset:0;z-index:100000;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(9,35,25,.52);backdrop-filter:blur(5px)}
.confirm-overlay.active{display:flex;animation:noticeFade .18s ease}
.confirm-card{width:min(100%,430px);background:#fff;border:1px solid #e4eee7;border-radius:22px;padding:28px 26px 24px;box-shadow:0 24px 70px rgba(10,45,29,.24);text-align:center;animation:noticePop .22s ease}
.confirm-icon{width:62px;height:62px;border-radius:20px;margin:0 auto 16px;display:grid;place-items:center;background:#fff5df;color:#a66b08;font-size:28px;font-weight:800}
.confirm-title{font-size:20px;font-weight:800;color:#173e2c;margin:0 0 8px}
.confirm-message{font-size:14px;line-height:1.65;color:#607268;margin:0 auto 22px;max-width:340px}
.confirm-actions{display:flex;justify-content:center;gap:10px;flex-wrap:wrap}
.confirm-btn{min-width:112px;border:0;border-radius:12px;padding:12px 22px;font-weight:750;font-size:14px;cursor:pointer;transition:.18s}
.confirm-btn.cancel{background:#f0f5f1;color:#456357;border:1px solid #d8e5dc}
.confirm-btn.cancel:hover{background:#e5eee8}
.confirm-btn.accept{background:#17633f;color:#fff;box-shadow:0 6px 14px rgba(23,99,63,.18)}
.confirm-btn.accept:hover{background:#104c30;transform:translateY(-1px)}
@media(max-width:480px){.confirm-card{padding:24px 20px 20px;border-radius:19px}.confirm-title{font-size:18px}}

/* ReCycleHub custom notification */
.notice-overlay{position:fixed;inset:0;z-index:99999;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(9,35,25,.48);backdrop-filter:blur(5px)}
.notice-overlay.active{display:flex;animation:noticeFade .18s ease}
.notice-card{width:min(100%,420px);background:#fff;border:1px solid #e4eee7;border-radius:22px;padding:28px 26px 22px;box-shadow:0 24px 70px rgba(10,45,29,.22);text-align:center;animation:noticePop .22s ease}
.notice-icon{width:62px;height:62px;border-radius:20px;margin:0 auto 16px;display:grid;place-items:center;background:#e6f4eb;color:#17633f;font-size:29px;font-weight:800}
.notice-card[data-type="success"] .notice-icon{background:#e2f5e9;color:#16834c}
.notice-card[data-type="error"] .notice-icon{background:#fff0ed;color:#d64b38}
.notice-card[data-type="warning"] .notice-icon{background:#fff5df;color:#a66b08}
.notice-title{font-size:20px;font-weight:800;color:#173e2c;margin:0 0 8px}
.notice-message{font-size:14px;line-height:1.65;color:#607268;margin:0 auto 22px;max-width:330px;white-space:pre-line}
.notice-button{min-width:116px;border:0;border-radius:12px;padding:12px 24px;background:#17633f;color:#fff;font-weight:750;font-size:14px;cursor:pointer;box-shadow:0 6px 14px rgba(23,99,63,.18);transition:.18s}
.notice-button:hover{background:#104c30;transform:translateY(-1px)}
@keyframes noticeFade{from{opacity:0}to{opacity:1}}
@keyframes noticePop{from{opacity:0;transform:translateY(10px) scale(.97)}to{opacity:1;transform:translateY(0) scale(1)}}
@media(max-width:480px){.notice-card{padding:24px 20px 20px;border-radius:19px}.notice-title{font-size:18px}}


/* ===== ReCycleHub premium modal polish ===== */
.notice-overlay,.confirm-overlay{background:rgba(7,30,22,.62);backdrop-filter:blur(9px);padding:22px}
.notice-card,.confirm-card{position:relative;width:min(100%,440px);padding:34px 32px 28px;border:1px solid rgba(255,255,255,.85);border-radius:28px;background:linear-gradient(180deg,#ffffff 0%,#f8fcf9 100%);box-shadow:0 28px 90px rgba(5,36,23,.28),0 4px 16px rgba(5,36,23,.08);text-align:center;overflow:hidden}
.notice-card::before,.confirm-card::before{content:"";position:absolute;inset:0 0 auto;height:6px;background:linear-gradient(90deg,#0e7651,#42b883,#b7e7c9)}
.notice-icon,.confirm-icon{width:76px;height:76px;border-radius:24px;margin:2px auto 20px;display:grid;place-items:center;background:linear-gradient(145deg,#e5f6eb,#ccebd8);color:#10744f;font-size:34px;font-weight:800;box-shadow:inset 0 0 0 1px #c7e7d3,0 8px 20px rgba(18,132,92,.10)}
.notice-card[data-type="success"] .notice-icon{background:linear-gradient(145deg,#e1f8e9,#bce9cd);color:#13834e}
.notice-card[data-type="error"] .notice-icon{background:linear-gradient(145deg,#fff0ed,#ffd8d1);color:#c74d3d}
.notice-card[data-type="warning"] .notice-icon,.confirm-icon{background:linear-gradient(145deg,#fff7e5,#ffebbd);color:#a66b08}
.notice-title,.confirm-title{font-size:23px;line-height:1.25;font-weight:800;letter-spacing:-.5px;color:#123e2d;margin:0 0 10px}
.notice-message,.confirm-message{font-size:14px;line-height:1.75;color:#60766b;margin:0 auto 26px;max-width:350px;white-space:pre-line}
.notice-button,.confirm-btn{min-height:48px;border-radius:14px;padding:13px 25px;font-size:14px;font-weight:800;letter-spacing:.1px;transition:transform .18s,box-shadow .18s,background .18s}
.notice-button{min-width:150px;border:0;background:linear-gradient(135deg,#168b61,#0d704d);color:#fff;box-shadow:0 9px 20px rgba(18,132,92,.22)}
.notice-button:hover,.confirm-btn.accept:hover{transform:translateY(-2px);box-shadow:0 12px 24px rgba(18,132,92,.27);background:linear-gradient(135deg,#117b55,#095f41)}
.confirm-actions{gap:12px}
.confirm-btn.cancel{min-width:125px;background:#f1f6f2;color:#4d685a;border:1px solid #dce9df}
.confirm-btn.cancel:hover{background:#e7f0e9}
.confirm-btn.accept{min-width:150px;border:0;background:linear-gradient(135deg,#168b61,#0d704d);color:#fff;box-shadow:0 9px 20px rgba(18,132,92,.20)}
@media(max-width:480px){.notice-card,.confirm-card{padding:30px 22px 24px;border-radius:24px}.notice-title,.confirm-title{font-size:21px}.notice-icon,.confirm-icon{width:68px;height:68px;border-radius:21px}}



/* ===== HERO BERANDA: PROPORSI & KONTRAS TEKS (CSS ONLY) ===== */
.hero-panel{
  min-height:clamp(620px, 48vw, 740px);
  padding:clamp(48px, 6vw, 84px) clamp(28px, 13.4vw, 220px);
  background-size:cover;
  background-position:center 44%;
  isolation:isolate;
}
.hero-panel::before{
  content:"";
  position:absolute;
  inset:0;
  z-index:0;
  pointer-events:none;
  background:linear-gradient(90deg,
    rgba(5,43,30,.84) 0%,
    rgba(5,43,30,.68) 34%,
    rgba(5,43,30,.34) 57%,
    rgba(5,43,30,.04) 82%);
}
.hero-copy{z-index:1;width:min(100%,650px);max-width:650px}
.hero-copy h1{
  color:#fff;
  font-size:clamp(44px, 4.6vw, 70px);
  line-height:1.08;
  letter-spacing:-.035em;
  text-shadow:0 3px 18px rgba(0,0,0,.28);
}
.hero-copy p{
  color:#f1fff5;
  font-size:clamp(15px, 1.15vw, 18px);
  line-height:1.8;
  max-width:48ch;
  text-shadow:0 2px 10px rgba(0,0,0,.35);
}
.hero .tag{
  background:rgba(226,246,232,.96);
  color:#104b35;
  box-shadow:0 5px 18px rgba(0,0,0,.12);
}
.hero .btn.primary{background:#f4b72f;color:#123c2c;box-shadow:0 8px 22px rgba(0,0,0,.18)}
.hero .btn.primary:hover{background:#ffd05b;transform:translateY(-2px)}
.hero .btn.outline{
  color:#fff;
  background:rgba(7,45,32,.28);
  border:1.5px solid rgba(255,255,255,.85);
  backdrop-filter:blur(5px);
}
.hero .btn.outline:hover{background:rgba(255,255,255,.18)}
@media(max-width:900px){
  .hero-panel{min-height:620px;padding:56px 7vw;background-position:58% center}
  .hero-panel::before{background:linear-gradient(90deg,rgba(5,43,30,.86) 0%,rgba(5,43,30,.66) 48%,rgba(5,43,30,.18) 100%)}
  .hero-copy{max-width:70%}
}
@media(max-width:560px){
  .hero-panel{min-height:620px;padding:52px 24px 44px;align-items:flex-start;background-position:62% center}
  .hero-panel::before{background:linear-gradient(90deg,rgba(5,43,30,.86) 0%,rgba(5,43,30,.72) 58%,rgba(5,43,30,.30) 100%)}
  .hero-copy{max-width:100%}
  .hero-copy h1{font-size:clamp(38px,10vw,48px);line-height:1.1}
  .hero-copy p{font-size:15px;max-width:42ch}
  .hero-buttons{gap:10px;margin-top:22px}
}


/* ===== Penyempurnaan keseluruhan halaman & komponen ===== */
body{line-height:1.55}
button:disabled{opacity:.6;cursor:not-allowed;transform:none!important}
.page-title{display:flex;flex-direction:column;gap:5px}
.card,.feature,.stat,.steps li{box-shadow:0 8px 24px rgba(15,59,42,.035)}
.card h3{font-size:18px}
.stats{grid-template-columns:repeat(3,minmax(0,1fr))}
.stats.stats-4{grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}
.stat.earn strong{color:var(--daun)}
.earn-list .rrow{border-bottom:1px solid var(--line);padding:9px 0}.earn-list .rrow:last-child{border-bottom:0}
.rrow.disc b{color:#b44739}.rrow.share span,.rrow.share b{font-size:13px;color:#44594f;font-weight:600}
.impact-stats{margin:18px 0 10px}
.impact-stats .stat{box-shadow:none;background:#f7fbf8}
.hero-panel{min-height:clamp(580px,52vw,720px)}
.hero-copy{max-width:680px}
.hero-copy h1{max-width:11ch}
.hero-copy p{max-width:49ch}
.hero .tag{font-size:13px;letter-spacing:.02em}
.features{align-items:stretch}
.feature{min-height:98px}
.order-card{transition:transform .18s,box-shadow .18s}
.order-card:hover{transform:translateY(-2px);box-shadow:0 12px 28px rgba(15,59,42,.08)}
@media(max-width:900px){.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.hero-panel{min-height:590px}}
@media(max-width:560px){.stats{grid-template-columns:1fr 1fr}.hero-copy h1{max-width:12ch}.feature{min-height:unset}}


/* ===== ReCycleHub: satu form utuh, semua bagian tersusun vertikal ===== */
#page-booking #bookingForm .layout {
  display: block;
  width: 100%;
  max-width: 1120px;
  margin: 0 auto;
  padding: 28px;
  background: #fff;
  border: 1px solid var(--line);
  border-radius: 22px;
  box-shadow: 0 10px 30px rgba(20, 70, 48, .045);
}
#page-booking #bookingForm .layout > div {
  display: contents;
}
#page-booking #bookingForm .layout .card {
  width: 100%;
  min-width: 0;
  margin: 0;
  padding: 24px 0;
  background: transparent;
  border: 0;
  border-bottom: 1px solid var(--line);
  border-radius: 0;
  box-shadow: none;
}
#page-booking #bookingForm .layout > div > .card:first-child {
  padding-top: 0;
}
#page-booking #bookingForm .layout .card h3 {
  margin: 0 0 18px;
}
#page-booking #bookingForm .layout .card > .card {
  padding: 22px 0;
  margin: 0;
  border: 0;
  border-bottom: 1px solid var(--line);
  border-radius: 0;
  background: transparent;
}
#page-booking #bookingForm .layout .card > .card h3 {
  margin-bottom: 16px;
}
#page-booking #bookingForm .waste-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
  min-width: 0;
}
#page-booking #bookingForm .waste-option {
  width: 100%;
  min-width: 0;
}
#page-booking #bookingForm .waste-option span {
  min-width: 0;
  overflow-wrap: anywhere;
}
#page-booking #bookingForm .form-grid,
#page-booking #bookingForm .field {
  min-width: 0;
}
#page-booking #bookingForm .field input,
#page-booking #bookingForm .field select,
#page-booking #bookingForm .field textarea {
  width: 100%;
  max-width: 100%;
  box-sizing: border-box;
}
#page-booking #bookingForm .map {
  display: block;
  width: 100%;
}
#page-booking #bookingForm .total-box {
  margin: 24px 0 18px;
}
#page-booking #bookingForm .layout .btn.primary {
  width: 100%;
  margin-top: 2px;
}
@media (max-width: 760px) {
  #page-booking #bookingForm .layout {
    padding: 18px;
    border-radius: 16px;
  }
  #page-booking #bookingForm .waste-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 480px) {
  #page-booking #bookingForm .layout {
    padding: 14px;
  }
  #page-booking #bookingForm .waste-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}


/* Input berat terpisah untuk setiap jenis sampah yang dipilih */
#page-booking #bookingForm .waste-weight-fields {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
}
#page-booking #bookingForm .waste-weight-item {
  min-width: 0;
  padding: 14px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: #fbfefc;
}
#page-booking #bookingForm .waste-weight-item label {
  display: block;
  margin-bottom: 7px;
  font-weight: 700;
}
#page-booking #bookingForm .waste-weight-item input {
  width: 100%;
  box-sizing: border-box;
}
#page-booking #bookingForm .waste-weight-empty {
  grid-column: 1 / -1;
  margin: 0;
  padding: 14px;
  border: 1px dashed var(--line);
  border-radius: 12px;
  color: var(--muted);
}
#page-booking #bookingForm .map-shell {
  width: 100%;
  max-width: 100%;
  height: 440px;
  margin-top: 8px;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 16px;
  background: #eef5f0;
  position: relative;
}
#page-booking #bookingForm .map-shell iframe,
#page-booking #bookingForm iframe.map {
  display: block;
  width: 100% !important;
  min-width: 100%;
  max-width: 100%;
  height: 440px !important;
  border: 0;
  margin: 0;
}
@media (max-width: 760px) {
  #page-booking #bookingForm .waste-weight-fields {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  #page-booking #bookingForm .map-shell,
  #page-booking #bookingForm .map-shell iframe {
    height: 360px !important;
  }
}
@media (max-width: 480px) {
  #page-booking #bookingForm .waste-weight-fields {
    grid-template-columns: minmax(0, 1fr);
  }
}



/* ===== Revisi beranda sebelum login: gambar tidak terlalu zoom ===== */
#page-home .hero-panel {
  min-height: clamp(380px, 27vw, 500px) !important;
  padding: clamp(32px, 6vw, 88px) clamp(24px, 9vw, 150px) !important;
  background-size: 100% 100% !important;
  background-position: center center !important;
}
#page-home .hero-copy {
  width: min(100%, 560px);
  max-width: 560px;
}
#page-home .hero-copy h1 {
  max-width: 12ch;
  font-size: clamp(36px, 3.5vw, 56px);
  line-height: 1.08;
}
#page-home .hero-copy p {
  max-width: 49ch;
  font-size: clamp(14px, 1.05vw, 17px);
  line-height: 1.7;
}
#page-home .features {
  margin-top: 18px;
}
@media (max-width: 900px) {
  #page-home .hero-panel {
    min-height: 440px !important;
    padding: 42px 6vw !important;
    background-size: 100% 100% !important;
  }
  #page-home .hero-copy {
    max-width: 62%;
  }
}
@media (max-width: 560px) {
  #page-home .hero-panel {
    min-height: 500px !important;
    padding: 38px 22px !important;
    background-size: 100% 100% !important;
    align-items: flex-start;
  }
  #page-home .hero-panel::before {
    background: linear-gradient(90deg,
      rgba(5,43,30,.88) 0%,
      rgba(5,43,30,.72) 68%,
      rgba(5,43,30,.35) 100%);
  }
  #page-home .hero-copy {
    max-width: 100%;
  }
  #page-home .hero-copy h1 {
    max-width: 12ch;
    font-size: clamp(36px, 9vw, 44px);
  }
  #page-home .hero-copy p {
    max-width: 42ch;
    font-size: 14px;
  }
}



/* ===== Beranda: kartu lebih kecil dan tidak menempel ke tepi layar ===== */
#page-home .features,
#page-home .steps {
  width: min(100% - 48px, 1480px);
  margin-left: auto;
  margin-right: auto;
  gap: 14px;
}
#page-home .features {
  margin-top: 18px;
}
#page-home .feature {
  min-height: 82px;
  padding: 16px 18px;
  gap: 13px;
  border-radius: 16px;
}
#page-home .feature img {
  width: 42px;
  height: 42px;
  padding: 9px;
  border-radius: 12px;
}
#page-home .feature h3 {
  font-size: 15px;
  margin-bottom: 3px;
}
#page-home .feature p {
  font-size: 12px;
  line-height: 1.45;
}
#page-home .sec-title {
  width: min(100% - 48px, 1480px);
  margin: 34px auto 14px;
  font-size: 24px;
}
#page-home .steps li {
  min-height: 170px;
  padding: 18px 17px 16px;
  border-radius: 16px;
}
#page-home .steps li::after {
  top: 13px;
  right: 14px;
  width: 25px;
  height: 25px;
  font-size: 12px;
}
#page-home .steps img {
  width: 40px;
  height: 40px;
  padding: 8px;
  margin-bottom: 11px;
  border-radius: 12px;
}
#page-home .steps b {
  font-size: 15px;
  line-height: 1.35;
}
#page-home .steps span {
  font-size: 12px;
  line-height: 1.5;
}
@media (max-width: 900px) {
  #page-home .features,
  #page-home .steps,
  #page-home .sec-title {
    width: min(100% - 32px, 720px);
  }
  #page-home .features {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  #page-home .steps {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 560px) {
  #page-home .features,
  #page-home .steps,
  #page-home .sec-title {
    width: calc(100% - 28px);
  }
  #page-home .features,
  #page-home .steps {
    grid-template-columns: 1fr;
    gap: 10px;
  }
  #page-home .feature {
    min-height: 74px;
    padding: 13px 14px;
  }
  #page-home .steps li {
    min-height: 145px;
    padding: 16px;
  }
  #page-home .sec-title {
    margin-top: 28px;
    font-size: 22px;
  }
}



/* ===== Ulasan publik di beranda ===== */
#page-home .home-reviews{width:min(100% - 48px,1480px);margin:34px auto 0;padding:25px 26px 27px;border:1px solid var(--line);border-radius:20px;background:linear-gradient(145deg,#fff 0%,#f8fcf9 100%);box-shadow:0 8px 24px rgba(15,59,42,.035)}
#page-home .home-reviews-heading{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;margin-bottom:16px}
#page-home .home-reviews-kicker{font-size:10px;font-weight:800;letter-spacing:.13em;color:var(--daun)}
#page-home .home-reviews-heading h2{margin:4px 0;font-size:24px;color:var(--hutan)}
#page-home .home-reviews-heading p{margin:0;font-size:13px}
#page-home .home-review-count{flex:none;padding:7px 12px;border-radius:30px;background:var(--mint);color:var(--daun);font-size:12px;font-weight:800}
#page-home .home-review-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px}
#page-home .home-review-card{min-width:0;padding:17px 18px;border:1px solid #e2ece5;border-radius:15px;background:#fff}
#page-home .home-review-card-top{display:flex;align-items:center;gap:10px}
#page-home .home-review-avatar{width:36px;height:36px;flex:none;display:grid;place-items:center;border-radius:50%;background:#e2f4e9;color:#12845c;font-weight:800}
#page-home .home-review-person{min-width:0;flex:1}
#page-home .home-review-person strong{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:13px;color:var(--hutan)}
#page-home .home-review-person time{display:block;font-size:10px;color:var(--muted)}
#page-home .home-review-stars{margin-left:auto;white-space:nowrap;color:#e6a91d;letter-spacing:1px;font-size:13px}
#page-home .home-review-card p{margin:12px 0 0;font-size:13px;line-height:1.65;color:#526b5e;overflow-wrap:anywhere}
#page-home .home-review-empty{grid-column:1/-1;margin:0;padding:22px;text-align:center;border:1px dashed var(--line);border-radius:14px;font-size:13px}
@media(max-width:900px){#page-home .home-review-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){#page-home .home-reviews{width:calc(100% - 28px);padding:19px 15px;margin-top:25px}#page-home .home-reviews-heading{align-items:flex-start}#page-home .home-reviews-heading h2{font-size:21px}#page-home .home-review-grid{grid-template-columns:1fr;gap:10px}}

/* ===== Rincian pembayaran (struk) ===== */
.receipt{background:#fff;border:1px solid var(--line);border-radius:16px;padding:22px 22px 20px;margin:24px 0 0;box-shadow:0 8px 24px rgba(15,59,42,.06);position:relative}
.receipt-head{text-align:center;padding-bottom:14px;border-bottom:2px dashed var(--line)}
.receipt-head strong{display:block;font-size:18px;color:var(--daun);letter-spacing:-.01em}
.receipt-head span{display:block;font-weight:700;font-size:14px;margin-top:2px}
.receipt-head small{display:block;color:var(--muted);font-size:12px;margin-top:3px}
.receipt-sec{font-size:11px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);margin:16px 0 6px}
.rrow{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;padding:5px 0;font-size:14px}
.rrow span{color:#44594f;min-width:0}
.rrow span small{display:block;color:var(--muted);font-size:12px;margin-top:1px}
.rrow b{white-space:nowrap;color:var(--hutan)}
.rrow.sub{border-top:1px solid var(--line);margin-top:6px;padding-top:9px}
.rrow.sub span,.rrow.sub b{font-weight:800;color:var(--hutan)}
.receipt-div{border:0;border-top:2px dashed var(--line);margin:14px 0 0}
.rtotal{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:14px;padding:14px 16px;background:var(--mint);border-radius:12px}
.rtotal span{font-weight:800;font-size:14px}
.rtotal strong{font-size:22px;font-weight:800;color:var(--daun)}
.receipt-empty{margin:0;padding:6px 0;color:var(--muted);font-size:13px}
.receipt-note{margin:12px 0 0;font-size:12px;color:var(--muted);text-align:center;line-height:1.6}
.receipt .warn{color:#94600c}
@media(max-width:480px){.receipt{padding:18px 14px}.rtotal strong{font-size:19px}}
/* ===== Info metode pembayaran ===== */
.pay-info{margin-top:14px}
.pay-note{background:var(--mint);border:1px solid var(--line);border-radius:12px;padding:12px 14px;font-size:13px;line-height:1.6;margin:0}
.pay-note.warn{background:#fff7e3;border-color:#f1dca6;color:#7a5208}
.pay-amount{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:0 0 10px;padding:12px 14px;border-radius:12px;background:#fff;border:1.5px dashed var(--daun);font-size:13px;font-weight:700}
.pay-amount strong{font-size:18px;color:var(--daun)}
.pay-acc{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:12px 14px;border:1.5px solid var(--line);border-radius:12px;background:#fff;margin-bottom:8px}
.pay-acc small{display:block;color:var(--muted);font-size:12px;margin-top:2px}
.pay-acc b{font-size:14px}
.pay-acc .num{font-size:16px;font-weight:800;letter-spacing:.03em}
.pay-copy{border:1.5px solid var(--daun);background:#fff;color:var(--daun);border-radius:10px;padding:6px 12px;font-size:12px;font-weight:700}
.pay-copy:hover{background:var(--mint)}
.pay-proof{margin-top:14px}
.pay-proof .pay-upload-wrap{position:relative;margin-top:8px}
.pay-proof input[type=file]{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;clip-path:inset(50%);border:0}
.pay-proof .pay-upload-label{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;min-height:54px;padding:14px 18px;border:1.5px solid var(--daun);border-radius:12px;background:var(--daun);color:#fff;font-size:14px;font-weight:800;cursor:pointer;transition:background .2s ease,transform .2s ease,box-shadow .2s ease}
.pay-proof .pay-upload-label:hover{background:#08764f;box-shadow:0 5px 14px rgba(14,125,86,.16);transform:translateY(-1px)}
.pay-proof .pay-upload-label:active{transform:translateY(0)}
.pay-proof .pay-upload-label svg{width:19px;height:19px;flex:0 0 19px}
.pay-proof input[type=file]:focus-visible + .pay-upload-label{outline:3px solid rgba(18,145,99,.25);outline-offset:3px}
.pay-proof .pay-upload-name{display:block;margin-top:8px;color:var(--muted);font-size:12px;line-height:1.5}
.pay-proof-preview{max-width:240px;max-height:240px;object-fit:contain;border:1px solid var(--line);border-radius:12px;margin-top:10px;background:#fff}



/* ===== Bantuan & Ulasan: area khusus, tidak mengubah halaman lain ===== */
#tab-review{min-width:0}
#tab-review .help-heading{display:flex;align-items:center;gap:20px;margin:0 0 22px;padding:4px 4px}
#tab-review .help-heading-icon{width:60px;height:60px;display:grid;place-items:center;flex:none;border-radius:18px;background:#d9f1e4;color:#22a879;font-size:43px}
#tab-review .help-heading h2{margin:0 0 5px;font-size:26px;color:var(--hutan)}
#tab-review .help-heading p{margin:0;font-size:14px}
#tab-review .help-services{border:1px solid var(--line);border-radius:20px;background:rgba(255,255,255,.35);padding:20px 7px 7px;margin-bottom:22px}
#tab-review .help-section-heading{display:flex;gap:15px;align-items:center;padding:0 16px 15px}
#tab-review .help-section-icon{width:38px;height:38px;display:grid;place-items:center;color:#159b70;font-size:29px;font-weight:800}
#tab-review .help-section-heading h3{margin:0 0 3px;font-size:20px;color:#153d3d}
#tab-review .help-section-heading p{margin:0;font-size:13px}
#tab-review .help-search-wrap{padding:0 9px 12px}
#tab-review .help-search-wrap input{width:100%;padding:11px 14px;border:1px solid var(--line);border-radius:12px;background:#fff;color:var(--hutan)}
#tab-review .help-service-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}
#tab-review .help-service-card{align-self:start;min-width:0;border:1px solid #e0ebe4;border-radius:18px;background:#fff;overflow:hidden;box-shadow:0 3px 12px rgba(15,59,42,.025)}
#tab-review .help-service-card summary{min-height:94px;display:flex;align-items:center;gap:13px;padding:15px 16px;list-style:none;cursor:pointer}
#tab-review .help-service-card summary::-webkit-details-marker{display:none}
#tab-review .help-service-card summary>span:nth-child(2){display:flex;flex:1;min-width:0;flex-direction:column;gap:4px}
#tab-review .help-service-card summary b{font-size:13px;color:#173c4b;line-height:1.35}
#tab-review .help-service-card summary small{font-size:12px;line-height:1.45;color:#71818c}
#tab-review .help-service-card summary i{font-style:normal;font-size:25px;color:#355c68;transition:transform .18s}
#tab-review .help-service-card[open] summary i{transform:rotate(90deg)}
#tab-review .help-service-icon{width:54px;height:54px;display:grid;place-items:center;flex:none;border-radius:50%;background:#e5f6ed;color:#159c70;font-size:25px;font-weight:800}
#tab-review .help-service-icon.help-danger{background:#fff0f1;color:#e66a7c}
#tab-review .help-detail{padding:0 18px 17px 83px;color:#5f766b;font-size:12px;line-height:1.75}
#tab-review .help-detail ol{margin:0;padding-left:16px}
#tab-review .help-no-results{padding:18px;text-align:center;font-size:13px}
#tab-review .review-layout{display:grid;gap:16px}
#tab-review .review-form-card{position:relative;display:grid;grid-template-columns:minmax(0,1fr) 290px;gap:12px;min-width:0;overflow:hidden;padding:23px 26px 20px;border:1px solid var(--line);border-radius:20px;background:linear-gradient(110deg,#fff 0%,#fff 68%,#f7fcf9 100%);box-shadow:0 8px 24px rgba(15,59,42,.035)}
#tab-review .review-title-row{grid-column:1/-1;position:relative;z-index:1}
#tab-review .review-title-row>div{display:flex;align-items:center;gap:15px}
#tab-review .review-title-icon{width:32px;height:32px;display:grid;place-items:center;color:#159b70;font-size:29px}
#tab-review .review-title-row h3{margin:0 0 3px;font-size:20px;color:#14533e}
#tab-review .review-title-row p{margin:0;font-size:13px}
#tab-review .review-form-content{position:relative;z-index:1;min-width:0}
#tab-review .review-label,#tab-review .review-form-content .field label{font-size:13px;font-weight:750;color:#164c3c}
#tab-review .rating-stars{gap:8px;margin:5px 0 13px}
#tab-review .rating-star{font-size:35px;color:#d5dfd9}
#tab-review .rating-star.selected{color:#f4b72f}
#tab-review .review-form-content .field{gap:7px}
#tab-review .review-form-content textarea{min-height:74px;border-radius:14px;background:#fff}
#tab-review .review-hint{font-size:11px;color:var(--muted)}
#tab-review .review-submit{margin-top:13px;border-radius:28px;padding:12px 20px}
#tab-review #reviewStatus{margin:8px 0 0;min-height:18px}
#tab-review .review-illustration{position:relative;min-height:205px;display:flex;align-items:center;justify-content:center;align-self:stretch}
#tab-review .review-bin{position:relative;z-index:1;width:112px;height:126px;display:grid;place-items:center;margin-top:24px;border-radius:16px 16px 31px 31px;background:linear-gradient(145deg,#4bc69b,#119b72);border:7px solid #d7f3e6;color:#fff;font-size:49px;box-shadow:0 14px 24px #12845c24}
#tab-review .review-bin-lid{position:absolute;z-index:2;top:46px;width:138px;height:18px;border-radius:15px;background:#32b88c;box-shadow:0 -9px 0 -3px #159b70}
#tab-review .review-heart{position:absolute;top:8px;right:17px;width:67px;height:60px;display:grid;place-items:center;border-radius:50%;background:#fff;color:#f39bb1;font-size:36px;box-shadow:0 5px 15px #174d3818}
#tab-review .review-leaf{position:absolute;color:#76d3b0;font-size:44px}
#tab-review .leaf-one{left:22px;bottom:28px;transform:rotate(25deg)}
#tab-review .leaf-two{right:7px;bottom:15px;transform:rotate(190deg)}
#tab-review .review-history-card{padding:18px 22px;border:1px solid var(--line);border-radius:18px;background:#fff}
#tab-review .review-history-heading{display:flex;justify-content:space-between;align-items:center;gap:10px}
#tab-review .review-history-heading h3{margin:0;font-size:16px}
#tab-review .review-history-heading span{font-size:12px;color:var(--muted)}
#tab-review .my-review-list{margin-top:10px}
#tab-review .review-empty{margin:0;font-size:13px}
#tab-review .my-review-item{padding:12px 0;border-top:1px solid #edf2ee}
#tab-review .my-review-item:first-child{border-top:0}
#tab-review .my-review-meta{display:flex;justify-content:space-between;gap:12px;font-size:11px;color:var(--muted)}
#tab-review .my-review-stars{color:#e6a91d;letter-spacing:2px}
#tab-review .my-review-item p{margin:5px 0 0;font-size:13px;overflow-wrap:anywhere}
@media(max-width:1050px){
 #tab-review .help-service-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
 #tab-review .review-form-card{grid-template-columns:minmax(0,1fr) 210px}
}
@media(max-width:700px){
 #tab-review .review-form-card{grid-template-columns:1fr;padding:19px}
 #tab-review .review-title-row{grid-column:1}
 #tab-review .review-illustration{min-height:155px;grid-row:2}
 #tab-review .review-bin{width:90px;height:100px;font-size:40px}
 #tab-review .review-bin-lid{top:30px;width:112px}
 #tab-review .review-heart{right:calc(50% - 105px);top:0}
}
@media(max-width:560px){
 #tab-review .help-heading{gap:12px}
 #tab-review .help-heading-icon{width:48px;height:48px;font-size:34px;border-radius:14px}
 #tab-review .help-heading h2{font-size:21px}
 #tab-review .help-heading p{font-size:12px}
 #tab-review .help-services{padding:15px 6px 6px}
 #tab-review .help-service-grid{grid-template-columns:1fr}
 #tab-review .help-service-card summary{min-height:82px}
 #tab-review .help-detail{padding-left:20px}
}


/* ===== Tambahan section Landing Page: mengikuti desain ReCycleHub yang ada ===== */
html{scroll-behavior:smooth}
#page-home .home-about,
#page-home .home-faq,
#page-home .home-contact{width:min(100% - 48px,1480px);margin:34px auto 0}
#page-home .home-about{display:grid;grid-template-columns:.78fr 1.22fr;gap:30px;align-items:stretch;padding:25px;background:#fff;border:1px solid var(--line);border-radius:20px;box-shadow:0 8px 24px rgba(15,59,42,.035)}
#page-home .home-about-visual{min-height:300px;padding:28px;border-radius:16px;background:linear-gradient(145deg,#e5f4e9,#cce8d6);display:flex;flex-direction:column;justify-content:center;align-items:flex-start;color:var(--hutan);overflow:hidden;position:relative}
#page-home .home-about-visual:after{content:"";position:absolute;width:230px;height:230px;border:35px solid rgba(18,132,92,.09);border-radius:50%;right:-65px;bottom:-95px}
#page-home .about-symbol{width:76px;height:76px;border-radius:23px;display:grid;place-items:center;background:#fff;color:var(--daun);font-size:46px;margin-bottom:22px;box-shadow:0 8px 24px rgba(15,59,42,.08)}
#page-home .home-about-visual span{font-size:12px;font-weight:700;color:var(--daun);margin-bottom:7px}
#page-home .home-about-visual strong{font-size:clamp(22px,2.4vw,32px);line-height:1.2;max-width:13ch}
#page-home .home-section-kicker{font-size:10px;font-weight:800;letter-spacing:.13em;color:var(--daun)}
#page-home .home-about-copy h2,#page-home .home-section-heading h2,#page-home .home-contact h2{margin:5px 0 10px;font-size:25px;color:var(--hutan)}
#page-home .home-about-copy p,#page-home .home-contact-copy p{font-size:13px;line-height:1.75;margin:8px 0;color:var(--muted)}
#page-home .about-values{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:17px}
#page-home .about-values article{padding:14px;border:1px solid var(--line);border-radius:13px;background:#f9fcfa;display:flex;flex-direction:column;gap:5px}
#page-home .about-values strong{font-size:13px;color:var(--daun)}
#page-home .about-values span{font-size:11px;line-height:1.6;color:var(--muted)}
#page-home .home-faq{padding:25px 26px 27px;border:1px solid var(--line);border-radius:20px;background:#fff;box-shadow:0 8px 24px rgba(15,59,42,.035)}
#page-home .home-section-heading{text-align:center;margin-bottom:19px}
#page-home .home-section-heading p{font-size:13px;margin:0}
#page-home .faq-list{display:grid;grid-template-columns:1fr 1fr;gap:10px}
#page-home .faq-item{align-self:start;border:1px solid #e2ece5;border-radius:13px;background:#fbfefc;overflow:hidden}
#page-home .faq-item summary{position:relative;list-style:none;cursor:pointer;padding:15px 42px 15px 16px;font-size:13px;font-weight:700;color:var(--hutan)}
#page-home .faq-item summary::-webkit-details-marker{display:none}
#page-home .faq-item summary:after{content:"+";position:absolute;right:15px;top:50%;transform:translateY(-50%);width:23px;height:23px;border-radius:50%;display:grid;place-items:center;background:var(--mint);color:var(--daun);font-size:17px}
#page-home .faq-item[open] summary:after{content:"−"}
#page-home .faq-item p{margin:0;padding:0 16px 15px;font-size:12px;line-height:1.7}
#page-home .home-contact{display:grid;grid-template-columns:1.2fr .8fr;gap:24px;align-items:center;padding:27px 30px;border:1px solid var(--line);border-radius:20px;background:linear-gradient(135deg,#fff 0%,#f3faf5 100%);box-shadow:0 8px 24px rgba(15,59,42,.035)}
#page-home .home-contact-copy{max-width:680px}
#page-home .home-contact-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:17px}
#page-home .home-contact-actions .btn{font-size:12px;padding:11px 16px}
#page-home .home-contact-mark{min-height:190px;padding:25px;border-radius:16px;background:#e4f3e9;display:flex;flex-direction:column;justify-content:center;align-items:center;text-align:center;color:var(--hutan)}
#page-home .home-contact-mark span{width:58px;height:58px;display:grid;place-items:center;border-radius:18px;background:#fff;color:var(--daun);font-size:30px;margin-bottom:12px}
#page-home .home-contact-mark strong{font-size:15px}
#page-home .home-contact-mark small{max-width:28ch;margin-top:5px;font-size:11px;line-height:1.6;color:var(--muted)}
.site-footer{margin-top:42px;background:#123e2d;color:#fff}
.footer-inner{width:min(100% - 48px,1480px);margin:auto;padding:38px 0 30px;display:grid;grid-template-columns:1.5fr 1fr 1fr 1fr;gap:30px}
.footer-logo{display:inline-flex;align-items:center;gap:9px;color:#fff;text-decoration:none;font-size:17px}
.footer-logo img{width:38px;height:38px;object-fit:contain;background:#fff;border-radius:50%;padding:3px}
.footer-brand p{max-width:38ch;margin:13px 0 0;color:#c8dfd1;font-size:12px;line-height:1.8}
.footer-links{display:flex;flex-direction:column;align-items:flex-start;gap:10px}
.footer-links strong{font-size:13px;margin-bottom:3px;color:#fff}
.footer-links a,.footer-links span{font-size:12px;color:#c8dfd1;text-decoration:none}
.footer-links a:hover{color:#fff;text-decoration:underline}
.footer-links small{font-size:10px;line-height:1.6;color:#a9c9b6}
.footer-bottom{width:min(100% - 48px,1480px);margin:auto;padding:15px 0 18px;border-top:1px solid rgba(255,255,255,.16);display:flex;justify-content:space-between;gap:12px;color:#b8d2c2;font-size:10px}
@media(max-width:900px){
 #page-home .home-about{grid-template-columns:1fr 1.4fr;gap:18px}
 .footer-inner{grid-template-columns:1.4fr 1fr 1fr;gap:22px}
 .footer-links:last-child{grid-column:2/4}
}
@media(max-width:700px){
 #page-home .home-about,#page-home .home-faq,#page-home .home-contact{width:calc(100% - 32px)}
 #page-home .home-about{grid-template-columns:1fr;padding:17px;gap:18px}
 #page-home .home-about-visual{min-height:190px;padding:22px}
 #page-home .about-symbol{width:58px;height:58px;font-size:35px;margin-bottom:13px}
 #page-home .about-values{grid-template-columns:1fr}
 #page-home .home-faq{padding:20px 16px}
 #page-home .faq-list{grid-template-columns:1fr}
 #page-home .home-contact{grid-template-columns:1fr;padding:21px}
 .footer-inner{width:calc(100% - 36px);grid-template-columns:1fr 1fr}
 .footer-brand{grid-column:1/-1}
 .footer-links:last-child{grid-column:auto}
 .footer-bottom{width:calc(100% - 36px);flex-direction:column}
}
@media(max-width:560px){
 #page-home .home-about,#page-home .home-faq,#page-home .home-contact{margin-top:25px}
 #page-home .home-about-copy h2,#page-home .home-section-heading h2,#page-home .home-contact h2{font-size:21px}
 #page-home .home-contact-actions .btn{flex:1}
}
@media(max-width:1050px){
 header{padding-left:4%;padding-right:4%}
 nav{gap:15px}
 nav a{font-size:12px}
}
@media(max-width:760px){
 header{height:auto;min-height:68px;flex-wrap:wrap;gap:8px;padding-top:10px;padding-bottom:10px}
 header nav{order:3;width:100%;justify-content:center;gap:14px;flex-wrap:wrap}
 header nav a{font-size:11px}
}

/* ===== Edukasi daur ulang (halaman lengkap) ===== */
.edu-lead{max-width:780px;margin:0 auto 22px;text-align:center;color:var(--muted);font-size:16px;line-height:1.75}
.edu-nav{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin:0 0 8px}
.edu-nav a{padding:8px 14px;border-radius:999px;background:#fff;border:1px solid var(--line);color:var(--hutan);font-size:13px;font-weight:600;text-decoration:none}
.edu-nav a:hover{background:var(--mint);border-color:#b9d8c6}
.edu-section{margin:38px 0 0;scroll-margin-top:90px}
.edu-title{margin:0 0 14px;font-size:clamp(21px,2.6vw,27px);color:var(--hutan)}
.edu-sub{margin:-4px 0 16px;color:var(--muted);line-height:1.7;max-width:820px}
.edu-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(235px,1fr));gap:16px}
.edu-grid-sm{grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}
.edu-card{background:#fff;border:1px solid var(--line);border-radius:20px;padding:20px;box-shadow:0 3px 14px rgba(14,59,46,.04)}
.edu-card h4{margin:10px 0 6px;font-size:17px;color:var(--hutan)}
.edu-card p{margin:0;color:var(--muted);line-height:1.7;font-size:14px}
.edu-ico{display:grid;place-items:center;width:46px;height:46px;border-radius:14px;background:var(--mint);font-size:22px}
.edu-list{margin:10px 0 0;padding-left:18px;color:var(--muted);font-size:13px;line-height:1.7}
#page-education .feature>div{padding:6px 6px 12px}
.edu-types{display:grid;gap:12px}
.edu-type{background:#fff;border:1px solid var(--line);border-radius:18px;overflow:hidden}
.edu-type summary{display:flex;align-items:center;gap:12px;padding:15px 18px;cursor:pointer;list-style:none;font-size:15px}
.edu-type summary::-webkit-details-marker{display:none}
.edu-type summary::after{content:"+";margin-left:auto;font-size:22px;color:var(--daun);font-weight:700}
.edu-type[open] summary::after{content:"\2212"}
.edu-badge{display:inline-block;min-width:92px;text-align:center;padding:6px 12px;border-radius:999px;font-size:12px;font-weight:800;color:#fff}
.b-plastik{background:#2f8f6b}.b-kertas{background:#c08a2c}.b-kardus{background:#9b6a3f}.b-kaca{background:#3b86a8}.b-logam{background:#6b7a86}.b-elek{background:#5b66b8}.b-b3{background:#c2544b}.b-lain{background:#7d8f86}
.edu-cols{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;padding:4px 18px 18px}
.edu-cols>div{background:var(--bg);border-radius:14px;padding:14px 16px}
.edu-cols h5{margin:0 0 8px;font-size:13px}
.edu-cols h5.yes{color:#14744f}.edu-cols h5.no{color:#b3382f}.edu-cols h5.tip{color:#8a5a00}
.edu-cols ul{margin:0;padding-left:18px;color:#3d5a4d;font-size:13.5px;line-height:1.7}
.edu-table-wrap{overflow-x:auto;background:#fff;border:1px solid var(--line);border-radius:18px}
.edu-table{width:100%;border-collapse:collapse;min-width:560px;font-size:14px}
.edu-table th{background:var(--mint);color:var(--hutan);text-align:left;padding:12px 16px;font-size:12.5px}
.edu-table td{padding:12px 16px;border-top:1px solid #edf3ef;color:#3d5a4d}
.edu-table .code{display:inline-grid;place-items:center;width:32px;height:32px;border-radius:50%;background:var(--hutan);color:#fff;font-weight:800}
.lv{padding:4px 11px;border-radius:999px;font-size:12px;font-weight:700}
.lv.good{background:#e1f5ea;color:#14744f}.lv.mid{background:#fff3d6;color:#8a5a00}.lv.hard{background:#fde8e5;color:#b3382f}
.edu-time{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;display:flex;flex-direction:column;gap:4px}
.edu-time b{color:var(--hutan)}.edu-time span{color:var(--muted);font-size:13px;line-height:1.5}
.edu-check{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:10px}
.edu-check label{display:flex;gap:10px;align-items:center;background:#fff;border:1px solid var(--line);border-radius:14px;padding:13px 16px;font-size:14px;cursor:pointer}
.edu-check input{width:18px;height:18px;accent-color:var(--daun);flex:0 0 auto}
.edu-myth .mk{display:inline-block;padding:3px 10px;border-radius:999px;background:#fde8e5;color:#b3382f;font-size:11px;font-weight:800}
.edu-myth .fk{display:inline-block;margin-right:4px;padding:2px 9px;border-radius:999px;background:#e1f5ea;color:#14744f;font-size:11px;font-weight:800}
.edu-faq{display:grid;gap:10px}
.edu-faq details{background:#fff;border:1px solid var(--line);border-radius:16px;padding:0 18px}
.edu-faq summary{padding:15px 0;cursor:pointer;font-weight:700;color:var(--hutan);list-style:none;display:flex;justify-content:space-between;gap:12px}
.edu-faq summary::-webkit-details-marker{display:none}
.edu-faq summary::after{content:"+";color:var(--daun);font-size:20px;line-height:1}
.edu-faq details[open] summary::after{content:"\2212"}
.edu-faq p{margin:0 0 16px;color:var(--muted);line-height:1.75;font-size:14px}
.edu-cta{display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap;margin:40px 0 10px;padding:26px 30px;border-radius:24px;background:linear-gradient(120deg,#0e3b2e,#12845c);color:#fff}
.edu-cta h3{margin:0 0 4px;font-size:22px}.edu-cta p{margin:0;opacity:.9}
.edu-cta .btn{background:#fff;color:var(--hutan);border-color:#fff}
@media(max-width:860px){.edu-cols{grid-template-columns:1fr}.edu-type summary{flex-wrap:wrap}}

/* ===== Tanya Admin (Pusat Bantuan) ===== */
.support-card{margin:26px 0;padding:22px;border:1px solid var(--line);border-radius:22px;background:#fff;box-shadow:0 3px 14px rgba(14,59,46,.04)}
.support-thread{display:flex;flex-direction:column;gap:8px;max-height:340px;min-height:120px;overflow-y:auto;padding:14px;border-radius:16px;background:var(--bg);margin:14px 0}
.support-empty{margin:auto;text-align:center;color:var(--muted);font-size:13.5px;line-height:1.6;padding:18px}
.support-day{align-self:center;font-size:11px;color:var(--muted);background:#fff;border-radius:999px;padding:3px 12px;margin:4px 0}
.support-msg{max-width:82%;padding:10px 14px;border-radius:16px;font-size:14px;line-height:1.55;word-break:break-word}
.support-msg small{display:block;margin-top:3px;font-size:11px;opacity:.7}
.support-msg.me{align-self:flex-end;background:var(--daun);color:#fff;border-bottom-right-radius:5px}
.support-msg.admin{align-self:flex-start;background:#fff;border:1px solid var(--line);color:var(--hutan);border-bottom-left-radius:5px}
.support-msg.admin b{display:block;font-size:11.5px;color:var(--daun);margin-bottom:2px}
.support-form{display:flex;gap:10px;align-items:flex-end}
.support-form textarea{flex:1;min-height:48px;max-height:130px;resize:vertical;padding:12px 14px;border:1.5px solid var(--line);border-radius:14px;font:inherit}
.support-form textarea:focus{outline:none;border-color:var(--daun)}
.btn.danger-outline{background:#fff;color:#b3382f;border:1.5px solid #e9b8b2}
.btn.danger-outline:hover{background:#fff0ed}
.order-foot{flex-wrap:wrap;gap:8px}
@media(max-width:600px){.support-form{flex-direction:column;align-items:stretch}}
</style>

<style>
/* Chat delete action and refreshed ReCycleHub notice surfaces */
.chat-message{position:relative;padding-bottom:26px}
.chat-message .chat-delete-btn{position:absolute;right:10px;bottom:7px;border:0;background:transparent;color:inherit;opacity:.78;font-size:10px;font-weight:700;padding:2px 0;cursor:pointer}
.chat-message:not(.mine) .chat-delete-btn{color:#b93838}
.chat-message.mine .chat-delete-btn{color:#fff}
.chat-message .chat-delete-btn:hover{opacity:1;text-decoration:underline}
.notice-card,.confirm-card{border-radius:26px;box-shadow:0 28px 85px rgba(5,36,23,.30)}
.notice-icon,.confirm-icon{border-radius:23px}
.notice-button,.confirm-btn{border-radius:14px}
</style>

<style>
.side-count{margin-left:auto;min-width:20px;padding:1px 6px;border-radius:99px;background:#e65c5c;color:#fff;font-size:11px;font-weight:800;text-align:center}
.notif-tools{display:flex;justify-content:flex-end;margin-bottom:10px}
.notif-item{border:1px solid var(--line);border-radius:12px;padding:12px 14px;margin-bottom:10px;background:#fff}
.notif-item.unread{background:#eef8f2;border-color:#b9d9c8;cursor:pointer}
.notif-item .notif-title{font-weight:800;font-size:14px}
.notif-item .notif-msg{margin-top:4px;font-size:13px;color:var(--muted);line-height:1.5}
.notif-item small{display:block;margin-top:6px;color:#7a9187;font-size:11px}
.notif-toast{position:fixed;right:20px;bottom:20px;max-width:340px;background:#0e3b2e;color:#fff;padding:13px 16px;border-radius:12px;box-shadow:0 10px 30px #0003;z-index:9999;font-size:13px;line-height:1.45;opacity:0;transform:translateY(10px);pointer-events:none;transition:.2s}
.notif-toast.show{opacity:1;transform:translateY(0)}
</style>
<style id="sidebar-flush">
/* Sidebar dashboard user menempel di kiri layar (sama seperti admin), tidak lagi mengambang sebagai kartu */
@media(min-width:901px){
  #page-dashboard > .container{width:auto;max-width:none;margin:0 0 0 260px;padding:0 4% 0 32px}
  #page-dashboard .layout{display:block}
  #page-dashboard .sidebar{position:fixed;left:0;top:72px;bottom:0;width:260px;z-index:5;border-radius:0;border-width:0 1px 0 0;padding:16px 14px;overflow-y:auto;overflow-x:hidden;overscroll-behavior:contain;scrollbar-width:thin}
  #page-dashboard .side-link.active::before{left:-14px}
}
</style>
<style id="back-dashboard-style">
.back-dashboard{display:inline-flex;align-items:center;gap:10px;margin:0 0 18px;padding:6px 18px 6px 6px;border:1.5px solid var(--line);border-radius:999px;background:#fff;color:var(--hutan);font:inherit;font-weight:700;font-size:14px;cursor:pointer;box-shadow:0 2px 8px #0e3b2e0f;transition:transform .15s,box-shadow .15s,border-color .15s,background .15s}
.back-dashboard.hidden{display:none}
.back-dashboard .bd-ico{width:32px;height:32px;border-radius:50%;display:grid;place-items:center;background:var(--mint);color:var(--daun);transition:transform .15s,background .15s,color .15s}
.back-dashboard:hover{border-color:var(--daun);box-shadow:0 6px 16px #12845c26;transform:translateY(-1px)}
.back-dashboard:hover .bd-ico{background:var(--daun);color:#fff;transform:translateX(-2px)}
.back-dashboard:active{transform:translateY(0)}
.back-dashboard:focus-visible{outline:3px solid #f4b72f;outline-offset:2px}
</style>
</head>

<body>

<div class="notice-overlay" id="noticeOverlay" role="dialog" aria-modal="true" aria-labelledby="noticeTitle">
  <div class="notice-card" id="noticeCard" data-type="info">
    <div class="notice-icon" id="noticeIcon">i</div>
    <h3 class="notice-title" id="noticeTitle">Informasi</h3>
    <p class="notice-message" id="noticeMessage"></p>
    <button type="button" class="notice-button" id="noticeButton" onclick="closeNotice()">Mengerti</button>
  </div>
</div>

<div class="confirm-overlay" id="confirmOverlay" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
  <div class="confirm-card">
    <div class="confirm-icon">?</div>
    <h3 class="confirm-title" id="confirmTitle">Konfirmasi</h3>
    <p class="confirm-message" id="confirmMessage"></p>
    <div class="confirm-actions">
      <button type="button" class="confirm-btn cancel" id="confirmCancel" onclick="closeConfirm()">Batal</button>
      <button type="button" class="confirm-btn accept" id="confirmAccept">Ya, Keluar</button>
    </div>
  </div>
</div>

<div class="confirm-overlay" id="photoSourceOverlay" role="dialog" aria-modal="true" aria-labelledby="photoSourceTitle">
  <div class="confirm-card">
    <div class="confirm-icon">📷</div>
    <h3 class="confirm-title" id="photoSourceTitle">Pilih Foto Profil</h3>
    <p class="confirm-message">Kamu ingin mengambil foto dari mana?</p>
    <div class="photo-source-actions">
      <button type="button" class="btn outline" onclick="choosePhotoSource('camera')">Buka Kamera</button>
      <button type="button" class="btn primary" onclick="choosePhotoSource('gallery')">Buka Galeri</button>
      <button type="button" class="photo-source-cancel" onclick="closePhotoSource()">Batal</button>
    </div>
  </div>
</div>
<div class="camera-permission-overlay" id="cameraPermissionOverlay" role="dialog" aria-modal="true" aria-labelledby="cameraPermissionTitle">
  <div class="camera-permission-card">
    <div class="camera-permission-icon" aria-hidden="true">📷</div>
    <h3 id="cameraPermissionTitle">Izinkan Akses Kamera</h3>
    <p>ReCycleHub membutuhkan izin kamera untuk mengambil foto profil secara langsung.</p>
    <div class="camera-permission-actions">
      <button type="button" class="deny" onclick="denyUserCamera()">Tidak</button>
      <button type="button" class="allow" onclick="allowUserCamera()">Izinkan</button>
    </div>
  </div>
</div>
<div class="camera-capture-overlay" id="cameraCaptureOverlay" role="dialog" aria-modal="true" aria-labelledby="cameraCaptureTitle">
  <div class="camera-capture-card">
    <h3 id="cameraCaptureTitle">Ambil Foto Profil</h3>
    <p>Posisikan wajah di kamera, lalu tekan Ambil Foto.</p>
    <video id="userCameraVideo" autoplay playsinline></video>
    <div class="camera-capture-actions">
      <button type="button" class="take" onclick="captureUserPhoto()">Ambil Foto</button>
      <button type="button" class="cancel" onclick="closeUserCamera()">Batal</button>
    </div>
  </div>
</div>

<header>
  <a href="#" class="logo" onclick="goHome();return false"><img src="img/logo.png?v=20261115" alt="ReCycleHub"></a>

  <nav>
    <a href="#" id="navHome" onclick="goHome();return false">Beranda</a>
    <a href="#" onclick="showPage('prices');return false">Harga</a>
    <a href="#" onclick="showPage('education');return false">Edukasi</a>
    <a href="#tentang-kami" onclick="return scrollHomeSection('tentang-kami')">Tentang Kami</a>
    <a href="#faq" onclick="return scrollHomeSection('faq')">FAQ</a>
    <a href="#hubungi-kami" onclick="return scrollHomeSection('hubungi-kami')">Hubungi Kami</a>
  </nav>

  <div id="navActions">
    <button class="btn outline" onclick="showPage('login')">Masuk</button>
    <button class="btn primary" onclick="showPage('register')">Daftar</button>
  </div>
</header>

<!-- BERANDA -->
<main id="page-home">
  <section class="hero">
    <div class="container">
      <div class="hero-panel">
        <div class="hero-copy">
          <span class="tag">♻ Mulai dari rumah</span>
          <h1>Ubah Sampah Jadi Manfaat</h1>
          <p>Jadwalkan penjemputan dari rumah, pantau perjalanan kurir, dan lihat hasil penimbangan sampah dengan mudah dan transparan.</p>
          <div class="hero-buttons">
            <button class="btn primary" onclick="startBooking()">Jadwalkan Penjemputan</button>
            <button class="btn outline" onclick="showPage('education')">Lihat Cara Kerja</button>
          </div>
        </div>
        <div class="hero-art">
          <img src="img/hero-sebelum-login.png" alt="Ilustrasi penjemputan sampah daur ulang">
          <div class="ticket">
            <b>Contoh estimasi</b>
            <div class="trow"><span>Plastik 5 kg</span><span>Rp15.000</span></div>
          </div>
        </div>
      </div>
      <div class="features">
        <div class="feature"><img src="img/icon-penjemputan.png" alt=""><div><h3>Tanpa Repot</h3><p>Kurir menjemput sampah langsung dari rumah.</p></div></div>
        <div class="feature"><img src="img/icon-harga.png" alt=""><div><h3>Nilai Transparan</h3><p>Hasil penimbangan dan harga terlihat jelas.</p></div></div>
        <div class="feature"><img src="img/icon-dampak.png" alt=""><div><h3>Dampak Nyata</h3><p>Sampah terpilah membantu lingkungan lebih bersih.</p></div></div>
      </div>
      <h2 class="sec-title">Cara kerja</h2>
      <ol class="steps">
        <li><img src="img/icon-penjemputan.png" alt=""><b>Pilih jenis dan jadwal</b><span>Isi alamat dan waktu yang cocok.</span></li>
        <li><img src="img/icon-lacak.png" alt=""><b>Kurir datang</b><span>Pantau statusnya dan chat kurir.</span></li>
        <li><img src="img/icon-berat.svg" alt=""><b>Sampah ditimbang</b><span>Nilai akhir mengikuti berat aktual.</span></li>
        <li><img src="img/icon-berat.svg" alt=""><b>Hasil penimbangan</b><span>Lihat nilai dan transaksi setelah penjemputan diverifikasi.</span></li>
      </ol>

      <section class="home-about" id="tentang-kami" aria-labelledby="aboutTitle">
        <div class="home-about-visual" aria-hidden="true">
          <div class="about-symbol">♻</div>
          <span>Mulai dari langkah kecil</span>
          <strong>Untuk bumi yang lebih bersih.</strong>
        </div>
        <div class="home-about-copy">
          <span class="home-section-kicker">MENGENAL KAMI</span>
          <h2 id="aboutTitle">Tentang ReCycleHub</h2>
          <p>ReCycleHub merupakan platform layanan pengelolaan dan penjemputan sampah yang hadir untuk memudahkan masyarakat mengelola sampah secara bertanggung jawab. Melalui layanan penjemputan yang praktis, kami mengajak masyarakat untuk memilah, mengumpulkan, dan mendaur ulang sampah agar memiliki nilai guna kembali.</p>
          <p>Kami percaya perubahan besar dapat dimulai dari langkah kecil. Dengan memanfaatkan teknologi dan meningkatkan kesadaran masyarakat, ReCycleHub berkomitmen mendukung lingkungan yang lebih bersih, sehat, dan berkelanjutan.</p>
          <div class="about-values">
            <article><strong>Visi</strong><span>Menjadi platform pengelolaan sampah yang inovatif dan terpercaya untuk lingkungan yang bersih dan berkelanjutan.</span></article>
            <article><strong>Misi</strong><span>Memudahkan penjemputan sampah, meningkatkan kesadaran pemilahan, serta mendorong daur ulang yang bertanggung jawab.</span></article>
          </div>
        </div>
      </section>

      <section class="home-reviews" aria-labelledby="homeReviewsTitle">
        <div class="home-reviews-heading">
          <div>
            <span class="home-reviews-kicker">CERITA PENGGUNA</span>
            <h2 id="homeReviewsTitle">Apa Kata Mereka?</h2>
            <p>Pengalaman nyata dari pengguna ReCycleHub.</p>
          </div>
          <span class="home-review-count" id="homeReviewCount">0 ulasan</span>
        </div>
        <div class="home-review-grid" id="homeReviewList">
          <p class="home-review-empty">Ulasan pengguna akan ditampilkan di sini.</p>
        </div>
      </section>

      <section class="home-faq" id="faq" aria-labelledby="faqTitle">
        <div class="home-section-heading">
          <span class="home-section-kicker">BUTUH INFORMASI?</span>
          <h2 id="faqTitle">Pertanyaan yang Sering Diajukan</h2>
          <p>Temukan jawaban seputar layanan ReCycleHub.</p>
        </div>
        <div class="faq-list">
          <details class="faq-item">
            <summary>Apa itu ReCycleHub?</summary>
            <p>ReCycleHub adalah platform layanan pengelolaan dan penjemputan sampah yang membantu masyarakat mengelola sampah dengan lebih mudah, praktis, dan bertanggung jawab.</p>
          </details>
          <details class="faq-item">
            <summary>Bagaimana cara menggunakan layanan ReCycleHub?</summary>
            <p>Buat akun, masuk ke ReCycleHub, pilih layanan penjemputan, isi informasi jenis sampah serta lokasi dan jadwal penjemputan, lalu kirim pesanan.</p>
          </details>
          <details class="faq-item">
            <summary>Berapa minimal dan maksimal berat sampah yang dapat dijemput?</summary>
            <p>Berat sampah dalam satu pesanan adalah minimal 3 kg dan maksimal 100 kg.</p>
          </details>
          <details class="faq-item">
            <summary>Bagaimana cara mengetahui status pesanan?</summary>
            <p>Pengguna dapat memantau perkembangan pesanan melalui menu Lacak Pesanan setelah masuk ke akun ReCycleHub.</p>
          </details>
          <details class="faq-item">
            <summary>Apakah harga sampah dapat diketahui sebelum penjemputan?</summary>
            <p>Informasi harga dapat dilihat pada menu Harga. Nilai akhir transaksi mengikuti hasil penimbangan aktual dan ketentuan harga yang berlaku.</p>
          </details>
          <details class="faq-item">
            <summary>Apakah ReCycleHub menyediakan bukti transaksi?</summary>
            <p>Ya. Nota atau bukti transaksi dapat dilihat melalui informasi pesanan setelah proses penjemputan dan verifikasi selesai.</p>
          </details>
          <details class="faq-item">
            <summary>Bagaimana jika saya mengalami kendala?</summary>
            <p>Masuk ke akun ReCycleHub dan gunakan menu Pusat Bantuan untuk melihat informasi bantuan atau menghubungi admin.</p>
          </details>
        </div>
      </section>

      <section class="home-contact" id="hubungi-kami" aria-labelledby="contactTitle">
        <div class="home-contact-copy">
          <span class="home-section-kicker">KAMI SIAP MEMBANTU</span>
          <h2 id="contactTitle">Hubungi Kami</h2>
          <p>Punya pertanyaan, saran, atau mengalami kendala saat menggunakan layanan ReCycleHub? Kami ingin memastikan pengalaman Anda tetap mudah dan nyaman.</p>
          <p>Silakan masuk ke akun ReCycleHub dan kunjungi menu Pusat Bantuan untuk memperoleh bantuan terkait layanan, pesanan, maupun kendala penggunaan.</p>
          <div class="home-contact-actions">
            <button class="btn primary" type="button" onclick="showPage('login')">Masuk ke Pusat Bantuan</button>
            <button class="btn outline" type="button" onclick="showPage('register')">Buat Akun</button>
          </div>
        </div>
        <div class="home-contact-mark" aria-hidden="true">
          <span>✉</span>
          <strong>Ada yang ingin ditanyakan?</strong>
          <small>Tim ReCycleHub siap membantu melalui Pusat Bantuan.</small>
        </div>
      </section>
    </div>
  </section>
<footer class="site-footer">
  <div class="footer-inner">
    <div class="footer-brand">
      <a href="#" class="footer-logo" onclick="showPage('home');return false">
        <img src="img/logo.png?v=20261115" alt="ReCycleHub">
        <strong>ReCycleHub</strong>
      </a>
      <p>Kelola sampah dengan mudah, ciptakan lingkungan yang lebih bersih. Bersama ReCycleHub, mulai langkah kecil untuk masa depan yang lebih berkelanjutan.</p>
    </div>
    <div class="footer-links">
      <strong>Navigasi</strong>
      <a href="#" onclick="showPage('home');return false">Beranda</a>
      <a href="#" onclick="return scrollHomeSection('tentang-kami')">Tentang Kami</a>
      <a href="#" onclick="return scrollHomeSection('faq')">FAQ</a>
      <a href="#" onclick="return scrollHomeSection('hubungi-kami')">Hubungi Kami</a>
    </div>
    <div class="footer-links">
      <strong>Layanan</strong>
      <a href="#" onclick="showPage('prices');return false">Harga</a>
      <a href="#" onclick="showPage('education');return false">Edukasi</a>
      <a href="#" onclick="startBooking();return false">Jadwalkan Penjemputan</a>
    </div>
    <div class="footer-links">
      <strong>Informasi</strong>
      <span>Kebijakan Privasi</span>
      <span>Syarat &amp; Ketentuan</span>
      <small>Informasi kebijakan dapat ditambahkan sesuai ketentuan operasional ReCycleHub.</small>
    </div>
  </div>
  <div class="footer-bottom">
    <span>© 2026 ReCycleHub. All Rights Reserved.</span>
    <span>Bersama Menjaga Bumi, Mulai dari Sekarang.</span>
  </div>
</footer>
</main>



<!-- LOGIN -->
<section id="page-login" class="hidden">
  <form class="auth" action="login_proses.php" method="POST">
    <input type="hidden" name="login_type" value="user">
    <div class="logo">
      <img src="img/logo.png?v=20261115" alt="ReCycleHub">
    </div>
    <h2>Selamat Datang!</h2>
    <p style="text-align:center">Masuk untuk melanjutkan perjalanan daur ulangmu.</p>

    <div class="field">
  <label>Email</label>
  <input id="loginEmail" type="email" name="email" placeholder="Masukkan email" required>
</div>
<div class="field">
  <label>Kata Sandi</label>
  <div class="password-wrap"><input id="loginPassword" type="password" name="password" placeholder="Masukkan kata sandi" required><button type="button" class="password-toggle" onclick="togglePassword('loginPassword',this)" aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button></div>
</div>

    <p style="text-align:right"><a href="#" onclick="showPage('forgot');return false">Lupa kata sandi?</a></p>
    <button class="btn primary">Masuk</button>
    <p id="loginNotice" class="notice"></p>
    <p class="auth-switch">Belum punya akun? <a href="#" onclick="showPage('register');return false">Daftar di sini</a></p>
  </form>
</section>

<!-- DAFTAR -->
<section id="page-register" class="hidden">
  <form class="auth" action="register_proses.php" method="POST" onsubmit="return validateRegistration()">
    <div class="logo">
      <img src="img/logo.png?v=20261115" alt="ReCycleHub">
    </div>
    <h2>Buat Akun Baru</h2>

    <div class="field">
      <label>Nama Lengkap</label>
      <input id="regName" name="name" required placeholder="Nama lengkap">
    </div>
    <div class="field">
      <label>Email</label>
      <input id="regEmail" name="email" type="email" required placeholder="Alamat email">
    </div>
    <div class="field">
      <label>Nomor Telepon</label>
      <input id="regPhone" name="phone" type="tel" required placeholder="Nomor telepon">
    </div>
    <div class="field">
      <label>Kata Sandi</label>
      <div class="password-wrap"><input id="regPassword" name="password" type="password" minlength="6" required placeholder="Minimal 6 karakter" autocomplete="new-password"><button type="button" class="password-toggle" onclick="togglePassword('regPassword',this)" aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button></div>
    </div>
    <div class="field">
      <label>Konfirmasi Kata Sandi</label>
      <div class="password-wrap"><input id="regPasswordConfirm" name="password_confirmation" type="password" minlength="6" required placeholder="Ulangi kata sandi" autocomplete="new-password"><button type="button" class="password-toggle" onclick="togglePassword('regPasswordConfirm',this)" aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button></div>
    </div>

    <button class="btn primary">Daftar</button>
    <p id="registerNotice" class="notice"></p>
    <p class="auth-switch">Sudah punya akun? <a href="#" onclick="showPage('login');return false">Masuk di sini</a></p>
  </form>
</section>

<!-- LUPA PASSWORD -->
<section id="page-forgot" class="hidden">
  <form class="auth" onsubmit="forgotPassword(event)">
    <h2>Lupa Kata Sandi?</h2>
    <p>Kami tidak mengirim apa pun ke email. Cukup isi email akun dan <b>nomor telepon yang terdaftar</b>, lalu buat kata sandi baru.</p>
    <div class="field">
      <label for="forgotEmail">Email Akun</label>
      <input type="email" id="forgotEmail" autocomplete="username" required>
    </div>
    <div class="field">
      <label for="forgotPhone">Nomor Telepon Terdaftar</label>
      <input type="tel" id="forgotPhone" inputmode="tel" placeholder="Contoh: 081234567890" required>
    </div>
    <div class="field">
      <label for="forgotNew">Kata Sandi Baru</label>
      <input type="password" id="forgotNew" minlength="6" autocomplete="new-password" required>
    </div>
    <div class="field">
      <label for="forgotConfirm">Ulangi Kata Sandi Baru</label>
      <input type="password" id="forgotConfirm" minlength="6" autocomplete="new-password" required>
    </div>
    <button class="btn primary" id="forgotBtn">Atur Ulang Kata Sandi</button>
    <p id="forgotNotice" class="notice"></p>
    <p class="hint" style="margin-top:10px">Nomor telepon tidak cocok atau sudah tidak dipakai? Hubungi admin ReCycleHub.</p>
    <p class="auth-switch"><a href="#" onclick="showPage('login');return false">Kembali ke login</a></p>
  </form>
</section>

<!-- DASHBOARD -->
<section id="page-dashboard" class="page hidden">
  <div class="container">
    <div class="page-title">
      <h2>Dashboard</h2>
      <p>Kelola penjemputan dan pantau kontribusimu untuk bumi.</p>
    </div>

    <div class="layout">
      <aside class="sidebar">
        <div class="side-heading">Menu utama</div>

        <button class="side-link active" onclick="dashboardTab('overview',this)">
          <img src="img/icon-beranda.png" alt=""> Beranda
        </button>
        <button class="side-link" onclick="startBooking()">
          <img src="img/icon-penjemputan.png" alt=""> Pesan Penjemputan
        </button>
        <button class="side-link" onclick="dashboardTab('orders',this)">
          <img src="img/icon-lacak.png" alt=""> Lacak Pesanan
        </button>
        <button class="side-link" onclick="dashboardTab('chat',this)">
          <img src="img/icon-chat.png" alt=""> Chat Pelanggan & Kurir
        </button>
        <button class="side-link" id="sideWallet" onclick="dashboardTab('wallet',this)">
          <img src="img/icon-harga.png" alt=""> Penarikan Uang
        </button>
        <button class="side-link" onclick="dashboardTab('history',this)">
          <img src="img/icon-riwayat.png" alt=""> Riwayat Pesanan
        </button>
        <button class="side-link" onclick="showPage('prices')">
          <img src="img/icon-harga.png" alt=""> Harga Sampah
        </button>
        <button class="side-link" onclick="showPage('education')">
          <img src="img/icon-edukasi.png" alt=""> Edukasi Daur Ulang
        </button>
        <button class="side-link" onclick="dashboardTab('notifications',this)">
          <img src="img/icon-notifikasi.png" alt=""> Notifikasi <span id="sideNotifCount" class="side-count hidden"></span>
        </button>
        <button class="side-link" onclick="dashboardTab('profile',this)">
          <img src="img/icon-profil.png" alt=""> Profil Saya
        </button>
        <button class="side-link" onclick="dashboardTab('review',this)">
          <img src="img/icon-bantuan.png" alt=""> Bantuan & Ulasan
        </button>
        <button class="side-link" onclick="logoutUser()"><img src="img/icon-keluar.png" alt=""> Keluar</button>
      </aside>

      <div class="content">
        <div id="tab-overview">
          <div class="welcome">
            <div>
              <h2>Halo, <span id="welcomeName">Pengguna</span>! 🌿</h2>
              <p>Selamat datang kembali di ReCycleHub.</p>
            </div>

          </div>

          <div class="stats stats-4">
            <div class="stat earn">
              <img src="img/icon-harga.png" alt="">
              <p>Saldo Uang Sampah</p>
              <strong id="totalEarned">Rp0</strong>
              <button type="button" class="btn small" style="margin-top:8px" onclick="dashboardTab('wallet', document.getElementById('sideWallet'))">Tarik Uang</button>
            </div>
            <div class="stat">
              <img src="img/icon-berat.svg" alt="">
              <p>Total Sampah Terkumpul</p>
              <strong id="totalWeight">0 kg</strong>
            </div>
            <div class="stat">
              <img src="img/icon-lacak.png" alt="">
              <p>Pesanan Aktif</p>
              <strong id="activeOrders">0</strong>
            </div>
            <div class="stat">
              <img src="img/icon-berat.svg" alt="">
              <p>Pesanan Selesai</p>
              <strong id="completedOrders">0</strong>
            </div>
          </div>

          <div class="card">
            <h3>Pesanan Terbaru</h3>
            <div id="recentOrders"></div>
            <button class="btn outline" onclick="dashboardTab('orders')">Lihat Semua Pesanan</button>
          </div>
        </div>

        <div id="tab-wallet" class="hidden">
          <div class="page-title"><h2>Penarikan Uang Sampah</h2><p>Tarik uang dari sampah yang sudah kamu setorkan ke e-wallet pribadimu (OVO, GoPay, atau DANA).</p></div>
          <div class="card">
            <h3>Uang yang Kamu Dapat dari Sampah</h3>
            <p class="hint">Setiap pesanan yang selesai dijemput, kamu mendapat uang sebesar <b>berat sampah &times; harga per kg</b> (harga ditetapkan admin, lihat menu Harga Sampah). Penarikan minimal <b>Rp10.000</b>. Setelah penjemputan selesai, uangnya bisa kamu tarik ke e-wallet pribadi (OVO, GoPay, atau DANA); admin yang mengonfirmasi penarikannya.</p>
            <div id="wdBox"></div>
            <h4 style="margin:16px 0 4px">Uang per pesanan</h4>
            <div id="earnList" class="earn-list"></div>
            <h4 style="margin:16px 0 4px">Riwayat penarikan</h4>
            <div id="wdList" class="earn-list"></div>
          </div>

        </div>

        <div id="tab-orders" class="hidden">
          <div class="card">
            <h3>Lacak Pesanan</h3>
            <p>Pantau status pesanan penjemputanmu.</p>
            <div id="allOrders"></div>
          </div>
        </div>

        <div id="tab-history" class="hidden">
          <div class="card">
            <h3>Riwayat Pesanan</h3>
            <div id="historyOrders"></div>
          </div>
        </div>

        <div id="tab-chat" class="hidden">
          <div class="card chat-card">
            <div class="chat-top">
              <div>
                <h3>Chat dengan Kurir</h3>
                <p>Hubungi kurir yang bertugas pada pesananmu.</p>
              </div>
              <select id="chatOrder" onchange="selectChat(this.value)"></select>
            </div>
            <div id="chatInfo" class="chat-info"></div>
            <div id="chatMessages" class="chat-box"></div>
            <form class="chat-form" onsubmit="sendChat(event)">
              <input id="chatInput" placeholder="Tulis pesan..." autocomplete="off" required>
              <button class="btn primary">Kirim</button>
            </form>
          </div>
        </div>

        <div id="tab-notifications" class="hidden">
          <div class="card">
            <h3>Notifikasi</h3>
            <div id="notificationsList"><p>Belum ada notifikasi baru.</p></div>
          </div>
        </div>

        <div id="tab-profile" class="hidden">
          <form class="card" onsubmit="saveProfile(event)">
            <h3>Informasi Profil</h3>
            <div class="profile-photo-row">
              <img id="profilePhotoPreview" class="profile-photo" src="img/icon-profil.png" alt="Foto profil">
              <div><strong>Foto Profil</strong><p class="hint">JPG, PNG, atau WEBP maksimal 3 MB.</p>
                <button type="button" class="btn outline small" onclick="askChangePhoto()">Ganti Foto Profil</button>
              </div>
            </div>
            <div class="form-grid">
              <div class="field full"><label for="profileName">Nama Lengkap</label><input id="profileName" maxlength="100" required></div>
              <div class="field full"><label for="profileEmail">Email</label><input id="profileEmail" disabled></div>
              <div class="field full"><label for="profilePhone">Nomor Telepon</label><input id="profilePhone" inputmode="tel" required></div>
            </div>
            <button class="btn primary" style="margin-top:18px">Simpan Perubahan</button>
            <p id="profileNotice" class="notice" role="status" aria-live="polite"></p>
          </form>
          <div class="card">
            <h3>Keamanan Akun</h3><p>Atur kata sandi dan akun yang sedang kamu gunakan.</p>
            <div class="security-menu">
              <button type="button" class="security-item" onclick="toggleSecurityPanel('passwordPanel')"><span class="security-icon">🔒</span><span><strong>Ganti Kata Sandi</strong><small>Perbarui kata sandi akunmu</small></span><span class="security-arrow">›</span></button>
              <button type="button" class="security-item" onclick="toggleSecurityPanel('switchPanel')"><span class="security-icon">⇄</span><span><strong>Ganti Akun</strong><small>Masuk menggunakan akun lain</small></span><span class="security-arrow">›</span></button>
              <button type="button" class="security-item danger-item" onclick="logoutUser()"><span class="security-icon">↪</span><span><strong>Keluar Akun</strong><small>Logout dari ReCycleHub</small></span><span class="security-arrow">›</span></button>
            </div>
            <form id="passwordPanel" class="security-panel hidden" onsubmit="changePassword(event)">
              <h4>Ganti Kata Sandi</h4>
              <div class="field"><label for="oldPassword">Kata Sandi Lama</label><div class="password-wrap"><input id="oldPassword" type="password" autocomplete="current-password" required><button type="button" class="password-toggle" onclick="togglePassword('oldPassword',this)" aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button></div></div>
              <div class="field"><label for="newPassword">Kata Sandi Baru</label><div class="password-wrap"><input id="newPassword" type="password" minlength="6" autocomplete="new-password" required><button type="button" class="password-toggle" onclick="togglePassword('newPassword',this)" aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button></div></div>
              <div class="field"><label for="confirmNewPassword">Konfirmasi Kata Sandi Baru</label><div class="password-wrap"><input id="confirmNewPassword" type="password" minlength="6" autocomplete="new-password" required><button type="button" class="password-toggle" onclick="togglePassword('confirmNewPassword',this)" aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button></div></div>
              <button class="btn primary" style="margin-top:14px">Simpan Kata Sandi</button><p id="passwordNotice" class="notice" role="status" aria-live="polite"></p>
            </form>
            <form id="switchPanel" class="security-panel hidden" onsubmit="switchAccount(event)">
              <h4>Ganti Akun</h4>
              <div class="field"><label for="switchEmail">Email Akun</label><input id="switchEmail" type="email" autocomplete="username" required></div>
              <div class="field"><label for="switchPassword">Kata Sandi</label><div class="password-wrap"><input id="switchPassword" type="password" autocomplete="current-password" required><button type="button" class="password-toggle" onclick="togglePassword('switchPassword',this)" aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button></div></div>
              <button class="btn primary" style="margin-top:14px">Ganti Akun</button><p id="switchNotice" class="notice" role="status" aria-live="polite"></p>
            </form>
          </div>
          <input id="profilePhotoCamera" type="file" accept="image/*" capture="user" class="hidden" onchange="previewProfilePhoto(this)">
          <input id="profilePhotoGallery" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" onchange="previewProfilePhoto(this)">
        </div>

        <div id="tab-review" class="hidden">
          <div class="help-heading">
            <div class="help-heading-icon">♻</div>
            <div><h2>Bantuan &amp; Ulasan</h2><p>Temukan informasi yang kamu butuhkan atau bagikan pendapatmu tentang ReCycleHub.</p></div>
          </div>

          <section class="help-services" aria-labelledby="helpServicesTitle">
            <div class="help-section-heading">
              <span class="help-section-icon">▦</span>
              <div><h3 id="helpServicesTitle">Daftar Layanan</h3><p>Berikut adalah daftar layanan dan panduan yang tersedia di ReCycleHub:</p></div>
            </div>
            <div class="help-search-wrap">
              <input id="helpSearch" type="search" placeholder="Cari panduan atau informasi..." oninput="filterHelpServices()" aria-label="Cari layanan bantuan">
            </div>
            <div class="help-service-grid" id="helpServiceGrid">
              <details class="help-service-card" data-search="panduan penggunaan cara menggunakan fitur recyclehub awal selesai">
                <summary><span class="help-service-icon">▣</span><span><b>Panduan Penggunaan</b><small>Cara menggunakan fitur ReCycleHub dari awal sampai selesai.</small></span><i>›</i></summary>
                <div class="help-detail"><ol><li>Masuk ke akun ReCycleHub atau buat akun baru.</li><li>Pilih menu <b>Pesan Penjemputan</b> untuk mengisi alamat, jadwal, dan jenis sampah.</li><li>Periksa ringkasan pesanan dan kirim permintaan penjemputan.</li><li>Pantau prosesnya melalui menu <b>Lacak Pesanan</b> dan hubungi kurir lewat menu chat jika diperlukan.</li></ol></div>
              </details>
              <details class="help-service-card" data-search="cara pemesanan penjemputan sampah pesan jadwal alamat">
                <summary><span class="help-service-icon">🚚</span><span><b>Cara Pemesanan Penjemputan</b><small>Panduan membuat pesanan penjemputan sampah.</small></span><i>›</i></summary>
                <div class="help-detail"><ol><li>Buka menu <b>Pesan Penjemputan</b>.</li><li>Pilih jenis sampah dan masukkan perkiraan beratnya.</li><li>Isi alamat lengkap serta pilih tanggal dan waktu penjemputan.</li><li>Periksa estimasi biaya, lalu kirim pesanan.</li></ol></div>
              </details>
              <details class="help-service-card" data-search="jenis ketentuan sampah diterima organik anorganik daur ulang">
                <summary><span class="help-service-icon">♻</span><span><b>Jenis dan Ketentuan Sampah</b><small>Jenis sampah yang diterima dan ketentuannya.</small></span><i>›</i></summary>
                <div class="help-detail">Pilih jenis sampah yang tersedia pada formulir pemesanan. Pastikan sampah sudah dipisahkan berdasarkan jenisnya, dalam kondisi aman, dan tidak tercampur sisa makanan atau cairan. Jenis yang dapat dipilih mengikuti daftar pada halaman pemesanan.</div>
              </details>
              <details class="help-service-card" data-search="informasi tarif pembayaran harga jarak biaya penjemputan">
                <summary><span class="help-service-icon">▤</span><span><b>Informasi Tarif dan Pembayaran</b><small>Penjelasan tarif, jarak, dan biaya penjemputan.</small></span><i>›</i></summary>
                <div class="help-detail">Di halaman pemesanan kamu melihat dua hal: <b>uang yang kamu terima</b> (berat sampah &times; harga per kg di menu <b>Harga Sampah</b>) dan <b>ongkos penjemputan</b> (tarif kendaraan &times; jarak). Kamu bisa memesan untuk hari ini, besok, atau hari berikutnya (Senin&ndash;Sabtu; Minggu libur) dan tidak bisa memilih hari yang sudah lewat. Jam yang tampil mengikuti shift kurir pada tanggal itu. Sistem memilih kurir yang bertugas, lalu ongkos dibayar <b>langsung ke kurir tersebut</b> (seluruh ongkos menjadi pendapatan kurir, nominalnya ditampilkan sebelum memesan): transfer / e-wallet ke rekeningnya lalu unggah bukti, atau tunai saat penjemputan. Untuk transfer, kurir yang memeriksa buktimu; bila belum sesuai kamu diminta mengunggah ulang. Bila kurir sakit/izin, sistem menggantinya otomatis. Uang dari sampah masuk ke saldomu setelah penjemputan selesai dan bisa kamu tarik ke e-wallet pribadimu: OVO, GoPay, atau DANA (dikonfirmasi admin).</div>
              </details>
              <details class="help-service-card" data-search="pelacakan pesanan status posisi kurir lacak">
                <summary><span class="help-service-icon">⌖</span><span><b>Pelacakan Pesanan</b><small>Cara melihat status dan posisi kurir.</small></span><i>›</i></summary>
                <div class="help-detail">Buka menu <b>Lacak Pesanan</b> untuk memeriksa status pesanan. Informasi pesanan juga dapat dilihat kembali di menu <b>Riwayat Pesanan</b>. Gunakan fitur chat untuk berkomunikasi dengan kurir apabila tersedia.</div>
              </details>
              <details class="help-service-card" data-search="pembatalan pesanan ketentuan cara membatalkan uang kembali refund">
                <summary><span class="help-service-icon help-danger">×</span><span><b>Pembatalan Pesanan</b><small>Ketentuan dan cara membatalkan pesanan.</small></span><i>›</i></summary>
                <div class="help-detail">Pesanan dapat dibatalkan sendiri lewat tombol <b>Batalkan pesanan</b> di menu <b>Lacak Pesanan</b>, selama status belum <i>Menuju Lokasi</i>. <b>Uang yang sudah dibayarkan tidak dapat dikembalikan</b> setelah pesanan dibatalkan. Bila kurir sudah berangkat, tombol tidak tersedia; tanyakan ke admin lewat kolom <b>Tanya Admin</b> di bawah.</div>
              </details>
              <details class="help-service-card" data-search="jarak area jangkauan layanan kabupaten bogor lokasi jauh">
                <summary><span class="help-service-icon">⌖</span><span><b>Jangkauan Area Layanan</b><small>Wilayah yang bisa dijemput.</small></span><i>›</i></summary>
                <div class="help-detail">Penjemputan melayani area <b>Jabodetabek</b> (Jakarta, Bogor, Depok, Tangerang, Bekasi). Lokasi di luar Jabodetabek tidak bisa dipesan.</div>
              </details>
              <details class="help-service-card" data-search="lupa kata sandi password reset ganti sandi">
                <summary><span class="help-service-icon">🔒</span><span><b>Lupa Kata Sandi</b><small>Cara mengatur ulang kata sandi.</small></span><i>›</i></summary>
                <div class="help-detail">Di halaman masuk, pilih <b>Lupa kata sandi?</b>, isi email akun dan nomor telepon yang terdaftar, lalu buat kata sandi baru. Tidak ada email yang dikirim. Jika nomor sudah tidak dipakai, tanyakan ke admin.</div>
              </details>
            </div>
            <p id="helpNoResults" class="help-no-results hidden">Panduan tidak ditemukan. Coba kata kunci lain.</p>
          </section>

          <section class="support-card" id="supportSection" aria-labelledby="supportTitle">
            <div class="help-section-heading">
              <span class="help-section-icon">💬</span>
              <div><h3 id="supportTitle">Tanya Admin</h3><p>Pertanyaanmu langsung masuk ke admin ReCycleHub. Jawabannya muncul di sini dan kamu mendapat notifikasi.</p></div>
            </div>
            <div class="support-thread" id="supportThread" aria-live="polite"><div class="support-empty">Memuat percakapan...</div></div>
            <form class="support-form" onsubmit="sendSupport(event)">
              <textarea id="supportText" maxlength="1000" placeholder="Tulis pertanyaan atau kendalamu..." required></textarea>
              <button class="btn primary" id="supportBtn">Kirim ke Admin</button>
            </form>
          </section>

          <section class="review-layout" aria-labelledby="reviewSectionTitle">
            <form class="review-form-card" onsubmit="submitReview(event)">
              <div class="review-title-row">
                <div><span class="review-title-icon">★</span><div><h3 id="reviewSectionTitle">Ulasan &amp; Penilaian</h3><p>Bagaimana pengalamanmu menggunakan ReCycleHub?</p></div></div>
              </div>
              <div class="review-form-content">
                <label class="review-label">Penilaian</label>
                <div class="rating-stars" role="group" aria-label="Pilih bintang penilaian">
                  <button type="button" class="rating-star" data-rating="1" aria-label="1 bintang" aria-pressed="false" onclick="setRating(1)">★</button>
                  <button type="button" class="rating-star" data-rating="2" aria-label="2 bintang" aria-pressed="false" onclick="setRating(2)">★</button>
                  <button type="button" class="rating-star" data-rating="3" aria-label="3 bintang" aria-pressed="false" onclick="setRating(3)">★</button>
                  <button type="button" class="rating-star" data-rating="4" aria-label="4 bintang" aria-pressed="false" onclick="setRating(4)">★</button>
                  <button type="button" class="rating-star" data-rating="5" aria-label="5 bintang" aria-pressed="false" onclick="setRating(5)">★</button>
                </div>
                <div class="field"><label for="reviewText">Saran dan Kritik</label><textarea id="reviewText" placeholder="Tulis saranmu..." required maxlength="1000"></textarea><small class="review-hint">Maksimal 1.000 karakter. Masukanmu membantu kami berkembang.</small></div>
                <button class="btn primary review-submit" type="submit">➤ &nbsp; Kirim Ulasan</button>
                <p id="reviewStatus" class="notice" role="status" aria-live="polite"></p>
              </div>
              <div class="review-illustration" aria-hidden="true"><span class="review-heart">♥</span><div class="review-bin-lid"></div><div class="review-bin">♻</div><span class="review-leaf leaf-one">◢</span><span class="review-leaf leaf-two">◢</span></div>
            </form>
            <div class="review-history-card">
              <div class="review-history-heading"><h3>Ulasan Saya</h3><span id="reviewCount">0 ulasan</span></div>
              <div id="myReviewList" class="my-review-list"><p class="review-empty">Ulasan yang kamu kirim akan muncul di sini.</p></div>
            </div>
          </section>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- PESAN PENJEMPUTAN -->
<section id="page-booking" class="page hidden">
  <div class="container">
    <button type="button" class="back-dashboard hidden" onclick="showPage('dashboard')" aria-label="Kembali ke Dashboard"><span class="bd-ico"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></span><span class="bd-txt">Kembali ke Dashboard</span></button>
    <div class="page-title">
      <h2>Pesan Penjemputan</h2>
      <p>Pilih lokasi di peta, jenis sampah, dan jadwal penjemputan.</p>
    </div>

    <div id="bookingLoginGate" class="card hidden">
      <h3>Masuk untuk Memesan</h3>
      <p>Kamu perlu masuk atau mendaftar sebelum mengirim pesanan.</p>
      <button class="btn primary" onclick="showPage('login')">Masuk</button>
      <button class="btn outline" onclick="showPage('register')">Daftar</button>
    </div>

    <div id="bookingFormArea" class="hidden">
      <form id="bookingForm" onsubmit="submitBooking(event)">
        <div class="layout">
          <div>
            <div class="card">
              <h3><img class="h-ico" src="img/icon-lacak.png" alt=""> Alamat Penjemputan</h3>
              <div class="field">
                <label>Alamat Lengkap</label>
                <textarea id="address" required placeholder="Masukkan alamat rumah atau lokasi penjemputan"></textarea>
              </div>

              <div class="field" style="margin-top:14px">
                <label>Kecamatan / Area</label>
                <input id="district" required placeholder="Contoh: Gunung Putri, Bogor">
              </div>

              <div class="field" style="margin-top:14px">
                <label>Cari lokasi di peta</label>
                <input id="mapSearch" placeholder="Contoh: Gunung Putri, Bogor">
              </div>

              <div class="map-actions">
                <button type="button" class="btn outline" onclick="searchMap()">Cari di Peta</button>
                <button type="button" class="btn outline" onclick="useMyLocation()">Gunakan Lokasi Saya</button>
              </div>

              <div class="map-shell">
                <iframe id="mapFrame" class="map" width="100%" height="440"
                  title="Peta lokasi penjemputan"
                  loading="eager"
                  src="https://www.openstreetmap.org/export/embed.html?bbox=106.910044%2C-6.455369%2C106.970044%2C-6.395369&layer=mapnik&marker=-6.425369%2C106.940044">
                </iframe>
              </div>

              <p class="hint">Cari alamat penjemputan atau gunakan GPS agar titik lokasi dapat dihitung jaraknya dari ReCycleHub. Layanan penjemputan tersedia di area <b>Jabodetabek</b> (Jakarta, Bogor, Depok, Tangerang, Bekasi).</p>
              <div class="booking-summary" style="margin-top:12px" aria-live="polite">
                <div class="sumrow"><span>Titik ReCycleHub</span><strong>-6.425369, 106.940044</strong></div>
                <div class="sumrow"><span>Titik penjemputan</span><strong id="pickupCoordinateLabel">Belum dipilih</strong></div>
                <div class="sumrow sumtotal"><span>Jarak rute ke ReCycleHub</span><strong id="pickupRouteDistance">Menunggu lokasi</strong></div>
                <p id="pickupDistanceMessage" class="hint" style="margin-bottom:0">Pilih lokasi penjemputan melalui pencarian peta atau GPS.</p>
              </div>
              <input type="hidden" id="latitude">
              <input type="hidden" id="longitude">
            </div>

            <div class="card">
              <h3>Jenis Sampah</h3>
              <div class="waste-grid">
                <?php foreach ($wasteList as $w): ?>
                <label class="waste-option">
                  <input type="checkbox" name="waste" value="<?php echo h_esc($w['name']); ?>" data-price="<?php echo (int)$w['price_per_kg']; ?>" onchange="updateEstimate()">
                  <img src="<?php echo h_esc(waste_icon($w['name'], $w['category'])); ?>" alt="">
                  <span><?php echo h_esc($w['name']); ?><small>Rp<?php echo number_format((int)$w['price_per_kg'], 0, ',', '.'); ?>/kg</small></span>
                </label>
                <?php endforeach; ?>
                <?php if (!$wasteList): ?><p class="hint">Belum ada jenis sampah yang tersedia. Silakan coba lagi nanti.</p><?php endif; ?>
              </div>

              <div class="field" style="margin-top:18px">
                <label>Estimasi Berat per Jenis Sampah (kg)</label>
                <div id="wasteWeightFields" class="waste-weight-fields">
                  <p class="hint">Pilih jenis sampah terlebih dahulu. Kolom berat akan muncul untuk setiap jenis yang dipilih.</p>
                </div>
                <input id="weight" type="hidden" value="0">
                <p class="hint">Total berat saat ini: <strong id="totalWasteWeight">0 kg</strong>. Total minimal 3 kg dan maksimal 12.000 kg.</p>
              </div>
            </div>
          </div>

          <div>
            <div class="card">
              <h3><img class="h-ico" src="img/icon-jadwal.png" alt=""> Jadwal Penjemputan</h3>
              <div class="form-grid">
                <div class="field full">
                  <label>Tanggal</label>
                  <input id="pickupDate" type="date" required>
                  <small class="hint">Bisa untuk hari ini, besok, atau hari berikutnya (maks. 30 hari). Penjemputan Senin&ndash;Sabtu, <b>hari Minggu libur</b>. Pesanan untuk hari berikutnya tetap diproses pada tanggal yang kamu pilih.</small>
                </div>
                <div class="field full">
                  <label>Waktu</label>
                  <select id="pickupTime" required>
                    <option value="">Pilih tanggal dulu</option>
                  </select>
                  <small class="hint" id="slotHint">Pilih jam mana pun yang tersedia. Pesananmu diproses dan dijemput pada tanggal &amp; jam yang kamu pilih. Kurir shift Pagi bertugas 08.00&ndash;12.00 (jam 08.00&ndash;10.00 dan 10.00&ndash;12.00), kurir shift Siang 13.00&ndash;17.00 (jam 13.00&ndash;15.00 dan 15.00&ndash;17.00).</small>
                </div>
                <div class="field full">
                  <label>Catatan Tambahan</label>
                  <textarea id="notes" placeholder="Contoh: sampah sudah dipisahkan"></textarea>
                </div>
              </div>

              <div class="card" style="padding:16px;margin-top:16px">
                <h3>💳 Bayar Ongkos ke Kurir</h3>
                <p class="hint" style="margin:0 0 10px">Setelah memilih tanggal &amp; jam, sistem memilih kurir yang bertugas. Ongkos penjemputan dibayar <b>langsung ke kurir itu</b>: transfer / e-wallet ke rekeningnya (dengan bukti), atau <b>tunai saat penjemputan</b>. Uang dari sampahmu masuk ke saldomu setelah penjemputan selesai.</p>
                <div id="courierPick" class="pay-info"></div>
                <div class="field">
                  <label>Pilih metode</label>
                  <select id="paymentMethod" required onchange="renderPaymentInfo()">
                    <option value="Transfer Bank">Transfer Bank</option>
                    <option value="E-Wallet">E-Wallet</option>
                    <option value="Tunai">Bayar di tempat (tunai ke kurir)</option>
                  </select>
                </div>

                <div id="paymentInfo" class="pay-info" aria-live="polite"></div>

                <div id="paymentProofBox" class="field pay-proof hidden">
                  <label for="paymentProof">Upload Bukti Pembayaran <b style="color:#b44739">(wajib)</b></label>
                  <div class="pay-upload-wrap">
                    <input type="file" id="paymentProof" accept="image/jpeg,image/png,image/webp" onchange="handleProofChange(event)" aria-label="Pilih foto bukti pembayaran">
                    <label for="paymentProof" class="pay-upload-label">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5"/><path d="M4 15.5v3A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5v-3"/></svg>
                      <span>Kirim Foto</span>
                    </label>
                    <span class="pay-upload-name" id="paymentProofName">Belum ada foto dipilih · JPG, PNG, atau WEBP (maks. 5 MB)</span>
                  </div>
                  <img id="paymentProofPreview" class="pay-proof-preview hidden" alt="Pratinjau bukti transfer">
                  <p class="hint">Format gambar (JPG/PNG), maksimal 5 MB. Bukti ini diperiksa oleh kurir yang bertugas. Bila belum sesuai, kurir akan memintamu mengunggah ulang.</p>
                </div>
              </div>

              <div class="receipt" id="paymentReceipt" aria-live="polite">
                <div class="receipt-head">
                  <strong>ReCycleHub</strong>
                  <span>Rincian Pembayaran</span>
                  <small id="receiptDate"></small>
                </div>

                <div class="receipt-sec">Uang yang Kamu Terima (estimasi)</div>
                <div id="receiptItems"><p class="receipt-empty">Belum ada jenis sampah dipilih.</p></div>
                <div class="rrow sub"><span>Estimasi uang dari sampah (<span id="receiptWeight" style="display:inline">0 kg</span>)<small>Masuk ke akunmu setelah penjemputan selesai</small></span><b id="receiptWasteTotal">Rp0</b></div>

                <hr class="receipt-div">

                <div class="receipt-sec">Ongkos Penjemputan (dibayar sekarang)</div>
                <div class="rrow"><span>Kendaraan<small id="receiptVehicleNote">Dipilih otomatis sesuai berat sampah</small></span><b id="receiptVehicle">-</b></div>
                <div class="rrow"><span>Jarak ke lokasi</span><b id="receiptDistance">-</b></div>
                <div class="rrow"><span>Tarif kendaraan</span><b id="receiptRate">-</b></div>
                <div class="rrow sub"><span>Ongkos Penjemputan<small id="receiptFeeFormula"></small></span><b id="receiptFee">Rp0</b></div>
                <div class="rrow share"><span>&bull; Langsung untuk kurir (<span id="receiptCourierPct" style="display:inline">100</span>%)</span><b id="receiptCourierFee">Rp0</b></div>
                <div class="rrow share" id="receiptPlatformRow"><span>&bull; Biaya layanan ReCycleHub</span><b id="receiptPlatformFee">Rp0</b></div>

                <div class="rtotal"><span>TOTAL DIBAYAR SEKARANG</span><strong id="receiptGrandTotal">Rp0</strong></div>
                <p class="receipt-note" id="receiptNote">Yang dibayar hanya ongkos penjemputan. Uang dari sampah kamu terima setelah selesai.</p>
              </div>

              <div class="total-box">
                <p>Estimasi Uang yang Kamu Terima</p>
                <strong id="estimatedValue">Rp0</strong>
                <p>Jenis sampah dipilih: <span id="selectedCount">0 jenis</span></p>
                <p>Ongkos penjemputan yang dibayar sekarang: <strong id="estimatedNet" style="font-size:18px">Rp0</strong></p>
                <p class="hint">Uang akhir mengikuti berat sampah yang sebenarnya dan harga per kg yang ditetapkan admin.</p>
              </div>
              <button class="btn primary" style="width:100%">Bayar Ongkos &amp; Konfirmasi Pesanan</button>
            </div>
          </div>
        </div>
      </form>
    </div>
  </div>
</section>

<!-- HARGA -->
<section id="page-prices" class="page hidden">
  <div class="container">
    <button type="button" class="back-dashboard hidden" onclick="showPage('dashboard')" aria-label="Kembali ke Dashboard"><span class="bd-ico"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></span><span class="bd-txt">Kembali ke Dashboard</span></button>
    <div class="page-title">
      <h2>Daftar Harga Sampah</h2>
      <p>Harga per kilogram mengikuti daftar resmi ReCycleHub dan selalu diperbarui. Nilai akhir mengikuti hasil penimbangan.</p>
    </div>
    <div class="card">
      <?php foreach ($wasteList as $w): ?>
      <div class="order"><img src="<?php echo h_esc(waste_icon($w['name'], $w['category'])); ?>" alt=""><div><strong><?php echo h_esc($w['name']); ?></strong><small>Per kilogram<?php echo $w['category'] && $w['category'] !== $w['name'] ? ' · ' . h_esc($w['category']) : ''; ?></small></div><strong>Rp<?php echo number_format((int)$w['price_per_kg'], 0, ',', '.'); ?></strong></div>
      <?php endforeach; ?>
      <?php if (!$wasteList): ?><p class="muted-note">Belum ada jenis sampah yang tersedia.</p><?php endif; ?>
    </div>
  </div>
</section>

<!-- EDUKASI -->
<section id="page-education" class="page hidden">
  <div class="container">
    <button type="button" class="back-dashboard hidden" onclick="showPage('dashboard')" aria-label="Kembali ke Dashboard"><span class="bd-ico"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></span><span class="bd-txt">Kembali ke Dashboard</span></button>
    <div class="education-banner">
      <img src="img/banner-sambutan.png" alt="Ilustrasi sambutan ReCycleHub">
      <h2>Edukasi Daur Ulang</h2>
    </div>
    <p class="edu-lead">Daur ulang yang benar dimulai dari rumah. Pelajari cara memilah, membersihkan, dan menyiapkan sampah agar lebih mudah dijemput, bernilai lebih tinggi, dan benar-benar bisa diolah kembali.</p>

    <nav class="edu-nav" aria-label="Lompat ke bagian edukasi">
      <a href="#edu-mengapa" onclick="eduJump(event,'edu-mengapa')">Mengapa Daur Ulang</a>
      <a href="#edu-langkah" onclick="eduJump(event,'edu-langkah')">3 Langkah</a>
      <a href="#edu-jenis" onclick="eduJump(event,'edu-jenis')">Panduan Jenis Sampah</a>
      <a href="#edu-plastik" onclick="eduJump(event,'edu-plastik')">Kode Plastik</a>
    </nav>

    <section class="edu-section" id="edu-mengapa">
      <h3 class="edu-title">Mengapa Daur Ulang Penting?</h3>
      <div class="edu-grid">
        <article class="edu-card"><span class="edu-ico">🗑️</span><h4>Mengurangi timbunan</h4><p>Sampah yang dipilah dan didaur ulang tidak berakhir di tempat pembuangan akhir, sehingga TPA lebih lama bisa dipakai dan risiko bau serta pencemaran air tanah berkurang.</p></article>
        <article class="edu-card"><span class="edu-ico">⚡</span><h4>Menghemat sumber daya</h4><p>Membuat produk dari bahan daur ulang umumnya memerlukan energi dan bahan baku baru yang lebih sedikit dibandingkan membuat dari nol, terutama untuk logam dan kertas.</p></article>
        <article class="edu-card"><span class="edu-ico">🌊</span><h4>Menjaga sungai dan laut</h4><p>Plastik yang lepas ke lingkungan terurai sangat lambat dan terpecah menjadi serpihan kecil (mikroplastik). Memilahnya sejak dari rumah mencegah plastik terbawa ke saluran air.</p></article>
        <article class="edu-card"><span class="edu-ico">💰</span><h4>Bernilai ekonomi</h4><p>Sampah anorganik yang bersih dan terpilah punya harga. Lewat ReCycleHub kamu mendapat nilai rupiah dan poin dari setiap penjemputan yang selesai, sekaligus membantu ekonomi sirkular.</p></article>
      </div>
    </section>

    <section class="edu-section" id="edu-langkah">
      <h3 class="edu-title">3 Langkah Mudah Mulai Daur Ulang</h3>
      <div class="features">
        <div class="feature"><div><h3>1. Pilah Sampah</h3><p>Pisahkan sampah berdasarkan jenisnya.</p><ul class="edu-list"><li>Siapkan 3–4 wadah atau karung: plastik, kertas/kardus, kaca, logam.</li><li>Sampah organik (sisa makanan) dan sampah anorganik jangan dicampur.</li><li>Barang elektronik dan baterai disimpan terpisah.</li></ul></div><img src="img/edukasi-pilah-sampah.png" alt="Ilustrasi memilah sampah berdasarkan jenisnya"></div>
        <div class="feature"><div><h3>2. Bersihkan</h3><p>Bersihkan kemasan dari sisa makanan.</p><ul class="edu-list"><li>Bilas singkat botol, kaleng, dan wadah, lalu tiriskan sampai kering.</li><li>Tidak perlu dicuci sampai bersih mengkilap, cukup tidak berbau dan tidak berisi sisa.</li><li>Pastikan kertas dan kardus tetap kering.</li></ul></div><img src="img/edukasi-bersihkan.png" alt="Ilustrasi membersihkan kemasan sampah"></div>
        <div class="feature"><div><h3>3. Setorkan</h3><p>Jadwalkan penjemputan sampah daur ulang.</p><ul class="edu-list"><li>Pilih jenis, isi perkiraan berat, dan tentukan lokasi di peta.</li><li>Kurir datang sesuai jadwal dan membawa sampahmu.</li><li>Pantau status di menu Lacak Pesanan, nilai dihitung dari penimbangan.</li></ul></div><img src="img/edukasi-setorkan.png" alt="Ilustrasi menyetorkan sampah daur ulang"></div>
      </div>
    </section>

    <section class="edu-section" id="edu-jenis">
      <h3 class="edu-title">Panduan per Jenis Sampah</h3>
      <p class="edu-sub">Jenis yang bisa dipesan mengikuti daftar yang tersedia di halaman <b>Pesan Penjemputan</b>. Panduan di bawah membantu kamu menyiapkan setiap jenis dengan benar.</p>
      <div class="edu-types">
        <details class="edu-type" open>
          <summary><span class="edu-badge b-plastik">Plastik</span><b>Botol, galon, dan wadah plastik</b></summary>
          <div class="edu-cols">
            <div><h5 class="yes">Boleh disetor</h5><ul><li>Botol air mineral dan minuman (PET)</li><li>Galon, jeriken, ember, dan baskom</li><li>Gelas dan wadah makanan bersih</li><li>Kantong plastik yang bersih dan kering</li></ul></div>
            <div><h5 class="no">Hindari</h5><ul><li>Plastik berminyak atau penuh sisa makanan</li><li>Sachet dan kemasan berlapis (multilayer) yang sulit diolah, nilainya rendah</li><li>Styrofoam kotor</li></ul></div>
            <div><h5 class="tip">Tips</h5><ul><li>Bilas, tiriskan, lalu remukkan botol agar hemat ruang</li><li>Pisahkan tutup dari botol bila bisa</li><li>Kelompokkan botol bening terpisah dari yang berwarna</li></ul></div>
          </div>
        </details>
        <details class="edu-type">
          <summary><span class="edu-badge b-kertas">Kertas</span><b>HVS, koran, buku, dan majalah</b></summary>
          <div class="edu-cols">
            <div><h5 class="yes">Boleh disetor</h5><ul><li>Kertas HVS dan kertas fotokopi</li><li>Koran, majalah, dan buku bekas</li><li>Kertas kantor dan amplop</li></ul></div>
            <div><h5 class="no">Hindari</h5><ul><li>Kertas basah, berjamur, atau berminyak</li><li>Struk thermal (kertas licin)</li><li>Tisu bekas dan kertas berlapis plastik atau foil</li></ul></div>
            <div><h5 class="tip">Tips</h5><ul><li>Simpan di tempat kering dan jauh dari air</li><li>Ikat rapi agar tidak berserakan</li><li>Lepas penjepit atau pita plastik besar</li></ul></div>
          </div>
        </details>
        <details class="edu-type">
          <summary><span class="edu-badge b-kardus">Kardus</span><b>Dus kemasan dan karton</b></summary>
          <div class="edu-cols">
            <div><h5 class="yes">Boleh disetor</h5><ul><li>Dus kemasan barang dan makanan kering</li><li>Karton gelombang (kardus tebal)</li></ul></div>
            <div><h5 class="no">Hindari</h5><ul><li>Kardus basah atau berjamur</li><li>Dus pizza yang berminyak</li></ul></div>
            <div><h5 class="tip">Tips</h5><ul><li>Lipat dan pipihkan agar muat banyak</li><li>Lepas lakban dan staples besar</li><li>Ikat dengan tali, tumpuk rapi</li></ul></div>
          </div>
        </details>
        <details class="edu-type">
          <summary><span class="edu-badge b-kaca">Kaca</span><b>Botol dan toples kaca</b></summary>
          <div class="edu-cols">
            <div><h5 class="yes">Boleh disetor</h5><ul><li>Botol minuman, sirup, dan saus dari kaca</li><li>Toples kaca</li></ul></div>
            <div><h5 class="no">Hindari</h5><ul><li>Cermin, kaca jendela, dan lampu bohlam</li><li>Keramik dan piring pecah (bahan berbeda)</li></ul></div>
            <div><h5 class="tip">Tips</h5><ul><li>Bilas dan lepaskan tutup logam atau plastik</li><li>Pecahan kaca dibungkus koran tebal dan beri catatan &ldquo;pecahan kaca&rdquo; agar kurir aman</li><li>Susun botol utuh di dalam kardus</li></ul></div>
          </div>
        </details>
        <details class="edu-type">
          <summary><span class="edu-badge b-logam">Logam</span><b>Kaleng, besi, dan aluminium</b></summary>
          <div class="edu-cols">
            <div><h5 class="yes">Boleh disetor</h5><ul><li>Kaleng minuman dan makanan</li><li>Besi tua, seng, kawat, dan tembaga</li><li>Panci atau peralatan logam bekas</li></ul></div>
            <div><h5 class="no">Hindari</h5><ul><li>Kaleng aerosol atau gas yang masih berisi</li><li>Logam tajam tanpa pembungkus</li></ul></div>
            <div><h5 class="tip">Tips</h5><ul><li>Bilas kaleng dan pipihkan</li><li>Tempelkan magnet: yang menempel biasanya besi, yang tidak menempel biasanya aluminium; pisahkan keduanya</li><li>Bungkus ujung yang tajam</li></ul></div>
          </div>
        </details>
        <details class="edu-type">
          <summary><span class="edu-badge b-elek">Elektronik</span><b>Barang elektronik bekas (e-waste)</b></summary>
          <div class="edu-cols">
            <div><h5 class="yes">Boleh disetor</h5><ul><li>Ponsel lama, charger, dan kabel</li><li>Kipas, setrika, dan peralatan rumah tangga kecil</li><li>Keyboard, mouse, dan perangkat komputer</li></ul></div>
            <div><h5 class="no">Hindari</h5><ul><li>Perangkat dengan baterai yang menggembung atau bocor</li><li>Dibongkar sendiri tanpa keahlian</li></ul></div>
            <div><h5 class="tip">Tips</h5><ul><li>Hapus data pribadi dan keluarkan akun sebelum diserahkan</li><li>Lepas baterai dan setorkan terpisah</li><li>Kumpulkan dalam satu kardus</li></ul></div>
          </div>
        </details>
        <details class="edu-type">
          <summary><span class="edu-badge b-b3">Baterai &amp; B3</span><b>Limbah berbahaya rumah tangga</b></summary>
          <div class="edu-cols">
            <div><h5 class="yes">Boleh disetor</h5><ul><li>Baterai bekas (AA, AAA, kancing, ponsel)</li><li>Aki bekas, bila tersedia di daftar jenis</li></ul></div>
            <div><h5 class="no">Jangan</h5><ul><li>Membuang ke tempat sampah biasa atau membakarnya</li><li>Membongkar, menekan, atau melubangi baterai</li></ul></div>
            <div><h5 class="tip">Tips</h5><ul><li>Simpan di wadah kering, tertutup, dan jauh dari anak-anak</li><li>Tempel selotip pada kutub baterai agar tidak korsleting</li><li>Pisahkan dari sampah lain saat dijemput</li></ul></div>
          </div>
        </details>
        <details class="edu-type">
          <summary><span class="edu-badge b-lain">Lainnya</span><b>Bahan daur ulang lain</b></summary>
          <div class="edu-cols">
            <div><h5 class="yes">Boleh disetor</h5><ul><li>Bahan anorganik bernilai ulang yang tidak masuk kategori di atas, dalam kondisi bersih dan kering</li></ul></div>
            <div><h5 class="no">Hindari</h5><ul><li>Sampah organik, popok, dan pembalut</li><li>Bahan yang berbau atau menimbulkan bahaya</li></ul></div>
            <div><h5 class="tip">Tips</h5><ul><li>Ragu apakah barangmu diterima? Tanyakan dulu ke admin lewat <b>Bantuan &rarr; Tanya Admin</b></li></ul></div>
          </div>
        </details>
      </div>
    </section>

    <section class="edu-section" id="edu-plastik">
      <h3 class="edu-title">Membaca Kode Segitiga pada Plastik</h3>
      <p class="edu-sub">Angka 1&ndash;7 di dalam simbol segitiga di dasar kemasan menunjukkan jenis resin plastik. Makin umum jenisnya, makin mudah ia didaur ulang.</p>
      <div class="edu-table-wrap">
        <table class="edu-table">
          <thead><tr><th>Kode</th><th>Jenis</th><th>Contoh kemasan</th><th>Daur ulang</th></tr></thead>
          <tbody>
            <tr><td><span class="code">1</span></td><td>PET</td><td>Botol air mineral, botol minuman</td><td><span class="lv good">Mudah</span></td></tr>
            <tr><td><span class="code">2</span></td><td>HDPE</td><td>Galon susu, botol sampo, jeriken</td><td><span class="lv good">Mudah</span></td></tr>
            <tr><td><span class="code">3</span></td><td>PVC</td><td>Pipa, mika, selang</td><td><span class="lv hard">Sulit</span></td></tr>
            <tr><td><span class="code">4</span></td><td>LDPE</td><td>Kantong plastik, pembungkus lentur</td><td><span class="lv mid">Sedang</span></td></tr>
            <tr><td><span class="code">5</span></td><td>PP</td><td>Gelas cup, tutup botol, wadah makanan</td><td><span class="lv good">Mudah</span></td></tr>
            <tr><td><span class="code">6</span></td><td>PS</td><td>Styrofoam, sendok dan garpu plastik</td><td><span class="lv hard">Sulit</span></td></tr>
            <tr><td><span class="code">7</span></td><td>Lainnya</td><td>Campuran beberapa resin, galon polikarbonat</td><td><span class="lv hard">Sulit</span></td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="edu-section">
      <h3 class="edu-title">Berapa Lama Sampah Terurai?</h3>
      <p class="edu-sub">Perkiraan kasar saja, karena sangat bergantung pada kondisi lingkungan. Intinya: sampah anorganik bertahan sangat lama di alam.</p>
      <div class="edu-grid edu-grid-sm">
        <div class="edu-time"><b>Kertas</b><span>beberapa minggu hingga bulan</span></div>
        <div class="edu-time"><b>Kaleng logam</b><span>puluhan hingga ratusan tahun</span></div>
        <div class="edu-time"><b>Plastik</b><span>ratusan tahun</span></div>
        <div class="edu-time"><b>Kaca</b><span>ribuan tahun</span></div>
      </div>
    </section>

        <section class="edu-section">
      <h3 class="edu-title">Mitos dan Fakta</h3>
      <div class="edu-grid">
        <article class="edu-card edu-myth"><span class="mk">Mitos</span><h4>&ldquo;Semua plastik pasti bisa didaur ulang.&rdquo;</h4><p><span class="fk">Fakta</span> Tidak semua. Jenis dan kondisinya menentukan. Plastik bersih dengan kode 1, 2, dan 5 paling mudah diolah.</p></article>
        <article class="edu-card edu-myth"><span class="mk">Mitos</span><h4>&ldquo;Sampah harus dicuci sampai benar-benar bersih.&rdquo;</h4><p><span class="fk">Fakta</span> Cukup dibilas agar tidak ada sisa makanan atau bau. Terlalu banyak air justru boros.</p></article>
        <article class="edu-card edu-myth"><span class="mk">Mitos</span><h4>&ldquo;Satu orang tidak berpengaruh.&rdquo;</h4><p><span class="fk">Fakta</span> Kebiasaan memilah yang dilakukan banyak rumah tangga menghasilkan volume besar yang bisa diolah kembali.</p></article>
        <article class="edu-card edu-myth"><span class="mk">Mitos</span><h4>&ldquo;Sampah campur tetap diurus petugas.&rdquo;</h4><p><span class="fk">Fakta</span> Sampah yang bercampur dan kotor sulit dipilah ulang sehingga banyak yang akhirnya terbuang. Memilah dari rumah adalah kuncinya.</p></article>
      </div>
    </section>

        <div class="edu-cta">
      <div><h3>Siap memilah dan menyetor?</h3><p>Pesan penjemputan sekarang, kurir kami yang datang ke rumahmu.</p></div>
      <button type="button" class="btn primary" onclick="startBooking()">Pesan Penjemputan</button>
    </div>
  </div>
</section>

<script>

let confirmAction = null;
function showConfirm(message, onConfirm, title = "Konfirmasi", acceptLabel = "Ya, Keluar", icon = "?") {
  const overlay = document.getElementById("confirmOverlay");
  if (!overlay) {
    if (window.confirm(message)) onConfirm();
    return;
  }
  document.getElementById("confirmTitle").textContent = title;
  document.getElementById("confirmMessage").textContent = message;
  document.querySelector(".confirm-icon").textContent = icon;
  document.getElementById("confirmAccept").textContent = acceptLabel;
  document.getElementById("confirmCancel").textContent = "Tidak";
  confirmAction = onConfirm;
  overlay.classList.add("active");
  document.getElementById("confirmCancel").focus();
}
function closeConfirm() {
  document.getElementById("confirmOverlay")?.classList.remove("active");
  confirmAction = null;
}
document.getElementById("confirmAccept")?.addEventListener("click", function() {
  const action = confirmAction;
  closeConfirm();
  if (typeof action === "function") action();
});

function showNotice(message, type = "info", title = "") {
  const overlay = document.getElementById("noticeOverlay");
  if (!overlay) { window.alert(message); return; }
  const config = {
    info: ["✦", "Informasi"],
    success: ["✓", "Berhasil"],
    warning: ["!", "Periksa Kembali"],
    error: ["×", "Terjadi Kesalahan"]
  };
  const item = config[type] || config.info;
  document.getElementById("noticeCard").dataset.type = type;
  document.getElementById("noticeIcon").textContent = item[0];
  document.getElementById("noticeTitle").textContent = title || item[1];
  document.getElementById("noticeMessage").textContent = String(message);
  overlay.classList.add("active");
  document.getElementById("noticeButton").focus();
}
function closeNotice() {
  document.getElementById("noticeOverlay")?.classList.remove("active");
}
document.addEventListener("keydown", function(event) {
  if (event.key === "Escape") { closeNotice(); closeConfirm(); }
});

const SERVER_USER = <?php echo json_encode($serverUser, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
const SERVER_WALLET = <?php echo json_encode($serverWallet, JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
const SERVER_ORDERS = <?php echo json_encode($serverOrders, JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
// Peringatan dari login_proses.php / register_proses.php (tampil sebagai pop-up di halaman, sekali saja).
const FLASH = <?php echo json_encode(flash_take(), JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
const STORE = "recyclehub_demo_v2";
let currentUser = null;
let userUnread = 0, userNotifs = [], userSyncBusy = false, notifPrimed = false;
let selectedRating = 0;
let selectedTab = "overview";
let pendingProfilePhoto = null;

function readData() {
  try {
    return JSON.parse(localStorage.getItem(STORE)) || { users: [], orders: [] };
  } catch {
    return { users: [], orders: [] };
  }
}

function writeData(data) {
  localStorage.setItem(STORE, JSON.stringify(data));
}

function money(value) {
  return "Rp" + Number(value || 0).toLocaleString("id-ID");
}

function safe(text) {
  return String(text ?? "").replace(/[&<>"']/g, char => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;",
    '"': "&quot;", "'": "&#39;"
  })[char]);
}

function scrollHomeSection(id) {
  const home = document.getElementById("page-home");
  const target = document.getElementById(id);
  if (!home || !target) return false;
  if (home.classList.contains("hidden")) showPage("home");
  window.setTimeout(() => target.scrollIntoView({ behavior: "smooth", block: "start" }), 80);
  return false;
}

// Tampilkan peringatan dari server di halaman yang tepat (login / daftar) dan isi ulang kolom yang sudah diketik.
function showFlashMessage(flash) {
  const old = flash.old || {};
  const isRegister = old.scope === "register";
  showPage(isRegister ? "register" : "login");
  const fill = (id, value) => { const el = document.getElementById(id); if (el && value) el.value = value; };
  if (isRegister) {
    fill("regName", old.name); fill("regEmail", old.email); fill("regPhone", old.phone);
  } else {
    fill("loginEmail", old.email);
  }
  showNotice(flash.message, flash.type || "error", flash.title || "");
  // Setelah pop-up ditutup, arahkan kursor ke kolom yang perlu diperbaiki.
  document.getElementById("noticeButton")?.addEventListener("click", () => {
    document.getElementById(isRegister ? "regPassword" : (old.email ? "loginPassword" : "loginEmail"))?.focus();
  }, { once: true });
}

// Pengguna yang sudah login kembali ke Dashboard; pengunjung biasa ke Landing Page.
function goHome() {
  showPage(currentUser ? 'dashboard' : 'home');
}

function showPage(name) {
  document.querySelectorAll('main[id^="page-"], section[id^="page-"]')
    .forEach(page => page.classList.add("hidden"));

  const target = document.getElementById("page-" + name);
  if (target) target.classList.remove("hidden");

  // Footer khusus Landing Page: hanya tampil saat Beranda aktif.
  const homeFooter = document.querySelector(".site-footer");
  if (homeFooter) homeFooter.classList.toggle("hidden", name !== "home");

  if (name === "dashboard") {
    if (!currentUser) {
      showPage("login");
      return;
    }
    renderDashboard();
  }

  if (name === "booking") {
    document.getElementById("bookingLoginGate").classList.toggle("hidden", !!currentUser);
    document.getElementById("bookingFormArea").classList.toggle("hidden", !currentUser);

    // Peta OSM kadang belum menghitung ulang ukuran ketika sebelumnya berada di section tersembunyi.
    if (currentUser) {
      const mapFrame = document.getElementById("mapFrame");
      if (mapFrame) {
        const currentMapUrl = mapFrame.src;
        window.setTimeout(() => {
          if (!mapFrame.isConnected) return;
          mapFrame.src = currentMapUrl;
        }, 180);
      }
    }
  }

  updateHeader();
  window.scrollTo({ top: 0, behavior: "smooth" });
}

function updateHeader() {
  const actions = document.getElementById("navActions");
  const navHome = document.getElementById("navHome");
  if (navHome) navHome.textContent = currentUser ? "Dashboard" : "Beranda";
  document.querySelectorAll(".back-dashboard").forEach(b => b.classList.toggle("hidden", !currentUser));

  if (currentUser) {
    const user = activeUser() || {};
    const displayName = safe(user.name || "Pengguna");
    actions.innerHTML = `
      <button type="button" class="header-notification" aria-label="Buka notifikasi"
        title="Notifikasi" onclick="openHeaderTab('notifications')">
        <img src="img/icon-notifikasi.png" alt="">
        ${userUnread > 0 ? '<span class="notification-dot" aria-hidden="true"></span>' : ""}
      </button>
      <button type="button" class="header-user" onclick="openHeaderTab('profile')" aria-label="Buka profil ${displayName}">
        <img class="header-avatar ${user.profile_photo ? "has-photo" : ""}" src="${safe(user.profile_photo || "img/icon-profil.png")}" alt="" onerror="this.onerror=null;this.classList.remove('has-photo');this.src='img/icon-profil.png'">
        <span class="header-user-copy">
          <strong>${displayName}</strong>
          <small>Pengguna</small>
        </span>
      </button>`;
  } else {
    actions.innerHTML = `
      <button class="btn outline" onclick="showPage('login')">Masuk</button>
      <button class="btn primary" onclick="showPage('register')">Daftar</button>`;
  }
}

function openHeaderTab(tab) {
  showPage('dashboard');
  dashboardTab(tab, null);
}

function startBooking() {
  showPage("booking");
}

function validateRegistration() {
  const password = document.getElementById("regPassword").value;
  const confirmation = document.getElementById("regPasswordConfirm").value;
  if (password.length < 6) {
    showNotice("Kata sandi minimal terdiri dari 6 karakter.", "warning", "Kata Sandi Belum Sesuai");
    return false;
  }
  if (password !== confirmation) {
    showNotice("Konfirmasi kata sandi belum sama dengan kata sandi.", "warning", "Konfirmasi Tidak Cocok");
    document.getElementById("regPasswordConfirm").focus();
    return false;
  }
  return true;
}

function togglePassword(inputId, button) {
  const input = document.getElementById(inputId);
  if (!input || !button) return;
  const showing = input.type === "text";
  input.type = showing ? "password" : "text";
  button.setAttribute("aria-label", showing ? "Tampilkan kata sandi" : "Sembunyikan kata sandi");
  button.setAttribute("title", showing ? "Tampilkan kata sandi" : "Sembunyikan kata sandi");
  button.innerHTML = showing
    ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>'
    : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A11 11 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3.1 3.8M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10.8 10.8 0 0 0 4-.8"/></svg>';
}

function logoutUser() {
  showConfirm(
    "Apakah kamu yakin ingin keluar dari akun ReCycleHub?",
    () => { window.location.href = "logout.php?role=user"; },
    "Keluar dari Akun?"
  );
}

function activeUser() {
  return readData().users.find(user => user.email === currentUser);
}

function getOrders() {
  return readData().orders.filter(order => order.email === currentUser);
}

function dashboardTab(tab, button) {
  const tabs = [
    "overview", "wallet", "orders", "history", "chat",
    "notifications", "profile", "review"
  ];

  tabs.forEach(name => {
    const element = document.getElementById("tab-" + name);
    if (element) element.classList.toggle("hidden", name !== tab);
  });

  selectedTab = tab;
  if (tab === "review") { renderMyReviews(); loadSupport(true); }

  document.querySelectorAll(".side-link").forEach(link => link.classList.remove("active"));
  if (button) button.classList.add("active");

  if (tab === "orders" || tab === "history") renderOrders();
  if (tab === "chat") loadChat();
  if (tab === "notifications") renderNotifications();
}

function renderDashboard() {
  const user = activeUser();
  if (!user) return;

  const orders = getOrders();

  document.getElementById("welcomeName").textContent = user.name.split(" ")[0];
  document.getElementById("totalWeight").textContent = (user.totalWeight || 0) + " kg";
  renderWallet();
  const completed = orders.filter(order => order.status === "Selesai");
  const active = orders.filter(order => !["Selesai", "Ditolak", "Dibatalkan"].includes(order.status));
  document.getElementById("activeOrders").textContent = active.length;
  const completedNode = document.getElementById("completedOrders");
  if (completedNode) completedNode.textContent = completed.length;
  const collectedWeight = completed.reduce((sum, order) => sum + Number(order.weight || 0), 0);
  const impactWeight = document.getElementById("impactWeight");
  const impactPickups = document.getElementById("impactPickups");
  if (impactWeight) impactWeight.textContent = collectedWeight.toLocaleString("id-ID") + " kg";
  if (impactPickups) impactPickups.textContent = completed.length;

  document.getElementById("profileName").value = user.name;
  document.getElementById("profileEmail").value = user.email;
  document.getElementById("profilePhone").value = user.phone || "";
  const photoPreview = document.getElementById("profilePhotoPreview");
  if (photoPreview) { photoPreview.onerror = () => { photoPreview.onerror = null; photoPreview.src = "img/icon-profil.png"; }; photoPreview.src = user.profile_photo || "img/icon-profil.png"; }

  updateHeader();
  renderOrders();
}

function statusClass(status) {
  if (status === "Selesai") return "done";
  if (status === "Ditolak" || status === "Dibatalkan") return "bad";
  if (status === "Menunggu Konfirmasi") return "wait";
  return "go";
}

function formatDate(value) {
  const d = new Date(value + "T00:00:00");
  return isNaN(d) ? value : d.toLocaleDateString("id-ID", { day: "numeric", month: "short", year: "numeric" });
}

function courierPayHtml(order) {
  const c = order.courierPay;
  if (!c) return "";
  const lines = Object.entries(c.accounts || {}).filter(([, a]) => a).map(([m, a]) => `${safe(m)}: <b>${safe(a.name)} ${safe(a.number)}</b> a.n. ${safe(a.holder)}`);
  return `<br><small>Bayar ke kurir <b>${safe(c.name)}</b>${c.phone ? " (" + safe(c.phone) + ")" : ""}:<br>${lines.join("<br>") || "rekening belum diisi"}</small>`;
}
function paymentLine(order) {
  if (order.status === "Dibatalkan") {
    const paidOnline = order.paymentMethod && order.paymentMethod !== "Tunai" && order.paymentStatus !== "Ditolak";
    return `<div class="pay-line bad">❌ Pesanan dibatalkan.${paidOnline ? " Sesuai ketentuan, <b>uang pembayaran tidak dapat dikembalikan</b>." : ""}</div>`;
  }
  if (!order.paymentMethod) return "";
  if (order.paymentMethod === "Tunai") { // pesanan lama sebelum revisi (bayar di tempat)
    return `<div class="pay-line">💵 <b>Bayar di tempat</b> — siapkan tunai ${money(order.payTotal)} untuk kurir saat penjemputan.</div>`;
  }
  const label = safe(order.paymentMethod);
  if (order.paymentStatus === "Terkonfirmasi") return `<div class="pay-line ok">✅ Ongkos penjemputan via ${label} sudah diterima (${money(order.payTotal)}).</div>`;
  if (order.paymentStatus === "Ditolak") {
    const closed = ["Selesai", "Ditolak", "Dibatalkan"].includes(order.status);
    return `<div class="pay-line bad">⚠️ Bukti pembayaran ${label} ditolak kurir${order.paymentNote ? ": " + safe(order.paymentNote) : ""}.${closed ? "" : courierPayHtml(order) + `<br><button type="button" class="btn primary small" onclick="startReupload('${safe(order.id)}')">Upload Ulang Bukti</button>`}</div>`;
  }
  return `<div class="pay-line warn">⏳ Bukti pembayaran ongkos ${label} (${money(order.payTotal)}) menunggu diperiksa kurir${order.courier ? " " + safe(order.courier) : ""}.</div>`;
}

let reuploadCode = "";
function startReupload(code) {
  reuploadCode = code;
  let input = document.getElementById("reuploadInput");
  if (!input) {
    input = document.createElement("input");
    input.type = "file"; input.accept = "image/*"; input.id = "reuploadInput"; input.className = "hidden";
    input.onchange = () => { const f = input.files && input.files[0]; input.value = ""; if (f) submitReupload(f); };
    document.body.appendChild(input);
  }
  input.click();
}
async function submitReupload(file) {
  try {
    const blob = await resizeImageToBlob(file, 1280, 0.85);
    const proof = await new Promise((resolve, reject) => { const r = new FileReader(); r.onload = () => resolve(r.result); r.onerror = reject; r.readAsDataURL(blob); });
    const response = await fetch("api.php?role=user&action=payment_reupload", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ code: reuploadCode, proof }) });
    const result = await response.json();
    if (!result.ok) throw new Error(result.error || "Bukti gagal diunggah.");
    const data = readData();
    const order = data.orders.find(o => o.id === reuploadCode);
    if (order) { order.paymentStatus = "Menunggu Verifikasi"; order.paymentNote = ""; }
    writeData(data); renderOrders();
    showNotice("Bukti pembayaran baru sudah dikirim. Kurir akan memeriksanya kembali.", "success", "Bukti Terkirim");
  } catch (error) {
    showNotice(error.message || "Bukti gagal diunggah.", "error", "Gagal Mengunggah");
  }
}

function orderCard(order) {
  const types = Array.isArray(order.types) ? order.types.join(", ") : order.types;
  const closed = ["Selesai", "Ditolak", "Dibatalkan"].includes(order.status);
  // Chat kurir hanya selama pesanan berjalan. Setelah selesai, chat terbuka lagi lewat pesanan baru.
  const canChat = typeof order.canChat === "boolean" ? order.canChat : (!!order.courier && !closed);
  const chatBtn = canChat
    ? `<button class="btn outline small" onclick="openChatFor('${safe(order.id)}')">Chat kurir</button>`
    : "";
  const cancelable = typeof order.cancelable === "boolean" ? order.cancelable
    : ["Menunggu Konfirmasi", "Diproses", "Ditugaskan"].includes(order.status);
  const cancelBtn = cancelable
    ? `<button class="btn danger-outline small" onclick="cancelOrder('${safe(order.id)}')">Batalkan pesanan</button>`
    : "";
  return `
    <article class="order-card">
      <div class="order-head">
        <div>
          <strong>${safe(order.id)}</strong>
          <span class="order-types">${safe(types)}</span>
        </div>
        <span class="status ${statusClass(order.status)}">${safe(order.status)}</span>
      </div>
      <div class="order-meta">
        <div><small>Jadwal</small><b>${safe(formatDate(order.date))}</b><span>${safe(order.time)}</span></div>
        <div><small>Berat</small><b>${Number(order.weight)} kg</b></div>
        <div><small>${order.status === "Selesai" ? "Uang diterima" : "Estimasi uang diterima"}</small><b>${money(order.value)}</b></div>
        ${Number(order.pickupFee) > 0 ? `<div><small>Ongkos dibayar</small><b>${money(order.pickupFee)}</b><span>Untuk kurir: ${money(order.courierFee)}</span></div>` : ""}
      </div>
      <p class="order-addr">📍 ${safe(order.address)}${order.district ? ", " + safe(order.district) : ""}</p>
      ${paymentLine(order)}
      <div class="order-foot">
        <span>${order.courier ? (order.courierPhoto ? `<img class="mini-av" src="${safe(order.courierPhoto)}" alt="" onerror="this.remove()">` : "🚚 ") + "Kurir (dipilih otomatis): <b>" + safe(order.courier) + "</b>" : "Sistem sedang mencarikan kurir yang bertugas pada jadwal penjemputanmu..."}</span>
        <span class="order-actions">${chatBtn} ${cancelBtn}</span>
      </div>
    </article>`;
}

function renderOrders() {
  const orders = getOrders();
  const active = orders.filter(o => !["Selesai", "Ditolak", "Dibatalkan"].includes(o.status));
  const done = orders.filter(o => ["Selesai", "Ditolak", "Dibatalkan"].includes(o.status));
  const empty = "<p class=\"muted-note\">Belum ada pesanan. Yuk, pesan penjemputan pertamamu!</p>";

  document.getElementById("recentOrders").innerHTML =
    orders.slice(0, 3).map(orderCard).join("") || empty;
  document.getElementById("allOrders").innerHTML =
    active.map(orderCard).join("") || "<p class=\"muted-note\">Tidak ada pesanan yang sedang berjalan.</p>";
  document.getElementById("historyOrders").innerHTML =
    done.map(orderCard).join("") || "<p class=\"muted-note\">Belum ada riwayat pesanan selesai.</p>";
}

/* ===== Metode pembayaran ===== */
// GANTI nomor di bawah ini dengan rekening / e-wallet resmi ReCycleHub.
// Rekening tujuan = rekening / e-wallet milik kurir yang dipilih sistem (bukan rekening admin).
let selectedCourier = null;
function pickupTodayStr() { const n = new Date(); return new Date(n.getTime() - n.getTimezoneOffset() * 60000).toISOString().slice(0, 10); }
const SLOT_HINT = "Pilih jam mana pun yang tersedia. Pesananmu diproses dan dijemput pada tanggal & jam yang kamu pilih. Kurir shift Pagi bertugas 08.00–12.00 (jam 08.00–10.00 dan 10.00–12.00), kurir shift Siang 13.00–17.00 (jam 13.00–15.00 dan 15.00–17.00).";
async function refreshPickupSlots() {
  const dateEl = document.getElementById("pickupDate"), sel = document.getElementById("pickupTime"), hint = document.getElementById("slotHint");
  const date = dateEl.value, prev = sel.value;
  const setHint = (txt, warn) => { if (hint) { hint.textContent = txt; hint.style.color = warn ? "#b44739" : ""; } };
  const empty = txt => { sel.innerHTML = '<option value="">' + txt + '</option>'; setHint(txt, true); refreshCourierPreview(); };
  if (!date) { sel.innerHTML = '<option value="">Pilih tanggal dulu</option>'; refreshCourierPreview(); return; }
  if (date < pickupTodayStr()) return empty("Tanggal sudah terlewat. Pilih hari ini atau hari berikutnya.");
  if (new Date(date + "T00:00:00").getDay() === 0) return empty("Hari Minggu libur. Pilih hari Senin sampai Sabtu.");
  let res;
  try { res = await (await fetch("api.php?role=user&action=pickup_slots", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ date }) })).json(); }
  catch (e) { return empty("Tidak dapat memuat jam penjemputan."); }
  if (dateEl.value !== date) return; // tanggal berubah saat menunggu
  if (!res.ok || !res.slots.length) return empty(res.reason || res.error || "Tidak ada jam tersedia.");
  const groups = {};
  res.slots.forEach(s => { (groups[s.shift] = groups[s.shift] || { hours: s.shiftHours, items: [] }).items.push(s); });
  sel.innerHTML = Object.keys(groups).map(k => `<optgroup label="Shift ${safe(k)} · kurir bertugas ${safe(groups[k].hours)}">` + groups[k].items.map(s => `<option value="${safe(s.value)}" ${s.available ? "" : "disabled"}>${safe(s.label)}${s.available ? "" : " — " + safe(s.reason)}</option>`).join("") + "</optgroup>").join("");
  const keep = res.slots.find(s => s.available && s.value === prev), first = res.slots.find(s => s.available);
  if (keep || first) { sel.value = (keep || first).value; setHint(SLOT_HINT, false); }
  else { sel.value = ""; setHint("Semua jam pada tanggal ini tidak tersedia (lihat alasan di tiap jam). Coba tanggal lain.", true); }
  refreshCourierPreview();
}
let courierPickMsg = "Pilih tanggal dan jam penjemputan dulu.";
let courierPreviewSeq = 0;
async function refreshCourierPreview() {
  const date = document.getElementById("pickupDate").value, time = document.getElementById("pickupTime").value;
  const seq = ++courierPreviewSeq;
  if (!date || !time) { selectedCourier = null; courierPickMsg = "Pilih tanggal dan jam penjemputan dulu."; renderCourierPick(); return; }
  try {
    const res = await (await fetch("api.php?role=user&action=courier_preview", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ date, time }) })).json();
    if (seq !== courierPreviewSeq) return;
    selectedCourier = res.ok ? res.courier : null;
    courierPickMsg = res.ok ? (res.reason || "") : (res.error || "Gagal memilih kurir.");
  } catch (e) { if (seq !== courierPreviewSeq) return; selectedCourier = null; courierPickMsg = "Tidak dapat terhubung ke server."; }
  renderCourierPick();
}
function renderCourierPick() {
  const box = document.getElementById("courierPick"), sel = document.getElementById("paymentMethod");
  if (!box) return;
  if (!selectedCourier) {
    box.innerHTML = '<p class="pay-note warn">' + safe(courierPickMsg) + '</p>';
  } else {
    const c = selectedCourier;
    box.innerHTML = '<div class="pay-acc"><div><b>' + safe(c.name) + '</b><small>Kurir yang bertugas pada jadwal ini' + (c.phone ? ' &middot; ' + safe(c.phone) : '') + '</small></div></div>' +
      '<p class="pay-note">Dipilih otomatis oleh sistem. Ongkos dibayar <b>langsung ke rekening kurir ini</b> dan kurir yang memeriksa buktinya.</p>';
  }
  if (sel) {
    Array.from(sel.options).forEach(o => { o.disabled = !(selectedCourier && (o.value === "Tunai" || (selectedCourier.accounts && selectedCourier.accounts[o.value]))); });
    if (selectedCourier && sel.selectedOptions[0] && sel.selectedOptions[0].disabled) {
      const ok = Array.from(sel.options).find(o => !o.disabled); if (ok) sel.value = ok.value;
    }
  }
  renderPaymentInfo();
}
const MAX_PROOF_BYTES = 5 * 1024 * 1024;
let paymentProofData = "";   // data URL bukti transfer (sudah dikompres)

function currentGrandTotalText() {
  const el = document.getElementById("receiptGrandTotal");
  return el ? el.textContent : "Rp0";
}

function renderPaymentInfo() {
  const method = document.getElementById("paymentMethod").value;
  const box = document.getElementById("paymentInfo");
  const proofBox = document.getElementById("paymentProofBox");
  if (!box || !proofBox) return;

  if (method === "Tunai") {
    box.innerHTML = '<div class="pay-amount"><span>Ongkos yang dibayar tunai ke kurir</span><strong id="payAmount">' + safe(currentGrandTotalText()) + '</strong></div>' +
      '<p class="pay-note">' + (selectedCourier ? 'Siapkan uang tunai pas untuk diberikan <b>langsung kepada kurir ' + safe(selectedCourier.name) + '</b> saat penjemputan. ' : 'Kurir akan tampil setelah tanggal &amp; jam dipilih. ') + 'Tidak perlu unggah bukti.</p>';
    proofBox.classList.add("hidden");
    return;
  }
  if (method !== "Transfer Bank" && method !== "E-Wallet") {
    box.innerHTML = '<p class="pay-note warn">Pilih cara bayar ongkos penjemputan.</p>';
    proofBox.classList.add("hidden");
    return;
  }

  const acc1 = selectedCourier && selectedCourier.accounts ? selectedCourier.accounts[method] : null;
  if (!acc1) {
    box.innerHTML = '<p class="pay-note warn">' + (selectedCourier ? "Kurir ini belum menyediakan " + safe(method) + ". Pilih metode lain." : "Rekening kurir akan tampil setelah kurir terpilih.") + '</p>';
    proofBox.classList.add("hidden");
    return;
  }
  const accounts = [acc1];
  const label = method === "E-Wallet" ? "Nomor E-Wallet" : "Nomor Rekening";
  box.innerHTML =
    '<div class="pay-amount"><span>Ongkos penjemputan yang dibayar</span><strong id="payAmount">' + safe(currentGrandTotalText()) + '</strong></div>' +
    accounts.map(acc => `
      <div class="pay-acc">
        <div><b>${safe(acc.name)}</b><small>${label} · a.n. ${safe(acc.holder)}</small></div>
        <div style="display:flex;align-items:center;gap:10px">
          <span class="num">${safe(acc.number)}</span>
          <button type="button" class="pay-copy" onclick="copyPaymentNumber('${safe(acc.number)}', this)">Salin</button>
        </div>
      </div>`).join("") +
    '<p class="pay-note warn">Transfer sesuai nominal di atas ke rekening kurir, lalu upload buktinya di bawah. Pesanan langsung ditugaskan ke kurir itu dan kurir yang memeriksa buktimu.</p>';
  proofBox.classList.remove("hidden");
}

function copyPaymentNumber(number, btn) {
  const done = () => { const t = btn.textContent; btn.textContent = "Tersalin ✓"; setTimeout(() => btn.textContent = t, 1500); };
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(number).then(done).catch(() => {});
  } else {
    const ta = document.createElement("textarea");
    ta.value = number; document.body.appendChild(ta); ta.select();
    try { document.execCommand("copy"); done(); } catch (e) {}
    ta.remove();
  }
}

function clearPaymentProof() {
  paymentProofData = "";
  const input = document.getElementById("paymentProof");
  const prev = document.getElementById("paymentProofPreview");
  const nameEl = document.getElementById("paymentProofName");
  if (input) input.value = "";
  if (nameEl) nameEl.textContent = "Belum ada foto dipilih · JPG, PNG, atau WEBP (maks. 5 MB)";
  if (prev) { prev.src = ""; prev.classList.add("hidden"); }
}

function handleProofChange(event) {
  const file = event.target.files && event.target.files[0];
  const nameEl = document.getElementById("paymentProofName");
  if (nameEl) nameEl.textContent = file ? file.name : "Belum ada foto dipilih · JPG, PNG, atau WEBP (maks. 5 MB)";
  if (!file) { clearPaymentProof(); return; }
  if (!file.type.startsWith("image/")) {
    showNotice("Bukti transfer harus berupa file gambar (JPG/PNG).", "warning", "File Tidak Sesuai");
    clearPaymentProof(); return;
  }
  if (file.size > MAX_PROOF_BYTES) {
    showNotice("Ukuran bukti transfer maksimal 5 MB.", "warning", "File Terlalu Besar");
    clearPaymentProof(); return;
  }
  const reader = new FileReader();
  reader.onload = () => {
    const img = new Image();
    img.onload = () => {
      // Perkecil gambar agar ringan dikirim ke server.
      const maxSide = 1280;
      const scale = Math.min(1, maxSide / Math.max(img.width, img.height));
      const canvas = document.createElement("canvas");
      canvas.width = Math.round(img.width * scale);
      canvas.height = Math.round(img.height * scale);
      canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
      paymentProofData = canvas.toDataURL("image/jpeg", 0.85);
      const prev = document.getElementById("paymentProofPreview");
      prev.src = paymentProofData;
      prev.classList.remove("hidden");
    };
    img.onerror = () => { showNotice("Gambar tidak dapat dibaca. Coba file lain.", "warning", "File Tidak Valid"); clearPaymentProof(); };
    img.src = reader.result;
  };
  reader.readAsDataURL(file);
}

function submitBooking(event) {
  event.preventDefault();

  if (!currentUser) {
    showPage("login");
    return;
  }

  const selected = [...document.querySelectorAll('input[name="waste"]:checked')];

  if (!selected.length) {
    showNotice("Pilih minimal satu jenis sampah agar pesanan dapat diproses.", "warning", "Jenis Sampah Belum Dipilih");
    return;
  }

  const wasteDetails = getWasteWeightDetails();
  const weight = wasteDetails.reduce((sum, item) => sum + item.weight, 0);
  const address = document.getElementById("address").value.trim();
  const district = document.getElementById("district").value.trim();
  const pickupDate = document.getElementById("pickupDate").value;
  if (!address || !district || !pickupDate) {
    showNotice("Lengkapi alamat, kecamatan/area, dan tanggal penjemputan terlebih dahulu.", "warning", "Data Pesanan Belum Lengkap");
    return;
  }
  const chosenDate = new Date(pickupDate + "T00:00:00");
  const today = new Date(); today.setHours(0,0,0,0);
  if (Number.isNaN(chosenDate.getTime()) || chosenDate < today || chosenDate.getDay() === 0) {
    showNotice(chosenDate.getDay() === 0 ? "Hari Minggu libur. Pilih hari Senin sampai Sabtu." : "Tanggal penjemputan tidak boleh sebelum hari ini.", "warning", "Tanggal Tidak Valid");
    document.getElementById("pickupDate").focus();
    return;
  }

  const invalidDetail = wasteDetails.find(item => !Number.isFinite(item.weight) || item.weight <= 0);
  if (invalidDetail) {
    showNotice("Masukkan berat untuk setiap jenis sampah yang dipilih.", "warning", "Berat Sampah Belum Lengkap");
    document.querySelector(`[data-waste-weight="${CSS.escape(invalidDetail.type)}"]`)?.focus();
    return;
  }

  if (!Number.isFinite(weight) || weight < 3 || weight > 12000) {
    showNotice("Total berat sampah harus minimal 3 kg dan maksimal 12.000 kg.", "warning", "Berat Sampah Tidak Sesuai");
    document.getElementById("wasteWeightFields").scrollIntoView({ behavior: "smooth", block: "center" });
    return;
  }

  const estimatedWasteValue = Math.round(
    wasteDetails.reduce((sum, item) => sum + item.weight * item.pricePerKg, 0)
  );

  const pickupLatitude = Number(document.getElementById("latitude").value);
  const pickupLongitude = Number(document.getElementById("longitude").value);
  if (Number.isFinite(pickupLatitude) && Number.isFinite(pickupLongitude) && document.getElementById("latitude").value !== "" &&
      !inJabodetabek(pickupLatitude, pickupLongitude)) {
    showNotice("Lokasi penjemputan berada di luar jangkauan. Layanan hanya tersedia di area Jabodetabek. Pilih lokasi lain.", "warning", "Di Luar Jangkauan Layanan");
    document.getElementById("mapSearch").focus();
    return;
  }
  if (!Number.isFinite(pickupLatitude) || !Number.isFinite(pickupLongitude) ||
      !document.getElementById("pickupRouteDistance").dataset.meters) {
    showNotice("Pilih titik lokasi penjemputan melalui pencarian peta atau GPS sampai jaraknya berhasil dihitung.", "warning", "Lokasi Penjemputan Belum Valid");
    document.getElementById("mapSearch").focus();
    return;
  }
  const pickupRouteMeters = Number(document.getElementById("pickupRouteDistance").dataset.meters);
  const payment = calcPayment(wasteDetails, pickupRouteMeters);

  const paymentMethod = document.getElementById("paymentMethod").value;
  if (!document.getElementById("pickupTime").value) {
    showNotice("Pilih jam penjemputan yang tersedia pada tanggal itu.", "warning", "Jam Belum Dipilih");
    return;
  }
  if (!selectedCourier) {
    showNotice(courierPickMsg || "Belum ada kurir yang bertugas pada jadwal itu.", "warning", "Kurir Belum Tersedia");
    return;
  }
  const needsProof = paymentMethod !== "Tunai"; // transfer / e-wallet wajib bukti; tunai dibayar langsung ke kurir
  if (!(payment.pickupFee > 0)) {
    showNotice("Ongkos penjemputan belum bisa dihitung. Pilih ulang lokasi penjemputan pada peta.", "warning", "Ongkos Belum Dihitung");
    return;
  }
  if (needsProof && !paymentProofData) {
    showNotice("Bayar ongkos penjemputan " + money(payment.pickupFee) + " terlebih dahulu, lalu upload bukti pembayarannya. Pesanan tidak bisa dikonfirmasi sebelum ongkos dibayar.", "warning", "Ongkos Belum Dibayar");
    document.getElementById("paymentProof").focus();
    return;
  }

  const order = {
    email: currentUser,
    address,
    district,
    latitude: pickupLatitude,
    longitude: pickupLongitude,
    hubLatitude: -6.425369,
    hubLongitude: 106.940044,
    distanceMeters: pickupRouteMeters,
    distanceKm: Number((pickupRouteMeters / 1000).toFixed(2)),
    date: pickupDate,
    time: document.getElementById("pickupTime").value,
    notes: document.getElementById("notes").value.trim(),
    types: selected.map(item => item.value),
    wasteDetails: wasteDetails.map(item => ({
      type: item.type,
      weight: Number(item.weight.toFixed(2)),
      pricePerKg: item.pricePerKg,
      subtotal: Math.round(item.weight * item.pricePerKg)
    })),
    weight: Number(weight.toFixed(2)),
    value: estimatedWasteValue,
    vehicle: payment.vehicle ? payment.vehicle.name : null,
    vehicleRatePerKm: payment.vehicle ? payment.vehicle.ratePerKm : 0,
    pickupFee: payment.pickupFee,
    courierFee: payment.courierFee,
    totalPayment: payment.grandTotal,
    paymentMethod,
    courierId: selectedCourier.id,
    // Ongkos dibayar di muka (Transfer/E-Wallet) dan menunggu admin cek pembayaran.
    paymentStatus: needsProof ? "Menunggu Verifikasi" : "Bayar di Tempat",
    payTotal: payment.grandTotal,
    paymentProof: needsProof ? paymentProofData : "",
    status: "Menunggu Konfirmasi",
    created: new Date().toISOString()
  };

  fetch("pesan_proses.php", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(order)
  })
    .then(r => r.json())
    .then(res => {
      if (!res.ok) {
        showNotice(res.error || "Pesanan gagal disimpan. Silakan coba kembali.", "error", "Pesanan Gagal");
        refreshCourierPreview();
        return;
      }
      order.id = res.code;
      order.paymentStatus = res.paymentStatus || order.paymentStatus;
      order.payTotal = res.total || order.payTotal;
      const data = readData();
      data.orders.unshift(order);
      writeData(data);

      document.getElementById("bookingForm").reset();
      clearPaymentProof();
      updateEstimate();
      renderPaymentInfo();
      showPage("dashboard");
      showNotice("Pesanan berhasil disimpan dengan kode: " + res.code + ". " + (needsProof
        ? "Bukti pembayaran ongkos " + money(res.total || payment.grandTotal) + " terkirim ke kurir " + (res.courier || "") + ". Kurir akan memeriksa buktinya dan menjemput sesuai jadwal, pantau di Lacak Pesanan."
        : "Kurir " + (res.courier || "") + " akan menjemput sesuai jadwal. Siapkan uang tunai " + money(res.total || payment.grandTotal) + " untuk diberikan langsung kepada kurir."), "success", "Pesanan Berhasil");
    })
    .catch(() => showNotice("Tidak bisa terhubung ke server. Periksa koneksi internet lalu coba lagi.", "error", "Koneksi Bermasalah"));
}

function renderWasteWeightFields() {
  const selected = [...document.querySelectorAll('input[name="waste"]:checked')];
  const container = document.getElementById("wasteWeightFields");
  if (!container) return;

  const previous = {};
  container.querySelectorAll("input[data-waste-weight]").forEach(input => {
    previous[input.dataset.wasteWeight] = input.value;
  });

  if (!selected.length) {
    container.innerHTML = '<p class="waste-weight-empty">Pilih jenis sampah terlebih dahulu. Kolom berat akan muncul untuk setiap jenis yang dipilih.</p>';
    document.getElementById("weight").value = "0";
    return;
  }

  container.innerHTML = selected.map(item => {
    const name = item.value;
    const value = previous[name] || "1";
    return `<div class="waste-weight-item">
      <label for="weight-${safe(name)}">${safe(name)} (kg)</label>
      <input id="weight-${safe(name)}" type="number" min="0.1" max="12000" step="0.1"
        value="${safe(value)}" data-waste-weight="${safe(name)}"
        oninput="updateEstimate()" required>
    </div>`;
  }).join("");
}

function getWasteWeightDetails() {
  return [...document.querySelectorAll('input[name="waste"]:checked')].map(item => {
    const input = document.querySelector(`[data-waste-weight="${CSS.escape(item.value)}"]`);
    return {
      type: item.value,
      pricePerKg: Number(item.dataset.price),
      weight: input ? Number(input.value) || 0 : 0
    };
  });
}

// Tarif kendaraan dan bagian kurir diambil dari server (diatur admin) agar nota sama dengan hitungan server.
const MIN_WD = <?php echo (int)MIN_USER_WITHDRAW; ?>;
let TARIFF = <?php echo js_json(tariff_payload($conn)); ?>;
let VEHICLES = TARIFF.vehicles;
let COURIER_SHARE = Number(TARIFF.courierShare);
function applyTariff(tf) {
  if (!tf || !Array.isArray(tf.vehicles)) return;
  TARIFF = tf; VEHICLES = tf.vehicles; COURIER_SHARE = Number(tf.courierShare);
}

function pickVehicle(weightKg) {
  if (!(weightKg > 0)) return null;
  return VEHICLES.find(v => weightKg <= v.maxKg) || VEHICLES[VEHICLES.length - 1];
}

// Yang dibayar user di muka = ongkos penjemputan saja. Nilai sampah adalah uang yang DITERIMA user.
function calcPayment(details, distanceMeters) {
  const weight = details.reduce((sum, item) => sum + item.weight, 0);
  const wasteTotal = Math.round(details.reduce((sum, item) => sum + item.weight * item.pricePerKg, 0));
  const vehicle = pickVehicle(weight);
  const hasDistance = Number.isFinite(distanceMeters) && distanceMeters > 0;
  const distanceKm = hasDistance ? Math.round(distanceMeters / 10) / 100 : 0;
  const baseFee = vehicle && hasDistance ? Math.round(distanceKm * vehicle.ratePerKm) : 0;
  const pickupFee = baseFee;
  const courierFee = Math.round(pickupFee * COURIER_SHARE);
  return { weight, wasteTotal, vehicle, hasDistance, distanceKm, baseFee,
           pickupFee, courierFee, platformFee: pickupFee - courierFee, grandTotal: pickupFee };
}

function renderReceipt(details, pay) {
  const set = (id, html) => { const el = document.getElementById(id); if (el) el.innerHTML = html; };
  const fmtKg = n => n.toLocaleString("id-ID", { maximumFractionDigits: 2 });
  const active = details.filter(item => item.weight > 0);

  set("receiptDate", new Date().toLocaleDateString("id-ID", { day: "numeric", month: "long", year: "numeric" }));
  set("receiptItems", active.length
    ? active.map(item => `<div class="rrow">
        <span>${safe(item.type)}<small>${fmtKg(item.weight)} kg × ${money(item.pricePerKg)}</small></span>
        <b>${money(Math.round(item.weight * item.pricePerKg))}</b></div>`).join("")
    : '<p class="receipt-empty">Belum ada jenis sampah dipilih.</p>');
  set("receiptWeight", fmtKg(pay.weight) + " kg");
  set("receiptWasteTotal", money(pay.wasteTotal));

  set("receiptVehicle", pay.vehicle ? safe(pay.vehicle.name) : "-");
  set("receiptRate", pay.vehicle ? money(pay.vehicle.ratePerKm) + "/km" : "-");
  set("receiptDistance", pay.hasDistance ? fmtKg(pay.distanceKm) + " km" : "Menunggu lokasi");
  set("receiptFee", money(pay.pickupFee));
  set("receiptFeeFormula", pay.vehicle && pay.hasDistance
    ? fmtKg(pay.distanceKm) + " km × " + money(pay.vehicle.ratePerKm) : "");
  set("receiptCourierPct", String(Math.round(COURIER_SHARE * 100)));
  set("receiptCourierFee", money(pay.courierFee));
  set("receiptPlatformFee", money(pay.platformFee));
  const pr = document.getElementById("receiptPlatformRow"); if (pr) pr.classList.toggle("hidden", !(pay.platformFee > 0));
  set("receiptGrandTotal", money(pay.grandTotal));

  const note = document.getElementById("receiptNote");
  if (note) {
    note.classList.toggle("warn", !pay.hasDistance);
    note.textContent = !pay.hasDistance
      ? "Ongkos penjemputan belum dihitung. Pilih lokasi penjemputan di peta terlebih dahulu."
      : "Yang dibayar sekarang hanya ongkos penjemputan. Uang dari sampah kamu terima setelah penjemputan selesai (mengikuti berat sebenarnya).";
  }
}

function currentDistanceMeters() {
  const el = document.getElementById("pickupRouteDistance");
  return el && el.dataset.meters ? Number(el.dataset.meters) : NaN;
}

function updateEstimate() {
  const selected = [...document.querySelectorAll('input[name="waste"]:checked')];
  const container = document.getElementById("wasteWeightFields");

  // Render ulang hanya jika daftar jenis yang dipilih belum sesuai dengan kolom berat.
  const renderedTypes = container
    ? [...container.querySelectorAll("[data-waste-weight]")].map(input => input.dataset.wasteWeight)
    : [];
  const selectedTypes = selected.map(item => item.value);
  if (selectedTypes.length !== renderedTypes.length ||
      selectedTypes.some((type, index) => type !== renderedTypes[index])) {
    renderWasteWeightFields();
  }

  const details = getWasteWeightDetails();
  const weight = details.reduce((sum, item) => sum + item.weight, 0);
  const total = details.reduce((sum, item) => sum + item.weight * item.pricePerKg, 0);
  document.getElementById("weight").value = weight.toFixed(2);
  const totalWeightLabel = document.getElementById("totalWasteWeight");
  if (totalWeightLabel) totalWeightLabel.textContent = weight.toLocaleString("id-ID", { maximumFractionDigits: 2 }) + " kg";

  document.getElementById("selectedCount").textContent = selected.length + " jenis";
  document.getElementById("estimatedValue").textContent = money(total);
  const pay = calcPayment(details, currentDistanceMeters());
  document.getElementById("estimatedNet").textContent = money(pay.grandTotal);
  renderReceipt(details, pay);
  const payAmount = document.getElementById("payAmount");
  if (payAmount) payAmount.textContent = money(pay.grandTotal);
}

async function saveProfile(event) {
  event.preventDefault();
  const name = document.getElementById("profileName").value.trim();
  const phone = document.getElementById("profilePhone").value.trim();
  const notice = document.getElementById("profileNotice");
  const button = event.submitter;
  if (!name || !phone) { notice.textContent = "Nama dan nomor telepon wajib diisi."; return; }
  if (button) button.disabled = true;
  notice.textContent = "Menyimpan perubahan...";
  try {
    const response = await fetch(location.pathname + "?action=update_profile", {
      method: "POST", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ name, phone })
    });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || "Profil gagal disimpan.");
    const data = readData();
    let user = data.users.find(item => item.email === currentUser);
    if (!user) { user = { email: currentUser }; data.users.push(user); }
    user.name = result.name; user.phone = result.phone;
    writeData(data); renderDashboard();
    notice.textContent = "Perubahan profil berhasil disimpan.";
  } catch (error) { notice.textContent = error.message || "Tidak dapat menyimpan profil."; }
  finally { if (button) button.disabled = false; }
}
function askChangePhoto() {
  showConfirm("Apakah kamu ingin mengganti foto profil?", () => {
    document.getElementById("photoSourceOverlay")?.classList.add("active");
  }, "Ganti Foto Profil", "Iya", "📷");
}
function closePhotoSource() {
  document.getElementById("photoSourceOverlay")?.classList.remove("active");
}
let userCameraStream = null;
async function choosePhotoSource(source) {
  closePhotoSource();
  if (source === "camera") {
    document.getElementById("cameraPermissionOverlay")?.classList.add("active");
    return;
  }
  const input = document.getElementById("profilePhotoGallery");
  if (input) { input.value = ""; input.click(); }
}
async function allowUserCamera() {
  document.getElementById("cameraPermissionOverlay")?.classList.remove("active");
  try {
    if (!navigator.mediaDevices?.getUserMedia) {
      showNotice("Browser ini tidak mendukung akses kamera langsung.", "warning");
      return;
    }
    userCameraStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: "user" }, audio: false });
    const video = document.getElementById("userCameraVideo");
    video.srcObject = userCameraStream;
    document.getElementById("cameraCaptureOverlay")?.classList.add("active");
    await video.play();
  } catch (error) {
    closeUserCamera();
    showNotice(error.name === "NotAllowedError" ? "Izin kamera tidak diberikan. Izinkan akses kamera melalui pengaturan browser." : "Kamera tidak dapat dibuka. Pastikan kamera tersedia dan tidak sedang digunakan aplikasi lain.", "warning");
  }
}
function denyUserCamera() {
  document.getElementById("cameraPermissionOverlay")?.classList.remove("active");
  closeUserCamera();
}
function closeUserCamera() {
  document.getElementById("cameraCaptureOverlay")?.classList.remove("active");
  const video = document.getElementById("userCameraVideo");
  if (userCameraStream) { userCameraStream.getTracks().forEach(track => track.stop()); userCameraStream = null; }
  if (video) video.srcObject = null;
}
function captureUserPhoto() {
  const video = document.getElementById("userCameraVideo");
  if (!video || !video.videoWidth) { showNotice("Kamera belum siap. Coba sebentar lagi.", "warning"); return; }
  const canvas = document.createElement("canvas");
  canvas.width = video.videoWidth; canvas.height = video.videoHeight;
  canvas.getContext("2d").drawImage(video, 0, 0, canvas.width, canvas.height);
  canvas.toBlob(blob => {
    if (!blob) { showNotice("Foto gagal diambil. Coba lagi.", "warning"); return; }
    const file = new File([blob], "foto-profil.jpg", { type: "image/jpeg" });
    closeUserCamera();
    uploadProfilePhotoNow(file);
  }, "image/jpeg", 0.9);
}
function previewProfilePhoto(input) {
  const file = input.files && input.files[0];
  if (!file) return;
  input.value = "";
  if (!file.type.startsWith("image/")) {
    showNotice("File harus berupa gambar (JPG, PNG, atau WEBP).", "warning", "Format Tidak Sesuai");
    return;
  }
  uploadProfilePhotoNow(file);
}

// Perkecil gambar (sisi terpanjang maks. maxSide px) dan ubah ke JPEG supaya ringan & lolos batas ukuran server.
function resizeImageToBlob(file, maxSide, quality) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => {
      URL.revokeObjectURL(url);
      const scale = Math.min(1, maxSide / Math.max(img.naturalWidth, img.naturalHeight));
      const canvas = document.createElement("canvas");
      canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
      canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
      canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
      canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error("Foto gagal diproses.")), "image/jpeg", quality);
    };
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error("Foto tidak dapat dibaca. Gunakan file JPG, PNG, atau WEBP.")); };
    img.src = url;
  });
}

// Foto profil langsung tersimpan begitu dipilih (tidak perlu menekan Simpan Perubahan).
async function uploadProfilePhotoNow(file) {
  const notice = document.getElementById("profileNotice");
  const preview = document.getElementById("profilePhotoPreview");
  const previous = preview.src;
  if (notice) notice.textContent = "Mengunggah foto profil...";
  try {
    const blob = await resizeImageToBlob(file, 800, 0.88);
    preview.src = URL.createObjectURL(blob);
    const form = new FormData();
    form.append("photo", blob, "foto-profil.jpg");
    const response = await fetch("api.php?role=user&action=profile_photo", { method: "POST", body: form });
    const result = await response.json().catch(() => ({ ok: false, error: "Server tidak membalas dengan benar." }));
    if (!response.ok || !result.ok) throw new Error(result.error || "Foto profil gagal disimpan.");
    const data = readData();
    const user = data.users.find(item => item.email === currentUser);
    if (user) user.profile_photo = result.photo;
    writeData(data);
    renderDashboard();
    if (notice) notice.textContent = "Foto profil berhasil diganti.";
    showNotice("Foto profilmu sudah diperbarui.", "success", "Foto Profil Diganti");
  } catch (error) {
    preview.src = previous;
    if (notice) notice.textContent = "";
    showNotice(error.message || "Foto profil gagal disimpan.", "error", "Foto Gagal Diunggah");
  }
}
function toggleSecurityPanel(panelId) {
  ["passwordPanel", "switchPanel"].forEach(id => {
    const panel = document.getElementById(id);
    if (panel) panel.classList.toggle("hidden", id === panelId ? !panel.classList.contains("hidden") : true);
  });
}
async function changePassword(event) {
  event.preventDefault();
  const notice = document.getElementById("passwordNotice");
  const oldPassword = document.getElementById("oldPassword").value;
  const newPassword = document.getElementById("newPassword").value;
  const confirmPassword = document.getElementById("confirmNewPassword").value;
  if (newPassword.length < 6) { notice.textContent = "Kata sandi baru minimal 6 karakter."; return; }
  if (newPassword !== confirmPassword) { notice.textContent = "Konfirmasi kata sandi baru tidak sama."; return; }
  try {
    const response = await fetch(location.pathname + "?action=change_password", {
      method: "POST", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ old_password: oldPassword, new_password: newPassword, confirm_password: confirmPassword })
    });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || "Kata sandi gagal diperbarui.");
    event.target.reset(); notice.textContent = "Kata sandi berhasil diperbarui.";
    showNotice("Kata sandi akunmu berhasil diganti.", "success");
  } catch (error) { notice.textContent = error.message || "Terjadi kesalahan."; }
}
async function switchAccount(event) {
  event.preventDefault();
  const notice = document.getElementById("switchNotice");
  const email = document.getElementById("switchEmail").value.trim();
  const password = document.getElementById("switchPassword").value;
  try {
    const response = await fetch(location.pathname + "?action=switch_account", {
      method: "POST", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ email, password })
    });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || "Tidak dapat mengganti akun.");
    window.location.href = location.pathname;
  } catch (error) { notice.textContent = error.message || "Email atau kata sandi salah."; }
}

async function forgotPassword(event) {
  event.preventDefault();
  const val = id => document.getElementById(id).value;
  const notice = document.getElementById("forgotNotice");
  const btn = document.getElementById("forgotBtn");
  notice.textContent = "";
  if (val("forgotNew") !== val("forgotConfirm")) {
    showNotice("Konfirmasi kata sandi baru tidak sama. Periksa kembali.", "warning", "Kata Sandi Tidak Sama");
    return;
  }
  btn.disabled = true;
  try {
    const response = await fetch("api.php?role=user&action=password_reset", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        email: val("forgotEmail").trim(),
        phone: val("forgotPhone").trim(),
        password: val("forgotNew"),
        confirm: val("forgotConfirm")
      })
    });
    const result = await response.json();
    if (!result.ok) {
      showNotice(result.error || "Kata sandi belum dapat diatur ulang.", "error", "Gagal Mengatur Ulang");
      return;
    }
    event.target.reset();
    showNotice("Kata sandi berhasil diubah. Silakan masuk dengan kata sandi barumu.", "success", "Kata Sandi Diperbarui");
    showPage("login");
  } catch (error) {
    showNotice("Tidak bisa terhubung ke server. Periksa koneksi lalu coba lagi.", "error", "Koneksi Bermasalah");
  } finally {
    btn.disabled = false;
  }
}

function cancelOrder(code) {
  const order = getOrders().find(o => o.id === code);
  if (!order) return;
  const paidOnline = order.paymentMethod && order.paymentMethod !== "Tunai" && order.paymentStatus !== "Ditolak";
  const message = "Batalkan pesanan " + code + "? " + (paidOnline
    ? "Uang yang sudah kamu bayarkan (" + money(order.payTotal) + ") TIDAK DAPAT DIKEMBALIKAN setelah pesanan dibatalkan."
    : "Pembatalan tidak dapat diurungkan.");
  showConfirm(message, async () => {
    try {
      const response = await fetch("api.php?role=user&action=order_cancel", {
        method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ code })
      });
      const result = await response.json();
      if (!result.ok) { showNotice(result.error || "Pesanan gagal dibatalkan.", "error", "Gagal Membatalkan"); return; }
      const data = readData();
      data.orders = data.orders.filter(o => o.email !== currentUser).concat(result.orders);
      writeData(data);
      userOrdersSig = JSON.stringify(result.orders);
      refreshOrderViews();
      showNotice("Pesanan " + code + " sudah dibatalkan." + (paidOnline ? " Pembayaran tidak dikembalikan sesuai ketentuan." : ""), "success", "Pesanan Dibatalkan");
    } catch (error) {
      showNotice("Tidak bisa terhubung ke server. Coba lagi sebentar lagi.", "error", "Koneksi Bermasalah");
    }
  }, "Batalkan Pesanan", "Ya, Batalkan", "⚠");
}

/* ===== Pusat Bantuan: tanya langsung ke admin ===== */
let supportSig = "";
function renderSupport(d) {
  const box = document.getElementById("supportThread");
  if (!box) return;
  const sig = JSON.stringify(d.messages);
  if (sig === supportSig) return;
  supportSig = sig;
  if (!d.messages.length) {
    box.innerHTML = '<div class="support-empty">Belum ada pertanyaan.<br>Tulis kendalamu di bawah, admin akan menjawab di sini.</div>';
    return;
  }
  let lastDate = "";
  box.innerHTML = d.messages.map(m => {
    const day = m.date !== lastDate ? `<div class="support-day">${safe(m.date)}</div>` : "";
    lastDate = m.date;
    const text = safe(m.text).replace(/\n/g, "<br>");
    return day + (m.mine
      ? `<div class="support-msg me">${text}<small>${safe(m.time)}</small></div>`
      : `<div class="support-msg admin"><b>Admin ReCycleHub</b>${text}<small>${safe(m.time)}</small></div>`);
  }).join("");
  box.scrollTop = box.scrollHeight;
}
async function loadSupport(open) {
  if (!currentUser) return;
  try {
    const response = await fetch("api.php?role=user&action=support_data", {
      method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ open: !!open })
    });
    const result = await response.json();
    if (result.ok) renderSupport(result.data);
  } catch (error) {}
}
async function sendSupport(event) {
  event.preventDefault();
  const field = document.getElementById("supportText");
  const button = document.getElementById("supportBtn");
  const text = field.value.trim();
  if (!text) return;
  button.disabled = true;
  try {
    const response = await fetch("api.php?role=user&action=support_send", {
      method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ text })
    });
    const result = await response.json();
    if (!result.ok) { showNotice(result.error || "Pertanyaan belum terkirim.", "error", "Gagal Mengirim"); return; }
    field.value = "";
    supportSig = "";
    renderSupport(result.data);
  } catch (error) {
    showNotice("Tidak bisa terhubung ke server. Coba lagi sebentar lagi.", "error", "Koneksi Bermasalah");
  } finally {
    button.disabled = false;
  }
}
setInterval(() => {
  if (typeof selectedTab !== "undefined" && selectedTab === "review" && currentUser && !document.hidden) loadSupport(true);
}, 8000);

function eduJump(event, id) {
  event.preventDefault();
  const target = document.getElementById(id);
  if (target) target.scrollIntoView({ behavior: "smooth", block: "start" });
}

let chatData = [];
let chatSel = "";

async function loadChat() {
  try {
    const res = await fetch("api.php?role=user&action=chat_data");
    const json = await res.json();
    if (!json.ok) return;
    const before = JSON.stringify(chatData);
    chatData = json.data;
    if (!chatData.some(c => c.code === chatSel)) chatSel = chatData[0]?.code || "";
    if (JSON.stringify(chatData) !== before) renderChat();
  } catch {}
}

function selectChat(code) {
  chatSel = code;
  renderChat();
}

function openChatFor(code) {
  chatSel = code;
  const button = [...document.querySelectorAll(".side-link")].find(b => b.textContent.includes("Chat"));
  dashboardTab("chat", button);
}

function renderChat() {
  const select = document.getElementById("chatOrder");
  const info = document.getElementById("chatInfo");
  const box = document.getElementById("chatMessages");
  const input = document.getElementById("chatInput");
  const form = input.closest("form");
  const current = chatData.find(c => c.code === chatSel);

  select.innerHTML = chatData.map(c =>
    `<option value="${safe(c.code)}" ${c.code === chatSel ? "selected" : ""}>${safe(c.code)} · ${safe(c.types)}</option>`
  ).join("");
  select.style.display = chatData.length > 1 ? "" : "none";

  if (!current) {
    info.style.display = "none";
    box.innerHTML = `<div class="chat-empty">Belum ada kurir yang ditugaskan.<br>Chat akan aktif setelah sistem memilih kurir untuk pesananmu.</div>`;
    form.style.display = "none";
    return;
  }

  form.style.display = "";
  info.style.display = "";
  info.innerHTML = `<span>${current.photo ? `<img class="mini-av" src="${safe(current.photo)}" alt="" onerror="this.remove()">` : "🚚 "}<b>${safe(current.title)}</b>${current.phone ? " · " + safe(current.phone) : ""}</span><span class="status ${statusClass(current.status)}">${safe(current.status)}</span>`;

  const atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 60;
  box.innerHTML = current.messages.length
    ? current.messages.map(m =>
        `<div class="chat-message ${m.mine ? "mine" : ""}">${m.avatar ? `<img class="mini-av" src="${safe(m.avatar)}" alt="" onerror="this.remove()">` : ""}${safe(m.text)}<small>${safe(m.time)}</small>${m.mine && m.id ? `<button type="button" class="chat-delete-btn" onclick="deleteUserChatMessage('${safe(String(m.id))}')" aria-label="Hapus pesan">Hapus</button>` : ""}</div>`
      ).join("")
    : `<div class="chat-empty">Belum ada pesan. Sapa kurirmu untuk memulai percakapan.</div>`;
  if (atBottom || box.dataset.code !== current.code) box.scrollTop = box.scrollHeight;
  box.dataset.code = current.code;
}

async function deleteUserChatMessage(messageId) {
  if (!chatSel || !messageId) return;
  showConfirm(
    "Pesan ini akan dihapus dari percakapan. Kamu yakin ingin melanjutkan?",
    async () => {
      try {
        const res = await fetch("api.php?role=user&action=chat_delete", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ code: chatSel, id: messageId })
        });
        const json = await res.json();
        if (!json.ok) {
          showNotice(json.error || "Pesan gagal dihapus.", "error", "Pesan Gagal Dihapus");
          return;
        }
        chatData = json.data;
        renderChat();
        showNotice("Pesan berhasil dihapus dari percakapan.", "success", "Pesan Berhasil Dihapus");
      } catch {
        showNotice("Tidak bisa terhubung ke server. Silakan coba kembali.", "error", "Koneksi Bermasalah");
      }
    },
    "Hapus Pesan?",
    "Hapus",
    "⌫"
  );
}

async function sendChat(event) {
  event.preventDefault();

  const input = document.getElementById("chatInput");
  const message = input.value.trim();
  if (!message || !chatSel) return;

  try {
    const res = await fetch("api.php?role=user&action=chat_send", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ code: chatSel, text: message })
    });
    const json = await res.json();
    if (!json.ok) {
      showNotice(json.error || "Pesan gagal terkirim.", "error", "Pesan Gagal Dikirim");
      return;
    }
    chatData = json.data;
    input.value = "";
    renderChat();
    const box = document.getElementById("chatMessages");
    box.scrollTop = box.scrollHeight;
  } catch {
    showNotice("Tidak bisa terhubung ke server. Silakan coba beberapa saat lagi.", "error", "Koneksi Bermasalah");
  }
}

setInterval(() => {
  if (currentUser && selectedTab === "chat") loadChat();
}, 5000);

function setRating(number) {
  selectedRating = number;
  document.querySelectorAll("#tab-review .rating-star").forEach(button => {
    button.classList.toggle("selected", Number(button.dataset.rating) <= number);
    button.setAttribute("aria-pressed", String(Number(button.dataset.rating) === number));
  });
}

function filterHelpServices() {
  const query = (document.getElementById("helpSearch")?.value || "").trim().toLowerCase();
  let visible = 0;
  document.querySelectorAll("#helpServiceGrid .help-service-card").forEach(card => {
    const match = !query || (card.dataset.search + " " + card.textContent).toLowerCase().includes(query);
    card.classList.toggle("hidden", !match);
    if (match) visible++;
  });
  document.getElementById("helpNoResults")?.classList.toggle("hidden", visible > 0);
}

function formatReviewDate(value) {
  const date = new Date(value);
  return isNaN(date.getTime()) ? "" : date.toLocaleDateString("id-ID", {day:"numeric", month:"short", year:"numeric"});
}

async function renderHomeReviews() {
  const list = document.getElementById("homeReviewList");
  if (!list) return;
  try {
    const response = await fetch(location.pathname + "?action=review_list", {cache:"no-store"});
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || "Ulasan belum dapat dimuat.");
    const reviews = result.reviews || [];
    const count = document.getElementById("homeReviewCount");
    if (count) count.textContent = reviews.length + " ulasan";
    if (!reviews.length) {
      list.innerHTML = '<p class="home-review-empty">Belum ada ulasan yang dipublikasikan. Jadilah yang pertama berbagi pengalaman!</p>';
      return;
    }
    list.innerHTML = reviews.map(item => {
      const name = safe(item.name || "Pengguna ReCycleHub");
      const initial = safe((item.name || "P").trim().charAt(0).toUpperCase());
      const rating = Math.max(1, Math.min(5, Number(item.rating) || 0));
      const stars = "★".repeat(rating) + "☆".repeat(5-rating);
      return `<article class="home-review-card">
        <div class="home-review-card-top">
          <span class="home-review-avatar">${initial}</span>
          <span class="home-review-person"><strong>${name}</strong><time>${safe(formatReviewDate(item.date))}</time></span>
          <span class="home-review-stars" aria-label="${rating} dari 5 bintang">${stars}</span>
        </div>
        <p>${safe(item.text || "")}</p>
      </article>`;
    }).join("");
  } catch (error) {
    list.innerHTML = '<p class="home-review-empty">Ulasan belum dapat dimuat. Silakan muat ulang halaman.</p>';
  }
}

async function renderMyReviews() {
  const list = document.getElementById("myReviewList");
  if (!list) return;
  try {
    const response = await fetch(location.pathname + "?action=review_mine", {cache:"no-store"});
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || "Ulasan gagal dimuat.");
    const mine = result.reviews || [];
    const count = document.getElementById("reviewCount");
    if (count) count.textContent = mine.length + " ulasan";
    if (!mine.length) {
      list.innerHTML = '<p class="review-empty">Ulasan yang kamu kirim akan muncul di sini.</p>';
      return;
    }
    list.innerHTML = mine.map(item => {
      const stars = "★".repeat(Math.max(0, Math.min(5, Number(item.rating) || 0)));
      return `<article class="my-review-item"><div class="my-review-meta"><span class="my-review-stars">${stars}</span><time>${safe(formatReviewDate(item.date))}</time></div><p>${safe(item.text || "")}</p></article>`;
    }).join("");
  } catch (error) {
    list.innerHTML = '<p class="review-empty">Ulasan belum dapat dimuat. Silakan coba kembali.</p>';
  }
}

async function submitReview(event) {
  event.preventDefault();
  const status = document.getElementById("reviewStatus");
  const button = event.submitter || document.querySelector("#tab-review .review-submit");
  if (!selectedRating) {
    status.textContent = "Pilih bintang penilaian terlebih dahulu.";
    return;
  }
  const text = document.getElementById("reviewText").value.trim();
  if (!text) {
    status.textContent = "Tulis saran atau kritik terlebih dahulu.";
    return;
  }
  if (button) button.disabled = true;
  status.textContent = "Mengirim ulasan...";
  try {
    const response = await fetch(location.pathname + "?action=review_submit", {
      method:"POST",
      headers:{"Content-Type":"application/json"},
      body:JSON.stringify({rating:selectedRating, text})
    });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || "Ulasan gagal dikirim.");
    status.textContent = result.message || "Ulasan berhasil dipublikasikan.";
    document.getElementById("reviewText").value = "";
    setRating(0);
    await Promise.all([renderMyReviews(), renderHomeReviews()]);
  } catch (error) {
    status.textContent = error.message || "Ulasan gagal dikirim. Silakan coba kembali.";
  } finally {
    if (button) button.disabled = false;
  }
}

document.addEventListener("DOMContentLoaded", () => {
  const searchInput = document.getElementById("mapSearch");
  if (searchInput) {
    searchInput.addEventListener("input", () => {
      const distanceLabel = document.getElementById("pickupRouteDistance");
      distanceLabel.dataset.meters = "";
      updateEstimate();
      distanceLabel.textContent = "Menunggu pencarian";
      document.getElementById("pickupDistanceMessage").textContent =
        "Tekan Cari di Peta untuk memperbarui titik dan jaraknya.";
    });
  }
});

async function searchMap() {
  const query = document.getElementById("mapSearch").value.trim();

  if (!query) {
    showNotice("Masukkan nama lokasi atau alamat terlebih dahulu sebelum mencari di peta.", "warning", "Lokasi Belum Diisi");
    return;
  }

  const distanceLabel = document.getElementById("pickupRouteDistance");
  const distanceMessage = document.getElementById("pickupDistanceMessage");
  distanceLabel.textContent = "Mencari lokasi...";
  distanceLabel.dataset.meters = "";
  updateEstimate();
  distanceMessage.textContent = "Sedang mencari koordinat alamat penjemputan.";

  try {
    const response = await fetch(
      "https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&countrycodes=id&viewbox=106.35,-6.25,107.25,-6.85&q=" + encodeURIComponent(query),
      { headers: { "Accept": "application/json" } }
    );
    if (!response.ok) throw new Error("Layanan pencarian lokasi tidak merespons.");
    const results = await response.json();
    if (!results.length) throw new Error("Alamat tidak ditemukan. Coba tulis alamat lebih lengkap.");

    const lat = Number(results[0].lat);
    const lon = Number(results[0].lon);
    document.getElementById("latitude").value = lat;
    document.getElementById("longitude").value = lon;
    document.getElementById("address").value = query;
    document.getElementById("district").value = query;
    document.getElementById("pickupCoordinateLabel").textContent =
      lat.toFixed(6) + ", " + lon.toFixed(6);

    const delta = 0.01;
    const bbox = [lon - delta, lat - delta, lon + delta, lat + delta].join("%2C");
    document.getElementById("mapFrame").src =
      "https://www.openstreetmap.org/export/embed.html?bbox=" + bbox +
      "&layer=mapnik&marker=" + lat + "%2C" + lon;

    await updatePickupRouteDistance(lat, lon);
  } catch (error) {
    distanceLabel.textContent = "Belum tersedia";
    distanceLabel.dataset.meters = "";
    updateEstimate();
    distanceMessage.textContent = error.message || "Lokasi tidak berhasil ditemukan.";
    showNotice(distanceMessage.textContent, "warning", "Lokasi Tidak Ditemukan");
  }
}

// Batas jangkauan layanan: area Jabodetabek (kotak koordinat; harus sama dengan in_jabodetabek() di lib.php).
const JABODETABEK = <?php echo json_encode(JABODETABEK_BOUNDS); ?>;
function inJabodetabek(lat, lon) {
  return lat >= JABODETABEK.latMin && lat <= JABODETABEK.latMax && lon >= JABODETABEK.lonMin && lon <= JABODETABEK.lonMax;
}
function straightKmFromHub(lat, lon) {
  const toRad = v => v * Math.PI / 180;
  const dLat = toRad(lat - (-6.425369)), dLon = toRad(lon - 106.940044);
  const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(-6.425369)) * Math.cos(toRad(lat)) * Math.sin(dLon / 2) ** 2;
  return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

// Menghitung jarak jalan dari titik penjemputan ke titik tetap ReCycleHub.
async function updatePickupRouteDistance(pickupLat, pickupLon) {
  const hubLat = -6.425369;
  const hubLon = 106.940044;
  const distanceLabel = document.getElementById("pickupRouteDistance");
  const distanceMessage = document.getElementById("pickupDistanceMessage");

  if (!inJabodetabek(pickupLat, pickupLon)) {
    distanceLabel.textContent = "Di luar jangkauan";
    distanceLabel.dataset.meters = "";
    updateEstimate();
    distanceMessage.textContent = "Lokasi ini berada di luar Jabodetabek. Penjemputan hanya melayani area Jabodetabek (Jakarta, Bogor, Depok, Tangerang, Bekasi).";
    showNotice(distanceMessage.textContent, "warning", "Di Luar Jangkauan Layanan");
    return;
  }

  distanceLabel.textContent = "Menghitung rute...";
  distanceLabel.dataset.meters = "";
  updateEstimate();

  try {
    const routeUrl =
      "https://router.project-osrm.org/route/v1/driving/" +
      hubLon + "," + hubLat + ";" + pickupLon + "," + pickupLat +
      "?overview=false";
    const response = await fetch(routeUrl);
    if (!response.ok) throw new Error("Rute jalan tidak dapat dihitung.");
    const data = await response.json();
    if (data.code !== "Ok" || !data.routes || !data.routes.length) {
      throw new Error("Rute jalan tidak ditemukan.");
    }

    const meters = Math.round(data.routes[0].distance);
    distanceLabel.textContent = (meters / 1000).toLocaleString("id-ID", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    }) + " km";
    distanceLabel.dataset.meters = String(meters);
    distanceMessage.textContent = "Jarak mengikuti estimasi rute jalan dari ReCycleHub ke titik penjemputan.";
    updateEstimate();
  } catch (error) {
    // Fallback: tetap tampilkan jarak garis lurus jika layanan rute sedang gagal.
    const toRad = value => value * Math.PI / 180;
    const dLat = toRad(pickupLat - hubLat);
    const dLon = toRad(pickupLon - hubLon);
    const a = Math.sin(dLat / 2) ** 2 +
      Math.cos(toRad(hubLat)) * Math.cos(toRad(pickupLat)) *
      Math.sin(dLon / 2) ** 2;
    const meters = Math.round(6371000 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));

    distanceLabel.textContent = (meters / 1000).toLocaleString("id-ID", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    }) + " km";
    distanceLabel.dataset.meters = String(meters);
    distanceMessage.textContent = "Layanan rute jalan sedang tidak tersedia. Ini jarak garis lurus, bukan jarak jalan.";
    updateEstimate();
  }
}

function useMyLocation() {
  if (!navigator.geolocation) {
    showNotice("Browser ini tidak mendukung fitur GPS. Silakan masukkan alamat secara manual.", "warning", "GPS Tidak Didukung");
    return;
  }

  showConfirm(
    "ReCycleHub membutuhkan akses lokasi untuk menentukan titik penjemputan dengan lebih akurat dan membantu kurir menemukan alamatmu.",
    requestCurrentLocation,
    "Aktifkan Lokasi",
    "Izinkan Lokasi",
    "📍"
  );
}

function requestCurrentLocation() {
  navigator.geolocation.getCurrentPosition(position => {
    const lat = position.coords.latitude;
    const lon = position.coords.longitude;

    document.getElementById("latitude").value = lat;
    document.getElementById("longitude").value = lon;

    const delta = 0.01;
    const bbox = [
      lon - delta, lat - delta,
      lon + delta, lat + delta
    ].join("%2C");

    document.getElementById("mapFrame").src =
      "https://www.openstreetmap.org/export/embed.html?bbox=" +
      bbox + "&layer=mapnik&marker=" + lat + "%2C" + lon;

    document.getElementById("mapSearch").value = lat + ", " + lon;
    document.getElementById("address").value =
      "Lokasi GPS: " + lat.toFixed(6) + ", " + lon.toFixed(6);
    document.getElementById("pickupCoordinateLabel").textContent =
      lat.toFixed(6) + ", " + lon.toFixed(6);
    updatePickupRouteDistance(lat, lon);

    showNotice("Titik lokasi berhasil ditemukan. Jarak ke ReCycleHub sedang dihitung.", "success", "Lokasi Berhasil Diambil");
    showPage("booking");
  }, () => {
    showNotice("Lokasi tidak dapat diakses. Periksa izin lokasi pada browser atau masukkan alamat secara manual.", "warning", "Akses Lokasi Ditolak");
  }, { enableHighAccuracy: true, timeout: 10000 });
}

document.getElementById("pickupDate").addEventListener("change", refreshPickupSlots);
document.getElementById("pickupTime").addEventListener("change", refreshCourierPreview);
const dateInput = document.getElementById("pickupDate");
const now = new Date();
dateInput.min = new Date(now.getTime() - now.getTimezoneOffset() * 60000)
  .toISOString().split("T")[0];
dateInput.max = new Date(now.getTime() - now.getTimezoneOffset() * 60000 + 30 * 86400000).toISOString().split("T")[0];
refreshPickupSlots();

function init() {
  const homeFooter = document.querySelector(".site-footer");
  if (homeFooter) homeFooter.classList.toggle("hidden", !document.getElementById("page-home") || document.getElementById("page-home").classList.contains("hidden"));
  renderHomeReviews();
  updateHeader();
  renderWasteWeightFields();
  updateEstimate();
  updateEstimate();
  renderPaymentInfo();

  if (SERVER_USER) {
    // User sudah login (session PHP) -> langsung buka dashboard
    const data = readData();
    let u = data.users.find(x => x.email === SERVER_USER.email.toLowerCase());
    if (!u) {
      u = { email: SERVER_USER.email.toLowerCase(), password: "" };
      data.users.push(u);
    }
    u.name = SERVER_USER.name;
    u.phone = SERVER_USER.phone;
    u.profile_photo = SERVER_USER.profile_photo || "";
    u.totalWeight = Number(SERVER_USER.total_weight);
    data.orders = data.orders.filter(o => o.email !== u.email).concat(SERVER_ORDERS);
    writeData(data);
    currentUser = u.email;
    showPage("dashboard");
  } else {
    const target = new URLSearchParams(location.search).get("page");
    if (["login", "register", "forgot"].includes(target)) showPage(target);
    if (FLASH) showFlashMessage(FLASH);
  }
}

/* ===== Notifikasi nyata + pembaruan otomatis ===== */
let userOrdersSig = JSON.stringify(SERVER_ORDERS || []);
function notifTime(v) {
  const d = new Date(String(v).replace(" ", "T"));
  return isNaN(d) ? safe(v) : d.toLocaleString("id-ID", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" });
}
function renderNotifications() {
  const box = document.getElementById("notificationsList");
  if (box) {
    if (!userNotifs.length) {
      box.innerHTML = "<p>Belum ada notifikasi.</p>";
    } else {
      box.innerHTML = '<div class="notif-tools">' +
        (userUnread ? '<button type="button" class="btn outline" onclick="markNotifRead(0)">Tandai semua dibaca (' + userUnread + ')</button>' : "") +
        "</div>" +
        userNotifs.map(n => `<div class="notif-item ${n.read ? "" : "unread"}" ${n.read ? "" : `onclick="markNotifRead(${n.id})"`}>
          <div class="notif-title">${safe(n.title)}</div>
          <div class="notif-msg">${safe(n.message)}</div>
          <small>${notifTime(n.at)}</small></div>`).join("");
    }
  }
  const c = document.getElementById("sideNotifCount");
  if (c) { c.textContent = userUnread; c.classList.toggle("hidden", !userUnread); }
}
function notifToast(text) {
  let t = document.getElementById("notifToast");
  if (!t) { t = document.createElement("div"); t.id = "notifToast"; t.className = "notif-toast"; t.setAttribute("role", "status"); document.body.appendChild(t); }
  t.textContent = text; t.classList.add("show");
  clearTimeout(notifToast.t); notifToast.t = setTimeout(() => t.classList.remove("show"), 5000);
}
function applyNotifs(n, announce) {
  const prevIds = new Set(userNotifs.map(x => x.id));
  const fresh = n.items.filter(x => !x.read && !prevIds.has(x.id));
  const primed = notifPrimed; notifPrimed = true;
  const was = userUnread;
  userNotifs = n.items; userUnread = n.unread;
  if (was !== userUnread) updateHeader();
  renderNotifications();
  if (announce && primed && fresh.length) notifToast(fresh[0].title + (fresh[0].message ? " — " + fresh[0].message : ""));
}
async function markNotifRead(id) {
  try {
    const r = await fetch("api.php?role=user&action=notif_read", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(id ? { id } : { all: true }) });
    const j = await r.json();
    if (j.ok) applyNotifs(j.data, false);
  } catch (e) {}
}
let userWallet = SERVER_WALLET || { total: 0, count: 0, items: [] };
let walletSig = "";
let wdMethod = "E-Wallet";
const WD_PROVIDERS = ["OVO", "GoPay", "DANA"];
function wdLabelClass(w) { return w.status === "Selesai" ? "ok" : (w.status === "Ditolak" ? "warn" : ""); }
function renderWallet() {
  const tot = document.getElementById("totalEarned");
  if (tot) tot.textContent = money(userWallet.balance != null ? userWallet.balance : userWallet.total);
  const list = document.getElementById("earnList");
  if (!list) return;
  const fmtKg = n => Number(n).toLocaleString("id-ID", { maximumFractionDigits: 2 });
  list.innerHTML = userWallet.items.length
    ? userWallet.items.map(e => `<div class="rrow"><span>${safe(e.code)}<small>${fmtKg(e.weight)} kg &middot; ${safe(String(e.at).slice(0, 10))}</small></span><b>+${money(e.amount)}</b></div>`).join("")
    : '<p class="muted-note">Belum ada uang dari sampah. Uang masuk setelah pesananmu selesai dijemput.</p>';
  const wl = document.getElementById("wdList");
  if (wl) wl.innerHTML = (userWallet.withdrawals || []).length
    ? userWallet.withdrawals.map(w => `<div class="rrow"><span>${safe(w.method)}${w.method !== "Cash" ? " &middot; " + safe(w.provider) + " " + safe(w.number) : ""}<small>${safe(String(w.createdAt).slice(0, 10))} &middot; ${safe(w.label)}${w.note ? " &middot; " + safe(w.note) : ""}</small></span><b>${money(w.amount)}</b></div>`).join("")
    : '<p class="muted-note">Belum ada penarikan.</p>';
  renderWdBox();
}
function renderWdBox() {
  const box = document.getElementById("wdBox");
  if (!box) return;
  const bal = Number(userWallet.balance || 0), h = userWallet.hub || {};
  let html = `<div class="pay-amount"><span>Saldo yang bisa ditarik</span><strong>${money(bal)}</strong></div>`;
  if (Number(userWallet.pending) > 0) html += `<p class="hint">Sedang diproses admin: ${money(userWallet.pending)}</p>`;
  if (bal <= 0) { box.innerHTML = html + '<p class="muted-note">Belum ada saldo yang bisa ditarik.</p>'; return; }
  if (bal < MIN_WD) { box.innerHTML = html + `<p class="muted-note">Minimal penarikan ${money(MIN_WD)}. Kumpulkan sampah lagi sampai saldomu mencapai nominal tersebut.</p>`; return; }
  const keepProv = (document.getElementById("uwProvider") || {}).value;
  html += `<div class="field"><label>Jumlah penarikan (min. ${money(MIN_WD)}, maks. ${money(bal)})</label><input id="uwAmount" type="number" min="${MIN_WD}" max="${bal}" step="1" value="${bal}"></div>
    <div class="field"><label>E-Wallet tujuan</label><select id="uwProvider">${WD_PROVIDERS.map(p => `<option value="${p}" ${keepProv === p ? "selected" : ""}>${p}</option>`).join("")}</select></div>
    <div class="field"><label>Nomor e-wallet</label><input id="uwNumber" inputmode="numeric" maxlength="30"></div>
    <div class="field"><label>Nama pemilik e-wallet</label><input id="uwHolder" maxlength="100"></div>`;
  html += `<button class="btn primary" id="uwBtn" type="button" onclick="submitUserWithdraw()">Ajukan Penarikan</button>`;
  box.innerHTML = html;
}
async function submitUserWithdraw() {
  const amount = Math.floor(Number(document.getElementById("uwAmount").value) || 0);
  if (amount <= 0) { showNotice("Masukkan jumlah penarikan.", "warning", "Jumlah Belum Diisi"); return; }
  if (amount < MIN_WD) { showNotice("Minimal penarikan adalah " + money(MIN_WD) + ".", "warning", "Di Bawah Minimal"); return; }
  if (amount > Number(userWallet.balance || 0)) { showNotice("Jumlah melebihi saldo tersedia (" + money(userWallet.balance) + ").", "warning", "Saldo Tidak Cukup"); return; }
  const body = { method: "E-Wallet", amount };
  body.provider = document.getElementById("uwProvider").value;
  body.number = document.getElementById("uwNumber").value.trim();
  body.holder = document.getElementById("uwHolder").value.trim();
  if (!WD_PROVIDERS.includes(body.provider)) { showNotice("Pilih e-wallet tujuan: OVO, GoPay, atau DANA.", "warning", "E-Wallet Belum Dipilih"); return; }
  if (!body.number || !body.holder) { showNotice("Lengkapi nomor e-wallet dan nama pemilik.", "warning", "Data Belum Lengkap"); return; }
  const btn = document.getElementById("uwBtn"); btn.disabled = true;
  try {
    const res = await (await fetch("api.php?role=user&action=user_withdraw_request", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) })).json();
    if (!res.ok) { showNotice(res.error || "Penarikan gagal diajukan.", "warning", "Penarikan Gagal"); btn.disabled = false; return; }
    userWallet = res.wallet; walletSig = JSON.stringify(res.wallet); renderWallet();
    showNotice("Pengajuan terkirim. Admin akan mengonfirmasi dan mengirim uangmu ke e-wallet sesuai nominal.", "success", "Penarikan Diajukan");
  } catch (e) { showNotice("Tidak dapat terhubung ke server.", "warning", "Penarikan Gagal"); btn.disabled = false; }
}
function refreshOrderViews() {
  const orders = getOrders();
  const completed = orders.filter(o => o.status === "Selesai");
  const active = orders.filter(o => !["Selesai", "Ditolak", "Dibatalkan"].includes(o.status));
  const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
  set("activeOrders", active.length); set("completedOrders", completed.length);
  const u = activeUser(); if (u) set("totalWeight", (u.totalWeight || 0) + " kg");
  renderWallet();
  renderOrders();
}
async function userSync() {
  if (!currentUser || userSyncBusy || document.hidden) return;
  userSyncBusy = true;
  try {
    const r = await fetch("api.php?role=user&action=user_sync");
    const j = await r.json();
    if (j.ok) {
      const data = readData();
      const u = data.users.find(x => x.email === currentUser);
      if (u) u.totalWeight = Number(j.totalWeight);
      if (j.wallet) { const ws = JSON.stringify(j.wallet); if (ws !== walletSig) { walletSig = ws; userWallet = j.wallet; renderWallet(); } }
      if (j.tariff && JSON.stringify(j.tariff) !== JSON.stringify(TARIFF)) { applyTariff(j.tariff); updateEstimate(); }
      const sig = JSON.stringify(j.orders);
      const changed = sig !== userOrdersSig;
      if (changed) { userOrdersSig = sig; data.orders = data.orders.filter(o => o.email !== currentUser).concat(j.orders); }
      writeData(data);
      if (changed) refreshOrderViews();
      applyNotifs(j.notif, true);
    }
  } catch (e) {}
  userSyncBusy = false;
}
setInterval(userSync, 7000);
setTimeout(userSync, 1200);

init();
</script>

</body>
</html>