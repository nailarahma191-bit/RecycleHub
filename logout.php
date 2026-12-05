<?php
require_once __DIR__ . '/session_boot.php';
rh_session_start(); // hanya keluar dari sesi peran yang sedang dipakai (?role=admin|kurir|user)
$_SESSION = [];
session_destroy();
header("Location: re_user.php");
exit();
?>