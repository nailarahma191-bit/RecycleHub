<?php
// Endpoint JSON untuk halaman admin & kurir
require_once __DIR__ . '/lib.php';

$action = $_GET['action'] ?? '';
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];


const DEFAULT_PASS = 'recycle123';

try {
    switch ($action) {

    case 'admin_data':
        require_role_json('admin');
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'user_save': // tambah / edit pengguna (juga dipakai untuk aktif/nonaktif)
        require_role_json('admin');
        $id = (int)($in['id'] ?? 0);
        $name = trim($in['name'] ?? ''); $email = strtolower(trim($in['email'] ?? ''));
        $phone = trim($in['phone'] ?? ''); $status = ($in['status'] ?? '') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';
        if ($name === '') json_out(['ok' => false, 'error' => 'Nama wajib diisi.']);
        valid_email_unique($conn, $email, $id);
        if ($id) {
            db_exec($conn, "UPDATE users SET name=?, email=?, phone=?, status=? WHERE id=? AND role='user'", 'ssssi', [$name, $email, $phone, $status, $id]);
        } else {
            db_exec($conn, "INSERT INTO users (name,email,phone,pass,role,status) VALUES (?,?,?,?, 'user', ?)",
                'sssss', [$name, $email, $phone, password_hash(DEFAULT_PASS, PASSWORD_DEFAULT), $status]);
        }
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'admin_save':
        require_role_json('admin');
        $id = (int)($in['id'] ?? 0);
        $name = trim($in['name'] ?? ''); $email = strtolower(trim($in['email'] ?? ''));
        $level = in_array($in['role'] ?? '', ['Super Admin', 'Admin', 'Operator'], true) ? $in['role'] : 'Admin';
        $status = ($in['status'] ?? '') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';
        if ($name === '') json_out(['ok' => false, 'error' => 'Nama wajib diisi.']);
        valid_email_unique($conn, $email, $id);
        if ($id) {
            $me = current_user_row($conn);
            if ($me && (int)$me['id'] === $id && $status === 'Nonaktif') json_out(['ok' => false, 'error' => 'Kamu tidak bisa menonaktifkan akunmu sendiri.']);
            db_exec($conn, "UPDATE users SET name=?, email=?, admin_level=?, status=? WHERE id=? AND role='admin'", 'ssssi', [$name, $email, $level, $status, $id]);
        } else {
            db_exec($conn, "INSERT INTO users (name,email,pass,role,admin_level,status) VALUES (?,?,?, 'admin', ?, 'Aktif')",
                'ssss', [$name, $email, password_hash(DEFAULT_PASS, PASSWORD_DEFAULT), $level]);
        }
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'staff_save': // tambah / edit kurir
        require_role_json('admin');
        $id = (int)($in['id'] ?? 0);
        $name = trim($in['name'] ?? ''); $phone = trim($in['phone'] ?? '');
        $status = ($in['status'] ?? '') === 'Tidak aktif' ? 'Tidak aktif' : 'Aktif';
        if ($name === '') json_out(['ok' => false, 'error' => 'Nama wajib diisi.']);
        $ustat = $status === 'Aktif' ? 'Aktif' : 'Nonaktif';
        if ($id) {
            db_exec($conn, "UPDATE users u JOIN couriers c ON c.user_id = u.id SET u.name=?, u.phone=?, c.status=?, u.status=? WHERE c.id=?", 'ssssi', [$name, $phone, $status, $ustat, $id]);
        } else {
            $email = strtolower(trim($in['email'] ?? ''));
            valid_email_unique($conn, $email, 0);
            $pass = trim($in['password'] ?? '');
            if ($pass === '') $pass = DEFAULT_PASS;
            if (strlen($pass) < 6) json_out(['ok' => false, 'error' => 'Kata sandi minimal 6 karakter.']);
            $uid = db_exec($conn, "INSERT INTO users (name,email,phone,pass,role,status) VALUES (?,?,?,?, 'kurir', ?)",
                'sssss', [$name, $email, $phone, password_hash($pass, PASSWORD_DEFAULT), $ustat])['id'];
            $next = (int)db_one($conn, "SELECT COALESCE(MAX(id),0)+1 AS n FROM couriers")['n'];
            db_exec($conn, "INSERT INTO couriers (user_id, courier_code, status) VALUES (?,?,?)",
                'iss', [$uid, 'KUR-' . str_pad($next, 3, '0', STR_PAD_LEFT), $status]);
        }
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'price_save':
        require_role_json('admin');
        $id = (int)($in['id'] ?? 0);
        $name = trim($in['name'] ?? ''); $cat = trim($in['category'] ?? '');
        $price = max(0, (int)($in['price'] ?? 0));
        $unit = ($in['unit'] ?? '') === 'Gram' ? 'Gram' : 'Kg';
        $status = ($in['status'] ?? '') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';
        if ($name === '') json_out(['ok' => false, 'error' => 'Nama jenis sampah wajib diisi.']);
        $dup = db_one($conn, "SELECT id FROM waste_types WHERE name = ? AND id <> ?", 'si', [$name, $id]);
        if ($dup) json_out(['ok' => false, 'error' => 'Nama jenis sampah sudah ada.']);
        if ($id) {
            db_exec($conn, "UPDATE waste_types SET name=?, category=?, price_per_kg=?, unit=?, status=? WHERE id=?", 'ssissi', [$name, $cat, $price, $unit, $status, $id]);
        } else {
            db_exec($conn, "INSERT INTO waste_types (name,category,price_per_kg,unit,status) VALUES (?,?,?,?,?)", 'ssiss', [$name, $cat, $price, $unit, $status]);
        }
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'order_update': // ubah status + tugaskan kurir
        require_role_json('admin');
        $me = current_user_row($conn);
        $code = $in['code'] ?? ''; $status = $in['status'] ?? ''; $cid = (int)($in['courier_id'] ?? 0);
        $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ?", 's', [$code]);
        if (!$o) json_out(['ok' => false, 'error' => 'Pesanan tidak ditemukan.']);
        $progress = ['Menuju Lokasi', 'Tiba di Lokasi', 'Sampah Dijemput'];
        if ($status === 'Menunggu') {
            db_exec($conn, "UPDATE orders SET courier_id = NULL WHERE id = ?", 'i', [$o['id']]);
            set_status($conn, $o['id'], 'Menunggu Konfirmasi', $me['id'] ?? null);
        } elseif ($status === 'Diproses') {
            if ($cid) {
                db_exec($conn, "UPDATE orders SET courier_id = ? WHERE id = ?", 'ii', [$cid, $o['id']]);
                if (!in_array($o['status'], $progress, true)) set_status($conn, $o['id'], 'Ditugaskan', $me['id'] ?? null);
            } else {
                set_status($conn, $o['id'], 'Diproses', $me['id'] ?? null);
            }
        } elseif ($status === 'Selesai') {
            if ($cid) db_exec($conn, "UPDATE orders SET courier_id = ? WHERE id = ?", 'ii', [$cid, $o['id']]);
            db_exec($conn, "UPDATE orders SET verified = 'Terverifikasi' WHERE id = ?", 'i', [$o['id']]);
            set_status($conn, $o['id'], 'Selesai', $me['id'] ?? null);
        } elseif ($status === 'Ditolak') {
            set_status($conn, $o['id'], 'Ditolak', $me['id'] ?? null);
        } else {
            json_out(['ok' => false, 'error' => 'Status tidak dikenal.']);
        }
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'weigh_add':
        require_role_json('admin');
        $me = current_user_row($conn);
        $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ?", 's', [$in['order'] ?? '']);
        $wt = db_one($conn, "SELECT * FROM waste_types WHERE name = ?", 's', [$in['type'] ?? '']);
        $weight = (float)($in['weight'] ?? 0);
        if (!$o || !$wt || $weight <= 0) json_out(['ok' => false, 'error' => 'Data penimbangan tidak lengkap.']);
        $value = (int)round($weight * (int)$wt['price_per_kg']);
        db_exec($conn, "INSERT INTO weighings (order_id, courier_id, waste_type_id, weight, price_per_kg, value) VALUES (?,?,?,?,?,?)",
            'iiidii', [$o['id'], $o['courier_id'], $wt['id'], $weight, $wt['price_per_kg'], $value]);
        db_exec($conn, "UPDATE orders SET actual_weight = (SELECT SUM(weight) FROM weighings WHERE order_id = ?),
                                          final_value = (SELECT SUM(value) FROM weighings WHERE order_id = ?),
                                          verified = 'Terverifikasi' WHERE id = ?", 'iii', [$o['id'], $o['id'], $o['id']]);
        set_status($conn, $o['id'], 'Selesai', $me['id'] ?? null);
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'kurir_sync': // dipanggil halaman kurir setiap kali data tugas berubah
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        $allowed = ['Ditugaskan', 'Menuju Lokasi', 'Tiba di Lokasi', 'Sampah Dijemput', 'Selesai', 'Dibatalkan'];
        foreach (($in['tasks'] ?? []) as $t) {
            $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ? AND courier_id = ?", 'si', [$t['id'] ?? '', $c['id']]);
            if (!$o || in_array($o['status'], ['Selesai', 'Ditolak', 'Dibatalkan'], true)) continue;
            $w = (float)($t['weight'] ?? 0);
            if ($w > 0 && abs($w - (float)($o['actual_weight'] ?? 0)) > 0.0001) {
                db_exec($conn, "UPDATE orders SET actual_weight = ?, final_value = ?, verified = 'Menunggu' WHERE id = ?",
                    'dii', [$w, max(0, (int)($t['estimatedValue'] ?? 0)), $o['id']]);
            }
            $s = $t['status'] ?? '';
            if (in_array($s, $allowed, true) && $s !== $o['status']) set_status($conn, $o['id'], $s, $me['id']);
        }
        json_out(['ok' => true]);

    case 'chat_data':
    case 'chat_send':
        $role = $_SESSION['role'] ?? '';
        if (!in_array($role, ['user', 'kurir'], true)) json_out(['ok' => false, 'error' => 'Sesi habis. Silakan login ulang.'], 403);
        $me = current_user_row($conn);
        if ($action === 'chat_send') {
            $text = trim((string)($in['text'] ?? ''));
            if ($text === '' || mb_strlen($text) > 1000) json_out(['ok' => false, 'error' => 'Pesan kosong atau terlalu panjang.']);
            $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ?", 's', [$in['code'] ?? '']);
            if (!$o || !$o['courier_id']) json_out(['ok' => false, 'error' => 'Chat tersedia setelah kurir ditugaskan.']);
            if ($role === 'user') {
                $ok = (int)$o['user_id'] === (int)$me['id'];
            } else {
                $c = db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
                $ok = $c && (int)$c['id'] === (int)$o['courier_id'];
            }
            if (!$ok) json_out(['ok' => false, 'error' => 'Tidak diizinkan.'], 403);
            db_exec($conn, "INSERT INTO messages (order_id, sender_id, message) VALUES (?, ?, ?)", 'iis', [$o['id'], $me['id'], $text]);
        }
        json_out(['ok' => true, 'data' => chat_payload($conn)]);

    default:
        json_out(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
    }
} catch (Throwable $e) {
    json_out(['ok' => false, 'error' => 'Terjadi kesalahan server.'], 500);
}