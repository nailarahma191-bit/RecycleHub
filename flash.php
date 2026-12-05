<?php
// Pesan sementara (flash message) yang ditampilkan di dalam halaman.
// Dipakai sebagai pengganti alert() bawaan browser ("localhost says ...").
require_once __DIR__ . '/session_boot.php'; rh_session_start();

/** Simpan pesan untuk ditampilkan sekali di halaman berikutnya. $type: error | warning | success | info */
function flash_set(string $type, string $title, string $message, array $old = []): void {
    $_SESSION['flash'] = ['type' => $type, 'title' => $title, 'message' => $message, 'old' => $old];
}

/** Ambil pesan lalu hapus, sehingga tidak muncul lagi saat halaman di-refresh. */
function flash_take(): ?array {
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($f) ? $f : null;
}

/** Kotak peringatan untuk halaman login berdiri sendiri (admin & kurir). */
function flash_alert_html(?array $f): string {
    if (!$f) return '';
    $icons = ['error' => '!', 'warning' => '!', 'success' => '✓', 'info' => 'i'];
    $type  = isset($icons[$f['type']]) ? $f['type'] : 'info';
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    return '<div class="auth-alert auth-alert--' . $type . '" role="alert">'
         . '<span class="auth-alert__icon" aria-hidden="true">' . $icons[$type] . '</span>'
         . '<div><strong>' . $h($f['title']) . '</strong><span>' . $h($f['message']) . '</span></div></div>';
}
