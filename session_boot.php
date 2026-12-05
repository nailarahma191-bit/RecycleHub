<?php
// Sesi terpisah per peran (admin / kurir / user).
// Sebelumnya semua peran memakai satu cookie PHPSESSID, sehingga login sebagai kurir/user di tab lain
// menimpa sesi admin di browser yang sama -> muncul "Sesi habis atau tidak diizinkan".
// Sekarang tiap peran punya cookie sendiri (RH_ADMIN, RH_KURIR, RH_USER) dan bisa aktif bersamaan.

const RH_ROLES = ['admin', 'kurir', 'user'];

function rh_role_from_request(): string {
    if (defined('RH_ROLE') && in_array(RH_ROLE, RH_ROLES, true)) return RH_ROLE;
    $r = (string)($_GET['role'] ?? '');
    if (in_array($r, RH_ROLES, true)) return $r;
    // Cadangan: tebak dari halaman asal permintaan
    $path = (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
    $page = basename($path);
    if (in_array($page, ['re_admin.php', 'admin_login.php'], true)) return 'admin';
    if (in_array($page, ['re_kurir.php', 'kurir_login.php', 'daftar_kurir.php'], true)) return 'kurir';
    return 'user';
}

function rh_session_start(?string $role = null): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (!in_array($role, RH_ROLES, true)) $role = rh_role_from_request();
    @ini_set('session.gc_maxlifetime', '86400'); // sesi bertahan 24 jam sejak aktivitas terakhir
    session_name('RH_' . strtoupper($role));
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

// Pindah ke sesi peran lain (mis. kurir yang login lewat form login user).
function rh_session_switch(string $role): void {
    if (!in_array($role, RH_ROLES, true)) return;
    if (session_status() === PHP_SESSION_ACTIVE && session_name() === 'RH_' . strtoupper($role)) return;
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    session_id(session_create_id());
    session_name('RH_' . strtoupper($role));
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
