<?php
define('RH_ROLE', 'kurir');
require_once __DIR__ . '/lib.php';
// Tampilkan peringatan di halaman (bukan alert browser). Tombol "Kembali" memakai history.back() agar isian form tetap ada.
function fail_reg($m){
    $msg=htmlspecialchars((string)$m,ENT_QUOTES,'UTF-8');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Pendaftaran Belum Berhasil - ReCycleHub</title><style>'
        .'*{box-sizing:border-box}body{margin:0;min-height:100vh;font-family:"Plus Jakarta Sans",Arial,Helvetica,sans-serif;background:#f0f6f2;color:#173f32}'
        .'.ov{position:fixed;inset:0;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(16,45,36,.58);backdrop-filter:blur(7px)}'
        .'.md{position:relative;width:min(100%,420px);overflow:hidden;background:#fff;border:1px solid #e2eee6;border-radius:25px;padding:30px 28px 26px;text-align:center;box-shadow:0 22px 65px rgba(6,44,31,.22);animation:in .22s ease-out}'
        .'.md:before{content:"";position:absolute;left:0;right:0;top:0;height:6px;background:#f2b8b0}'
        .'.ic{width:72px;height:72px;display:grid;place-items:center;margin:4px auto 18px;border-radius:22px;background:#fff0ed;border:1px solid #f3ceca;color:#d64b38;font-size:36px;font-weight:800}'
        .'h1{margin:0 0 10px;color:#123f30;font-size:22px;font-weight:800}p{margin:0;color:#718078;font-size:14px;line-height:1.7}'
        .'button{width:100%;max-width:210px;margin:24px auto 0;border:0;border-radius:12px;padding:14px 20px;background:#11845e;color:#fff;font:800 14px inherit;cursor:pointer;box-shadow:0 8px 18px rgba(17,132,94,.2)}button:hover{background:#0d704f}'
        .'@keyframes in{from{opacity:0;transform:translateY(10px) scale(.98)}to{opacity:1;transform:none}}'
        .'</style></head><body><main class="ov"><section class="md" role="alertdialog" aria-modal="true" aria-labelledby="t">'
        .'<div class="ic" aria-hidden="true">!</div><h1 id="t">Pendaftaran Belum Berhasil</h1><p>'.$msg.'</p>'
        .'<button type="button" autofocus onclick="history.length>1?history.back():location.href=\'daftar_kurir.php\'">Kembali ke Formulir</button>'
        .'</section></main></body></html>';
    exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST') {header('Location: daftar_kurir.php');exit;}
$name=trim($_POST['name']??'');$email=strtolower(trim($_POST['email']??''));$phone=trim($_POST['phone']??'');$nik=preg_replace('/\D/','',$_POST['nik']??'');$address=trim($_POST['address']??'');$pw=$_POST['password']??'';
if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('/^[0-9]{16}$/',$nik)||$address===''||!preg_match('/^[0-9+\-\s]{8,20}$/',$phone)) fail_reg('Periksa kembali data diri. NIK harus 16 digit.');
if(strlen($pw)<8||$pw!==($_POST['password2']??'')) fail_reg('Password minimal 8 karakter dan harus sama.');
// Rekening bank DAN e-wallet wajib: user membayar ongkos langsung ke nomor ini.
$acc=[];
foreach(['bank'=>'rekening bank','ew'=>'e-wallet'] as $k=>$label){
    $pv=mb_substr(trim($_POST[$k.'_provider']??''),0,50);$nm=trim($_POST[$k.'_number']??'');$hd=mb_substr(trim($_POST[$k.'_holder']??''),0,100);
    if($pv===''||$nm===''||$hd==='') fail_reg('Nama, nomor, dan nama pemilik '.$label.' wajib diisi.');
    if(!preg_match('/^[0-9][0-9\s\-]{4,29}$/',$nm)) fail_reg('Nomor '.$label.' tidak valid (5-30 angka).');
    $acc[$k]=[$pv,$nm,$hd];
}
if(db_one($conn,'SELECT id FROM users WHERE email=?','s',[$email])) fail_reg('Email sudah terdaftar.');
$hash=hash('sha256',$nik);
if(db_one($conn,"SELECT id FROM courier_applications WHERE (email=? OR nik_hash=?) AND status IN ('Menunggu Verifikasi','Disetujui','Diblokir')",'ss',[$email,$hash]) || db_one($conn,"SELECT id FROM couriers WHERE nik_hash=?",'s',[$hash])) fail_reg('Email atau identitas ini sudah pernah digunakan untuk pendaftaran kurir.');
$dir=__DIR__.'/private_documents'; if(!is_dir($dir)&&!mkdir($dir,0700,true)) fail_reg('Folder dokumen tidak dapat dibuat.');
function save_doc($key,$prefix,$dir){$f=$_FILES[$key]??null;if(!$f||$f['error']!==UPLOAD_ERR_OK||$f['size']>5*1024*1024) fail_reg('Dokumen '.$key.' wajib diunggah dan maksimal 5 MB.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;if(!$ext)fail_reg('Dokumen harus berupa JPG, PNG, atau WEBP.');$name=$prefix.'_'.bin2hex(random_bytes(16)).'.'.$ext;$dest=$dir.'/'.$name;if(!move_uploaded_file($f['tmp_name'],$dest))fail_reg('Gagal menyimpan dokumen.');chmod($dest,0600);return 'private_documents/'.$name;}
$ktp=save_doc('ktp','ktp',$dir);$kk=save_doc('kk','kk',$dir);
try{db_exec($conn,"INSERT INTO courier_applications (name,email,phone,address,nik_hash,ktp_path,kk_path,pass_hash,bank_provider,bank_number,bank_holder,ew_provider,ew_number,ew_holder) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",'ssssssssssssss',[$name,$email,$phone,$address,$hash,$ktp,$kk,password_hash($pw,PASSWORD_DEFAULT),$acc['bank'][0],$acc['bank'][1],$acc['bank'][2],$acc['ew'][0],$acc['ew'][1],$acc['ew'][2]]);}catch(Throwable $e){@unlink(__DIR__.'/'.$ktp);@unlink(__DIR__.'/'.$kk);fail_reg('Pendaftaran gagal. Periksa apakah email atau identitas sudah pernah didaftarkan.');}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pendaftaran Berhasil - ReCycleHub</title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;font-family:Arial,Helvetica,sans-serif;background:#f0f6f2;color:#173f32}
.success-overlay{position:fixed;inset:0;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(16,45,36,.58);backdrop-filter:blur(7px);-webkit-backdrop-filter:blur(7px)}
.success-modal{position:relative;width:min(100%,420px);overflow:hidden;background:#fff;border:1px solid #e2eee6;border-radius:25px;padding:30px 28px 26px;text-align:center;box-shadow:0 22px 65px rgba(6,44,31,.22);animation:modalIn .22s ease-out}
.success-modal:before{content:"";position:absolute;left:0;right:0;top:0;height:6px;background:#9fe2bb}
.success-icon{width:72px;height:72px;display:grid;place-items:center;margin:4px auto 18px;border-radius:22px;background:#e8f8ee;border:1px solid #ccebd7;color:#11845e;font-size:36px;font-weight:800}
h1{margin:0 0 10px;color:#123f30;font-size:22px;font-weight:800}
p{margin:0;color:#718078;font-size:14px;line-height:1.7}
button{width:100%;max-width:190px;margin:24px auto 0;border:0;border-radius:12px;padding:14px 20px;background:#11845e;color:#fff;font-size:14px;font-weight:800;cursor:pointer;box-shadow:0 8px 18px rgba(17,132,94,.2);transition:.2s}
button:hover{background:#0d704f;transform:translateY(-1px)}
@keyframes modalIn{from{opacity:0;transform:translateY(10px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
@media(max-width:480px){.success-modal{padding:27px 20px 22px}}
</style>
</head>
<body>
<main class="success-overlay">
  <section class="success-modal" role="dialog" aria-modal="true" aria-labelledby="successTitle">
    <div class="success-icon" aria-hidden="true">✓</div>
    <h1 id="successTitle">Pendaftaran Berhasil!</h1>
    <p>Pendaftaran kurirmu berhasil dikirim. Silakan tunggu pemeriksaan admin sebelum login.</p>
    <button type="button" onclick="window.location.href='kurir_login.php'">Mengerti</button>
  </section>
</main>
</body>
</html>
