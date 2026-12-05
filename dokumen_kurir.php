<?php
define('RH_ROLE', 'admin');
require_once __DIR__.'/lib.php';
if(($_SESSION['role']??'')!=='admin'){http_response_code(403);exit('Akses ditolak');}
$id=(int)($_GET['id']??0);$type=$_GET['type']??'';$col=$type==='ktp'?'ktp_path':($type==='kk'?'kk_path':null);if(!$col){http_response_code(400);exit('Dokumen tidak valid');}
$a=db_one($conn,"SELECT $col AS path FROM courier_applications WHERE id=?",'i',[$id]);if(!$a||!$a['path']){http_response_code(404);exit('Dokumen tidak ditemukan');}
$base=realpath(__DIR__.'/private_documents');$file=realpath(__DIR__.'/'.$a['path']);if(!$base||!$file||strpos($file,$base.DIRECTORY_SEPARATOR)!==0){http_response_code(404);exit('Dokumen tidak ditemukan');}
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file);if(!in_array($mime,['image/jpeg','image/png','image/webp'],true)){http_response_code(415);exit('Format tidak didukung');}
header('Content-Type: '.$mime);header('Content-Length: '.filesize($file));header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');readfile($file);
