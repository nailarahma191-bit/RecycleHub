<?php
session_start();
require_once 'koneksi.php';

// Simpan profil ke database agar perubahan tetap ada setelah logout/login.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['action'] ?? '') === 'update_profile') {
    header('Content-Type: application/json; charset=utf-8');
    if (($_SESSION['role'] ?? '') !== 'user' || empty($_SESSION['email'])) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Sesi login berakhir. Silakan masuk kembali.']);
        exit;
    }
    $payload = json_decode(file_get_contents('php://input'), true) ?: [];
    $name = trim((string)($payload['name'] ?? ''));
    $phone = trim((string)($payload['phone'] ?? ''));
    if ($name === '' || $phone === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Nama dan nomor telepon wajib diisi.']);
        exit;
    }
    $stmt = mysqli_prepare($conn, 'UPDATE users SET name = ?, phone = ? WHERE email = ?');
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Profil gagal disiapkan untuk disimpan.']);
        exit;
    }
    mysqli_stmt_bind_param($stmt, 'sss', $name, $phone, $_SESSION['email']);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    echo json_encode(['ok' => $ok, 'name' => $name, 'phone' => $phone,
        'error' => $ok ? null : 'Profil gagal disimpan.']);
    exit;
}
$serverUser = null;
$serverOrders = [];
if (($_SESSION['role'] ?? '') === 'user' && !empty($_SESSION['email'])) {
    $q = mysqli_prepare($conn, "SELECT name, email, phone, total_weight FROM users WHERE email = ?");
    mysqli_stmt_bind_param($q, "s", $_SESSION['email']);
    mysqli_stmt_execute($q);
    $serverUser = mysqli_fetch_assoc(mysqli_stmt_get_result($q)) ?: null;
}
if ($serverUser) {
    require_once 'lib.php';
    foreach (order_rows($conn, "u.email = ?", 's', [$serverUser['email']]) as $o) {
        $serverOrders[] = [
            'id' => $o['order_code'], 'email' => $serverUser['email'],
            'address' => $o['address'], 'district' => $o['district'],
            'date' => $o['pickup_date'], 'time' => $o['pickup_time'], 'notes' => (string)$o['notes'],
            'types' => $o['types'] ? explode(', ', $o['types']) : [],
            'weight' => $o['actual_weight'] !== null ? (float)$o['actual_weight'] : (float)$o['estimated_weight'],
            'value' => $o['final_value'] !== null ? (int)$o['final_value'] : (int)$o['estimated_value'],
            'status' => $o['status'], 'created' => $o['created_at'], 'courier' => (string)($o['courier_name'] ?? ''),
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ReCycleHub - Daur Ulang Jadi Mudah</title>

<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--daun:#12845c;--hutan:#0e3b2e;--mint:#e3f3ea;--bg:#f1f6f2;--line:#d8e5dc;--muted:#5f766b;--kuning:#f4b72f;
--green:var(--daun);--dark:var(--hutan);--border:var(--line)}
*{box-sizing:border-box}
body{margin:0;font-family:"Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--hutan);line-height:1.5}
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
#navActions{display:flex;gap:10px}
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
.total-box{background:var(--mint);padding:18px;border-radius:14px;margin:18px 0;border:2px dashed #9fcdb5}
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
.order-meta{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;padding:12px 0;border-top:2px dashed var(--line);border-bottom:2px dashed var(--line)}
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

<header>
  <a href="#" class="logo" onclick="showPage('home');return false"><img src="img/logo.png?v=20261115" alt="ReCycleHub"></a>

  <nav>
    <a href="#" onclick="showPage('home');return false">Beranda</a>
    <a href="#" onclick="showPage('prices');return false">Harga</a>
    <a href="#" onclick="showPage('education');return false">Edukasi</a>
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
          <span class="tag">Peduli lingkungan</span>
          <h1>Sampah hari ini, masa depan lebih baik</h1>
          <p>Kami menjemput sampah daur ulang dari rumahmu, menimbangnya, lalu kamu menerima hasil penimbangan sesuai jenis dan berat sampah.</p>
          <div class="hero-buttons">
            <button class="btn primary" onclick="startBooking()">Pesan penjemputan</button>
            <button class="btn outline" onclick="showPage('education')">Pelajari lebih lanjut</button>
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
        <div class="feature"><img src="img/icon-penjemputan.png" alt=""><div><h3>Praktis</h3><p>Penjemputan langsung dari rumah.</p></div></div>
        <div class="feature"><img src="img/icon-harga.png" alt=""><div><h3>Transparan</h3><p>Perkiraan harga berdasarkan berat.</p></div></div>
        <div class="feature"><img src="img/icon-dampak.png" alt=""><div><h3>Lebih hijau</h3><p>Bantu kurangi sampah lingkungan.</p></div></div>
      </div>
      <h2 class="sec-title">Cara kerja</h2>
      <ol class="steps">
        <li><img src="img/icon-penjemputan.png" alt=""><b>Pilih jenis dan jadwal</b><span>Isi alamat dan waktu yang cocok.</span></li>
        <li><img src="img/icon-lacak.png" alt=""><b>Kurir datang</b><span>Pantau statusnya dan chat kurir.</span></li>
        <li><img src="img/icon-berat.svg" alt=""><b>Sampah ditimbang</b><span>Nilai akhir mengikuti berat aktual.</span></li>
        <li><img src="img/icon-berat.svg" alt=""><b>Hasil penimbangan</b><span>Lihat nilai dan transaksi setelah penjemputan diverifikasi.</span></li>
      </ol>
    </div>
  </section>
</main>

<!-- LOGIN -->
<section id="page-login" class="hidden">
  <form class="auth" action="login_proses.php" method="POST">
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
  <input id="loginPassword" type="password" name="password" placeholder="Masukkan kata sandi" required>
  <button type="button" class="btn outline small" onclick="togglePassword('loginPassword',this)">Lihat kata sandi</button>
</div>

    <p style="text-align:right"><a href="#" onclick="showPage('forgot');return false">Lupa kata sandi?</a></p>
    <button class="btn primary">Masuk</button>
    <p id="loginNotice" class="notice"></p>
    <p class="auth-switch">Belum punya akun? <a href="#" onclick="showPage('register');return false">Daftar di sini</a></p>
  </form>
</section>

<!-- DAFTAR -->
<section id="page-register" class="hidden">
  <form class="auth" action="register_proses.php" method="POST">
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
      <input id="regPassword" name="password" type="password" minlength="6" required placeholder="Minimal 6 karakter">
      <button type="button" class="btn outline small" onclick="togglePassword('regPassword',this)">Lihat kata sandi</button>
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
    <p>Masukkan email yang digunakan saat mendaftar.</p>
    <div class="field">
      <label>Email</label>
      <input type="email" id="forgotEmail" required>
    </div>
    <button class="btn primary">Periksa Email</button>
    <p id="forgotNotice" class="notice"></p>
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
        <button class="side-link" onclick="dashboardTab('history',this)">
          <img src="img/icon-riwayat.png" alt=""> Riwayat Pesanan
        </button>
        <button class="side-link" onclick="showPage('prices')">
          <img src="img/icon-harga.png" alt=""> Harga Sampah
        </button>
        <button class="side-link" onclick="showPage('education')">
          <img src="img/icon-edukasi.png" alt=""> Edukasi Daur Ulang
        </button>
        <button class="side-link" onclick="dashboardTab('impact',this)">
          <img src="img/icon-dampak.png" alt=""> Dampak Lingkungan
        </button>
        <button class="side-link" onclick="dashboardTab('notifications',this)">
          <img src="img/icon-notifikasi.png" alt=""> Notifikasi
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

          <div class="stats">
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
          </div>

          <div class="card">
            <h3>Pesanan Terbaru</h3>
            <div id="recentOrders"></div>
            <button class="btn outline" onclick="dashboardTab('orders')">Lihat Semua Pesanan</button>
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

        <div id="tab-impact" class="hidden">
          <div class="card">
            <h3>Dampak Lingkungan</h3>
            <p>Total kontribusimu membantu mendukung pengelolaan sampah yang lebih baik.</p>
            <img class="impact-banner" src="img/banner-dampak-lingkungan.png" alt="Ilustrasi dampak lingkungan dan kegiatan daur ulang">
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
            <h3>Profil Saya</h3>
            <div class="form-grid">
              <div class="field full">
                <label>Nama Lengkap</label>
                <input id="profileName" required>
              </div>
              <div class="field full">
                <label>Email</label>
                <input id="profileEmail" disabled>
              </div>
              <div class="field full">
                <label>Nomor Telepon</label>
                <input id="profilePhone" required>
              </div>
            </div>
            <button class="btn primary" style="margin-top:18px">Simpan Perubahan</button>
            <p id="profileNotice" class="notice" role="status" aria-live="polite"></p>
          </form>
        </div>

        <div id="tab-review" class="hidden">
          <form class="card" onsubmit="submitReview(event)">
            <h3>Bantuan & Ulasan</h3>
            <p>Bagaimana pengalamanmu menggunakan ReCycleHub?</p>
            <label>Penilaian</label>
            <div class="rating-stars" role="group" aria-label="Pilih bintang penilaian">
              <button type="button" class="rating-star" data-rating="1" aria-label="1 bintang" onclick="setRating(1)">★</button>
              <button type="button" class="rating-star" data-rating="2" aria-label="2 bintang" onclick="setRating(2)">★</button>
              <button type="button" class="rating-star" data-rating="3" aria-label="3 bintang" onclick="setRating(3)">★</button>
              <button type="button" class="rating-star" data-rating="4" aria-label="4 bintang" onclick="setRating(4)">★</button>
              <button type="button" class="rating-star" data-rating="5" aria-label="5 bintang" onclick="setRating(5)">★</button>
            </div>
            <div class="field">
              <label>Saran dan Kritik</label>
              <textarea id="reviewText" placeholder="Tulis saranmu..." required></textarea>
            </div>
            <button class="btn primary" style="margin-top:15px">Kirim Ulasan</button>
            <p id="reviewStatus" class="notice"></p>
          </form>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- PESAN PENJEMPUTAN -->
<section id="page-booking" class="page hidden">
  <div class="container">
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

              <iframe id="mapFrame" class="map"
                title="Peta lokasi penjemputan"
                src="https://www.openstreetmap.org/export/embed.html?bbox=106.85%2C-6.25%2C107.05%2C-6.10&layer=mapnik">
              </iframe>

              <p class="hint">Peta dapat digunakan untuk mencari area penjemputan. Lokasi GPS memerlukan izin dari browser.</p>
              <input type="hidden" id="latitude">
              <input type="hidden" id="longitude">
            </div>

            <div class="card">
              <h3>Jenis Sampah</h3>
              <div class="waste-grid">
                <label class="waste-option">
                  <input type="checkbox" name="waste" value="Plastik" data-price="3000" onchange="updateEstimate()">
                  <img src="img/sampah-plastik.svg" alt="">
                  <span>Plastik<small>Rp3.000/kg</small></span>
                </label>
                <label class="waste-option">
                  <input type="checkbox" name="waste" value="Kertas" data-price="2000" onchange="updateEstimate()">
                  <img src="img/sampah-kertas.svg" alt="">
                  <span>Kertas<small>Rp2.000/kg</small></span>
                </label>
                <label class="waste-option">
                  <input type="checkbox" name="waste" value="Kaca" data-price="1500" onchange="updateEstimate()">
                  <img src="img/sampah-kaca.svg" alt="">
                  <span>Kaca<small>Rp1.500/kg</small></span>
                </label>
                <label class="waste-option">
                  <input type="checkbox" name="waste" value="Logam" data-price="4000" onchange="updateEstimate()">
                  <img src="img/sampah-logam.svg" alt="">
                  <span>Logam<small>Rp4.000/kg</small></span>
                </label>
                <label class="waste-option">
                  <input type="checkbox" name="waste" value="Kardus" data-price="2500" onchange="updateEstimate()">
                  <img src="img/sampah-kardus.svg" alt="">
                  <span>Kardus<small>Rp2.500/kg</small></span>
                </label>
                <label class="waste-option">
                  <input type="checkbox" name="waste" value="Lainnya" data-price="1000" onchange="updateEstimate()">
                  <img src="img/sampah-lainnya.svg" alt="">
                  <span>Lainnya<small>Rp1.000/kg</small></span>
                </label>
              </div>

              <div class="field" style="margin-top:18px">
                <label>Estimasi Berat (kg)</label>
                <input id="weight" type="number" min="3" max="100" step="1" value="5" required oninput="updateEstimate()">
                <p class="hint">Berat minimal 3 kg dan maksimal 100 kg.</p>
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
                </div>
                <div class="field full">
                  <label>Waktu</label>
                  <select id="pickupTime" required>
                    <option value="08:00 - 10:00">08:00 - 10:00</option>
                    <option value="10:00 - 12:00">10:00 - 12:00</option>
                    <option value="13:00 - 15:00">13:00 - 15:00</option>
                    <option value="15:00 - 17:00">15:00 - 17:00</option>
                  </select>
                </div>
                <div class="field full">
                  <label>Catatan Tambahan</label>
                  <textarea id="notes" placeholder="Contoh: sampah sudah dipisahkan"></textarea>
                </div>
              </div>

              <div class="total-box">
                <p>Estimasi Nilai Sampah</p>
                <strong id="estimatedValue">Rp0</strong>
                <p>Jenis sampah dipilih: <span id="selectedCount">0 jenis</span></p>
                <p class="hint">Nilai akhir mengikuti penimbangan aktual dan ketentuan pengelola.</p>
              </div>
              <button class="btn primary" style="width:100%">Kirim Pesanan</button>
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
    <div class="page-title">
      <h2>Daftar Harga Sampah</h2>
      <p>Harga berikut merupakan estimasi untuk demonstrasi.</p>
    </div>
    <div class="card">
      <div class="order"><img src="img/sampah-plastik.svg" alt=""><div><strong>Plastik</strong><small>Per kilogram</small></div><strong>Rp3.000</strong></div>
      <div class="order"><img src="img/sampah-kertas.svg" alt=""><div><strong>Kertas</strong><small>Per kilogram</small></div><strong>Rp2.000</strong></div>
      <div class="order"><img src="img/sampah-kaca.svg" alt=""><div><strong>Kaca</strong><small>Per kilogram</small></div><strong>Rp1.500</strong></div>
      <div class="order"><img src="img/sampah-logam.svg" alt=""><div><strong>Logam</strong><small>Per kilogram</small></div><strong>Rp4.000</strong></div>
      <div class="order"><img src="img/sampah-kardus.svg" alt=""><div><strong>Kardus</strong><small>Per kilogram</small></div><strong>Rp2.500</strong></div>
      <div class="order"><img src="img/sampah-lainnya.svg" alt=""><div><strong>Lainnya</strong><small>Per kilogram</small></div><strong>Rp1.000</strong></div>
    </div>
  </div>
</section>

<!-- EDUKASI -->
<section id="page-education" class="page hidden">
  <div class="container">
    <div class="education-banner">
      <img src="img/banner-sambutan.png" alt="Ilustrasi sambutan ReCycleHub">
      <h2>Edukasi Daur Ulang</h2>
    </div>
    <div class="features">
      <div class="feature"><div><h3>Pilah Sampah</h3><p>Pisahkan sampah berdasarkan jenisnya.</p></div><img src="img/edukasi-pilah-sampah.png" alt="Ilustrasi memilah sampah berdasarkan jenisnya"></div>
      <div class="feature"><div><h3>Bersihkan</h3><p>Bersihkan kemasan dari sisa makanan.</p></div><img src="img/edukasi-bersihkan.png" alt="Ilustrasi membersihkan kemasan sampah"></div>
      <div class="feature"><div><h3>Setorkan</h3><p>Jadwalkan penjemputan sampah daur ulang.</p></div><img src="img/edukasi-setorkan.png" alt="Ilustrasi menyetorkan sampah daur ulang"></div>
    </div>
  </div>
</section>

<footer>
  <div class="logo" style="justify-content:center">
    <img src="img/logo.png?v=20261115" alt="ReCycleHub">
  </div>
  <p>Sampah Hari Ini, Kehidupan Lebih Baik Nanti 🌱</p>
  <small>© 2026 ReCycleHub · Demo antarmuka pengguna</small>
</footer>

<script>

let confirmAction = null;
function showConfirm(message, onConfirm, title = "Konfirmasi") {
  const overlay = document.getElementById("confirmOverlay");
  if (!overlay) {
    if (window.confirm(message)) onConfirm();
    return;
  }
  document.getElementById("confirmTitle").textContent = title;
  document.getElementById("confirmMessage").textContent = message;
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
const SERVER_ORDERS = <?php echo json_encode($serverOrders, JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
const STORE = "recyclehub_demo_v2";
let currentUser = null;
let selectedRating = 0;
let selectedTab = "overview";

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

function showPage(name) {
  document.querySelectorAll('main[id^="page-"], section[id^="page-"]')
    .forEach(page => page.classList.add("hidden"));

  const target = document.getElementById("page-" + name);
  if (target) target.classList.remove("hidden");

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
  }

  updateHeader();
  window.scrollTo({ top: 0, behavior: "smooth" });
}

function updateHeader() {
  const actions = document.getElementById("navActions");

  if (currentUser) {
    actions.innerHTML = `
      <button class="btn outline" onclick="showPage('dashboard')">Dashboard</button>
      <button class="btn primary" onclick="logoutUser()">Keluar</button>`;
  } else {
    actions.innerHTML = `
      <button class="btn outline" onclick="showPage('login')">Masuk</button>
      <button class="btn primary" onclick="showPage('register')">Daftar</button>`;
  }
}

function startBooking() {
  showPage("booking");
}

function togglePassword(inputId, button) {
  const input = document.getElementById(inputId);
  if (!input) return;
  const showing = input.type === "text";
  input.type = showing ? "password" : "text";
  button.textContent = showing ? "Lihat kata sandi" : "Sembunyikan kata sandi";
}

function logoutUser() {
  showConfirm(
    "Apakah kamu yakin ingin keluar dari akun ReCycleHub?",
    () => { window.location.href = "logout.php"; },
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
    "overview", "orders", "history", "chat",
    "impact", "notifications", "profile", "review"
  ];

  tabs.forEach(name => {
    const element = document.getElementById("tab-" + name);
    if (element) element.classList.toggle("hidden", name !== tab);
  });

  selectedTab = tab;

  document.querySelectorAll(".side-link").forEach(link => link.classList.remove("active"));
  if (button) button.classList.add("active");

  if (tab === "orders" || tab === "history") renderOrders();
  if (tab === "chat") loadChat();
}

function renderDashboard() {
  const user = activeUser();
  if (!user) return;

  const orders = getOrders();

  document.getElementById("welcomeName").textContent = user.name.split(" ")[0];
  document.getElementById("totalWeight").textContent = (user.totalWeight || 0) + " kg";
  document.getElementById("activeOrders").textContent =
    orders.filter(order => !["Selesai", "Ditolak", "Dibatalkan"].includes(order.status)).length;

  document.getElementById("profileName").value = user.name;
  document.getElementById("profileEmail").value = user.email;
  document.getElementById("profilePhone").value = user.phone;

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

function orderCard(order) {
  const types = Array.isArray(order.types) ? order.types.join(", ") : order.types;
  const chatBtn = order.courier
    ? `<button class="btn outline small" onclick="openChatFor('${safe(order.id)}')">Chat kurir</button>`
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
        <div><small>Nilai</small><b>${money(order.value)}</b></div>
      </div>
      <p class="order-addr">📍 ${safe(order.address)}${order.district ? ", " + safe(order.district) : ""}</p>
      <div class="order-foot">
        <span>${order.courier ? "🚚 Kurir: <b>" + safe(order.courier) + "</b>" : "Menunggu penugasan kurir"}</span>
        ${chatBtn}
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

  const weight = Number(document.getElementById("weight").value);

  if (!Number.isFinite(weight) || weight < 3 || weight > 100) {
    showNotice("Berat sampah harus minimal 3 kg dan maksimal 100 kg.", "warning", "Berat Sampah Tidak Sesuai");
    document.getElementById("weight").focus();
    return;
  }

  const averagePrice = selected.reduce(
    (sum, item) => sum + Number(item.dataset.price), 0
  ) / selected.length;

  const order = {
    email: currentUser,
    address: document.getElementById("address").value.trim(),
    district: document.getElementById("district").value.trim(),
    latitude: document.getElementById("latitude").value || null,
    longitude: document.getElementById("longitude").value || null,
    date: document.getElementById("pickupDate").value,
    time: document.getElementById("pickupTime").value,
    notes: document.getElementById("notes").value.trim(),
    types: selected.map(item => item.value),
    weight,
    value: Math.round(weight * averagePrice),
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
        return;
      }
      order.id = res.code;
      const data = readData();
      data.orders.unshift(order);
      writeData(data);

      document.getElementById("bookingForm").reset();
      updateEstimate();
      showPage("dashboard");
      showNotice("Pesanan berhasil disimpan dengan kode: " + res.code, "success", "Pesanan Berhasil");
    })
    .catch(() => showNotice("Tidak bisa terhubung ke server. Periksa koneksi internet lalu coba lagi.", "error", "Koneksi Bermasalah"));
}

function updateEstimate() {
  const selected = [...document.querySelectorAll('input[name="waste"]:checked')];
  const weight = Number(document.getElementById("weight").value) || 0;

  const total = selected.reduce((sum, item) =>
    sum + Number(item.dataset.price) * weight / selected.length, 0
  );

  document.getElementById("selectedCount").textContent = selected.length + " jenis";
  document.getElementById("estimatedValue").textContent = money(total);
}

async function saveProfile(event) {
  event.preventDefault();
  const name = document.getElementById("profileName").value.trim();
  const phone = document.getElementById("profilePhone").value.trim();
  const notice = document.getElementById("profileNotice");
  const button = event.submitter;
  if (!name || !phone) {
    notice.textContent = "Nama dan nomor telepon wajib diisi.";
    return;
  }
  if (button) button.disabled = true;
  notice.textContent = "Menyimpan perubahan...";
  try {
    const response = await fetch(location.pathname + "?action=update_profile", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ name, phone })
    });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || "Profil gagal disimpan.");
    const data = readData();
    const user = data.users.find(item => item.email === currentUser);
    if (user) { user.name = result.name; user.phone = result.phone; writeData(data); }
    renderDashboard();
    notice.textContent = "Perubahan Tersimpan.";
  } catch (error) {
    notice.textContent = error.message || "Tidak dapat menyimpan profil. Periksa koneksi dan coba lagi.";
  } finally {
    if (button) button.disabled = false;
  }
}

function forgotPassword(event) {
  event.preventDefault();

  const email = document.getElementById("forgotEmail").value.trim().toLowerCase();
  const user = readData().users.find(item => item.email === email);

  document.getElementById("forgotNotice").textContent = user
    ? "Akun ditemukan. Untuk demo, fitur reset kata sandi perlu dihubungkan ke layanan email."
    : "Email belum terdaftar.";

  // Ini hanya demo browser; belum mengirim email reset sungguhan.
}

let chatData = [];
let chatSel = "";

async function loadChat() {
  try {
    const res = await fetch("api.php?action=chat_data");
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
    box.innerHTML = `<div class="chat-empty">Belum ada kurir yang ditugaskan.<br>Chat akan aktif setelah admin menugaskan kurir untuk pesananmu.</div>`;
    form.style.display = "none";
    return;
  }

  form.style.display = "";
  info.style.display = "";
  info.innerHTML = `<span>🚚 <b>${safe(current.title)}</b>${current.phone ? " · " + safe(current.phone) : ""}</span><span class="status ${statusClass(current.status)}">${safe(current.status)}</span>`;

  const atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 60;
  box.innerHTML = current.messages.length
    ? current.messages.map(m =>
        `<div class="chat-message ${m.mine ? "mine" : ""}">${safe(m.text)}<small>${safe(m.time)}</small></div>`
      ).join("")
    : `<div class="chat-empty">Belum ada pesan. Sapa kurirmu untuk memulai percakapan.</div>`;
  if (atBottom || box.dataset.code !== current.code) box.scrollTop = box.scrollHeight;
  box.dataset.code = current.code;
}

async function sendChat(event) {
  event.preventDefault();

  const input = document.getElementById("chatInput");
  const message = input.value.trim();
  if (!message || !chatSel) return;

  try {
    const res = await fetch("api.php?action=chat_send", {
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

  document.querySelectorAll(".rating-star").forEach(button => {
    button.classList.toggle("selected", Number(button.dataset.rating) <= number);
    button.setAttribute("aria-pressed", String(Number(button.dataset.rating) === number));
  });
}

function submitReview(event) {
  event.preventDefault();

  if (!selectedRating) {
    document.getElementById("reviewStatus").textContent =
      "Pilih bintang penilaian terlebih dahulu.";
    return;
  }

  const text = document.getElementById("reviewText").value.trim();
  const data = JSON.parse(localStorage.getItem("recyclehub_reviews") || "[]");

  data.push({
    email: currentUser,
    rating: selectedRating,
    text,
    date: new Date().toISOString()
  });

  localStorage.setItem("recyclehub_reviews", JSON.stringify(data));

  document.getElementById("reviewStatus").textContent =
    "Terima kasih! Ulasan berhasil disimpan di browser ini.";

  document.getElementById("reviewText").value = "";
  setRating(0);
}

function searchMap() {
  const query = document.getElementById("mapSearch").value.trim();

  if (!query) {
    showNotice("Masukkan nama lokasi atau alamat terlebih dahulu sebelum mencari di peta.", "warning", "Lokasi Belum Diisi");
    return;
  }

  const encoded = encodeURIComponent(query);
  document.getElementById("mapFrame").src =
    "https://www.openstreetmap.org/export/embed.html?search=" + encoded;

  document.getElementById("address").value = query;
  document.getElementById("district").value = query;
}

function useMyLocation() {
  if (!navigator.geolocation) {
    showNotice("Browser ini tidak mendukung fitur GPS. Silakan masukkan alamat secara manual.", "warning", "GPS Tidak Didukung");
    return;
  }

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

    showPage("booking");
  }, () => {
    showNotice("Lokasi tidak dapat diakses. Periksa izin lokasi pada browser atau masukkan alamat secara manual.", "warning", "Akses Lokasi Ditolak");
  }, { enableHighAccuracy: true, timeout: 10000 });
}

const dateInput = document.getElementById("pickupDate");
const now = new Date();
dateInput.min = new Date(now.getTime() - now.getTimezoneOffset() * 60000)
  .toISOString().split("T")[0];

function init() {
  updateHeader();
  updateEstimate();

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
    u.totalWeight = Number(SERVER_USER.total_weight);
    data.orders = data.orders.filter(o => o.email !== u.email).concat(SERVER_ORDERS);
    writeData(data);
    currentUser = u.email;
    showPage("dashboard");
  } else {
    const target = new URLSearchParams(location.search).get("page");
    if (["login", "register", "forgot"].includes(target)) showPage(target);
  }
}

init();
</script>

</body>
</html>