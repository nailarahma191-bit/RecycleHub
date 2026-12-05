<?php
define('RH_ROLE', 'kurir');
require_once __DIR__ . '/lib.php';
if (($_SESSION['role'] ?? '') !== 'kurir') {
    header("Location: re_user.php?page=login");
    exit();
}
$logoPath = __DIR__ . '/img/logo.png';
$logoVersion = file_exists($logoPath)
    ? filemtime($logoPath)
    : time();
$me = current_user_row($conn);
$access = $me ? db_one($conn, "SELECT status FROM couriers WHERE user_id=?", 'i', [$me['id']]) : null;
if (!$me || ($me['status'] ?? '') !== 'Aktif' || ($access && $access['status'] !== 'Aktif')) { session_destroy(); header('Location: kurir_login.php'); exit(); }
$courier = $me ? ensure_courier_row($conn, $me) : null; // kurir baru otomatis dibuatkan baris & kode KUR-xxx
$tasksOut = $courier ? kurir_tasks_payload($conn, (int)$courier['id']) : [];
$chatsOut = chat_payload($conn);
$notifOut = notif_payload($conn, $me);
$meOut = ['name' => $me['name'] ?? 'Kurir', 'code' => $courier['courier_code'] ?? '-', 'email' => $me['email'] ?? '', 'phone' => $me['phone'] ?? '', 'address' => $me['address'] ?? '', 'photo' => photo_src($me['profile_photo'] ?? '')];
$walletOut = $courier ? courier_wallet($conn, (int)$courier['id']) : ['total'=>0,'count'=>0,'withdrawn'=>0,'pending'=>0,'balance'=>0,'earnings'=>[],'withdrawals'=>[],'hub'=>hub_info($conn)];
$priceMap = [];
foreach (db_all($conn, "SELECT name, price_per_kg FROM waste_types WHERE status = 'Aktif' ORDER BY name") as $r) $priceMap[$r['name']] = (int)$r['price_per_kg'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ReCycleHub — Dashboard Kurir</title>
<style>
:root{--green:#087f5b;--green2:#119b70;--mint:#e9f8f1;--mint2:#d5f1e4;--ink:#18352c;--muted:#71857d;--line:#dcece4;--white:#fff;--bg:#f4faf6;--amber:#fff2d3;--red:#b93838;--shadow:0 8px 24px #174c3210}
*{box-sizing:border-box}body{margin:0;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;background:var(--bg);color:var(--ink)}button,input,select,textarea{font:inherit}button{cursor:pointer}.app{min-height:100vh;display:flex}.sidebar{width:238px;background:#fff;border-right:1px solid var(--line);padding:22px 14px;display:flex;flex-direction:column;gap:18px;flex-shrink:0}.brand{display:flex;align-items:center;gap:9px;font-weight:850;font-size:18px;padding:0 10px 16px;border-bottom:1px solid var(--line);color:#075e45}.brand-mark{display:grid;place-items:center;width:34px;height:34px;background:var(--mint);border-radius:12px;font-size:21px}.brand-mark img{width:27px;height:27px;object-fit:contain}.nav{display:grid;gap:5px}.nav button{border:0;background:transparent;color:#526d62;text-align:left;padding:11px 12px;border-radius:10px;display:flex;gap:11px;align-items:center;font-size:13px}.nav button.active,.nav button:hover{background:var(--green);color:white}.nav .ico{width:20px;height:20px;display:grid;place-items:center;flex-shrink:0}.nav .ico img{width:19px;height:19px;object-fit:contain}.side-note{margin-top:auto;padding:15px;border-radius:14px;background:linear-gradient(145deg,#e0f6eb,#f4fbf7);font-size:12px;line-height:1.6;color:#427260}.main{flex:1;min-width:0}.topbar{height:72px;background:#fff;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;padding:0 30px;position:sticky;top:0;z-index:5}.crumb{font-size:13px;color:var(--muted)}.top-actions{display:flex;align-items:center;gap:16px}.icon-btn{border:1px solid var(--line);background:#fff;border-radius:10px;padding:9px 11px;color:var(--green)}.user-chip{display:flex;align-items:center;gap:9px;font-size:12px}.top-profile-link{border:0;background:transparent;color:inherit;text-align:left;padding:5px 7px;border-radius:12px;cursor:pointer}.top-profile-link:hover{background:#f0faf4}.top-profile-link:focus-visible{outline:2px solid var(--green2);outline-offset:2px}.avatar{width:35px;height:35px;border-radius:50%;display:grid;place-items:center;background:#c9eddb;overflow:hidden}.avatar img{width:100%;height:100%;object-fit:cover}.content{padding:28px;max-width:1500px;margin:auto}.page-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:22px}.page-head h1{font-size:24px;margin:0 0 6px;letter-spacing:-.5px}.sub{color:var(--muted);font-size:13px;margin:0}.btn{border:0;border-radius:9px;padding:11px 15px;font-size:12px;font-weight:750;background:var(--green);color:white;box-shadow:0 3px 8px #087f5b20}.btn:hover{background:#066b4d}.btn.light{background:#fff;color:var(--green);border:1px solid var(--line);box-shadow:none}.btn.danger{background:#fff2f0;color:var(--red);border:1px solid #f4d3cf;box-shadow:none}.btn.small{padding:7px 10px;font-size:11px}.grid{display:grid;gap:16px}.stats{grid-template-columns:repeat(4,minmax(0,1fr));margin-bottom:18px}.card{background:#fff;border:1px solid var(--line);border-radius:15px;padding:18px;box-shadow:var(--shadow);min-width:0}.stat{display:flex;justify-content:space-between;align-items:flex-start}.stat .label{font-size:12px;color:var(--muted)}.stat .value{font-size:27px;font-weight:850;margin-top:8px;letter-spacing:-1px}.stat .badge-icon{width:39px;height:39px;border-radius:12px;background:var(--mint);display:grid;place-items:center;font-size:19px}.stat .badge-icon img{width:23px;height:23px;object-fit:contain}.two-col{grid-template-columns:minmax(0,1.3fr) minmax(300px,1fr)}.card-title{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:15px}.card-title h2{font-size:15px;margin:0}.muted{color:var(--muted)}.task{border:1px solid var(--line);border-radius:12px;padding:14px;display:flex;gap:12px;margin-bottom:10px;align-items:flex-start}.task:last-child{margin-bottom:0}.task-icon{width:38px;height:38px;border-radius:11px;background:var(--mint);display:grid;place-items:center;flex-shrink:0}.task-icon img{width:23px;height:23px;object-fit:contain}.inline-icon{width:15px;height:15px;vertical-align:middle;object-fit:contain}.task-main{flex:1;min-width:0}.task-top{display:flex;justify-content:space-between;gap:8px;align-items:center}.task-top strong{font-size:12px}.task p{font-size:12px;color:var(--muted);margin:7px 0;line-height:1.5}.tag{display:inline-flex;align-items:center;padding:5px 8px;border-radius:20px;background:#e3f6eb;color:#08734f;font-size:10px;font-weight:800;white-space:nowrap}.tag.amber{background:var(--amber);color:#956500}.tag.gray{background:#edf1ef;color:#65756e}.tag.red{background:#ffe8e5;color:#a33232}.schedule-row{display:grid;grid-template-columns:52px 1fr auto;gap:10px;align-items:center;padding:12px 0;border-bottom:1px solid #edf3ef;font-size:12px}.schedule-row:last-child{border:0}.time{font-weight:800;color:var(--green)}.table-wrap{overflow:auto;border:1px solid var(--line);border-radius:12px}table{width:100%;border-collapse:collapse;min-width:780px;background:#fff}th{font-size:11px;color:#668076;text-align:left;background:#f4faf6;font-weight:800;white-space:nowrap}th,td{padding:13px 14px;border-bottom:1px solid #eaf2ed}td{font-size:12px;vertical-align:middle}tr:last-child td{border-bottom:0}td strong{color:#174d3b}.toolbar{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px}.field{display:grid;gap:6px;margin-bottom:13px}.field label{font-size:11px;font-weight:750;color:#4f6b60}.field input,.field select,.field textarea,.search{width:100%;border:1px solid #d7e8df;border-radius:9px;padding:11px 12px;background:#fff;color:var(--ink);outline:none;font-size:12px}.field input:focus,.field select:focus,.field textarea:focus,.search:focus{border-color:var(--green2);box-shadow:0 0 0 3px #119b7015}.field textarea{resize:vertical;min-height:82px}.search{max-width:420px}.detail-grid{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(290px,.8fr);gap:16px}.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.info-box{padding:12px;background:#f6fbf8;border-radius:10px}.info-box span{display:block;color:var(--muted);font-size:10px;margin-bottom:5px}.info-box strong{font-size:12px}.map-placeholder{height:210px;border-radius:12px;background:linear-gradient(35deg,#e9f4ed,#f7fbf8);position:relative;overflow:hidden;display:grid;place-items:center;border:1px solid var(--line);margin-top:12px}.map-placeholder:before,.map-placeholder:after{content:"";position:absolute;background:#d3e8db;transform:rotate(-22deg);height:12px;width:130%;top:35%;left:-10%}.map-placeholder:after{transform:rotate(27deg);top:66%;height:8px}.map-label{z-index:1;background:white;padding:11px 14px;border-radius:12px;box-shadow:var(--shadow);font-size:12px}.timeline{display:grid;gap:0}.step{display:flex;gap:12px;position:relative;padding-bottom:20px}.step:not(:last-child):before{content:"";position:absolute;left:13px;top:29px;height:calc(100% - 17px);width:2px;background:#d9e9df}.step-dot{width:28px;height:28px;flex-shrink:0;border-radius:50%;display:grid;place-items:center;background:#e6f5ec;color:var(--green);font-size:12px;z-index:1}.step.done .step-dot{background:var(--green);color:white}.step strong{font-size:12px}.step p{font-size:11px;color:var(--muted);margin:4px 0 0}.weight-table{width:100%;min-width:0}.weight-table th,.weight-table td{padding:10px 7px}.weight-table input{width:68px;padding:8px;border:1px solid var(--line);border-radius:7px;font-size:12px}.total-box{background:#eaf8f0;border-radius:12px;padding:15px;display:flex;justify-content:space-between;align-items:center;margin-top:14px}.total-box strong{font-size:22px;color:var(--green)}.upload-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.upload-box{border:1.5px dashed #b9d9c9;border-radius:12px;min-height:140px;padding:15px;display:grid;place-items:center;text-align:center;color:var(--muted);font-size:11px;position:relative}.upload-box input{max-width:100%;font-size:10px;margin-top:10px}.upload-box img{max-width:100%;max-height:100px;object-fit:contain;border-radius:8px;margin-top:8px}.chat-layout{display:grid;grid-template-columns:300px minmax(0,1fr);grid-template-rows:minmax(0,1fr);height:600px;overflow:hidden;padding:0}.chat-list{border-right:1px solid var(--line);overflow:auto}.chat-list-head{padding:18px;border-bottom:1px solid var(--line)}.chat-contact{display:flex;gap:10px;padding:14px;border-bottom:1px solid #edf3ef;cursor:pointer}.chat-contact.active,.chat-contact:hover{background:#f0faf4}.chat-contact strong{font-size:12px}.chat-contact p{font-size:11px;color:var(--muted);margin:5px 0 0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:190px}.chat-window{display:flex;flex-direction:column;min-width:0;min-height:0;overflow:hidden}.chat-head{padding:15px 18px;border-bottom:1px solid var(--line);display:flex;align-items:center;gap:10px}.messages{flex:1;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:18px;display:flex;flex-direction:column;gap:10px;background:linear-gradient(#fbfefc,#f5fbf7)}.msg{max-width:75%;padding:10px 12px;border-radius:12px;background:white;border:1px solid var(--line);font-size:12px;line-height:1.5;align-self:flex-start}.msg.mine{background:#dff6e9;border-color:#c5ead5;align-self:flex-end;border-bottom-right-radius:3px}.msg small{display:block;color:#789086;font-size:9px;text-align:right;margin-top:5px}.chat-compose{display:flex;gap:8px;padding:12px;border-top:1px solid var(--line)}.chat-compose input{flex:1;min-width:0;border:1px solid var(--line);border-radius:9px;padding:11px;font-size:12px}.profile-head{display:flex;align-items:center;gap:15px;margin-bottom:18px}.big-avatar{width:75px;height:75px;border-radius:50%;background:#d9f2e4;display:grid;place-items:center;overflow:hidden}.big-avatar img{width:100%;height:100%;object-fit:cover}.notice{display:flex;gap:12px;padding:13px 0;border-bottom:1px solid #edf3ef}.notice:last-child{border:0}.notice p{font-size:12px;margin:3px 0;color:var(--muted)}.notice strong{font-size:12px}.empty{text-align:center;padding:40px;color:var(--muted);font-size:13px}.toast{position:fixed;right:22px;bottom:22px;background:#173f31;color:white;padding:13px 17px;border-radius:11px;box-shadow:var(--shadow);z-index:10;font-size:12px;opacity:0;transform:translateY(10px);transition:.2s;pointer-events:none}.toast.show{opacity:1;transform:translateY(0)}.mobile-menu{display:none}
@media(max-width:1000px){.sidebar{width:205px}.content{padding:20px}.stats{grid-template-columns:repeat(2,1fr)}.two-col,.detail-grid{grid-template-columns:1fr}.topbar{padding:0 20px}}
@media(max-width:680px){.app{display:block}.sidebar{display:none;position:fixed;z-index:20;left:0;top:0;bottom:0;width:260px;box-shadow:0 0 0 999px #102d2266}.sidebar.open{display:flex}.topbar{height:62px;padding:0 14px}.mobile-menu{display:inline-block}.content{padding:16px 12px}.page-head h1{font-size:20px}.page-head{align-items:center}.stats{gap:9px}.card{padding:14px}.stat .value{font-size:23px}.two-col{grid-template-columns:1fr}.chat-layout{grid-template-columns:105px minmax(0,1fr);height:570px}.chat-list-head{padding:10px}.chat-contact{padding:10px 7px;display:block;text-align:center}.chat-contact p{max-width:90px}.chat-contact strong{font-size:10px}.chat-contact .avatar{margin:0 auto 7px}.chat-head{padding:11px}.messages{padding:10px}.msg{max-width:90%}.upload-grid{grid-template-columns:1fr}.info-grid{grid-template-columns:1fr 1fr}.page-head .btn{padding:9px;font-size:11px}.schedule-row{grid-template-columns:42px 1fr}.schedule-row .tag{grid-column:2;justify-self:start}}

/* Profil Kurir — mengikuti susunan dan fitur Profil User */
.profile-page-wrap{width:100%;max-width:840px;margin:0 auto;display:grid;gap:12px}
.profile-info-card h2,.profile-security-card h2{font-size:16px;margin:0 0 14px;color:var(--ink)}
.profile-photo-line{display:flex;align-items:center;gap:14px;margin:0 0 17px}
.profile-photo-avatar{width:64px;height:64px;flex:none;border-radius:50%;background:#eaf6ef;border:1px solid #d8eee1;display:grid;place-items:center;overflow:hidden}
.profile-photo-avatar img{width:100%;height:100%;object-fit:cover}
.profile-photo-copy{display:grid;gap:6px;min-width:0}
.profile-photo-copy strong{font-size:12px}
.profile-photo-copy small{font-size:10px;color:var(--muted)}
.profile-info-card .field{margin-bottom:13px}
.profile-info-card .field input{font-size:13px}
.profile-info-card .field input[readonly]{background:#f0f5f1;color:#71857d}
.profile-security-card>p{font-size:12px;color:var(--muted);margin:0 0 16px}
.security-menu-list{display:grid;gap:8px}
.security-menu-item{border:1px solid var(--line);border-radius:12px;overflow:hidden;background:#fff}
.security-menu-trigger{width:100%;display:flex;align-items:center;gap:12px;text-align:left;border:0;background:#fff;padding:12px 14px;color:var(--ink)}
.security-menu-trigger:hover{background:#f8fcf9}
.security-menu-icon{width:38px;height:38px;flex:none;border-radius:11px;background:#e3f3ea;display:grid;place-items:center;font-size:18px}
.security-menu-copy{display:grid;gap:4px;flex:1;min-width:0}
.security-menu-copy strong{font-size:13px}
.security-menu-copy small{font-size:11px;color:var(--muted)}
.security-menu-arrow{font-size:20px;color:var(--muted);transition:transform .2s}
.security-menu-item.open .security-menu-arrow{transform:rotate(90deg)}
.security-panel{display:none;padding:14px;border-top:1px solid var(--line);background:#fbfdfb}
.security-menu-item.open .security-panel{display:block}
.security-panel .field{margin-bottom:12px}
.security-panel .field label{font-size:11px}
.security-panel .field input{font-size:13px}
.security-logout .security-menu-icon{background:#fff0ed}
.security-logout .security-menu-copy strong{color:#cf493b}
.password-wrap{position:relative;display:flex;align-items:center}
.password-wrap input{padding-right:44px!important}
.password-toggle{position:absolute;right:7px;top:50%;transform:translateY(-50%);width:32px;height:32px;border:0;border-radius:8px;background:transparent;color:#648276;display:grid;place-items:center}
.password-toggle:hover{background:#e9f8f1;color:#087f5b}
.password-toggle svg{width:19px;height:19px}
/* Modal pilihan sumber foto — samakan dengan halaman User */
.profile-modal-overlay{position:fixed;inset:0;background:rgba(16,45,34,.40);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);display:none;align-items:center;justify-content:center;padding:18px;z-index:100001}
.profile-modal-overlay.active{display:flex;animation:noticeFade .18s ease}
.profile-modal-card{position:relative;width:min(100%,410px);background:linear-gradient(180deg,#fff 0%,#f8fcf9 100%);border:1px solid rgba(255,255,255,.9);border-radius:25px;padding:30px 30px 24px;box-shadow:0 24px 75px rgba(8,45,29,.25);text-align:center;overflow:hidden;animation:chatPop .2s ease}
.profile-modal-card:before{content:"";position:absolute;inset:0 0 auto;height:5px;background:linear-gradient(90deg,#0e7651,#42b883,#b7e7c9)}
.profile-modal-icon{width:70px;height:70px;margin:4px auto 18px;display:grid;place-items:center;border-radius:22px;background:linear-gradient(145deg,#fff7e5,#ffebbd);border:1px solid #f2dfae;box-shadow:0 8px 18px rgba(8,45,29,.07);font-size:30px}
.profile-modal-card h3{margin:0 0 8px;font-size:20px;font-weight:800;letter-spacing:-.4px;color:#123e2d}
.profile-modal-card p{margin:0;color:#71857d;font-size:13px;line-height:1.6}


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
.profile-photo-actions{display:grid;gap:9px;margin-top:22px}
.profile-photo-actions .btn{width:100%;min-height:47px;border-radius:13px;font-size:13px}
.profile-photo-actions .btn.light{background:#fff;border:1px solid #cfe3d7;color:#12845c}
.profile-photo-actions .btn.light:hover{background:#f0faf4}
.profile-photo-actions .btn:not(.light){background:#12845c;box-shadow:0 7px 16px rgba(18,132,92,.17)}
.profile-photo-cancel{border:0;background:transparent;color:#60796d;padding:9px;font-weight:700;cursor:pointer}
.profile-photo-cancel:hover{color:#12845c}
@media(max-width:700px){.profile-page-wrap{max-width:100%}.profile-photo-avatar{width:58px;height:58px}.security-menu-trigger{padding:10px}.security-menu-icon{width:35px;height:35px}}


/* Modal konfirmasi foto — perbaikan overlay dan tombol */
.confirm-overlay{position:fixed;inset:0;z-index:100000;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(7,30,22,.62);backdrop-filter:blur(9px);-webkit-backdrop-filter:blur(9px);pointer-events:auto}
.confirm-overlay.active{display:flex;animation:noticeFade .18s ease}
.confirm-card{position:relative;width:min(100%,440px);padding:34px 32px 28px;border:1px solid rgba(255,255,255,.85);border-radius:28px;background:linear-gradient(180deg,#fff 0%,#f8fcf9 100%);box-shadow:0 28px 90px rgba(5,36,23,.28),0 4px 16px rgba(5,36,23,.08);text-align:center;overflow:hidden;pointer-events:auto}
.confirm-card:before{content:"";position:absolute;inset:0 0 auto;height:6px;background:linear-gradient(90deg,#0e7651,#42b883,#b7e7c9)}
.confirm-icon{width:76px;height:76px;border-radius:24px;margin:2px auto 20px;display:grid;place-items:center;background:linear-gradient(145deg,#fff7e5,#ffebbd);color:#a66b08;font-size:34px;font-weight:800}
.confirm-title{font-size:23px;line-height:1.25;font-weight:800;letter-spacing:-.5px;color:#123e2d;margin:0 0 10px}
.confirm-message{font-size:14px;line-height:1.75;color:#60766b;margin:0 auto 26px;max-width:350px}
.confirm-actions{display:flex;justify-content:center;gap:12px;flex-wrap:wrap}
.confirm-btn{min-width:125px;min-height:48px;border-radius:14px;padding:13px 25px;font-size:14px;font-weight:800;letter-spacing:.1px;cursor:pointer;position:relative;z-index:1}
.confirm-btn.cancel{background:#f1f6f2;color:#4d685a;border:1px solid #dce9df}
.confirm-btn.accept{min-width:150px;border:0;background:linear-gradient(135deg,#168b61,#0d704d);color:#fff;box-shadow:0 9px 20px rgba(18,132,92,.20)}
.confirm-overlay .confirm-card button{pointer-events:auto}
@media(max-width:480px){.confirm-card{padding:30px 22px 24px;border-radius:24px}.confirm-title{font-size:21px}.confirm-icon{width:68px;height:68px;border-radius:21px}}

.sup-thread{display:flex;flex-direction:column;gap:8px;max-height:320px;min-height:110px;overflow-y:auto;padding:12px;border-radius:14px;background:#f3f8f5;margin-bottom:12px}
.sup-empty{margin:auto;text-align:center;color:#648075;font-size:13px;padding:16px}
.sup-day{align-self:center;font-size:11px;color:#648075;background:#fff;border-radius:999px;padding:3px 12px}
.sup-msg{max-width:84%;padding:9px 13px;border-radius:15px;font-size:13.5px;line-height:1.5;word-break:break-word}
.sup-msg small{display:block;margin-top:3px;font-size:10.5px;opacity:.7}
.sup-msg.me{align-self:flex-end;background:#12845e;color:#fff;border-bottom-right-radius:5px}
.sup-msg.adm{align-self:flex-start;background:#fff;border:1px solid #e0ebe4;border-bottom-left-radius:5px}
.sup-msg.adm b{display:block;font-size:11px;color:#12845e;margin-bottom:2px}
.sup-form{display:flex;gap:10px;align-items:flex-end}.sup-form textarea{flex:1;padding:10px 12px;border:1.5px solid #dbe7e0;border-radius:12px;font:inherit;resize:vertical}
@media(min-width:681px){.app{align-items:flex-start}.sidebar{position:sticky;top:0;height:100vh;align-self:flex-start;overflow-y:auto;overflow-x:hidden;overscroll-behavior:contain;scrollbar-width:thin}}
</style>
<style id="skin">@import url("https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap");
:root{--green:#12845c;--green2:#12845c;--mint:#e3f3ea;--mint2:#d3ecdd;--bg:#f1f6f2;--ink:#0e3b2e;--muted:#5f766b;--line:#d8e5dc;--shadow:none;--hutan:#0e3b2e;--kuning:#f4b72f;--amber:#fdeec2}
body{font-family:"Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif!important}
:focus-visible{outline:3px solid var(--kuning);outline-offset:2px}
.brand {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 2px 8px 18px;
    margin-bottom: 6px;
    border-bottom: 1px solid var(--line);
}

.brand-logo {
    height: 55px;
    width: 150px;
    max-width: calc(100% - 65px);
    object-fit: contain;
    object-position: left center;
    display: block;
}

.role-pill {
    background: var(--hutan);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 20px;
    white-space: nowrap;
    flex-shrink: 0;
}
.nav button{font-weight:600;font-size:14px;border-radius:12px;color:#456357;position:relative}
.nav button:hover{background:var(--bg);color:var(--green)}
.nav button.active{background:var(--mint);color:var(--green);box-shadow:none}
.nav button.active::before{content:"";position:absolute;left:-14px;top:10px;bottom:10px;width:4px;border-radius:4px;background:var(--green)}
.nav .ico img{opacity:.75}.nav button.active .ico img{opacity:1}
.topbar{border-bottom:1px solid var(--line)}
.card,.panel,.stat{border-radius:18px;box-shadow:none}
.page-head h1,.page-heading h1{font-size:28px;font-weight:800;letter-spacing:-.02em}
.stat .value,.stat-num{font-weight:800;letter-spacing:-.02em;color:var(--ink)}
.stat .badge-icon,.stat-icon,.task-icon,.activity-icon{border-radius:14px}
.stats>*:nth-child(2) .badge-icon,.stats>*:nth-child(2) .stat-icon{background:var(--amber)}
.btn{border-radius:12px;font-weight:700}
.field input,.field select,.field textarea,.form-group input,.form-group select,.form-group textarea,.search,.toolbar select,.toolbar input{border:1.5px solid var(--line);border-radius:12px;background:#fff}
.field input:focus,.field select:focus,.field textarea:focus,.form-group input:focus,.form-group select:focus,.form-group textarea:focus,.search:focus{border-color:var(--green);box-shadow:0 0 0 4px #12845c1f;outline:none}
th{background:var(--bg);color:var(--muted);font-weight:700}
tbody tr:hover td{background:#f7fbf8}
.table-wrap,.tbl-wrap{border-radius:14px}
.tag{font-weight:700}
.info-box{background:var(--bg);border:2px dashed var(--line)}
.schedule-row{border-bottom:2px dashed var(--line)}
@media(prefers-reduced-motion:reduce){*{transition:none!important}}
.btn:hover{background:#0f7050}.btn.light:hover{background:var(--mint)}
.side-note{background:var(--hutan);color:#bfe0cf;border-radius:16px}.side-note strong{color:#fff}
.avatar{background:#d9f0e3}.crumb{font-weight:600}
.actions{display:flex;gap:6px;flex-wrap:wrap;align-items:center}
a.btn{display:inline-block;text-decoration:none}.btn:disabled{opacity:.5;cursor:not-allowed}
.bar{height:6px;background:var(--mint2);border-radius:6px;overflow:hidden;margin-top:8px}.bar i{display:block;height:100%;background:var(--green)}
.stat .value.sm{font-size:19px;line-height:1.3}.stat .foot{font-size:11px;color:var(--muted);margin-top:4px}
.hist{display:grid;gap:6px;font-size:12px;margin-bottom:6px}
.msg-row{display:flex;gap:8px;align-items:flex-end;max-width:85%;align-self:flex-start}.msg-row.mine{flex-direction:row-reverse;align-self:flex-end}.msg-row .msg{max-width:100%;align-self:auto}
.msg-avatar{width:30px;height:30px;border-radius:50%;object-fit:cover;flex-shrink:0;background:#d9f0e3}
.msg-meta{font-size:10px;color:var(--muted);margin-bottom:4px}.msg-meta strong{color:var(--ink)}
.msg-del{border:0;background:none;color:var(--red);font-size:10px;padding:5px 0 0;cursor:pointer}
.chat-contact{align-items:center}
.chat-divider{text-align:center;margin:8px 0 2px;font-size:10px;color:var(--muted)}.chat-divider span{display:inline-block;background:#e3f6eb;color:#08734f;border-radius:20px;padding:4px 12px;font-weight:700}
.msg-order{display:inline-block;margin-top:5px;font-size:9px;font-weight:700;color:#08734f;background:#eaf8f0;border-radius:8px;padding:2px 7px}
.chat-target{padding:8px 14px;font-size:11px;color:#427260;background:#f0faf4;border-top:1px solid var(--line)}.chat-target.closed{background:#fff7e5;color:#956500}
.chat-contact p{max-width:210px}
.pw{position:relative}.pw input{padding-right:44px}.eye{position:absolute;right:6px;top:50%;transform:translateY(-50%);border:0;background:none;font-size:15px;padding:6px}
.schedule-row.wide{grid-template-columns:130px 1fr auto}
.check-list{display:grid;gap:10px}.check-item{display:flex;gap:10px;align-items:center;padding:12px;border:1px solid var(--line);border-radius:12px;font-size:12px}.check-item.ok{background:var(--mint)}
@media(max-width:1000px){.stats[style*="repeat(3"]{grid-template-columns:1fr 1fr!important}}
@media(max-width:680px){.schedule-row.wide{grid-template-columns:1fr}.stats[style*="repeat"],.two-col[style*="repeat"]{grid-template-columns:1fr!important}.msg-row{max-width:95%}}
</style>

<style>
/* ReCycleHub chat confirmation + refined notification toast */
.chat-delete-overlay{position:fixed;inset:0;z-index:1000;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(9,35,25,.48);backdrop-filter:blur(7px)}
.chat-delete-overlay.active{display:flex;animation:chatFade .18s ease}
.chat-delete-card{position:relative;width:min(100%,410px);padding:30px 28px 25px;text-align:center;border:1px solid #e3eee7;border-radius:25px;background:linear-gradient(180deg,#fff 0%,#f5fbf7 100%);box-shadow:0 24px 75px rgba(8,45,29,.25);animation:chatPop .2s ease}
.chat-delete-close{position:absolute;right:14px;top:12px;border:0;background:transparent;color:#789086;font-size:25px;line-height:1;padding:4px 8px}
.chat-delete-icon{width:68px;height:68px;margin:0 auto 16px;display:grid;place-items:center;border-radius:22px;background:linear-gradient(145deg,#fff1ed,#ffe0d8);color:#c44d3f;font-size:31px;font-weight:800}
.chat-delete-card h2{margin:0 0 8px;color:#123e2d;font-size:21px;letter-spacing:-.4px}
.chat-delete-card p{max-width:310px;margin:0 auto 23px;color:#63796e;font-size:13px;line-height:1.7}
.chat-delete-actions{display:flex;justify-content:center;gap:10px}
.chat-delete-actions button{min-width:120px;padding:12px 20px;border-radius:13px;font-size:13px;font-weight:800;cursor:pointer;transition:.18s}
.chat-delete-cancel{border:1px solid #dce9df;background:#f2f7f3;color:#48675a}
.chat-delete-cancel:hover{background:#e7f0e9}
.chat-delete-accept{border:0;background:linear-gradient(135deg,#dc6256,#c94338);color:#fff;box-shadow:0 7px 17px rgba(201,67,56,.18)}
.chat-delete-accept:hover{transform:translateY(-1px);box-shadow:0 10px 20px rgba(201,67,56,.24)}
.toast{position:fixed;right:22px;top:88px;bottom:auto;display:flex;align-items:center;gap:11px;min-width:270px;max-width:min(390px,calc(100vw - 28px));padding:13px 16px;border:1px solid #dcebe1;border-radius:16px;background:rgba(255,255,255,.97);color:#173f31;box-shadow:0 14px 38px rgba(15,63,42,.14);z-index:1200;font-size:12px;opacity:0;transform:translateY(-10px);transition:opacity .22s,transform .22s;pointer-events:none}
.toast.show{opacity:1;transform:translateY(0)}
.toast .toast-symbol{width:34px;height:34px;flex:none;border-radius:11px;display:grid;place-items:center;background:#e3f5e9;color:#16834e;font-size:18px;font-weight:900}
.toast[data-type="error"] .toast-symbol{background:#fff0ed;color:#c94b3c}
.toast[data-type="warning"] .toast-symbol{background:#fff5df;color:#a66b08}
.toast-copy{display:grid;gap:3px}.toast-copy strong{font-size:12px;color:#173f31}.toast-copy span{font-size:11px;line-height:1.45;color:#71857d}
@keyframes chatFade{from{opacity:0}to{opacity:1}}@keyframes chatPop{from{opacity:0;transform:translateY(9px) scale(.97)}to{opacity:1;transform:translateY(0) scale(1)}}
@media(max-width:480px){.chat-delete-card{padding:27px 19px 21px;border-radius:21px}.chat-delete-actions button{min-width:0;flex:1}.toast{right:14px;top:74px}}
/* Foto profil & pembayaran */
.avatar img{width:100%;height:100%;object-fit:cover;border-radius:50%}.mini-av{width:26px;height:26px;border-radius:50%;object-fit:cover;vertical-align:middle;margin-right:6px;background:#d9f0e3}
.pay-card{border-radius:12px;padding:14px;margin-top:12px;font-size:12px;line-height:1.6}.pay-card.cod{background:#fff7e3;border:1.5px solid #f2dfae}.pay-card.paid{background:#e9f8f1;border:1.5px solid #cfe9dc}.pay-card p{margin:6px 0}
.nota{border:2px dashed var(--line);border-radius:12px;padding:12px;background:#fff;margin-top:8px}.nota .r{display:flex;justify-content:space-between;gap:10px;padding:5px 0;border-top:1px dashed var(--line)}.nota .r small{display:block;color:var(--muted)}.nota .tot{display:flex;justify-content:space-between;font-size:14px;font-weight:800;border-top:2px solid var(--ink);margin-top:6px;padding-top:8px}
.wd-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:10px 0}.wd-opt{border:1.5px solid var(--line);border-radius:10px;padding:10px;text-align:center;font-size:12px;font-weight:700;background:#fff}.wd-opt.on{border-color:var(--green);background:var(--mint);color:var(--green)}
.who-line{display:flex;align-items:center;gap:8px}
</style>

</head>
<body>
<div class="app">
<aside class="sidebar" id="sidebar">
  <div class="brand">
    <img
        class="brand-logo"
        src="img/logo.png?v=<?= $logoVersion ?>"
        alt="ReCycleHub"
    >
    <span class="role-pill">Kurir</span>
</div>
  <nav class="nav" id="nav">
    <button class="active" data-page="dashboard"><span class="ico"><img src="img/icon-beranda.png" alt=""></span> Beranda</button>
    <button data-page="tasks"><span class="ico"><img src="img/icon-penjemputan.png" alt=""></span> Daftar Penjemputan</button>
    <button data-page="history"><span class="ico"><img src="img/icon-riwayat.png" alt=""></span> Riwayat Pesanan</button>
    <button data-page="schedule"><span class="ico"><img src="img/icon-jadwal.png" alt=""></span> Jadwal Saya</button>
    <button data-page="avail"><span class="ico"><img src="img/icon-jadwal.png" alt=""></span> Shift &amp; Izin</button>
    <button data-page="chat"><span class="ico"><img src="img/icon-chat.png" alt=""></span> Chat Pesanan</button>
    <button data-page="fees"><span class="ico"><img src="img/truck.svg" alt=""></span> Transaksi Ongkos</button>
    <button data-page="income"><span class="ico"><img src="img/icon-dampak.png" alt=""></span> Pendapatan & Rekening</button>
    <button data-page="notifications"><span class="ico"><img src="img/icon-notifikasi.png" alt=""></span> Notifikasi <span id="notifBadge" class="tag red" style="margin-left:auto;display:none"></span></button>
    <button data-page="profile"><span class="ico"><img src="img/icon-profil.png" alt=""></span> Profil Saya</button>
    <button data-page="help"><span class="ico"><img src="img/icon-bantuan.png" alt=""></span> Bantuan</button>
  </nav>
  <div class="side-note"><strong><img src="img/icon-dampak.png" alt="" class="inline-icon"> Bersama jaga lingkungan</strong><br>Setiap penjemputan kecil membawa perubahan besar untuk bumi.</div>
</aside>
<main class="main">
<header class="topbar">
  <div style="display:flex;align-items:center;gap:12px"><button class="icon-btn mobile-menu" id="menuBtn" aria-label="Buka menu">☰</button><div class="crumb" id="crumb">Panel Kurir / Beranda</div></div>
  <div class="top-actions"><button class="icon-btn" id="topNotif" title="Notifikasi"><img src="img/icon-notifikasi.png" alt="" style="width:16px;height:16px;vertical-align:middle"> <span id="topDot" style="color:#e04b43;display:none">•</span></button><button type="button" class="user-chip top-profile-link" id="topProfile" aria-label="Buka Profil Saya"><span class="avatar"><img id="topAvatar" src="img/profile-kurir.png" alt="Foto Kurir"></span><span><strong id="topName">Memuat…</strong><br><span class="muted">Kurir · <span id="topId">-</span></span></span></button></div>
</header>
<div class="content" id="content"></div>
</main>
</div>
<div class="confirm-overlay" id="confirmOverlay" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
  <div class="confirm-card">
    <div class="confirm-icon" aria-hidden="true">📷</div>
    <h3 class="confirm-title" id="confirmTitle">Ganti Foto Profil</h3>
    <p class="confirm-message" id="confirmMessage">Apakah kamu ingin mengganti foto profil?</p>
    <div class="confirm-actions">
      <button type="button" class="confirm-btn cancel" id="confirmCancel" onclick="closeConfirm()">Tidak</button>
      <button type="button" class="confirm-btn accept" id="confirmAccept">Iya</button>
    </div>
  </div>
</div>
<div class="profile-modal-overlay" id="photoSourceOverlay" role="dialog" aria-modal="true" aria-labelledby="photoSourceTitle">
  <div class="profile-modal-card"><div class="profile-modal-icon" aria-hidden="true">📷</div><h3 id="photoSourceTitle">Pilih Foto Profil</h3><p>Kamu ingin mengambil foto dari mana?</p>
    <div class="profile-photo-actions"><button type="button" class="btn light" onclick="choosePhotoSource('camera')">Buka Kamera</button><button type="button" class="btn" onclick="choosePhotoSource('gallery')">Buka Galeri</button><button type="button" class="profile-photo-cancel" onclick="closePhotoSource()">Batal</button></div>
  </div>
</div>
<div class="camera-permission-overlay" id="cameraPermissionOverlay" role="dialog" aria-modal="true" aria-labelledby="cameraPermissionTitle">
  <div class="camera-permission-card">
    <div class="camera-permission-icon" aria-hidden="true">📷</div>
    <h3 id="cameraPermissionTitle">Izinkan Akses Kamera</h3>
    <p>ReCycleHub membutuhkan izin kamera untuk mengambil foto profil secara langsung.</p>
    <div class="camera-permission-actions">
      <button type="button" class="deny" onclick="denyKurirCamera()">Tidak</button>
      <button type="button" class="allow" onclick="allowKurirCamera()">Izinkan</button>
    </div>
  </div>
</div>
<div class="camera-capture-overlay" id="cameraCaptureOverlay" role="dialog" aria-modal="true" aria-labelledby="cameraCaptureTitle">
  <div class="camera-capture-card">
    <h3 id="cameraCaptureTitle">Ambil Foto Profil</h3>
    <p>Posisikan wajah di kamera, lalu tekan Ambil Foto.</p>
    <video id="kurirCameraVideo" autoplay playsinline></video>
    <div class="camera-capture-actions">
      <button type="button" class="take" onclick="captureKurirPhoto()">Ambil Foto</button>
      <button type="button" class="cancel" onclick="closeKurirCamera()">Batal</button>
    </div>
  </div>
</div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<div class="chat-delete-overlay" id="chatDeleteOverlay" role="dialog" aria-modal="true" aria-labelledby="chatDeleteTitle">
  <div class="chat-delete-card">
    <button class="chat-delete-close" type="button" onclick="closeChatDelete()" aria-label="Tutup">×</button>
    <div class="chat-delete-icon" aria-hidden="true">⌫</div>
    <h2 id="chatDeleteTitle">Hapus pesan?</h2>
    <p>Pesan ini akan dihapus dari percakapan. Kamu yakin ingin melanjutkan?</p>
    <div class="chat-delete-actions">
      <button type="button" class="chat-delete-cancel" onclick="closeChatDelete()">Batal</button>
      <button type="button" class="chat-delete-accept" id="chatDeleteAccept" onclick="confirmDeleteMsg()">Hapus</button>
    </div>
  </div>
</div>
<script>
window.addEventListener('error',function(e){var c=document.getElementById('content');if(c&&!c.dataset.ok){c.innerHTML='<div class="card" style="border-color:#f4d3cf"><h2 style="margin:0 0 8px">Halaman gagal dimuat</h2><p class="sub">Terjadi kesalahan di browser. Coba muat ulang (Ctrl+F5). Jika masih muncul, kirim pesan ini ke admin:</p><pre style="white-space:pre-wrap;font-size:12px;background:#f6fbf8;padding:10px;border-radius:8px">'+String(e.message||'error').replace(/</g,'&lt;')+' (baris '+(e.lineno||'?')+')</pre></div>'}});
</script>
<script>
const SERVER_TASKS = <?php echo js_json($tasksOut); ?>;
const SERVER_CHATS = <?php echo js_json($chatsOut); ?>;
const SERVER_NOTIFS = <?php echo js_json($notifOut); ?>;
const ME = <?php echo js_json($meOut); ?>;
let WALLET = <?php echo js_json($walletOut); ?>;
const SERVER_PRICES = <?php echo js_json($priceMap); ?>;
const TIERS = <?php echo js_json(array_values(pickup_tariff($conn)['vehicles'])); ?>;
const COURIER_SHARE = <?php echo (float)COURIER_SHARE; ?>;
const $=s=>document.querySelector(s);
const money=n=>'Rp'+Number(n||0).toLocaleString('id-ID');
const DEF_KURIR='img/profile-kurir.png', DEF_USER='img/icon-profil.png';

/* ===== Status ===== */
const STATUS_FLOW=['Menunggu Konfirmasi','Diproses','Ditugaskan','Menuju Lokasi','Tiba di Lokasi','Sampah Dijemput','Selesai'];
const STATUS_EXTRA=['Ditolak','Dibatalkan'];
const COURIER_STATUS=['Ditugaskan','Menuju Lokasi','Tiba di Lokasi','Sampah Dijemput','Selesai'];
const FINAL=['Selesai','Dibatalkan','Ditolak'];
const STATUS_DESC={'Menunggu Konfirmasi':'Pesanan menunggu konfirmasi Admin','Diproses':'Admin memproses pesanan','Ditugaskan':'Tugas masuk ke daftar kurir','Menuju Lokasi':'Kurir sedang menuju lokasi','Tiba di Lokasi':'Kurir telah tiba di alamat','Sampah Dijemput':'Sampah sudah diambil','Selesai':'Pesanan selesai'};
function nextStatus(t){const i=COURIER_STATUS.indexOf(t&&t.status);return i>=0?(COURIER_STATUS[i+1]||''):''}
function flowIndex(s){return STATUS_FLOW.indexOf(s==='Menunggu'?'Menunggu Konfirmasi':s)}
function statusClass(s){if(s==='Selesai')return'tag';if(['Menuju Lokasi','Tiba di Lokasi','Sampah Dijemput'].includes(s))return'tag amber';if(STATUS_EXTRA.includes(s))return'tag red';return'tag gray'}
const nowStr=()=>new Date().toLocaleString('id-ID',{dateStyle:'medium',timeStyle:'short'});

/* ===== Data ===== */
let tasks=SERVER_TASKS.map(t=>Object.assign({history:[],items:null},t));
let chats={};
function applyChats(list){chats={};list.forEach(c=>chats[c.key||c.code]=c)}
function threadFor(id){return chats[id]||Object.values(chats).find(c=>(c.orders||[]).includes(id))||null}
function orderNo(th,code){const o=th.orders||[];const i=o.indexOf(code);return i<0?'':(o.length-i)}
applyChats(SERVER_CHATS);
let NOTIFS=SERVER_NOTIFS;
let currentPage='dashboard',selectedTask=tasks[0]?.id,selectedChat='',selectedFee=null,filterStatus='Semua',searchText='';
const prices=SERVER_PRICES; // harga resmi dari database (diatur Admin)
Object.keys(chats).forEach(k=>{if(!tasks.some(t=>t.id===k))delete chats[k]});

/* ===== Helpers ===== */
let toastTimer=null;
function toast(msg,type){
  const t=$('#toast');if(!t)return;
  const text=String(msg||'');
  const kind=type||( /gagal|tidak bisa|error|bermasalah|baru bisa|belum bisa|tidak dapat|dijadwalkan tanggal/i.test(text)?'error':(/periksa|belum|pilih|masukkan|tidak valid/i.test(text)?'warning':'success'));
  const title=kind==='error'?'Belum berhasil':kind==='warning'?'Perlu diperiksa':'Berhasil';
  const symbol=kind==='error'?'×':kind==='warning'?'!':'✓';
  t.dataset.type=kind;
  t.innerHTML='';
  const icon=document.createElement('span');icon.className='toast-symbol';icon.textContent=symbol;
  const copy=document.createElement('span');copy.className='toast-copy';
  const strong=document.createElement('strong');strong.textContent=title;
  const detail=document.createElement('span');detail.textContent=text;
  copy.append(strong,detail);t.append(icon,copy);t.classList.add('show');
  clearTimeout(toastTimer);toastTimer=setTimeout(()=>t.classList.remove('show'),3600);
}
function escapeHtml(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}
function task(id){return tasks.find(t=>t.id===id)||tasks[0]}
async function api(action,body,isForm){
  try{
    const r=await fetch('api.php?role=kurir&action='+action,{method:'POST',headers:isForm?undefined:{'Content-Type':'application/json'},body:isForm?body:JSON.stringify(body)});
    const txt=await r.text();
    try{return JSON.parse(txt)}catch(_){
      console.error('api.php ['+action+'] HTTP '+r.status+':',txt);
      const snip=txt.replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim().slice(0,160);
      return{ok:false,error:'Server membalas bukan JSON (HTTP '+r.status+')'+(snip?': '+snip:'. Lihat error.log Apache.')}
    }
  }catch(e){return{ok:false,error:'Gagal terhubung ke server: '+e.message}}
}
function save(){
  api('kurir_sync',{tasks:tasks.map(t=>({id:t.id,status:t.status,history:t.history||[]}))})
    .then(j=>{if(!j.ok)toast(j.error||'Gagal menyimpan ke server');loadWallet()});
}
function setStatus(t,s){t.status=s;t.history=t.history||[];t.history.push({status:s,time:nowStr()});save()}
/* Nomor telepon -> format tel: internasional (0812-xxx -> +62812xxx) */
function telHref(p){let s=String(p||'').replace(/[^\d+]/g,'');if(!s)return'';if(s.startsWith('+'))return s;if(s.startsWith('62'))return'+'+s;if(s.startsWith('0'))return'+62'+s.slice(1);return'+62'+s}
function callBtn(t,cls='btn small light'){const h=telHref(t.phone);return h?`<a class="${cls}" href="tel:${h}">☎ Telepon</a>`:`<button class="${cls}" type="button" disabled title="Nomor telepon pelanggan belum tersedia">☎ Telepon</button>`}
function mapsUrl(t){const q=t.lat?String(t.lat).replace(/\s+/g,''):(t.addressRaw||'');return'https://www.google.com/maps/search/?api=1&query='+encodeURIComponent(q)}
function mapsBtn(t,cls='btn small light'){return`<a class="${cls}" href="${mapsUrl(t)}" target="_blank" rel="noopener">↗ Google Maps</a>`}
function head(title,sub,button=''){return`<div class="page-head"><div><h1>${title}</h1><p class="sub">${sub}</p></div><div class="actions">${button}</div></div>`}
function activeTasks(){return tasks.filter(t=>!FINAL.includes(t.status))}
function upcoming(){return activeTasks().sort((a,b)=>(a.date+a.time).localeCompare(b.date+b.time))}
function progressBar(t){const i=flowIndex(t.status);if(i<2)return'';return`<div class="bar"><i style="width:${Math.round((i-2)/4*100)}%"></i></div>`}
function statCard(label,value,foot,icon,sm){return`<div class="card stat"><div><div class="label">${label}</div><div class="value${sm?' sm':''}">${value}</div><div class="foot">${foot}</div></div><div class="badge-icon"><img src="${icon}" alt=""></div></div>`}

/* ===== Ongkos & pendapatan ===== */
const feeTasks=()=>tasks.filter(t=>!STATUS_EXTRA.includes(t.status));
const incomeTasks=()=>tasks.filter(t=>t.payStatus==='Terkonfirmasi'||t.status==='Selesai'); // pendapatan 70% otomatis masuk saldo begitu pesanan selesai
function feeStatus(t){return (t.payStatus==='Terkonfirmasi'||t.status==='Selesai')?'Diterima':'Belum Diterima'}
function feeTag(t){const s=feeStatus(t);return`<span class="${s==='Diterima'?'tag':'tag gray'}">${s}</span>`}
/* Biaya penjemputan = tarif kendaraan (otomatis dari berat) x jarak km. Kurir menerima COURIER_SHARE (70%). */
function vehicleFor(kg){return TIERS.find(v=>v.max===null||kg<=v.max)||TIERS[TIERS.length-1]||{name:'-',rate:0,max:null}}
function feeInfo(t,kgOverride){
  const kg=kgOverride>0?kgOverride:(t.weight>0?t.weight:t.estimate),km=Number(t.km)||0;
  // Ongkos sudah dibayar pelanggan di muka dan dikunci server : pakai nilai server.
  if(Number(t.pickupFee)>0){
    const total=Number(t.pickupFee);
    return{kg,km,hasKm:true,vehicle:t.vehicle||vehicleFor(kg).name,rate:km>0?Math.round(total/km):0,total,courier:Number(t.courierFee)||Math.round(total*COURIER_SHARE),final:t.weight>0};
  }
  const v=vehicleFor(kg),total=Math.round(v.rate*km);
  return{kg,km,hasKm:km>0,vehicle:v.name,rate:v.rate,total,courier:Math.round(total*COURIER_SHARE),final:t.weight>0};
}
const fmtKm=km=>km>0?Number(km).toLocaleString('id-ID',{maximumFractionDigits:2})+' km':'Belum tersedia';
const sumFee=l=>l.reduce((a,t)=>a+feeInfo(t).courier,0);
function feeBoxes(t){
  const f=feeInfo(t),pct=Math.round(COURIER_SHARE*100);
  return`<div class="info-box"><span>JARAK KE TEMPAT PENGOLAHAN</span><strong>${fmtKm(f.km)}</strong></div><div class="info-box"><span>KENDARAAN (OTOMATIS)</span><strong>${f.vehicle}</strong><div class="muted" style="font-size:10px;margin-top:3px">${money(f.rate)}/km (setelah potongan) · berat ${f.kg} kg${f.final?'':' (estimasi)'}</div></div><div class="info-box"><span>BIAYA PENJEMPUTAN (DIBAYAR PELANGGAN)</span><strong>${f.hasKm?money(f.total):'—'}</strong></div><div class="info-box"><span>PENDAPATAN KURIR (${pct}%)</span><strong>${f.hasKm?money(f.courier):'—'}</strong></div>`;
}
function feeDetailCard(t,closeFn,income){
  return`<div class="card" style="margin-top:16px"><div class="card-title"><h2>${income?'Detail Pendapatan':'Detail Transaksi'} · ${t.id}</h2><button class="btn light small" onclick="${closeFn}">Tutup</button></div><div class="info-grid"><div class="info-box"><span>KODE PESANAN</span><strong>${t.id}</strong></div><div class="info-box"><span>PELANGGAN</span><strong>${t.name}</strong></div><div class="info-box"><span>TANGGAL</span><strong>${t.date}</strong></div><div class="info-box"><span>JENIS ONGKOS</span><strong>Penjemputan</strong></div><div class="info-box" style="grid-column:1/-1"><span>ALAMAT</span><strong>${t.address}</strong></div><div class="info-box"><span>BERAT AKTUAL</span><strong>${t.weight||0} kg</strong></div>${feeBoxes(t)}<div class="info-box"><span>STATUS</span><strong>${feeStatus(t)}</strong></div></div>${feeInfo(t).hasKm?'':'<p class="muted" style="font-size:11px;margin:12px 0 0">Jarak penjemputan belum tercatat di pesanan ini, sehingga biaya belum dapat dihitung.</p>'}</div>`;
}


/* ===== Foto, nota & pembayaran ===== */
function whoLine(photo,name,def){return`<span class="who-line"><img class="mini-av" src="${escapeHtml(photo||def||DEF_USER)}" alt="Foto ${escapeHtml(name)}" onerror="this.onerror=null;this.src='${def||DEF_USER}'"><span>${name}</span></span>`}
function notaFor(t){
  const w=t.items?Object.entries(t.items).filter(([,v])=>v>0):[];let items,basis;
  if(w.length){items=w.map(([k,v])=>({type:k,weight:v,price:prices[k]||0,subtotal:Math.round(v*(prices[k]||0))}));basis='Aktual'}
  else{items=(t.nota&&t.nota.items)||[];basis=(t.nota&&t.nota.basis)||'Estimasi'}
  let waste=items.reduce((a,i)=>a+i.subtotal,0);if(!items.length&&t.nota)waste=t.nota.wasteTotal;
  const f=feeInfo(t),fee=f.hasKm?f.total:((t.nota&&t.nota.pickupFee)||0);
  return{items,basis,waste,fee,total:waste+fee,vehicle:f.vehicle,km:f.km,weight:w.length?w.reduce((a,[,v])=>a+v,0):(t.weight>0?t.weight:t.estimate)};
}
function notaCard(t){
  const n=notaFor(t);
  return`<div class="nota"><strong style="font-size:12px">Nota ${t.id}</strong> <span class="tag gray" style="margin-left:6px">${n.basis}</span>${n.items.map(i=>`<div class="r"><span>${escapeHtml(i.type)}<small>${i.weight} kg × ${money(i.price)}</small></span><b>${money(i.subtotal)}</b></div>`).join('')||`<div class="r"><span>Nilai sampah<small>Rincian belum tersedia</small></span><b>${money(n.waste)}</b></div>`}<div class="r"><span>Subtotal sampah (${n.weight} kg)</span><b>${money(n.waste)}</b></div><div class="r"><span>Biaya penjemputan<small>${n.vehicle} · ${fmtKm(n.km)}</small></span><b>${money(n.fee)}</b></div><div class="tot"><span>TOTAL DITAGIH</span><span>${money(n.total)}</span></div></div>`;
}
function payBoxOnline(t){
  const m=escapeHtml(t.payMethod),tot=money(t.payTotal||t.pickupFee);
  if(t.payStatus==='Terkonfirmasi'){
    if(t.paidToOther)return`<div class="pay-card paid"><strong>✅ Ongkos ${tot} sudah dibayar user ke ${escapeHtml(t.paidToOther.name)}</strong><p>Kurir sebelumnya berhalangan (sakit/izin). Hubungi <b>${escapeHtml(t.paidToOther.name)}</b>${t.paidToOther.phone?' ('+escapeHtml(t.paidToOther.phone)+')':''} untuk meneruskan ongkos itu kepadamu.</p></div>`;
    return`<div class="pay-card paid"><strong>✅ Ongkos ${tot} sudah kamu konfirmasi</strong><p>Uang masuk langsung ke rekeningmu via ${m}. Tidak ada setoran atau penarikan lewat admin.</p></div>`;
  }
  if(t.payStatus==='Ditolak')return`<div class="pay-card cod"><strong>⏳ Menunggu bukti baru dari pelanggan</strong><p>${escapeHtml(t.payNote||'Bukti pembayaran belum sesuai.')}</p></div>`;
  const proof=t.payProof?`<a href="${t.payProof}" target="_blank" rel="noopener"><img src="${t.payProof}" alt="Bukti pembayaran" style="max-width:100%;max-height:320px;border-radius:10px;border:1px solid #e4e8e5"></a>`:'<p><b>Pelanggan belum mengunggah bukti.</b></p>';
  return`<div class="pay-card cod"><strong>🔎 Periksa bukti pembayaran ongkos</strong><p>Pelanggan membayar <b>${tot}</b> via ${m} ke rekeningmu. Cek mutasi rekening / e-wallet-mu, lalu cocokkan dengan bukti ini.</p>${proof}<div class="actions" style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn small" onclick="confirmPay('${t.id}')">✅ Bukti sesuai, konfirmasi</button><button class="btn light small" onclick="rejectPay('${t.id}')">❌ Belum sesuai</button></div><p style="margin-top:8px;font-size:12px">Bila tidak bisa menjemput, kamu juga bisa menolak penugasan ini sebelum mengonfirmasi.</p></div>`;
}
async function confirmPay(id){
  const j=await api('courier_payment_confirm',{code:id});
  if(!j.ok){toast(j.error||'Gagal mengonfirmasi.');return}
  const t=task(id);if(t)t.payStatus='Terkonfirmasi';
  toast('Pembayaran dikonfirmasi. Ongkos tercatat di Pendapatan.');loadWallet();render();
}
function rejectPay(id){
  askText('Bukti Belum Sesuai','Tulis alasan (mis. nominal kurang, transfer belum masuk)',async reason=>{
    const j=await api('courier_payment_reject',{code:id,reason});
    if(!j.ok){toast(j.error||'Gagal menolak bukti.');return}
    const t=task(id);if(t){t.payStatus='Ditolak';t.payNote=reason}
    toast('Pelanggan diminta mengunggah bukti yang benar.');render();
  });
}
function payBox(t){
  if(t.payMethod==='Tunai'){
    const n=notaFor(t),h=WALLET.hub||{};
    return`<div class="pay-card cod"><strong>💵 Bayar di tempat (tunai) — tagih langsung ke pelanggan</strong><p>Terima uang tunai ongkos penjemputan sebesar <b>${money(t.payTotal||t.pickupFee||n.total)}</b> dari pelanggan saat penjemputan. Uang itu <b>langsung menjadi milikmu (100%)</b>, tidak perlu disetor ke admin.</p>${t.status==='Selesai'?'<p><b>✅ Pesanan selesai. Ongkos tercatat di Pendapatan.</b></p>':'<p>Pastikan uang tunai sudah kamu terima sebelum menyelesaikan penjemputan.</p>'}</div>`;
  }
  return payBoxOnline(t);
  return`<div class="pay-card paid"><strong>✅ Sudah dibayar via ${escapeHtml(t.payMethod)}</strong><p>Pembayaran pelanggan sudah diperiksa &amp; dikonfirmasi admin. Kamu <b>tidak perlu menagih</b> uang ke pelanggan. Pendapatanmu ${Math.round(COURIER_SHARE*100)}% dari biaya penjemputan otomatis masuk saldo saat pesanan selesai.</p></div>`;
}
async function loadWallet(){
  try{
    const r=await fetch('api.php?role=kurir&action=kurir_wallet');const j=await r.json();if(!j.ok)return;
    const changed=JSON.stringify(j.data)!==JSON.stringify(WALLET);WALLET=j.data;
    if(changed&&['income','dashboard','fees','notifications'].includes(currentPage)&&!document.activeElement?.closest?.('#acctForm'))render();
  }catch(e){}
}
setInterval(()=>{if(['income','dashboard'].includes(currentPage))loadWallet()},8000);

/* Perkecil foto sebelum diunggah (foto kamera HP yang besar jadi lolos batas ukuran server) */
function resizeImageToBlob(file,maxSide,quality){return new Promise((resolve,reject)=>{
  const url=URL.createObjectURL(file),img=new Image();
  img.onload=()=>{URL.revokeObjectURL(url);const sc=Math.min(1,maxSide/Math.max(img.naturalWidth,img.naturalHeight)),c=document.createElement('canvas');c.width=Math.max(1,Math.round(img.naturalWidth*sc));c.height=Math.max(1,Math.round(img.naturalHeight*sc));c.getContext('2d').drawImage(img,0,0,c.width,c.height);c.toBlob(b=>b?resolve(b):reject(new Error('Foto gagal diproses.')),'image/jpeg',quality)};
  img.onerror=()=>{URL.revokeObjectURL(url);reject(new Error('Foto tidak dapat dibaca. Gunakan file JPG, PNG, atau WEBP.'))};
  img.src=url})}
async function uploadProfilePhotoNow(file){
  const prev=$('#profilePreview'),old=prev?prev.src:'';
  try{
    const blob=await resizeImageToBlob(file,800,0.88);
    if(prev)prev.src=URL.createObjectURL(blob);
    const fd=new FormData();fd.append('photo',blob,'foto-kurir.jpg');
    const j=await api('profile_photo',fd,true);
    if(!j.ok)throw new Error(j.error||'Foto profil gagal disimpan.');
    ME.photo=j.photo;$('#topAvatar').src=j.photo;if(prev)prev.src=j.photo;
    toast('Foto profil berhasil diganti.');
  }catch(err){if(prev)prev.src=old;toast('Gagal: '+(err.message||'foto profil gagal disimpan.'))}
}

/* ===== Halaman ===== */
const PAGE_TITLES={dashboard:'Beranda',tasks:'Daftar Penjemputan',detail:'Detail Pesanan',proof:'Bukti Penjemputan',confirm:'Konfirmasi Penjemputan',history:'Riwayat Pesanan',schedule:'Jadwal Saya',avail:'Shift & Izin',chat:'Chat Pesanan',fees:'Transaksi Ongkos',income:'Pendapatan & Rekening',notifications:'Notifikasi',profile:'Profil Saya',help:'Bantuan'};

function taskCard(t){
  return`<div class="task"><div class="task-icon"><img src="img/recycle.svg" alt=""></div><div class="task-main"><div class="task-top"><strong>${t.id}</strong><span class="${statusClass(t.status)}">${t.status}</span></div><p><strong>${whoLine(t.photo,t.name)}</strong> · ${t.date} ${t.time} · <span class="tag ${t.payMethod==='Tunai'?'amber':''}">${t.payMethod==='Tunai'?'Tagih tunai':'Sudah dibayar'}</span><br><img src="img/icon-lacak.png" alt="" class="inline-icon"> ${t.address}<br><img src="img/recycle.svg" alt="" class="inline-icon"> ${t.types} · Estimasi ${t.estimate} kg</p>${progressBar(t)}<div class="actions" style="margin-top:10px"><button class="btn small" onclick="openDetail('${t.id}')">Lihat Detail</button><button class="btn small light" onclick="openChat('${t.id}')">Chat Pelanggan</button></div></div></div>`;
}

function pDashboard(){
  const act=activeTasks(),nx=upcoming()[0];
  const done=tasks.filter(t=>t.status==='Selesai').length;
  const totalFee=sumFee(feeTasks());
  return head('Selamat datang, '+escapeHtml(ME.name)+'! 👋','Terus semangat hari ini. Setiap penjemputan membantu bumi lebih bersih.','<button class="btn" onclick="setPage(\'tasks\')">Daftar Penjemputan</button><button class="btn light" onclick="setPage(\'history\')">Riwayat Pesanan</button>')
  +`<div class="grid stats">${statCard('Total Tugas Penjemputan',tasks.length,'Seluruh tugas untukmu','img/recycle.svg')}${statCard('Tugas Aktif',act.length,'Belum selesai','img/truck.svg')}${statCard('Pesanan Selesai',done,'Terima kasih, kurir!','img/check.svg')}${statCard('Jadwal Berikutnya',nx?String(nx.time||'').split(' ')[0]:'—',nx?nx.date+' · '+nx.name:'Belum ada jadwal','img/icon-jadwal.png',true)}</div>`
  +`<div class="grid two-col"><section class="card"><div class="card-title"><h2><img src="img/recycle.svg" alt="" class="inline-icon"> Tugas Terbaru</h2><button class="btn light small" onclick="setPage('tasks')">Lihat Semua →</button></div>${tasks.slice(0,4).map(taskCard).join('')||'<div class="empty">Belum ada tugas.</div>'}</section>`
  +`<div class="grid"><section class="card"><div class="card-title"><h2><img src="img/icon-jadwal.png" alt="" class="inline-icon"> Jadwal Berikutnya</h2><button class="btn light small" onclick="setPage('schedule')">Semua jadwal</button></div>${upcoming().slice(0,3).map(t=>`<div class="schedule-row"><div class="time">${String(t.time||'').split(' ')[0]}</div><div><strong>${t.name}</strong><div class="muted" style="margin-top:4px">${t.date} · ${t.id}</div></div><span class="${statusClass(t.status)}">${t.status}</span></div>`).join('')||'<div class="empty">Tidak ada jadwal aktif.</div>'}</section>`
  +`<section class="card"><div class="card-title"><h2>Ringkasan Ongkos & Pendapatan</h2></div><div class="info-grid"><div class="info-box"><span>TOTAL ONGKOS</span><strong>${money(totalFee)}</strong></div><div class="info-box"><span>ONGKOS SUDAH DITERIMA</span><strong>${money(WALLET.total)}</strong></div></div><div class="actions" style="margin-top:12px"><button class="btn light small" onclick="setPage('fees')">Transaksi Ongkos</button><button class="btn small" onclick="setPage('income')">Pendapatan &amp; Tarik Saldo</button></div></section></div></div>`;
}

function pTasks(){
  const list=tasks.filter(t=>(filterStatus==='Semua'||t.status===filterStatus)&&[t.id,t.name,t.address,t.types].join(' ').toLowerCase().includes(searchText.toLowerCase()));
  const statuses=[...COURIER_STATUS,'Menunggu Konfirmasi','Diproses'];
  return head('Daftar Penjemputan','Seluruh pesanan yang ditugaskan kepadamu.')
  +`<div class="card"><div class="toolbar"><input class="search" id="taskSearch" placeholder="⌕ Cari kode pesanan, nama pelanggan, alamat..." value="${escapeHtml(searchText)}"><select class="search" style="max-width:190px" id="statusFilter"><option>Semua</option>${statuses.map(s=>`<option ${filterStatus===s?'selected':''}>${s}</option>`).join('')}</select></div><div class="table-wrap"><table><thead><tr><th>KODE PESANAN</th><th>PELANGGAN</th><th>ALAMAT</th><th>TANGGAL & WAKTU</th><th>JENIS / ESTIMASI</th><th>STATUS</th><th>AKSI</th></tr></thead><tbody>${list.map(t=>`<tr><td><strong>${t.id}</strong></td><td>${t.name}<br><span class="muted">${t.phone||'-'}</span></td><td>${t.address}</td><td>${t.date}<br>${t.time}</td><td>${t.types}<br><span class="muted">~${t.estimate} kg</span></td><td><span class="${statusClass(t.status)}">${t.status}</span></td><td><div class="actions"><button class="btn small" onclick="openDetail('${t.id}')">Detail</button>${callBtn(t)}${mapsBtn(t)}</div></td></tr>`).join('')||'<tr><td colspan="7" class="empty">Tidak ada pesanan yang cocok.</td></tr>'}</tbody></table></div><p class="muted" style="font-size:11px;margin-bottom:0">Menampilkan ${list.length} dari ${tasks.length} tugas.</p></div>`;
}
function aTasks(){
  $('#taskSearch').oninput=e=>{searchText=e.target.value;let pos=e.target.selectionStart;render();$('#taskSearch').focus();$('#taskSearch').setSelectionRange(pos,pos)};
  $('#statusFilter').onchange=e=>{filterStatus=e.target.value;render()};
}

function pDetail(){
  const t=task(selectedTask),idx=flowIndex(t.status),extra=STATUS_EXTRA.includes(t.status),final=FINAL.includes(t.status);
  const hist=(t.history||[]).slice().reverse();
  return head('Detail Pesanan','Informasi pelanggan, lokasi, dan progres penjemputan.','<button class="btn light" onclick="setPage(\'tasks\')">← Kembali</button>')
  +`<div class="detail-grid"><div class="card"><div class="card-title"><h2>Pesanan #${t.id}</h2><span class="${statusClass(t.status)}">${t.status}</span></div>${payBox(t)}<div class="info-grid" style="margin-top:12px"><div class="info-box"><span>PELANGGAN</span><strong>${whoLine(t.photo,t.name)}</strong></div><div class="info-box"><span>NOMOR TELEPON</span><strong>${t.phone||'-'}</strong></div><div class="info-box" style="grid-column:1/-1"><span>ALAMAT PENJEMPUTAN</span><strong>${t.address}</strong></div><div class="info-box"><span>TANGGAL & WAKTU</span><strong>${t.date} · ${t.time}</strong></div><div class="info-box"><span>JENIS SAMPAH</span><strong>${t.types}</strong></div><div class="info-box"><span>ESTIMASI BERAT</span><strong>~${t.estimate} kg</strong></div>${feeBoxes(t)}<div class="info-box"><span>CATATAN PELANGGAN</span><strong>${t.note||'Tidak ada catatan'}</strong></div></div><div class="map-placeholder"><div class="map-label"><img src="img/icon-lacak.png" alt="" class="inline-icon"> Lokasi penjemputan pelanggan</div></div><div class="actions" style="margin-top:12px">${mapsBtn(t,'btn')}${callBtn(t,'btn light')}<button class="btn light" onclick="openChat('${t.id}')">▱ Buka Room Chat</button></div></div>`
  +`<div class="card"><div class="card-title"><h2>Progres Penjemputan</h2>${extra?`<span class="tag red">${t.status}</span>`:''}</div><div class="timeline">${STATUS_FLOW.map((s,i)=>`<div class="step ${!extra&&idx>=i?'done':''}"><div class="step-dot">${!extra&&idx>=i?'✓':i+1}</div><div><strong>${s}</strong><p>${STATUS_DESC[s]}</p></div></div>`).join('')}</div>`
  +(hist.length?`<div class="card-title" style="margin-top:6px"><h2 style="font-size:13px">Riwayat Perubahan Status</h2></div><div class="hist">${hist.map(h=>`<div><strong>${h.status}</strong><span class="muted"> · ${h.time}</span></div>`).join('')}</div>`:'')
  +(!final?`${nextStatus(t)?`<button class="btn" style="width:100%;margin-top:14px" onclick="updateStatus('${t.id}')">Lanjut: ${nextStatus(t)}</button><p class="sub" style="margin:6px 0 0;text-align:center">Status berjalan berurutan, satu tahap demi satu tahap.</p>`:''}<button class="btn light" style="width:100%;margin-top:${nextStatus(t)?'8':'14'}px" onclick="openProof('${t.id}')">▧ Unggah Bukti Penjemputan</button><button class="btn light" style="width:100%;margin-top:8px" onclick="openConfirm('${t.id}')">✓ Konfirmasi Penjemputan</button>${t.status==='Ditugaskan'?`<button class="btn light" style="width:100%;margin-top:8px;color:#b3382f" onclick="declineTask('${t.id}')">✕ Tolak Penugasan</button><p class="sub" style="margin-top:6px">Jika tidak bisa menjemput, tolak penugasan. Admin akan menugaskan kurir lain.</p>`:''}`:'')
  +`</div></div>`;
}

/* ===== Bukti penjemputan ===== */
function pProof(){
  const t=task(selectedTask);
  return head('Bukti Penjemputan','Unggah foto dan keterangan sebagai bukti bahwa sampah sudah dijemput.','<button class="btn light" onclick="openDetail(\''+t.id+'\')">← Detail Pesanan</button>')
  +`<div class="card"><div class="card-title"><h2>${t.id} · ${t.name}</h2><span class="${statusClass(t.status)}">${t.status}</span></div><div class="upload-grid" style="grid-template-columns:1fr"><div class="upload-box"><div><img src="img/camera.svg" alt="" class="inline-icon"><br><strong>Foto Sampah</strong><br><span>Foto sampah yang dijemput (wajib)</span><input type="file" accept="image/*" id="wastePhoto" onchange="previewFile(this,'previewWaste')"><img id="previewWaste" style="display:none" alt="Pratinjau foto sampah"></div></div></div><div class="field" style="margin-top:15px"><label>Keterangan penjemputan</label><textarea id="proofNote" placeholder="Jelaskan kondisi sampah atau hal penting saat penjemputan...">${escapeHtml(t.proofNote||'')}</textarea></div><button class="btn" id="proofBtn" onclick="submitProof('${t.id}')">Simpan & Kirim Bukti ke Admin</button></div>`;
}
function previewFile(input,imgId){const img=$('#'+imgId),file=input.files[0];if(!file)return;if(file.size>5*1024*1024){toast('Ukuran foto maksimal 5 MB.');input.value='';return}img.src=URL.createObjectURL(file);img.style.display='block'}
async function submitProof(id){
  const t=task(id),wp=$('#wastePhoto').files[0];
  if(!wp){toast('Unggah foto sampah sebagai bukti.');return}
  const fd=new FormData();fd.append('code',id);fd.append('waste_photo',wp);fd.append('note',$('#proofNote').value);
  const btn=$('#proofBtn');btn.disabled=true;
  const j=await api('kurir_proof',fd,true);btn.disabled=false;
  if(!j.ok){toast(j.error||'Bukti gagal dikirim.');return}
  t.proofNote=$('#proofNote').value;t.proofSubmitted=true;
  if(flowIndex(t.status)<flowIndex('Sampah Dijemput'))setStatus(t,'Sampah Dijemput');
  toast('Bukti penjemputan terkirim ke Admin.');openDetail(id);
}

/* ===== Konfirmasi penjemputan ===== */
function confirmChecks(t){return[flowIndex(t.status)>=flowIndex('Sampah Dijemput'),!!(t.hasProof||t.proofSubmitted)]}
function pConfirm(){
  const t=task(selectedTask),[picked,weighed]=confirmChecks(t);
  const item=(ok,txt,extra='')=>`<div class="check-item ${ok?'ok':''}"><span>${ok?'✅':'⬜'}</span><div style="flex:1">${txt}</div>${extra}</div>`;
  return head('Konfirmasi Penjemputan','Pastikan semua langkah sudah dilakukan sebelum menyelesaikan tugas.','<button class="btn light" onclick="openDetail(\''+t.id+'\')">← Detail Pesanan</button>')
  +`<div class="card"><div class="card-title"><h2>${t.id} · ${t.name}</h2><span class="${statusClass(t.status)}">${t.status}</span></div><div class="check-list"><label class="check-item"><input type="checkbox" id="chk1" onchange="refreshConfirm()"><div style="flex:1">Saya sudah memeriksa detail pesanan.</div><button type="button" class="btn light small" onclick="openDetail('${t.id}')">Lihat Detail</button></label>${item(picked,'Sampah sudah dijemput (status: Sampah Dijemput).',picked?'':`<button class="btn light small" onclick="openDetail('${t.id}')">Perbarui Status</button>`)}${item(weighed,'Bukti penjemputan sudah diunggah.',weighed?'':`<button class="btn light small" onclick="openProof('${t.id}')">Unggah Bukti</button>`)}${t.payMethod==='Tunai'?`<label class="check-item"><input type="checkbox" id="chkCash" onchange="refreshConfirm()"><div style="flex:1">Saya sudah menerima pembayaran tunai <b>${money(notaFor(t).total)}</b> dari pelanggan dan akan menyerahkannya kepada admin di titik ReCycleHub.</div></label>`:''}<label class="check-item"><input type="checkbox" id="chk4" onchange="refreshConfirm()"><div style="flex:1">Saya mengonfirmasi bahwa penjemputan ini telah selesai dilakukan.</div></label></div><button class="btn" id="confirmBtn" style="margin-top:16px" onclick="finishPickup('${t.id}')" disabled>Konfirmasi & Kirim untuk Proses Selanjutnya</button></div>`;
}
function refreshConfirm(){const t=task(selectedTask),[a,b]=confirmChecks(t);$('#confirmBtn').disabled=!($('#chk1').checked&&a&&b&&$('#chk4').checked&&(!$('#chkCash')||$('#chkCash').checked))}
function canFinish(t){const[a,b]=confirmChecks(t);if(!a)return'Sampah harus berstatus "Sampah Dijemput" terlebih dahulu.';if(!b)return'Unggah bukti penjemputan terlebih dahulu.';return''}
function finishPickup(id){const t=task(id),err=canFinish(t);if(err){toast(err);return}t.verified='Menunggu';setStatus(t,'Selesai');toast('Penjemputan selesai. Hasil dikirim untuk proses selanjutnya.');openDetail(id)}
function askText(title,placeholder,onOk){
  const box=document.createElement('div');
  box.style.cssText='position:fixed;inset:0;background:rgba(10,30,22,.55);z-index:9999;display:grid;place-items:center;padding:18px';
  box.innerHTML='<div class="card" style="width:min(440px,100%);margin:0"><div class="card-title"><h2>'+escapeHtml(title)+'</h2></div><div class="field"><textarea id="askTextVal" maxlength="255" rows="3" placeholder="'+escapeHtml(placeholder)+'" style="width:100%"></textarea></div><div class="actions" style="margin-top:12px"><button class="btn light" id="askNo">Batal</button><button class="btn" id="askYes">Kirim</button></div></div>';
  document.body.appendChild(box);
  const v=box.querySelector('#askTextVal');v.focus();
  box.querySelector('#askNo').onclick=()=>box.remove();
  box.querySelector('#askYes').onclick=()=>{const x=v.value.trim();if(!x){toast('Alasan wajib diisi.');return}box.remove();onOk(x)};
}
function declineTask(id){
  const t=task(id);if(!t||t.status!=='Ditugaskan'){toast('Penugasan hanya bisa ditolak sebelum mulai menjemput.');return}
  if(t.payStatus==='Terkonfirmasi'){toast('Pembayaran sudah kamu konfirmasi, jadi tidak bisa ditolak. Bila berhalangan, gunakan Lapor Sakit/Izin.');return}
  askText('Tolak Penugasan','Tulis alasan (mis. kendaraan bermasalah, lokasi terlalu jauh)',async reason=>{
    try{
      const r=await fetch('api.php?role=kurir&action=courier_decline',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({code:id,reason})});
      const j=await r.json();
      if(!j.ok){toast(j.error||'Gagal menolak penugasan.');return}
      const k=tasks.findIndex(x=>x.id===id);if(k>=0)tasks.splice(k,1);
      selectedTask=null;toast('Penugasan ditolak. Sistem mencarikan kurir lain.');setPage('tasks');
    }catch(e){toast('Tidak bisa terhubung ke server.')}
  });
}
function updateStatus(id){
  const t=task(id),s=nextStatus(t);
  if(!s){toast('Tidak ada tahap berikutnya untuk pesanan ini.','warning');return}
  if(t&&t.payMethod!=='Tunai'&&t.payStatus!=='Terkonfirmasi'&&s!=='Ditugaskan'&&!STATUS_EXTRA.includes(s)){toast('Periksa dan konfirmasi bukti pembayaran ongkos dulu.');return}
  const todayStr=new Date(Date.now()-new Date().getTimezoneOffset()*60000).toISOString().slice(0,10);
  if(t&&t.date&&t.date>todayStr&&s!=='Ditugaskan'&&!STATUS_EXTRA.includes(s)){toast('Penjemputan ini dijadwalkan tanggal '+t.date+'. Baru bisa dimulai pada hari itu.','error');return}
  if(s==='Selesai'){const err=canFinish(t);if(err){toast(err);return}t.verified='Menunggu'}
  const apply=()=>{setStatus(t,s);toast('Status pesanan diperbarui.');render()};
  if(STATUS_EXTRA.includes(s)){showConfirm('Ubah Status','Yakin ingin mengubah status menjadi "'+s+'"? Tindakan ini tidak dapat dibatalkan.',apply,'!','Ya, Ubah');return}
  apply();
}

/* ===== Riwayat, jadwal ===== */
function pHistory(){
  const done=tasks.filter(t=>FINAL.includes(t.status));
  return head('Riwayat Pesanan','Pesanan yang sudah selesai atau dibatalkan.')
  +`<div class="card"><div class="toolbar"><input class="search" id="historySearch" placeholder="Cari kode pesanan atau pelanggan..."></div><div class="table-wrap"><table id="historyTable"><thead><tr><th>KODE</th><th>PELANGGAN</th><th>TANGGAL</th><th>JENIS SAMPAH</th><th>BERAT</th><th>STATUS</th><th></th></tr></thead><tbody>${done.map(t=>{
    return`<tr><td><strong>${t.id}</strong></td><td>${t.name}</td><td>${t.date}</td><td>${t.types}</td><td>${t.weight>0?t.weight:'~'+t.estimate} kg</td><td><span class="${statusClass(t.status)}">${t.status}</span></td><td><button class="btn light small" onclick="openDetail('${t.id}')">Detail</button></td></tr>`}).join('')||'<tr><td colspan="7" class="empty">Belum ada riwayat pesanan.</td></tr>'}</tbody></table></div></div>`;
}
function aHistory(){$('#historySearch').oninput=e=>{let q=e.target.value.toLowerCase();document.querySelectorAll('#historyTable tbody tr').forEach(r=>r.style.display=r.textContent.toLowerCase().includes(q)?'':'none')}}

function pSchedule(){
  const l=upcoming();
  return head('Jadwal Saya','Jadwal penjemputan yang menjadi tanggung jawabmu.')
  +`<div class="card"><div class="card-title"><h2>Jadwal Penjemputan</h2><span class="tag">${l.length} tugas aktif</span></div>${l.map(t=>`<div class="schedule-row wide"><div class="time">${t.date}<br><span class="muted" style="font-weight:600">${t.time}</span></div><div><strong>${t.name}</strong> <span class="muted">· ${t.id}</span><div class="muted" style="margin-top:4px">${t.address}</div></div><button class="btn light small" onclick="openDetail('${t.id}')">Lihat Detail</button></div>`).join('')||'<div class="empty">Tidak ada jadwal aktif.</div>'}</div>`;
}

/* ===== Chat pesanan ===== */
function avatarOf(m,t){return m.mine?(ME.photo||DEF_KURIR):(m.avatar||m.photo||t.photo||DEF_USER)}
function pChat(){
  const list=Object.values(chats);
  if(!list.length)return head('Chat Pesanan','Hubungi pelanggan berdasarkan pesanan.')+'<div class="card"><div class="empty">Belum ada pelanggan untuk dichat.</div></div>';
  if(!chats[selectedChat])selectedChat=(threadFor(selectedChat)||list[0]).key;
  const th=chats[selectedChat],fb="this.onerror=null;this.src='"+DEF_USER+"'",n=(th.orders||[]).length;
  const last=m=>m&&m.length?m[m.length-1]:null;
  let prevOrder=null;
  const msgsHtml=(th.messages||[]).map(m=>{
    const name=m.sender||m.name||(m.mine?ME.name:th.title),role=m.role||(m.mine?'Kurir':'Pelanggan');
    const div=m.order!==prevOrder?`<div class="chat-divider"><span>Pesanan ke-${orderNo(th,m.order)} · ${escapeHtml(m.order)}</span></div>`:'';
    prevOrder=m.order;
    return div+`<div class="msg-row ${m.mine?'mine':''}"><img class="msg-avatar" src="${escapeHtml(avatarOf(m,th))}" alt="Foto ${escapeHtml(name)}" onerror="${fb}"><div class="msg"><div class="msg-meta"><strong>${escapeHtml(name)}</strong> · ${escapeHtml(role)}</div>${escapeHtml(m.text)}<small>${escapeHtml(m.date||'')} · ${escapeHtml(m.time)} ${m.mine?'✓✓':''}</small><span class="msg-order">Pesanan ke-${orderNo(th,m.order)} · ${escapeHtml(m.order)}</span>${m.mine?`<button class="msg-del" type="button" onclick="deleteMsg('${escapeHtml(m.id??'')}')"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px;margin-right:3px"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6"/></svg>Hapus</button>`:''}</div></div>`}).join('');
  const sendNo=th.sendCode?orderNo(th,th.sendCode):'';
  return head('Chat Pesanan','Satu percakapan per pelanggan. Pesan dari semua pesanan pelanggan yang sama digabung, lengkap dengan tanggal, jam, dan nomor pesanannya.')
  +`<div class="card chat-layout"><div class="chat-list"><div class="chat-list-head"><strong style="font-size:13px">Percakapan</strong><input class="search" style="margin-top:10px;width:100%;padding:9px" placeholder="Cari pelanggan atau kode pesanan..." oninput="filterChats(this.value)"></div><div id="chatContacts">${list.map(x=>{const lm=last(x.messages),c=(x.orders||[]).length;return`<div class="chat-contact ${x.key===selectedChat?'active':''}" data-chat-name="${escapeHtml((x.title+' '+(x.orders||[]).join(' ')).toLowerCase())}" onclick="openChat('${escapeHtml(x.key)}')"><div class="avatar"><img src="${escapeHtml(x.photo||DEF_USER)}" alt="Foto ${escapeHtml(x.title)}" onerror="${fb}"></div><div style="min-width:0"><strong>${escapeHtml(x.title)}</strong><p>${c} pesanan · terakhir ${escapeHtml(x.code)}</p><p>${lm?escapeHtml(lm.date+' '+lm.time+' · '+lm.text):'Mulai percakapan'}</p></div></div>`}).join('')}</div></div><div class="chat-window"><div class="chat-head"><div class="avatar"><img src="${escapeHtml(th.photo||DEF_USER)}" alt="Foto pelanggan" onerror="${fb}"></div><div style="flex:1;min-width:0"><strong style="font-size:12px">${escapeHtml(th.title)}</strong><div class="muted" style="font-size:10px;margin-top:3px">Pelanggan · ${n} pesanan: ${(th.orders||[]).map(escapeHtml).join(', ')}</div></div><button class="btn light small" onclick="openDetail('${escapeHtml(th.sendCode||th.code)}')">Detail</button></div><div class="messages" id="messages">${msgsHtml||'<div class="empty">Belum ada pesan. Mulai percakapan di bawah.</div>'}</div>${th.sendCode?`<div class="chat-target">Pesan dikirim untuk <b>Pesanan ke-${sendNo} · ${escapeHtml(th.sendCode)}</b></div>`:`<div class="chat-target closed">Semua pesanan pelanggan ini sudah selesai. Riwayat chat tetap tersimpan, pesan baru tidak dapat dikirim.</div>`}<form class="chat-compose" id="chatForm"><input id="chatInput" placeholder="Ketik pesan..." autocomplete="off" required ${th.sendCode?'':'disabled'}><button class="btn" type="submit" ${th.sendCode?'':'disabled'}>➤</button></form></div></div><p class="muted" style="font-size:11px;margin:10px 2px">Pesan tersimpan di server dan diperbarui otomatis tiap beberapa detik.</p>`;
}
function aChat(){
  const f=$('#chatForm');if(!f)return;
  f.onsubmit=async e=>{
    e.preventDefault();const input=$('#chatInput'),txt=input.value.trim();if(!txt)return;input.disabled=true;
    const th=chats[selectedChat];if(!th||!th.sendCode){toast('Tidak ada pesanan aktif untuk dikirimi pesan.');input.disabled=false;return}
    const j=await api('chat_send',{code:th.sendCode,text:txt});
    if(!j.ok){toast(j.error||'Pesan gagal terkirim');input.disabled=false;return}
    applyChats(j.data);render();
  };
  const m=$('#messages');if(m)m.scrollTop=m.scrollHeight;
}
let pendingDeleteMessageId='';
let pendingDeleteMessageOrder='';
function deleteMsg(id){
  const th=chats[selectedChat],m=th&&(th.messages||[]).find(x=>String(x.id)===String(id));pendingDeleteMessageOrder=m?m.order:'';
  if(id===''){toast('Pesan ini belum bisa dihapus karena ID pesan belum tersedia.','warning');return}
  pendingDeleteMessageId=String(id);
  $('#chatDeleteOverlay')?.classList.add('active');
  $('#chatDeleteAccept')?.focus();
}
function closeChatDelete(){pendingDeleteMessageId='';$('#chatDeleteOverlay')?.classList.remove('active')}
async function confirmDeleteMsg(){
  const id=pendingDeleteMessageId;if(!id)return;
  const btn=$('#chatDeleteAccept');if(btn){btn.disabled=true;btn.textContent='Menghapus...'}
  const j=await api('chat_delete',{code:pendingDeleteMessageOrder,id});
  if(btn){btn.disabled=false;btn.textContent='Hapus'}
  closeChatDelete();
  if(!j.ok){toast(j.error||'Pesan gagal dihapus','error');return}
  applyChats(j.data);render();toast('Pesan berhasil dihapus dari percakapan.','success');
}
function filterChats(q){document.querySelectorAll('.chat-contact').forEach(el=>el.style.display=el.dataset.chatName.includes(q.toLowerCase())?'':'none')}
async function pollChat(){
  if(currentPage!=='chat')return;
  try{const r=await fetch('api.php?role=kurir&action=chat_data');const j=await r.json();if(!j.ok)return;const before=JSON.stringify(chats);applyChats(j.data);if(JSON.stringify(chats)===before)return;const inp=$('#chatInput'),val=inp?inp.value:'';const mb=$('#messages'),oldTop=mb?mb.scrollTop:0,atEnd=mb?(mb.scrollHeight-mb.scrollTop-mb.clientHeight<60):true;render();const n=$('#chatInput');if(n&&val){n.value=val;n.focus()}const nb=$('#messages');if(nb&&!atEnd)nb.scrollTop=oldTop}catch(e){}
}

/* ===== Transaksi ongkos & pendapatan ===== */
function pFees(){
  const l=feeTasks(),sel=l.find(t=>t.id===selectedFee);
  return head('Transaksi Ongkos Kurir','Biaya penjemputan = tarif kendaraan × jarak . Ongkos dibayar pelanggan di muka langsung ke rekeningmu, 100% untukmu. Tugas dibagikan otomatis oleh sistem sesuai jadwal dan beban kerja.')
  +`<div class="grid stats" style="grid-template-columns:repeat(3,minmax(0,1fr))">${statCard('Total Ongkos',money(sumFee(l)),l.length+' transaksi','img/truck.svg')}${statCard('Sudah Masuk Saldo',money(sumFee(incomeTasks())),'Pesanan selesai','img/check.svg')}${statCard('Belum Selesai',money(sumFee(tasks.filter(t=>t.status!=='Selesai'))),'Masuk saldo saat selesai','img/package.svg')}</div>`
  +`<div class="card"><div class="table-wrap"><table><thead><tr><th>KODE PESANAN</th><th>PELANGGAN</th><th>TANGGAL</th><th>KENDARAAN · JARAK</th><th>BIAYA PENJEMPUTAN</th><th>PENDAPATAN KURIR (${Math.round(COURIER_SHARE*100)}%)</th><th>STATUS</th><th></th></tr></thead><tbody>${l.map(t=>{const f=feeInfo(t);return`<tr><td><strong>${t.id}</strong></td><td>${t.name}</td><td>${t.date}</td><td>${f.vehicle}<br><span class="muted">${fmtKm(f.km)}</span></td><td>${f.hasKm?money(f.total):'—'}</td><td><strong>${f.hasKm?money(f.courier):'—'}</strong></td><td>${feeTag(t)}</td><td><button class="btn light small" onclick="showFee('${t.id}')">Detail</button></td></tr>`}).join('')||'<tr><td colspan="8" class="empty">Belum ada transaksi ongkos.</td></tr>'}</tbody></table></div></div>`
  +(sel?feeDetailCard(sel,'showFee(null)',false):'');
}
function showFee(id){selectedFee=id;render()}
let wdMethod='Cash';
function pIncome(){
  const W=WALLET,sel=tasks.find(t=>t.id===selectedFee),A=W.accounts||{},bk=A['Transfer Bank']||{},ew=A['E-Wallet']||{};
  const noAcc=!bk.number&&!ew.number,v=x=>escapeHtml(x||'');
  return head('Pendapatan & Rekening','Ongkos penjemputan dibayar user langsung ke rekeningmu, jadi tidak ada penarikan ke admin. Isi rekening di bawah agar sistem bisa memilihmu dan user tahu tujuan pembayarannya.')
  +(noAcc?'<div class="notice"><div style="flex:1"><strong>Rekening belum diisi</strong><p>Tanpa rekening bank dan e-wallet, sistem tidak akan memilihmu untuk pesanan baru. Lengkapi keduanya di bawah.</p></div></div>':'')
  +`<div class="grid stats" style="grid-template-columns:repeat(2,minmax(0,1fr))">${statCard('Total Ongkos Diterima',money(W.total),'Langsung ke rekeningmu','img/icon-dampak.png')}${statCard('Pesanan Dibayar',String(W.count),'Sudah kamu konfirmasi','img/check.svg')}</div>`
  +`<section class="card" style="margin-top:16px"><div class="card-title"><h2>Rekening Pembayaran Ongkos</h2></div><form id="acctForm" onsubmit="return false"><div class="grid two-col">
    <div><h3 style="margin:0 0 8px;font-size:14px">Rekening Bank</h3>
      <div class="field"><label for="acBankName">Nama bank (BCA, BRI, Mandiri, ...)</label><input id="acBankName" maxlength="50" value="${v(bk.name)}"></div>
      <div class="field"><label for="acBankNo">Nomor rekening</label><input id="acBankNo" inputmode="numeric" maxlength="30" value="${v(bk.number)}"></div>
      <div class="field"><label for="acBankHolder">Nama pemilik rekening</label><input id="acBankHolder" maxlength="100" value="${v(bk.holder)}"></div></div>
    <div><h3 style="margin:0 0 8px;font-size:14px">E-Wallet</h3>
      <div class="field"><label for="acEwName">Nama e-wallet (DANA, OVO, GoPay, ...)</label><input id="acEwName" maxlength="50" value="${v(ew.name)}"></div>
      <div class="field"><label for="acEwNo">Nomor e-wallet</label><input id="acEwNo" inputmode="numeric" maxlength="30" value="${v(ew.number)}"></div>
      <div class="field"><label for="acEwHolder">Nama pemilik e-wallet</label><input id="acEwHolder" maxlength="100" value="${v(ew.holder)}"></div></div>
  </div><p class="muted" style="margin:6px 0 10px;font-size:12px">Rekening bank dan e-wallet keduanya wajib diisi. Nomor ini yang ditampilkan ke pelanggan untuk membayar ongkos.</p><button class="btn" type="button" onclick="saveAccounts()">Simpan Rekening</button></form></section>`
  +`<div class="card" style="margin-top:16px"><div class="card-title"><h2>Riwayat Ongkos Diterima</h2></div><div class="table-wrap"><table><thead><tr><th>TANGGAL</th><th>KODE PESANAN</th><th>PELANGGAN</th><th>RINCIAN BIAYA</th><th>PEMBAYARAN</th><th>ONGKOS DITERIMA</th><th></th></tr></thead><tbody>${W.earnings.map(e=>`<tr><td>${e.date}</td><td><strong>${e.code}</strong></td><td>${escapeHtml(e.name)}</td><td>${escapeHtml(e.vehicle||'-')} · ${fmtKm(e.km)}<br><span class="muted">Biaya penjemputan ${money(e.fee)}</span></td><td>${e.method==='Tunai'?'Tunai (diterima langsung dari pelanggan)':escapeHtml(e.method)+' (langsung ke rekeningmu)'}</td><td><strong>${money(e.amount)}</strong></td><td>${tasks.some(t=>t.id===e.code)?`<button class="btn light small" onclick="showFee('${e.code}')">Detail</button>`:''}</td></tr>`).join('')||'<tr><td colspan="7" class="empty">Belum ada ongkos diterima. Tercatat saat kamu mengonfirmasi bukti pembayaran pelanggan.</td></tr>'}</tbody></table></div></div>`
  +(sel?feeDetailCard(sel,'showFee(null)',true):'');
}
async function saveAccounts(){
  const g=id=>($('#'+id).value||'').trim();
  const j=await api('courier_accounts_save',{bank_provider:g('acBankName'),bank_number:g('acBankNo'),bank_holder:g('acBankHolder'),ew_provider:g('acEwName'),ew_number:g('acEwNo'),ew_holder:g('acEwHolder')});
  if(!j.ok){toast(j.error||'Rekening gagal disimpan.');return}
  WALLET=j.data;toast('Rekening disimpan. Pelanggan akan membayar ongkos ke rekening ini.');render();
}
function setWdMethod(m){wdMethod=m;render()}
async function submitWithdraw(){
  const amount=Math.floor(Number($('#wdAmount').value)||0);
  if(amount<=0){toast('Masukkan jumlah penarikan.');return}
  if(amount>WALLET.balance){toast('Jumlah melebihi saldo tersedia ('+money(WALLET.balance)+').');return}
  const body={method:wdMethod,amount};
  if(wdMethod!=='Cash'){body.provider=$('#wdProvider').value.trim();body.number=$('#wdNumber').value.trim();body.holder=$('#wdHolder').value.trim();
    if(!body.provider||!body.number||!body.holder){toast('Lengkapi nama '+(wdMethod==='E-Wallet'?'e-wallet':'bank')+', nomor, dan nama pemilik.');return}}
  const btn=$('#wdBtn');btn.disabled=true;const j=await api('withdraw_request',body);btn.disabled=false;
  if(!j.ok){toast(j.error||'Penarikan gagal diajukan.');return}
  WALLET=j.data;toast(wdMethod==='Cash'?'Diajukan. Silakan ambil cash di kantor ReCycleHub.':'Pengajuan terkirim ke admin. Admin akan mengirim uangnya.');render();
}


/* ===== Shift (ditentukan admin) & izin/sakit ===== */
let AVAIL={loaded:false,group:null,upcoming:[],leaves:[],shifts:{}};
let LEAVE={type:'Sakit',from:'',to:'',reason:''};
async function loadAvail(){const j=await api('courier_schedule_get',{});if(j.ok){AVAIL=Object.assign({loaded:true},j.data);if(currentPage==='avail')render()}}
function setLeave(k,v){LEAVE[k]=v;if(k==='from'&&(!LEAVE.to||LEAVE.to<v)){LEAVE.to=v;render()}}
async function submitLeave(){
  const today=new Date().toISOString().slice(0,10);
  if(!LEAVE.from)LEAVE.from=today;if(!LEAVE.to)LEAVE.to=LEAVE.from;
  if(LEAVE.type==='Izin'&&!LEAVE.reason.trim()){toast('Tulis alasan izin.');return}
  const btn=$('#leaveBtn');btn.disabled=true;const j=await api('courier_leave_add',LEAVE);btn.disabled=false;
  if(!j.ok){toast(j.error||'Gagal mencatat');return}
  AVAIL=Object.assign({loaded:true},j.data);LEAVE={type:'Sakit',from:'',to:'',reason:''};
  toast(j.moved?`Tercatat. ${j.moved} pesananmu dialihkan, ${j.replaced} sudah mendapat kurir pengganti.`:'Tercatat. Kamu tidak akan mendapat pesanan pada tanggal itu.');render();
}
async function cancelLeave(id){const j=await api('courier_leave_cancel',{id});if(j.ok){AVAIL=Object.assign({loaded:true},j.data);toast('Izin dibatalkan. Kamu bisa menerima pesanan lagi.');render()}}
function pAvail(){
  const today=new Date().toISOString().slice(0,10),sh=AVAIL.shifts||{};
  const rows=AVAIL.upcoming.map(d=>{
    const lv=d.leave?`<span class="tag ${d.leave==='Sakit'?'red':'amber'}">${d.leave}</span>`:'';
    const tg=d.shift==='Libur'?'<span class="tag gray">Libur</span>':`<span class="tag">${d.shift}</span>`;
    return`<div class="schedule-row wide" style="grid-template-columns:130px 1fr auto"><div class="time"><strong>${d.day}</strong><div class="muted" style="font-size:12px">${d.date}</div></div><div>${tg} ${d.hours?`<span class="muted">${d.hours}</span>`:''}</div><div>${lv}</div></div>`}).join('');
  const leaves=AVAIL.leaves.map(l=>`<div class="schedule-row wide" style="grid-template-columns:90px 1fr auto"><div class="time"><span class="tag ${l.type==='Sakit'?'red':'amber'}">${l.type}</span></div><div><strong>${l.from}${l.to!==l.from?' s/d '+l.to:''}</strong><div class="muted" style="margin-top:3px;font-size:12px">${escapeHtml(l.reason||'-')}${l.status==='Dibatalkan'?' &middot; dibatalkan':''}</div></div><div>${l.status==='Aktif'&&l.to>=today?`<button class="btn small light" onclick="cancelLeave(${l.id})">Batalkan</button>`:''}</div></div>`).join('');
  return head('Shift & Izin','Shift kerjamu ditentukan oleh admin dan tidak bisa diubah sendiri (kerja Senin–Sabtu, Minggu libur). Ingin mengubah shift? Hubungi admin lewat menu Bantuan. Bila sakit/izin, pesananmu dialihkan otomatis ke kurir lain.')
  +((WALLET.accounts&&((WALLET.accounts['Transfer Bank']||{}).number||(WALLET.accounts['E-Wallet']||{}).number))?'':'<div class="notice"><div style="flex:1"><strong>Rekening belum diisi</strong><p>Isi rekening bank / e-wallet di menu Pendapatan & Rekening agar sistem bisa memilihmu.</p></div></div>')
  +`<div class="grid two-col"><section class="card"><div class="card-title"><h2>Shift 14 Hari ke Depan</h2></div><p class="muted" style="margin:0 0 10px;font-size:12px">Pagi ${(sh.Pagi||[])[0]||''}–${(sh.Pagi||[])[1]||''} · Siang ${(sh.Siang||[])[0]||''}–${(sh.Siang||[])[1]||''} (istirahat 12.00–13.00). Shift Pagi menerima pesanan jam 08.00–10.00 &amp; 10.00–12.00, shift Siang jam 13.00–15.00 &amp; 15.00–17.00. Kamu hanya mendapat pesanan pada jam shift-mu, dan pesanan dijemput pada tanggal &amp; jam yang dipilih pelanggan.</p>${rows||'<div class="empty">Memuat shift...</div>'}</section>`
  +`<section class="card"><div class="card-title"><h2>Lapor Sakit / Izin</h2></div><p class="sub" style="margin:0 0 10px">Pesanan yang sudah ditugaskan padamu (belum dijemput) pada tanggal itu langsung dialihkan ke kurir lain.</p>
    <div class="field"><label>Jenis</label><select onchange="setLeave('type',this.value)"><option ${LEAVE.type==='Sakit'?'selected':''}>Sakit</option><option ${LEAVE.type==='Izin'?'selected':''}>Izin</option></select></div>
    <div class="field"><label>Dari tanggal</label><input type="date" min="${today}" value="${LEAVE.from||today}" onchange="setLeave('from',this.value)"></div>
    <div class="field"><label>Sampai tanggal</label><input type="date" min="${LEAVE.from||today}" value="${LEAVE.to||LEAVE.from||today}" onchange="setLeave('to',this.value)"></div>
    <div class="field"><label>Alasan${LEAVE.type==='Izin'?' (wajib)':' (opsional)'}</label><input maxlength="255" value="${escapeHtml(LEAVE.reason)}" oninput="setLeave('reason',this.value)" placeholder="Contoh: demam, keperluan keluarga"></div>
    <button class="btn" id="leaveBtn" onclick="submitLeave()">Kirim ${LEAVE.type}</button></section></div>`
  +`<section class="card" style="margin-top:16px"><div class="card-title"><h2>Riwayat Sakit / Izin</h2></div>${leaves||'<div class="empty">Belum ada catatan sakit atau izin.</div>'}</section>`;
}

/* ===== Notifikasi ===== */
function pNotif(){
  const items=NOTIFS.items||[],un=NOTIFS.unread||0;
  return head('Notifikasi','Tugas baru, status pembayaran, dan pendapatan. Diperbarui otomatis.',un?'<button class="btn light" onclick="readNotif(0)">Tandai semua dibaca ('+un+')</button>':'')
  +`<div class="card">${items.length?items.map(n=>`<div class="notice" ${n.read?'':`style="background:#f0faf4;cursor:pointer" onclick="readNotif(${n.id})"`}><div class="task-icon"><img src="img/${/tugas|ditugaskan/i.test(n.title)?'package':'check'}.svg" alt=""></div><div style="flex:1"><strong>${escapeHtml(n.title)}</strong><p>${escapeHtml(n.message)}</p><small class="muted">${escapeHtml(String(n.at).slice(0,16))}</small></div>${n.read?'':'<span class="tag amber">Baru</span>'}</div>`).join(''):'<div class="empty">Belum ada notifikasi.</div>'}</div>`;
}
async function readNotif(id){const j=await api('notif_read',id?{id}:{all:true});if(j.ok){NOTIFS=j.data;updateBadges();if(currentPage==='notifications')render()}}
/* Ambil tugas & notifikasi terbaru dari server (tugas baru dari admin muncul tanpa refresh) */
let taskPollBusy=false;
async function pollTasks(){
  if(taskPollBusy||document.hidden)return;taskPollBusy=true;
  try{
    const r=await fetch('api.php?role=kurir&action=kurir_tasks');const j=await r.json();
    if(j.ok){
      let changed=false;const added=[];const ids=new Set(j.tasks.map(t=>t.id));
      j.tasks.forEach(st=>{
        const lt=tasks.find(t=>t.id===st.id);
        if(!lt){tasks.push(Object.assign({history:[],items:null},st));added.push(st);changed=true;return}
        ['payMethod','payStatus','nota','photo','cashReceivedAt','address','addressRaw','date','time','types','note','lat','km','phone','name','verified','pickupFee','courierFee','vehicle','payProof','payNote','paidToOther','payTotal'].forEach(k=>{if(JSON.stringify(lt[k])!==JSON.stringify(st[k])){lt[k]=st[k];changed=true}});
        if(FINAL.includes(st.status)&&lt.status!==st.status){lt.status=st.status;changed=true}
      });
      if(tasks.some(t=>!ids.has(t.id))){tasks=tasks.filter(t=>ids.has(t.id));changed=true}
      if(selectedTask&&!tasks.some(t=>t.id===selectedTask))selectedTask=tasks[0]?.id;
      const prev=new Set((NOTIFS.items||[]).map(n=>n.id));
      const fresh=(j.notif.items||[]).filter(n=>!n.read&&!prev.has(n.id));
      const notifChanged=JSON.stringify(j.notif)!==JSON.stringify(NOTIFS);
      NOTIFS=j.notif;
      if(fresh.length)toast('🔔 '+fresh[0].title);
      if(changed||notifChanged){
        updateBadges();
        const ae=document.activeElement;
        const typing=ae&&['INPUT','TEXTAREA','SELECT'].includes(ae.tagName);
        if(['dashboard','tasks','history','schedule','notifications','fees','income','detail'].includes(currentPage)&&!typing)render();
      }
    }
  }catch(e){}
  taskPollBusy=false;
}
setInterval(pollTasks,6000);
/* ===== Dialog konfirmasi (dipakai ganti foto & keluar akun) ===== */
let confirmAction=null;
function showConfirm(title,message,onAccept,icon,acceptLabel){
  $('#confirmTitle').textContent=title;$('#confirmMessage').textContent=message;
  const ic=document.querySelector('#confirmOverlay .confirm-icon');if(ic)ic.textContent=icon||'📷';
  const ok=$('#confirmAccept');ok.textContent=acceptLabel||'Iya';
  confirmAction=onAccept;ok.onclick=()=>{const fn=confirmAction;closeConfirm();if(fn)fn()};
  $('#confirmOverlay').classList.add('active');
}
function closeConfirm(){confirmAction=null;const o=$('#confirmOverlay');if(o)o.classList.remove('active')}

/* ===== Foto profil: konfirmasi -> pilih sumber -> kamera / galeri ===== */
let kurirStream=null;
function askChangePhoto(){showConfirm('Ganti Foto Profil','Apakah kamu ingin mengganti foto profil?',()=>$('#photoSourceOverlay').classList.add('active'))}
function closePhotoSource(){$('#photoSourceOverlay').classList.remove('active')}
function pickPhotoFile(capture){
  const inp=document.createElement('input');inp.type='file';inp.accept='image/jpeg,image/png,image/webp,image/*';
  if(capture)inp.setAttribute('capture','user');
  inp.onchange=()=>{const f=inp.files&&inp.files[0];if(f)uploadProfilePhotoNow(f)};
  inp.click();
}
function choosePhotoSource(src){
  closePhotoSource();
  if(src==='gallery'){pickPhotoFile(false);return}
  if(!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia){pickPhotoFile(true);return}
  $('#cameraPermissionOverlay').classList.add('active');
}
function denyKurirCamera(){$('#cameraPermissionOverlay').classList.remove('active')}
async function allowKurirCamera(){
  $('#cameraPermissionOverlay').classList.remove('active');
  try{
    kurirStream=await navigator.mediaDevices.getUserMedia({video:{facingMode:'user'},audio:false});
    $('#kurirCameraVideo').srcObject=kurirStream;$('#cameraCaptureOverlay').classList.add('active');
  }catch(e){toast('Gagal membuka kamera. Pilih foto dari galeri saja.');pickPhotoFile(false)}
}
function closeKurirCamera(){
  if(kurirStream){kurirStream.getTracks().forEach(t=>t.stop());kurirStream=null}
  const v=$('#kurirCameraVideo');if(v)v.srcObject=null;
  $('#cameraCaptureOverlay').classList.remove('active');
}
function captureKurirPhoto(){
  const v=$('#kurirCameraVideo');if(!v||!v.videoWidth){toast('Kamera belum siap, coba lagi.');return}
  const c=document.createElement('canvas');c.width=v.videoWidth;c.height=v.videoHeight;c.getContext('2d').drawImage(v,0,0,c.width,c.height);
  c.toBlob(b=>{closeKurirCamera();if(!b){toast('Gagal mengambil foto.');return}uploadProfilePhotoNow(new File([b],'foto-kurir.jpg',{type:'image/jpeg'}))},'image/jpeg',0.9);
}

/* ===== Halaman Profil Saya ===== */
function toggleSec(btn){btn.closest('.security-menu-item').classList.toggle('open')}
function secItem(icon,title,desc,panel){
  return`<div class="security-menu-item"><button type="button" class="security-menu-trigger" onclick="toggleSec(this)"><span class="security-menu-icon">${icon}</span><span class="security-menu-copy"><strong>${title}</strong><small>${desc}</small></span><span class="security-menu-arrow">›</span></button><div class="security-panel">${panel}</div></div>`;
}
function pProfile(){
  const photo=escapeHtml(ME.photo||DEF_KURIR);
  const pw=secItem('🔒','Ubah Kata Sandi','Gunakan kata sandi yang kuat dan unik',
    `<div class="field"><label>Kata sandi saat ini</label><input type="password" id="pwCur" autocomplete="current-password"></div><div class="field"><label>Kata sandi baru (min. 8 karakter)</label><input type="password" id="pwNew" autocomplete="new-password"></div><div class="field"><label>Ulangi kata sandi baru</label><input type="password" id="pwNew2" autocomplete="new-password"></div><button class="btn" type="button" onclick="changeKurirPassword()">Simpan Kata Sandi</button>`);
  const em=secItem('✉️','Ganti Email Login','Email yang dipakai untuk masuk',
    `<div class="field"><label>Email baru</label><input type="email" id="emNew" value="${escapeHtml(ME.email)}"></div><div class="field"><label>Kata sandi saat ini</label><input type="password" id="emPw" autocomplete="current-password"></div><button class="btn" type="button" onclick="changeKurirEmail()">Simpan Email</button>`);
  const out=`<div class="security-menu-item security-logout"><button type="button" class="security-menu-trigger" onclick="logoutKurir()"><span class="security-menu-icon">↪</span><span class="security-menu-copy"><strong>Keluar Akun</strong><small>Logout dari ReCycleHub</small></span><span class="security-menu-arrow">›</span></button></div>`;
  return head('Profil Saya','Kelola data akun dan keamanan kurir.')
  +`<div class="profile-page-wrap"><section class="card profile-info-card"><h2>Informasi Akun</h2>
    <div class="profile-photo-line"><div class="profile-photo-avatar"><img id="profilePreview" src="${photo}" alt="Foto profil" onerror="this.onerror=null;this.src='${DEF_KURIR}'"></div><div class="profile-photo-copy"><strong>Foto Profil</strong><button type="button" class="btn light small" onclick="askChangePhoto()">Ganti Foto</button><small>JPG, PNG, atau WEBP</small></div></div>
    <div class="field"><label>Kode Kurir</label><input value="${escapeHtml(ME.code)}" readonly></div>
    <div class="field"><label>Nama Lengkap</label><input id="pfName" value="${escapeHtml(ME.name)}" maxlength="100"></div>
    <div class="field"><label>Email</label><input value="${escapeHtml(ME.email)}" readonly></div>
    <div class="field"><label>Nomor Telepon</label><input id="pfPhone" value="${escapeHtml(ME.phone)}" inputmode="tel" maxlength="20" placeholder="08xxxxxxxxxx"></div>
    <button type="button" class="btn" onclick="saveKurirProfile()">Simpan Perubahan</button></section>
    <section class="card profile-security-card"><h2>Keamanan Akun</h2><p>Atur kata sandi dan akses akunmu.</p><div class="security-menu-list">${pw}${em}${out}</div></section></div>`;
}
async function saveKurirProfile(){
  const name=($('#pfName').value||'').trim(),phone=($('#pfPhone').value||'').trim();
  if(!name){toast('Nama wajib diisi.');return}
  if(!/^[0-9+\-\s]{8,20}$/.test(phone)){toast('Nomor telepon tidak valid (8-20 digit).');return}
  const fd=new FormData();fd.append('name',name);fd.append('phone',phone);
  const j=await api('kurir_profile',fd,true);
  if(!j.ok){toast(j.error||'Gagal menyimpan profil.');return}
  ME.name=name;ME.phone=phone;$('#topName').textContent=name;toast('Profil berhasil disimpan.');
}
async function changeKurirPassword(){
  const cur=$('#pwCur').value,n1=$('#pwNew').value,n2=$('#pwNew2').value;
  if(!cur||!n1){toast('Isi kata sandi saat ini dan kata sandi baru.');return}
  if(n1.length<8){toast('Kata sandi baru minimal 8 karakter.');return}
  if(n1!==n2){toast('Ulangi kata sandi baru dengan benar.');return}
  const j=await api('kurir_change_password',{current:cur,password:n1});
  if(!j.ok){toast(j.error||'Gagal mengubah kata sandi.');return}
  ['pwCur','pwNew','pwNew2'].forEach(i=>$('#'+i).value='');toast('Kata sandi berhasil diubah.');
}
async function changeKurirEmail(){
  const em=($('#emNew').value||'').trim().toLowerCase(),pw=$('#emPw').value;
  if(!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(em)){toast('Format email tidak valid.');return}
  if(!pw){toast('Masukkan kata sandi saat ini.');return}
  const j=await api('kurir_change_email',{email:em,password:pw});
  if(!j.ok){toast(j.error||'Gagal mengganti email.');return}
  ME.email=em;$('#emPw').value='';toast('Email berhasil diganti.');render();
}
function logoutKurir(){showConfirm('Keluar Akun','Kamu yakin ingin keluar dari akun kurir?',()=>{location.href='logout.php?role=kurir'},'↪','Keluar')}

/* ===== Halaman Bantuan ===== */
let supDraft='',supSig='';
function renderSupportK(d){
  const box=document.getElementById('supThread');if(!box)return;
  const sig=JSON.stringify(d.messages);if(sig===supSig&&box.querySelector('.sup-msg'))return;supSig=sig;
  if(!d.messages.length){box.innerHTML='<div class="sup-empty">Belum ada pertanyaan. Admin akan menjawab di sini.</div>';return}
  let last='';
  box.innerHTML=d.messages.map(m=>{const day=m.date!==last?'<div class="sup-day">'+escapeHtml(m.date)+'</div>':'';last=m.date;
    return day+'<div class="sup-msg '+(m.mine?'me':'adm')+'">'+(m.mine?'':'<b>Admin ReCycleHub</b>')+escapeHtml(m.text).replace(/\n/g,'<br>')+'<small>'+escapeHtml(m.time)+'</small></div>'}).join('');
  box.scrollTop=box.scrollHeight;
}
async function loadSupportK(open){
  try{const r=await fetch('api.php?role=kurir&action=support_data',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({open:!!open})});const j=await r.json();if(j.ok){supSig='';renderSupportK(j.data)}}catch(e){}
}
async function sendSupportK(){
  const f=document.getElementById('supText'),b=document.getElementById('supBtn'),text=(f.value||'').trim();if(!text)return;
  b.disabled=true;
  try{const r=await fetch('api.php?role=kurir&action=support_send',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({text})});const j=await r.json();
    if(!j.ok){toast(j.error||'Pertanyaan belum terkirim.');return}
    f.value='';supDraft='';supSig='';renderSupportK(j.data)}
  catch(e){toast('Tidak bisa terhubung ke server.')}finally{b.disabled=false}
}
setInterval(()=>{if(currentPage==='help'&&!document.hidden)loadSupportK(true)},8000);
function pHelp(){
  const pct=Math.round(COURIER_SHARE*100);
  const faq=[
    ['Bagaimana alur tugas penjemputan?','Admin menugaskan pesanan kepadamu, lalu kamu memperbarui status: Menuju Lokasi → Tiba di Lokasi → Sampah Dijemput → Selesai. Unggah bukti penjemputan sebelum menyelesaikan pesanan.'],
    ['Apa yang harus saya lakukan bila pembayaran Tunai?','Terima uang dari pelanggan sesuai nota, lalu serahkan ke kantor ReCycleHub. Admin mencatat “Uang Tunai Diterima” dan kamu mendapat notifikasi.'],
    ['Bagaimana pembayaran Transfer / E-Wallet?','Pembayaran sudah diperiksa admin. Kamu tidak perlu menagih uang ke pelanggan.'],
    ['Berapa pendapatan saya?','Kamu menerima '+pct+'% dari ongkos penjemputan (tarif kendaraan × jarak). Pelanggan membayar langsung ke rekeningmu, jadi tidak ada penarikan ke admin.'],
    ['Bagaimana pelanggan membayar ongkos?','Isi rekening bank / e-wallet di Pendapatan & Rekening. Pelanggan transfer ke rekeningmu lalu mengunggah bukti; kamu memeriksanya di Detail Pesanan dan menekan Konfirmasi bila sesuai, atau Belum Sesuai bila tidak. Pelanggan juga boleh membayar tunai langsung kepadamu saat penjemputan.'],
    ['Pesanan saya belum muncul?','Daftar diperbarui otomatis tiap beberapa detik. Jika belum ada, berarti admin belum menugaskan pesanan kepadamu.']
  ];
  return head('Bantuan','Pertanyaan yang sering diajukan kurir.')
  +`<div class="card">${faq.map(f=>`<div class="notice"><div style="flex:1"><strong>${escapeHtml(f[0])}</strong><p>${escapeHtml(f[1])}</p></div></div>`).join('')}</div>`
  +`<div class="card" style="margin-top:16px"><div class="card-title"><h2>Masih butuh bantuan?</h2></div><p class="sub">Tulis pertanyaanmu di bawah, admin ReCycleHub akan menjawab di sini. Untuk pesanan yang sedang berjalan, gunakan juga menu <b>Chat Pesanan</b>.</p></div>`
  +`<div class="card" style="margin-top:16px"><div class="card-title"><h2>Tanya Admin</h2></div><div id="supThread" class="sup-thread"><div class="sup-empty">Memuat percakapan...</div></div><div class="sup-form"><textarea id="supText" maxlength="1000" rows="2" placeholder="Tulis pertanyaan atau kendalamu..." oninput="supDraft=this.value">${escapeHtml(supDraft)}</textarea><button class="btn" id="supBtn" onclick="sendSupportK()">Kirim</button></div></div>`;
}

/* ===== Navigasi & render ===== */
const PAGES={dashboard:pDashboard,tasks:pTasks,detail:pDetail,proof:pProof,confirm:pConfirm,history:pHistory,schedule:pSchedule,avail:pAvail,chat:pChat,fees:pFees,income:pIncome,notifications:pNotif,profile:pProfile,help:pHelp};
const AFTER={avail:()=>{if(!AVAIL.loaded)loadAvail()},tasks:aTasks,history:aHistory,chat:aChat,confirm:()=>refreshConfirm(),help:()=>loadSupportK(true)};
const NAV_OF={detail:'tasks',proof:'tasks',confirm:'tasks'};
function updateBadges(){const n=(NOTIFS&&NOTIFS.unread)||0,b=$('#notifBadge'),d=$('#topDot');if(b){b.textContent=n;b.style.display=n?'':'none'}if(d)d.style.display=n?'':'none'}
function setPage(page){currentPage=page;if(page==='income'||page==='dashboard')loadWallet();if(page==='avail')loadAvail();if(page!=='fees'&&page!=='income')selectedFee=null;document.querySelectorAll('#nav button').forEach(b=>b.classList.toggle('active',b.dataset.page===(NAV_OF[page]||page)));$('#sidebar').classList.remove('open');render()}
function openDetail(id){selectedTask=id;setPage('detail')}
function openProof(id){const t=task(id);if(t&&!['Tiba di Lokasi','Sampah Dijemput'].includes(t.status)){toast('Bukti penjemputan baru bisa diunggah setelah statusmu "Tiba di Lokasi".','error');return}selectedTask=id;setPage('proof')}
function openConfirm(id){selectedTask=id;setPage('confirm')}
function openChat(id){const th=threadFor(id),keys=Object.keys(chats);if(!th&&!keys.length){setPage('tasks');return}selectedChat=th?th.key:keys[0];setPage('chat')}
/* Simpan halaman aktif di URL (#halaman/kodePesanan) supaya refresh tetap di halaman yang sama */
const TASK_PAGES=['detail','proof','confirm'];
function saveNav(){
  const id=TASK_PAGES.includes(currentPage)?selectedTask:(currentPage==='chat'?selectedChat:'');
  try{history.replaceState(null,'','#'+currentPage+(id?'/'+encodeURIComponent(id):''))}catch(e){}
}
function restoreNav(){
  const [pg,rawId]=decodeURIComponent(location.hash.slice(1)).split('/');
  if(!PAGES[pg])return'dashboard';
  const id=rawId||'';
  if(TASK_PAGES.includes(pg)){if(!tasks.some(t=>t.id===id))return'tasks';selectedTask=id}
  if(pg==='chat'&&id)selectedChat=id;
  return pg;
}
function render(){
  if(!tasks.length&&['detail','proof','confirm'].includes(currentPage))currentPage='tasks';
  saveNav();
  $('#crumb').textContent='Panel Kurir / '+(PAGE_TITLES[currentPage]||'Beranda');
  updateBadges();
  try{$('#content').innerHTML=(PAGES[currentPage]||pDashboard)();$('#content').dataset.ok='1'}
  catch(err){console.error(err);$('#content').innerHTML='<div class="card"><h2 style="margin:0 0 8px">Halaman gagal ditampilkan</h2><p class="sub">'+escapeHtml(err.message||err)+'</p><button class="btn" onclick="location.reload()">Muat ulang</button></div>';return}
  const after=AFTER[currentPage];if(after)after();
}
setInterval(pollChat,5000);
$('#nav').addEventListener('click',e=>{let b=e.target.closest('button[data-page]');if(b)setPage(b.dataset.page)});
$('#menuBtn').onclick=()=>$('#sidebar').classList.toggle('open');
$('#topNotif').onclick=()=>setPage('notifications');
$('#topProfile').onclick=()=>setPage('profile');
$('#topName').textContent=ME.name;
$('#topId').textContent=ME.code;
$('#topAvatar').src=ME.photo||DEF_KURIR;
setPage(restoreNav());
</script>
</body>
</html>