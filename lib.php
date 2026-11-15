<?php
// Fungsi bantu bersama: dipakai api.php, pesan_proses.php, re_admin.php, re_kurir.php, re_user.php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/koneksi.php';

function json_out($arr, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit();
}

function require_role_json($role) {
    if (($_SESSION['role'] ?? '') !== $role) {
        json_out(['ok' => false, 'error' => 'Sesi habis atau tidak diizinkan. Silakan login ulang.'], 403);
    }
}

function js_json($data) {
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

function db_all($conn, $sql, $types = '', $params = []) {
    $st = mysqli_prepare($conn, $sql);
    if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
    mysqli_stmt_execute($st);
    $res = mysqli_stmt_get_result($st);
    $rows = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($st);
    return $rows;
}

function db_one($conn, $sql, $types = '', $params = []) {
    $rows = db_all($conn, $sql, $types, $params);
    return $rows[0] ?? null;
}

function db_exec($conn, $sql, $types = '', $params = []) {
    $st = mysqli_prepare($conn, $sql);
    if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$params);
    mysqli_stmt_execute($st);
    $r = ['id' => mysqli_insert_id($conn), 'affected' => mysqli_stmt_affected_rows($st)];
    mysqli_stmt_close($st);
    return $r;
}

function setting($conn, $key, $default) {
    $r = db_one($conn, "SELECT setting_value FROM settings WHERE setting_key = ?", 's', [$key]);
    return $r ? $r['setting_value'] : $default;
}

// Status di database -> label sederhana untuk halaman admin
function admin_status($s) {
    if ($s === 'Menunggu Konfirmasi') return 'Menunggu';
    if ($s === 'Selesai') return 'Selesai';
    if ($s === 'Ditolak' || $s === 'Dibatalkan') return 'Ditolak';
    return 'Diproses';
}

// Ambil pesanan lengkap dengan nama pelanggan, kurir, dan jenis sampah
function order_rows($conn, $where = '1=1', $types = '', $params = []) {
    $sql = "SELECT o.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone,
                   cu.name AS courier_name, cu.phone AS courier_phone,
                   (SELECT GROUP_CONCAT(wt.name ORDER BY wt.name SEPARATOR ', ')
                      FROM order_items oi JOIN waste_types wt ON wt.id = oi.waste_type_id
                     WHERE oi.order_id = o.id) AS types
              FROM orders o
              JOIN users u ON u.id = o.user_id
              LEFT JOIN couriers c ON c.id = o.courier_id
              LEFT JOIN users cu ON cu.id = c.user_id
             WHERE $where
             ORDER BY o.created_at DESC, o.id DESC";
    return db_all($conn, $sql, $types, $params);
}

function award_points($conn, $o) {
    $w = $o['actual_weight'] !== null ? (float)$o['actual_weight'] : (float)$o['estimated_weight'];
    $pts = (int)floor($w * (int)setting($conn, 'points_per_kg', 10));
    db_exec($conn, "UPDATE users SET total_weight = total_weight + ?, points = points + ? WHERE id = ?",
        'dii', [$w, $pts, $o['user_id']]);
    db_exec($conn, "INSERT INTO point_transactions (user_id, order_id, points, description) VALUES (?, ?, ?, ?)",
        'iiis', [$o['user_id'], $o['id'], $pts, 'Poin penjemputan ' . $o['order_code']]);
}

// Ubah status pesanan + catat riwayat + notifikasi ke pelanggan (+ poin saat selesai)
function set_status($conn, $orderId, $new, $byUserId = null) {
    $o = db_one($conn, "SELECT * FROM orders WHERE id = ?", 'i', [$orderId]);
    if (!$o) return false;
    $old = $o['status'];
    if ($old === $new) return true;
    if ($new === 'Selesai') award_points($conn, $o);
    db_exec($conn, "UPDATE orders SET status = ? WHERE id = ?", 'si', [$new, $orderId]);
    db_exec($conn, "INSERT INTO order_status_logs (order_id, status, changed_by) VALUES (?, ?, ?)",
        'isi', [$orderId, $new, $byUserId]);
    db_exec($conn, "INSERT INTO notifications (user_id, target_role, title, message, type) VALUES (?, 'user', ?, ?, 'Pesanan')",
        'iss', [$o['user_id'], 'Status pesanan ' . $o['order_code'], 'Status pesananmu sekarang: ' . $new]);
    return true;
}

function current_user_row($conn) {
    if (empty($_SESSION['email'])) return null;
    return db_one($conn, "SELECT * FROM users WHERE email = ?", 's', [$_SESSION['email']]);
}

// Data lengkap untuk halaman admin (dipakai re_admin.php saat load dan setelah tiap perubahan)
function admin_payload($conn) {
    $users = db_all($conn, "SELECT id, name, email, COALESCE(phone,'') AS phone, status FROM users WHERE role = 'user' ORDER BY id");
    foreach ($users as &$u) $u['id'] = (int)$u['id'];

    $orders = [];
    foreach (order_rows($conn) as $o) {
        $w = $o['actual_weight'] !== null ? (float)$o['actual_weight'] : (float)$o['estimated_weight'];
        $orders[] = [
            'id' => $o['order_code'], 'user' => $o['user_name'], 'type' => $o['types'] ?? '-',
            'weight' => $w, 'address' => $o['address'] . ', ' . $o['district'],
            'date' => $o['pickup_date'], 'time' => $o['pickup_time'],
            'status' => admin_status($o['status']), 'rawStatus' => $o['status'],
            'courierId' => $o['courier_id'] ? (int)$o['courier_id'] : '',
            'courier' => $o['courier_name'] ?? '',
        ];
    }

    $staff = db_all($conn, "SELECT c.id, u.name, COALESCE(u.phone,'') AS phone, u.email, c.status,
            (SELECT COUNT(*) FROM orders o WHERE o.courier_id = c.id AND o.status NOT IN ('Selesai','Ditolak','Dibatalkan')) AS tasks
        FROM couriers c JOIN users u ON u.id = c.user_id ORDER BY c.id");
    foreach ($staff as &$s) { $s['id'] = (int)$s['id']; $s['tasks'] = (int)$s['tasks']; }

    $prices = db_all($conn, "SELECT id, name, COALESCE(category,'') AS category, price_per_kg AS price, unit, status FROM waste_types ORDER BY id");
    foreach ($prices as &$p) { $p['id'] = (int)$p['id']; $p['price'] = (int)$p['price']; }

    $admins = db_all($conn, "SELECT id, name, email, COALESCE(admin_level,'Admin') AS role, status FROM users WHERE role = 'admin' ORDER BY id");
    foreach ($admins as &$a) $a['id'] = (int)$a['id'];

    $weighings = [];
    foreach (db_all($conn, "SELECT w.id, o.order_code, wt.name AS type, w.weight, w.value, DATE(w.weighed_at) AS d
            FROM weighings w JOIN orders o ON o.id = w.order_id JOIN waste_types wt ON wt.id = w.waste_type_id
            ORDER BY w.id") as $w) {
        $weighings[] = ['id' => 'TIM-' . str_pad($w['id'], 3, '0', STR_PAD_LEFT), 'order' => $w['order_code'],
            'type' => $w['type'], 'weight' => (float)$w['weight'], 'value' => (int)$w['value'], 'date' => $w['d']];
    }

    return ['users' => $users, 'orders' => $orders, 'staff' => $staff, 'prices' => $prices, 'admins' => $admins, 'weighings' => $weighings];
}

function valid_email_unique($conn, $email, $exceptId) {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(['ok' => false, 'error' => 'Format email tidak valid.']);
    $dup = db_one($conn, "SELECT id FROM users WHERE email = ? AND id <> ?", 'si', [$email, (int)$exceptId]);
    if ($dup) json_out(['ok' => false, 'error' => 'Email sudah dipakai akun lain.']);
}

// Percakapan (per pesanan yang sudah punya kurir) untuk user atau kurir yang sedang login
function chat_payload($conn) {
    $me = current_user_row($conn);
    if (!$me) return [];
    if ($me['role'] === 'user') {
        $orders = order_rows($conn, "o.user_id = ? AND o.courier_id IS NOT NULL", 'i', [$me['id']]);
    } else {
        $c = db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
        $orders = $c ? order_rows($conn, "o.courier_id = ?", 'i', [$c['id']]) : [];
    }
    $out = [];
    foreach ($orders as $o) {
        $msgs = [];
        foreach (db_all($conn, "SELECT sender_id, message, created_at FROM messages WHERE order_id = ? ORDER BY id", 'i', [$o['id']]) as $m) {
            $msgs[] = ['mine' => (int)$m['sender_id'] === (int)$me['id'], 'text' => $m['message'],
                       'time' => date('H:i', strtotime($m['created_at']))];
        }
        $isUser = $me['role'] === 'user';
        $out[] = [
            'code' => $o['order_code'],
            'title' => $isUser ? ($o['courier_name'] ?? 'Kurir') : $o['user_name'],
            'phone' => $isUser ? ($o['courier_phone'] ?? '') : ($o['user_phone'] ?? ''),
            'status' => $o['status'], 'types' => $o['types'] ?? '', 'messages' => $msgs,
        ];
    }
    return $out;
}