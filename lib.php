<?php
// Fungsi bantu bersama: dipakai api.php, pesan_proses.php, re_admin.php, re_kurir.php, re_user.php
require_once __DIR__ . '/session_boot.php'; rh_session_start();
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
    if ($role === 'kurir') {
        global $conn;
        $email = (string)($_SESSION['email'] ?? '');
        $active = db_one($conn, "SELECT u.status AS user_status, c.status AS courier_status FROM users u LEFT JOIN couriers c ON c.user_id=u.id WHERE u.email=? AND u.role='kurir'", 's', [$email]);
        if (!$active || $active['user_status'] !== 'Aktif' || $active['courier_status'] !== 'Aktif') {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
            json_out(['ok'=>false,'error'=>'Akun kurir sedang dinonaktifkan atau diblokir. Silakan hubungi admin.'],403);
        }
    }
}

function js_json($data) {
    // Aman untuk ditanam di <script>: karakter UTF-8 rusak diganti (bukan bikin json_encode gagal),
    // dan bila tetap gagal hasilnya '[]' / '{}' -- bukan string kosong yang membuat seluruh JavaScript halaman error.
    $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
           | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;
    $j = json_encode($data, $flags);
    if ($j === false || $j === null || $j === '') {
        $assoc = is_array($data) && $data && array_keys($data) !== range(0, count($data) - 1);
        return $assoc ? '{}' : '[]';
    }
    return $j;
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
    if ($s === 'Dibatalkan') return 'Dibatalkan';
    if ($s === 'Ditolak') return 'Ditolak';
    return 'Diproses';
}

// Ambil pesanan lengkap dengan nama pelanggan, kurir, dan jenis sampah
function order_rows($conn, $where = '1=1', $types = '', $params = []) {
    $sql = "SELECT o.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.profile_photo AS user_photo,
                   cu.name AS courier_name, cu.phone AS courier_phone, cu.profile_photo AS courier_photo,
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
    // Pendapatan kurir (70% biaya penjemputan) dan uang sampah user otomatis masuk saldo begitu pesanan selesai,
    // apa pun metode pembayarannya (transfer, e-wallet, atau bayar di tempat).
    if ($new === 'Selesai') { credit_courier_earning($conn, $orderId); credit_user_earning($conn, $orderId); }
    return true;
}

function current_user_row($conn) {
    if (empty($_SESSION['email'])) return null;
    return db_one($conn, "SELECT * FROM users WHERE email = ?", 's', [$_SESSION['email']]);
}

// Akun ber-role 'kurir' WAJIB punya baris di tabel couriers (kode KUR-xxx). Bila belum ada
// (mis. akun dibuat langsung lewat database/phpMyAdmin), baris dibuat otomatis di sini
// supaya dashboard kurir tidak kosong/error untuk kurir baru.
function ensure_courier_row($conn, $me) {
    if (!$me || ($me['role'] ?? '') !== 'kurir') return null;
    $c = db_one($conn, "SELECT id, courier_code FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
    if ($c) return $c;
    $n = 0;
    foreach (db_all($conn, "SELECT courier_code FROM couriers") as $r) {
        if (preg_match('/(\d+)\s*$/', (string)$r['courier_code'], $m)) $n = max($n, (int)$m[1]);
    }
    $code = '';
    do {
        $n++;
        $code = 'KUR-' . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
        $dup = db_one($conn, "SELECT id FROM couriers WHERE courier_code = ?", 's', [$code]);
    } while ($dup);
    db_exec($conn, "INSERT INTO couriers (user_id, courier_code, status) VALUES (?,?,'Aktif')", 'is', [$me['id'], $code]);
    return db_one($conn, "SELECT id, courier_code FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
}

// Data lengkap untuk halaman admin (dipakai re_admin.php saat load dan setelah tiap perubahan)
function admin_payload($conn) {
    auto_assign_pending($conn);
    $users = db_all($conn, "SELECT id, name, email, COALESCE(phone,'') AS phone, status, profile_photo FROM users WHERE role = 'user' ORDER BY id");
    foreach ($users as &$u) { $u['id'] = (int)$u['id']; $u['photo'] = photo_src($u['profile_photo']); unset($u['profile_photo']); }
    unset($u);

    $orders = [];
    ensure_proof_table($conn);
    // Kurir yang menolak penugasan, per pesanan (admin harus menugaskan kurir lain)
    $declinesBy = [];
    foreach (db_all($conn, "SELECT d.order_id, d.courier_id, d.reason, d.created_at, u.name AS courier_name
            FROM order_declines d JOIN couriers c ON c.id = d.courier_id JOIN users u ON u.id = c.user_id ORDER BY d.id") as $d) {
        $declinesBy[(int)$d['order_id']][] = ['courierId' => (int)$d['courier_id'], 'courier' => $d['courier_name'],
            'reason' => (string)$d['reason'], 'at' => substr((string)$d['created_at'], 0, 16)];
    }
    foreach (order_rows($conn) as $o) {
        $pickupProof = db_one($conn,
            "SELECT waste_photo, scale_photo, note, created_at
             FROM order_proofs WHERE order_id = ? ORDER BY id DESC LIMIT 1",
            'i', [$o['id']]);
        $w = $o['actual_weight'] !== null ? (float)$o['actual_weight'] : (float)$o['estimated_weight'];
        $orders[] = [
            'id' => $o['order_code'], 'user' => $o['user_name'], 'type' => $o['types'] ?? '-',
            'weight' => $w, 'address' => $o['address'] . ', ' . $o['district'],
            'date' => $o['pickup_date'], 'time' => $o['pickup_time'],
            'status' => admin_status($o['status']), 'rawStatus' => $o['status'],
            'courierId' => $o['courier_id'] ? (int)$o['courier_id'] : '',
            'courier' => $o['courier_name'] ?? '',
            'courierPhone' => $o['courier_phone'] ?? '', 'courierPhoto' => photo_src($o['courier_photo'] ?? ''),
            'userPhone' => $o['user_phone'] ?? '', 'userEmail' => $o['user_email'] ?? '', 'userPhoto' => photo_src($o['user_photo'] ?? ''),
            'paymentMethod' => $o['payment_method'], 'paymentStatus' => $o['payment_status'],
            'paymentProof' => photo_src($o['payment_proof'] ?? ''), 'paymentNote' => (string)($o['payment_note'] ?? ''),
            'paymentTotal' => (int)$o['payment_total'],
            'pickupProof' => $pickupProof ? photo_src($pickupProof['waste_photo']) : '',
            'scaleProof' => ($pickupProof && !empty($pickupProof['scale_photo'])) ? photo_src($pickupProof['scale_photo']) : '',
            'pickupProofNote' => (string)($pickupProof['note'] ?? ''),
            'pickupProofAt' => $pickupProof['created_at'] ?? null,
            'hasPickupProof' => (bool)$pickupProof,
            'courierFee' => (int)($o['courier_fee'] ?? 0),
            'cashReceivedAt' => $o['cash_received_at'] ?? null,
            'declines' => $declinesBy[(int)$o['id']] ?? [],
            'cancelNote' => $o['status'] === 'Dibatalkan' ? (string)($o['reject_reason'] ?? '') : '',
            'nota' => order_nota($conn, $o),
        ];
    }

    $staff = db_all($conn, "SELECT c.id, u.name, COALESCE(u.phone,'') AS phone, u.email, c.status, c.block_reason, u.profile_photo,
            (SELECT COUNT(*) FROM orders o WHERE o.courier_id = c.id AND o.status NOT IN ('Selesai','Ditolak','Dibatalkan')) AS tasks
        FROM couriers c JOIN users u ON u.id = c.user_id ORDER BY c.id");
    foreach ($staff as &$s) {
        $s['id'] = (int)$s['id']; $s['tasks'] = (int)$s['tasks']; $s['blockReason'] = (string)($s['block_reason'] ?? ''); unset($s['block_reason']);
        $s['photo'] = photo_src($s['profile_photo']); unset($s['profile_photo']);
        $wl = courier_wallet($conn, $s['id'], false);
        $s['balance'] = $wl['balance']; $s['earned'] = $wl['total'];
        $s['onLeave'] = courier_leave_on($conn, $s['id'], date('Y-m-d')); // 'Sakit' / 'Izin' / ''
        $ca = db_one($conn, "SELECT bank_number, ew_number FROM courier_accounts WHERE courier_id = ?", 'i', [$s['id']]);
        $s['accOk'] = $ca && !empty($ca['bank_number']) && !empty($ca['ew_number']); // rekening bank DAN e-wallet sudah terisi
    }
    unset($s);

    $prices = db_all($conn, "SELECT id, name, COALESCE(category,'') AS category, price_per_kg AS price, unit, status FROM waste_types ORDER BY id");
    foreach ($prices as &$p) { $p['id'] = (int)$p['id']; $p['price'] = (int)$p['price']; }
    unset($p);

    $weighings = [];
    foreach (db_all($conn, "SELECT w.id, o.order_code, wt.name AS type, w.weight, w.price_per_kg, w.value, DATE(w.weighed_at) AS d,
                   u.name AS customer, cu.name AS courier_name
            FROM weighings w JOIN orders o ON o.id = w.order_id JOIN waste_types wt ON wt.id = w.waste_type_id
            JOIN users u ON u.id = o.user_id
            LEFT JOIN couriers c ON c.id = o.courier_id LEFT JOIN users cu ON cu.id = c.user_id
            ORDER BY w.id") as $w) {
        $weighings[] = ['id' => 'TIM-' . str_pad($w['id'], 3, '0', STR_PAD_LEFT), 'order' => $w['order_code'],
            'type' => $w['type'], 'weight' => (float)$w['weight'], 'price' => (int)$w['price_per_kg'], 'value' => (int)$w['value'],
            'date' => $w['d'], 'customer' => $w['customer'], 'courier' => (string)($w['courier_name'] ?? '')];
    }

    $withdrawals = [];
    foreach (db_all($conn, "SELECT cw.*, c.courier_code, u.name AS courier_name, u.phone AS courier_phone, u.profile_photo AS courier_photo
            FROM courier_withdrawals cw JOIN couriers c ON c.id = cw.courier_id JOIN users u ON u.id = c.user_id
            ORDER BY (cw.status = 'Menunggu') DESC, cw.id DESC") as $r) {
        $withdrawals[] = withdrawal_row($r) + [
            'courier' => $r['courier_name'], 'courierCode' => $r['courier_code'],
            'courierPhone' => (string)$r['courier_phone'], 'photo' => photo_src($r['courier_photo']),
        ];
    }

    $applications = [];
    foreach (db_all($conn, "SELECT id, name, email, phone, address, status, rejection_reason, created_at, bank_provider, bank_number, bank_holder, ew_provider, ew_number, ew_holder FROM courier_applications ORDER BY (status='Menunggu Verifikasi') DESC, id DESC") as $a) {
        $applications[] = ['id'=>(int)$a['id'], 'name'=>$a['name'], 'email'=>$a['email'], 'phone'=>$a['phone'],
            'address'=>$a['address'], 'status'=>$a['status'], 'reason'=>$a['rejection_reason'], 'createdAt'=>$a['created_at'],
            'bank'=>$a['bank_number'] ? trim($a['bank_provider'].' · '.$a['bank_number'].' a.n. '.$a['bank_holder']) : '',
            'ew'=>$a['ew_number'] ? trim($a['ew_provider'].' · '.$a['ew_number'].' a.n. '.$a['ew_holder']) : '',
            'ktp'=>'dokumen_kurir.php?id='.(int)$a['id'].'&type=ktp', 'kk'=>'dokumen_kurir.php?id='.(int)$a['id'].'&type=kk'];
    }
    $hub = hub_info($conn);
    $np = notif_payload($conn, current_user_row($conn), 100);
    $notices = [];
    foreach ($np['items'] as $n) {
        $notices[] = ['id' => $n['id'], 'title' => $n['title'], 'message' => $n['message'], 'type' => $n['type'],
                      'date' => substr((string)$n['at'], 0, 16), 'status' => $n['read'] ? 'Sudah dibaca' : 'Belum dibaca'];
    }
    $support = support_threads_payload($conn);
    return ['users' => $users, 'orders' => $orders, 'staff' => $staff, 'applications' => $applications, 'prices' => $prices,
            'weighings' => $weighings, 'withdrawals' => $withdrawals, 'userWithdrawals' => user_withdrawals_admin($conn), 'courierDuty' => courier_duty_payload($conn), 'hub' => $hub, 'courierShare' => COURIER_SHARE, 'tariff' => tariff_payload($conn),
            'notices' => $notices, 'noticeUnread' => $np['unread'],
            'support' => $support['threads'], 'supportUnread' => $support['unread']];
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
    $isUser = $me['role'] === 'user';
    $closed = ['Selesai', 'Ditolak', 'Dibatalkan'];
    if ($isUser) {
        $orders = order_rows($conn, "o.user_id = ? AND o.courier_id IS NOT NULL AND o.status NOT IN ('Selesai', 'Ditolak', 'Dibatalkan')", 'i', [$me['id']]);
    } else {
        // Kurir: semua pesanan miliknya (termasuk yang sudah selesai) supaya riwayat chat pelanggan yang sama tetap menyatu.
        $c = db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
        $orders = $c ? order_rows($conn, "o.courier_id = ?", 'i', [$c['id']]) : [];
    }
    $pc = user_photo_column($conn);
    $photoSel = $pc ? ", su.`$pc` AS sender_photo" : ", NULL AS sender_photo";
    $msgsOf = function ($o) use ($conn, $me, $photoSel) {
        $msgs = [];
        foreach (db_all($conn, "SELECT m.id, m.sender_id, m.message, m.created_at, su.name AS sender_name, su.role AS sender_role $photoSel
                FROM messages m JOIN users su ON su.id = m.sender_id WHERE m.order_id = ? ORDER BY m.id", 'i', [$o['id']]) as $m) {
            $roleLabel = $m['sender_role'] === 'kurir' ? 'Kurir' : ($m['sender_role'] === 'user' ? 'Pelanggan' : 'Admin');
            $ts = strtotime($m['created_at']);
            $msgs[] = ['id' => (int)$m['id'], 'mine' => (int)$m['sender_id'] === (int)$me['id'], 'text' => $m['message'],
                       'time' => date('H:i', $ts), 'date' => date('d/m/Y', $ts), 'ts' => $ts, 'order' => $o['order_code'],
                       'sender' => $m['sender_name'], 'role' => $roleLabel, 'avatar' => photo_src($m['sender_photo'] ?? '')];
        }
        return $msgs;
    };
    $out = [];
    if ($isUser) {
        foreach ($orders as $o) {
            $out[] = [
                'code' => $o['order_code'], 'key' => $o['order_code'], 'sendCode' => $o['order_code'], 'orders' => [$o['order_code']],
                'title' => $o['courier_name'] ?? 'Kurir',
                'phone' => $o['courier_phone'] ?? '',
                'photo' => photo_src($o['courier_photo'] ?? ''),
                'status' => $o['status'], 'types' => $o['types'] ?? '', 'messages' => $msgsOf($o),
            ];
        }
        return $out;
    }
    // Kurir: satu percakapan per pelanggan, pesan dari semua pesanannya digabung berurutan waktu.
    $threads = [];
    foreach ($orders as $o) {
        $k = 'u' . (int)$o['user_id'];
        if (!isset($threads[$k])) {
            $threads[$k] = ['code' => $o['order_code'], 'key' => $k, 'sendCode' => '', 'orders' => [],
                'title' => $o['user_name'], 'phone' => $o['user_phone'] ?? '', 'photo' => photo_src($o['user_photo'] ?? ''),
                'status' => $o['status'], 'types' => $o['types'] ?? '', 'messages' => [], 'lastOrderId' => 0];
        }
        $t = &$threads[$k];
        $t['orders'][] = $o['order_code'];
        if ((int)$o['id'] > $t['lastOrderId']) { $t['lastOrderId'] = (int)$o['id']; $t['code'] = $o['order_code']; $t['status'] = $o['status']; }
        if (!in_array($o['status'], $closed, true)) $t['sendCode'] = $o['order_code']; // pesanan aktif terbaru
        $t['messages'] = array_merge($t['messages'], $msgsOf($o));
        unset($t);
    }
    foreach ($threads as &$t) {
        usort($t['messages'], function ($a, $b) { return $a['ts'] <=> $b['ts'] ?: $a['id'] <=> $b['id']; });
        unset($t['lastOrderId']);
        $t['orders'] = array_values(array_unique($t['orders']));
    }
    unset($t);
    // Percakapan dengan pesan terbaru di atas
    $out = array_values($threads);
    usort($out, function ($a, $b) {
        $la = $a['messages'] ? end($a['messages'])['ts'] : 0; $lb = $b['messages'] ? end($b['messages'])['ts'] : 0;
        return $lb <=> $la;
    });
    return $out;
}


// ===== Tambahan untuk fitur Kurir =====

// Foto profil semua peran (admin, user, kurir) disimpan di satu kolom: users.profile_photo
function user_photo_column($conn) { return 'profile_photo'; }
function ensure_user_photo_column($conn) { return 'profile_photo'; } // kolom dibuat oleh ensure_schema()

// Alamat file foto -> URL untuk <img>. Mengembalikan '' bila file tidak ada.
// Parameter ?v=waktu-ubah dipakai agar browser selalu memuat foto terbaru setelah diganti.
function photo_src($path) {
    $path = trim((string)$path);
    if ($path === '' || strpos($path, 'uploads/') !== 0 || strpos($path, '..') !== false) return '';
    $file = __DIR__ . '/' . $path;
    if (!is_file($file)) return '';
    return $path . '?v=' . filemtime($file);
}

// Tabel bukti penjemputan (dibuat otomatis bila belum ada)
function ensure_proof_table($conn) {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS order_proofs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        courier_id INT NOT NULL,
        waste_photo VARCHAR(255) NOT NULL,
        scale_photo VARCHAR(255) NULL,
        note TEXT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (order_id)
    ) DEFAULT CHARSET=utf8mb4");
}

// Periksa apakah kurir yang ditugaskan sudah mengirim bukti penjemputan.
function order_has_pickup_proof($conn, $orderId, $courierId = 0) {
    ensure_proof_table($conn);
    if ((int)$courierId > 0) {
        return (bool)db_one($conn,
            "SELECT id FROM order_proofs WHERE order_id = ? AND courier_id = ? ORDER BY id DESC LIMIT 1",
            'ii', [(int)$orderId, (int)$courierId]);
    }
    return (bool)db_one($conn,
        "SELECT id FROM order_proofs WHERE order_id = ? ORDER BY id DESC LIMIT 1",
        'i', [(int)$orderId]);
}

// Deteksi tipe gambar sebenarnya dari isi file (tidak percaya ekstensi/nama dari klien)
function detect_image_mime($path) {
    if (class_exists('finfo')) return (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $i = @getimagesize($path);
    return $i ? $i['mime'] : null;
}

function upload_error_text($code) {
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE: return 'Ukuran foto melebihi batas yang diizinkan server (maks. ' . ini_get('upload_max_filesize') . ').';
        case UPLOAD_ERR_PARTIAL:   return 'Foto hanya terunggah sebagian. Coba lagi.';
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE: return 'Server tidak dapat menyimpan foto sementara. Hubungi admin.';
        default: return 'Unggahan foto gagal (kode ' . $code . ').';
    }
}

// Simpan foto unggahan (JPG/PNG/WEBP, maks 5 MB). Mengembalikan path relatif atau null bila tidak ada file.
function save_upload($file, $subdir, $maxBytes = 5242880) {
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) json_out(['ok' => false, 'error' => upload_error_text($file['error'])]);
    if ($file['size'] > $maxBytes) json_out(['ok' => false, 'error' => 'Ukuran foto maksimal ' . round($maxBytes / 1048576) . ' MB.']);
    $mime = detect_image_mime($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) json_out(['ok' => false, 'error' => 'Format foto harus JPG, PNG, atau WEBP.']);
    $dir = ensure_upload_dir($subdir);
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) json_out(['ok' => false, 'error' => 'Foto gagal disimpan di server.'], 500);
    return 'uploads/' . $subdir . '/' . $name;
}

function ensure_upload_dir($subdir) {
    $base = __DIR__ . '/uploads';
    $dir = $base . '/' . $subdir;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) json_out(['ok' => false, 'error' => 'Folder penyimpanan foto tidak dapat dibuat.'], 500);
    if (!file_exists($base . '/.htaccess')) {
        @file_put_contents($base . '/.htaccess', "<FilesMatch \"\\.(php|phtml|phar)$\">\n    Require all denied\n</FilesMatch>\n");
    }
    return $dir;
}

// Simpan gambar yang dikirim sebagai data URL base64 (dipakai bukti transfer dari form pesanan). Mengembalikan path relatif.
function save_data_url_image($dataUrl, $subdir, $maxBytes = 5242880) {
    $dataUrl = (string)$dataUrl;
    $comma = strpos($dataUrl, ',');
    $head = $comma === false ? '' : strtolower(substr($dataUrl, 0, $comma));
    if (!in_array($head, ['data:image/jpeg;base64', 'data:image/jpg;base64', 'data:image/png;base64', 'data:image/webp;base64'], true)) {
        json_out(['ok' => false, 'error' => 'Bukti pembayaran harus berupa gambar JPG, PNG, atau WEBP.']);
    }
    $bin = base64_decode(preg_replace('/\s+/', '', substr($dataUrl, $comma + 1)), true);
    if ($bin === false || $bin === '') json_out(['ok' => false, 'error' => 'Bukti pembayaran tidak dapat dibaca. Pilih file lain.']);
    if (strlen($bin) > $maxBytes) json_out(['ok' => false, 'error' => 'Ukuran bukti pembayaran maksimal ' . round($maxBytes / 1048576) . ' MB.']);
    $info = @getimagesizefromstring($bin);
    $ext = $info ? (['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime']] ?? null) : null;
    if (!$ext) json_out(['ok' => false, 'error' => 'Bukti pembayaran harus berupa gambar JPG, PNG, atau WEBP.']);
    $dir = ensure_upload_dir($subdir);
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (file_put_contents($dir . '/' . $name, $bin) === false) json_out(['ok' => false, 'error' => 'Bukti pembayaran gagal disimpan di server.'], 500);
    return 'uploads/' . $subdir . '/' . $name;
}

// Simpan foto profil sebuah akun (semua peran). Foto lama dihapus. Mengembalikan URL foto baru (dengan ?v=).
function save_profile_photo($conn, $userId, $file) {
    $rel = save_upload($file, 'profiles');
    if (!$rel) json_out(['ok' => false, 'error' => 'Pilih foto terlebih dahulu.']);
    $old = db_one($conn, "SELECT profile_photo FROM users WHERE id = ?", 'i', [$userId]);
    db_exec($conn, "UPDATE users SET profile_photo = ? WHERE id = ?", 'si', [$rel, $userId]);
    $oldPath = (string)($old['profile_photo'] ?? '');
    if ($oldPath !== '' && strpos($oldPath, 'uploads/profiles/') === 0 && strpos($oldPath, '..') === false && $oldPath !== $rel) {
        $f = __DIR__ . '/' . $oldPath;
        if (is_file($f)) @unlink($f);
    }
    return photo_src($rel);
}

// ===== Biaya penjemputan & pendapatan kurir =====
// Titik ReCycleHub (tempat pengolahan sampah) - harus sama dengan titik di re_user.php
const HUB_LAT = -6.425369;
const HUB_LON = 106.940044;
// Ongkos penjemputan dibayar user LANGSUNG ke rekening kurir yang ditugaskan, jadi kurir menerima 100% ongkos.
const COURIER_SHARE = 1.00;
// Penarikan uang sampah oleh user minimal Rp10.000 per pengajuan.
const MIN_USER_WITHDRAW = 10000;
// Batas jarak penjemputan lama (km) - tidak lagi dipakai untuk membatasi area; area layanan kini Jabodetabek (lihat JABODETABEK_BOUNDS).
const MAX_PICKUP_KM = 40;
// Area layanan penjemputan: Jabodetabek (Jakarta, Bogor, Depok, Tangerang, Bekasi), berupa kotak koordinat.
const JABODETABEK_BOUNDS = ['latMin' => -6.85, 'latMax' => -5.90, 'lonMin' => 106.30, 'lonMax' => 107.30];
// Pesanan masih boleh dibatalkan pelanggan selama kurir belum berangkat menjemput.
const CANCELABLE_STATUSES = ['Menunggu Konfirmasi', 'Diproses', 'Ditugaskan'];
// Kendaraan dipilih otomatis dari berat sampah (kg). 'max' = batas atas berat, null = tanpa batas.
// Tarif ('rate') dalam rupiah per km. Ubah batas berat di sini bila perlu.
const VEHICLE_TIERS = [
    ['max' => 100,  'name' => 'Motor Bak',          'rate' => 5000],
    ['max' => 1000, 'name' => 'Mobil Pickup',       'rate' => 10000],
    ['max' => 4000, 'name' => 'Mobil Truck Sedang', 'rate' => 20000],
    ['max' => null, 'name' => 'Mobil Truck Besar',  'rate' => 30000],
];

// Jarak garis lurus antar dua titik (km)
function haversine_km($lat1, $lon1, $lat2, $lon2) {
    $la = deg2rad($lat1); $lo = deg2rad($lon1); $hla = deg2rad($lat2); $hlo = deg2rad($lon2);
    $a = sin(($la - $hla) / 2) ** 2 + cos($hla) * cos($la) * sin(($lo - $hlo) / 2) ** 2;
    return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

// Batas jarak penjemputan (km) yang berlaku sekarang
function max_pickup_km($conn) {
    $v = (float)setting($conn, 'max_pickup_km', MAX_PICKUP_KM);
    return $v > 0 ? $v : (float)MAX_PICKUP_KM;
}

// Apakah titik berada di area layanan Jabodetabek
function in_jabodetabek($lat, $lng) {
    $b = JABODETABEK_BOUNDS;
    return $lat >= $b['latMin'] && $lat <= $b['latMax'] && $lng >= $b['lonMin'] && $lng <= $b['lonMax'];
}

// Jarak garis lurus sebuah titik ke ReCycleHub (km)
function distance_from_hub_km($lat, $lng) {
    return haversine_km((float)$lat, (float)$lng, HUB_LAT, HUB_LON);
}

// Kode kurir berikutnya (KUR-001, KUR-002, ...) yang belum dipakai
function next_courier_code($conn) {
    $n = 0;
    foreach (db_all($conn, "SELECT courier_code FROM couriers") as $r) {
        if (preg_match('/(\d+)\s*$/', (string)$r['courier_code'], $m)) $n = max($n, (int)$m[1]);
    }
    do {
        $n++;
        $code = 'KUR-' . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
        $dup = db_one($conn, "SELECT id FROM couriers WHERE courier_code = ?", 's', [$code]);
    } while ($dup);
    return $code;
}

// Jarak penjemputan -> tempat pengolahan (km). Urutan sumber: kolom distance_km, lalu koordinat (garis lurus).
function pickup_distance_km($o) {
    if (isset($o['distance_km']) && (float)$o['distance_km'] > 0) return round((float)$o['distance_km'], 2);
    if (isset($o['latitude'], $o['longitude']) && $o['latitude'] !== '' && $o['longitude'] !== '') {
        return round(haversine_km((float)$o['latitude'], (float)$o['longitude'], HUB_LAT, HUB_LON), 2);
    }
    return 0.0;
}

// ----- Tarif penjemputan yang bisa diatur admin -----
// Disimpan di tabel settings (key 'pickup_tariff', JSON). Bila belum pernah diatur, dipakai nilai bawaan VEHICLE_TIERS
// tanpa potongan. Struktur: vehicles = [{name, max (kg|null), rate (Rp/km)}], bands = [{from, to (km|null), discount (%)}].
function default_pickup_tariff() {
    $v = [];
    foreach (VEHICLE_TIERS as $t) $v[] = ['name' => $t['name'], 'max' => $t['max'], 'rate' => (int)$t['rate']];
    return ['vehicles' => $v, 'bands' => []];
}

// Rapikan & validasi konfigurasi tarif. Mengembalikan [config, errorText|null].
// Admin boleh mengubah nama kendaraan, batas berat (kg), dan tarif per km. Batas berat harus naik berurutan;
// hanya kendaraan terakhir yang boleh tanpa batas (dikosongkan). Potongan harga berdasarkan jarak sudah dihapus.
function normalize_pickup_tariff($raw) {
    $def = default_pickup_tariff();
    if (!is_array($raw)) return [$def, null];
    $rawV = is_array($raw['vehicles'] ?? null) ? array_values($raw['vehicles']) : [];
    if (!$rawV) return [$def, null];
    $vehicles = []; $prev = 0.0; $n = count($rawV);
    foreach ($rawV as $i => $in) {
        if (!is_array($in)) $in = [];
        $d = $def['vehicles'][$i] ?? ['name' => 'Kendaraan ' . ($i + 1), 'max' => null, 'rate' => 0];
        $name = mb_substr(trim((string)($in['name'] ?? $d['name'])), 0, 40);
        if ($name === '') return [$def, 'Nama kendaraan wajib diisi.'];
        $rate = isset($in['rate']) && is_numeric($in['rate']) ? (int)round((float)$in['rate']) : $d['rate'];
        if ($rate < 0 || $rate > 1000000) return [$def, 'Tarif per km ' . $name . ' harus antara Rp0 dan Rp1.000.000.'];
        if (!array_key_exists('max', $in)) $max = $d['max'];
        elseif ($in['max'] === null || $in['max'] === '') $max = null;
        elseif (is_numeric($in['max'])) $max = round((float)$in['max'], 2);
        else return [$def, 'Batas berat ' . $name . ' harus berupa angka.'];
        if ($max === null && $i !== $n - 1) return [$def, 'Hanya kendaraan terakhir yang boleh tanpa batas berat. Isi batas berat ' . $name . '.'];
        if ($max !== null) {
            if ($max <= 0 || $max > 100000) return [$def, 'Batas berat ' . $name . ' harus antara 0 dan 100.000 kg.'];
            if ($max <= $prev) return [$def, 'Batas berat ' . $name . ' harus lebih besar dari kendaraan sebelumnya (' . $prev . ' kg).'];
            $prev = $max;
        }
        $vehicles[] = ['name' => $name, 'max' => $max, 'rate' => $rate];
    }
    return [['vehicles' => $vehicles, 'bands' => []], null];
}

function pickup_tariff($conn = null) {
    if ($conn === null) { global $conn; }
    $json = (string)setting($conn, 'pickup_tariff', '');
    $raw = $json !== '' ? json_decode($json, true) : null;
    [$cfg, $err] = normalize_pickup_tariff($raw);
    return $cfg;
}

function save_pickup_tariff($conn, $cfg) {
    $json = json_encode($cfg, JSON_UNESCAPED_UNICODE);
    if (db_one($conn, "SELECT setting_key FROM settings WHERE setting_key = 'pickup_tariff'")) {
        db_exec($conn, "UPDATE settings SET setting_value = ? WHERE setting_key = 'pickup_tariff'", 's', [$json]);
    } else {
        db_exec($conn, "INSERT INTO settings (setting_key, setting_value) VALUES ('pickup_tariff', ?)", 's', [$json]);
    }
}

// Potongan harga (%) untuk jarak tertentu; 0 bila jarak tidak masuk rentang mana pun.
function tariff_discount_for_km($km, $bands) {
    foreach ($bands as $b) {
        if ($km >= $b['from'] && ($b['to'] === null || $km < $b['to'])) return (float)$b['discount'];
    }
    return 0.0;
}

// Data tarif untuk klien (user, kurir, admin) agar hitungan di layar sama dengan hitungan server.
function tariff_payload($conn = null) {
    $t = pickup_tariff($conn);
    $vehicles = [];
    foreach ($t['vehicles'] as $v) $vehicles[] = ['name' => $v['name'], 'maxKg' => $v['max'] ?? 1000000, 'ratePerKm' => $v['rate']];
    return ['vehicles' => $vehicles, 'bands' => [], 'courierShare' => COURIER_SHARE];
}

// Kendaraan otomatis dari berat sampah (kg)
function vehicle_for_weight($kg, $tiers = null) {
    if ($tiers === null) $tiers = pickup_tariff()['vehicles'];
    foreach ($tiers as $v) if ($v['max'] === null || $kg <= $v['max']) return $v;
    return end($tiers);
}

// Hitung biaya penjemputan (dibayar pelanggan di muka) dan bagian kurir.
// Biaya = tarif kendaraan per km x jarak, lalu dikurangi potongan sesuai rentang jarak (bila admin mengaturnya).
function calc_pickup_fee($kg, $km, $conn = null) {
    $t = pickup_tariff($conn);
    $v = vehicle_for_weight((float)$kg, $t['vehicles']);
    $base = (int)round($v['rate'] * (float)$km);
    $disc = 0.0; // potongan harga sudah dihapus
    $total = (int)round($base * (100 - $disc) / 100);
    return ['vehicle' => $v['name'], 'rate' => $v['rate'], 'base' => $base, 'discount' => $disc, 'discountAmount' => $base - $total,
            'total' => $total, 'courier' => (int)round($total * COURIER_SHARE)];
}

// Hitung ulang & simpan kendaraan, biaya penjemputan, dan pendapatan kurir sebuah pesanan.
// Dipanggil saat pesanan dibuat. Setelah ongkos terisi (dan sudah dibayar pelanggan di muka) nilainya TERKUNCI:
// perubahan berat aktual atau perubahan tarif di kemudian hari tidak mengubah ongkos pesanan yang sudah dibayar.
function refresh_order_fee($conn, $orderId, $force = false) {
    $o = db_one($conn, "SELECT * FROM orders WHERE id = ?", 'i', [$orderId]);
    if (!$o) return;
    if (!$force && (int)($o['pickup_fee'] ?? 0) > 0) return;
    $kg = $o['actual_weight'] !== null ? (float)$o['actual_weight'] : (float)$o['estimated_weight'];
    $km = pickup_distance_km($o);
    $f = calc_pickup_fee($kg, $km, $conn);
    db_exec($conn, "UPDATE orders SET vehicle = ?, pickup_fee = ?, courier_fee = ? WHERE id = ?",
        'siii', [$f['vehicle'], $f['total'], $f['courier'], $orderId]);
}


// ===== Pembayaran, nota, pendapatan & penarikan kurir =====

// Titik tempat pengolahan = kantor tempat kurir menyerahkan uang tunai & mengambil cash pendapatan
function hub_info($conn) {
    return [
        'name' => setting($conn, 'hub_name', 'Kantor ReCycleHub (titik pengolahan sampah)'),
        'address' => setting($conn, 'hub_address', 'Titik pengolahan ReCycleHub'),
        'maps' => 'https://www.google.com/maps/search/?api=1&query=' . HUB_LAT . ',' . HUB_LON,
    ];
}

function db_has_column($conn, $table, $col) {
    $r = mysqli_query($conn, "SHOW COLUMNS FROM `$table` LIKE '" . mysqli_real_escape_string($conn, $col) . "'");
    return $r && mysqli_num_rows($r) > 0;
}

// Menyiapkan kolom & tabel baru secara otomatis (aman dijalankan berulang, hanya bekerja sekali).
// File migrasi_pembayaran.sql berisi perubahan yang sama bila ingin dijalankan manual lewat phpMyAdmin.
function ensure_schema($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $flag = mysqli_query($conn, "SELECT 1 FROM settings WHERE setting_key = 'schema_payment_v1'");
        if ($flag && mysqli_num_rows($flag) > 0) return;
    } catch (Throwable $e) { return; }

    $add = function ($table, $col, $ddl) use ($conn) {
        if (!db_has_column($conn, $table, $col)) mysqli_query($conn, "ALTER TABLE `$table` ADD COLUMN `$col` $ddl");
    };
    // Foto profil (satu kolom untuk admin, user, kurir)
    $add('users', 'profile_photo', 'VARCHAR(255) NULL');
    foreach (['photo', 'avatar'] as $legacy) {
        if (db_has_column($conn, 'users', $legacy)) {
            mysqli_query($conn, "UPDATE users SET profile_photo = `$legacy` WHERE (profile_photo IS NULL OR profile_photo = '') AND `$legacy` IS NOT NULL AND `$legacy` <> ''");
        }
    }
    // Pembayaran pesanan
    $add('orders', 'payment_method', "ENUM('Tunai','Transfer Bank','E-Wallet') NOT NULL DEFAULT 'Tunai'");
    $add('orders', 'payment_status', "ENUM('Bayar di Tempat','Menunggu Verifikasi','Terkonfirmasi','Ditolak') NOT NULL DEFAULT 'Bayar di Tempat'");
    $add('orders', 'payment_proof', 'VARCHAR(255) NULL');
    $add('orders', 'payment_total', 'INT UNSIGNED NOT NULL DEFAULT 0');
    $add('orders', 'payment_note', 'VARCHAR(255) NULL');
    $add('orders', 'payment_checked_by', 'INT UNSIGNED NULL');
    $add('orders', 'payment_checked_at', 'DATETIME NULL');
    // Rincian sampah per jenis (untuk nota)
    $add('order_items', 'est_weight', 'DECIMAL(10,2) NULL');
    $add('order_items', 'price_per_kg', 'INT UNSIGNED NULL');
    $add('order_items', 'subtotal', 'INT UNSIGNED NULL');
    // Pendapatan & penarikan kurir
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS courier_earnings (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        courier_id INT UNSIGNED NOT NULL,
        order_id INT UNSIGNED NOT NULL,
        amount INT UNSIGNED NOT NULL,
        payment_method VARCHAR(20) NOT NULL DEFAULT 'Tunai',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_earning_order (order_id),
        KEY idx_earning_courier (courier_id),
        CONSTRAINT courier_earnings_ibfk_1 FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE,
        CONSTRAINT courier_earnings_ibfk_2 FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS courier_withdrawals (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        courier_id INT UNSIGNED NOT NULL,
        amount INT UNSIGNED NOT NULL,
        method ENUM('Cash','Transfer Bank','E-Wallet') NOT NULL,
        account_provider VARCHAR(50) NULL,
        account_number VARCHAR(40) NULL,
        account_holder VARCHAR(100) NULL,
        status ENUM('Menunggu','Selesai','Ditolak') NOT NULL DEFAULT 'Menunggu',
        note VARCHAR(255) NULL,
        processed_by INT UNSIGNED NULL,
        processed_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_withdraw_courier (courier_id),
        KEY idx_withdraw_status (status),
        CONSTRAINT courier_withdrawals_ibfk_1 FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Pesanan yang sudah selesai sebelum fitur ini: masukkan pendapatannya ke saldo kurir
    mysqli_query($conn, "INSERT IGNORE INTO courier_earnings (courier_id, order_id, amount, payment_method)
        SELECT courier_id, id, courier_fee, payment_method FROM orders
        WHERE status = 'Selesai' AND courier_id IS NOT NULL AND courier_fee > 0");
    mysqli_query($conn, "INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('schema_payment_v1', '1')");
}

function notify($conn, $userId, $role, $title, $message, $type = 'Pesanan') {
    try {
        db_exec($conn, "INSERT INTO notifications (user_id, target_role, title, message, type) VALUES (?, ?, ?, ?, ?)",
            'issss', [$userId, $role, $title, $message, $type]);
    } catch (Throwable $e) { error_log('notify: ' . $e->getMessage()); }
}

function rupiah_text($n) { return 'Rp' . number_format((int)$n, 0, ',', '.'); }

// Nota pesanan: rincian sampah + biaya penjemputan. Memakai hasil penimbangan bila sudah ada, jika belum memakai estimasi.
function order_nota($conn, $o) {
    $items = [];
    $basis = 'Estimasi';
    $rows = db_all($conn, "SELECT wt.name, w.weight, w.price_per_kg, w.value FROM weighings w
            JOIN waste_types wt ON wt.id = w.waste_type_id WHERE w.order_id = ? ORDER BY w.id", 'i', [$o['id']]);
    if ($rows) {
        $basis = 'Aktual';
        foreach ($rows as $r) $items[] = ['type' => $r['name'], 'weight' => (float)$r['weight'], 'price' => (int)$r['price_per_kg'], 'subtotal' => (int)$r['value']];
    } else {
        foreach (db_all($conn, "SELECT wt.name, oi.est_weight, oi.price_per_kg, oi.subtotal FROM order_items oi
                JOIN waste_types wt ON wt.id = oi.waste_type_id WHERE oi.order_id = ? ORDER BY oi.id", 'i', [$o['id']]) as $r) {
            if ($r['est_weight'] === null) continue;
            $items[] = ['type' => $r['name'], 'weight' => (float)$r['est_weight'], 'price' => (int)$r['price_per_kg'], 'subtotal' => (int)$r['subtotal']];
        }
    }
    $waste = 0;
    foreach ($items as $it) $waste += $it['subtotal'];
    if (!$items) $waste = (int)($o['final_value'] !== null ? $o['final_value'] : $o['estimated_value']); // pesanan lama tanpa rincian
    $fee = (int)($o['pickup_fee'] ?? 0);
    $weight = $o['actual_weight'] !== null ? (float)$o['actual_weight'] : (float)$o['estimated_weight'];
    // Yang DIBAYAR pelanggan di muka hanyalah ongkos penjemputan. Nilai sampah adalah uang yang DITERIMA pelanggan.
    // Pesanan lama (sebelum revisi) menyimpan payment_total = sampah + ongkos, jadi nilainya dipertahankan.
    $payable = (int)($o['payment_total'] ?? 0) > 0 ? (int)$o['payment_total'] : $fee;
    return [
        'code' => $o['order_code'], 'date' => $o['created_at'], 'basis' => $basis, 'items' => $items,
        'weight' => $weight, 'wasteTotal' => $waste, 'userEarn' => $waste,
        'vehicle' => (string)($o['vehicle'] ?? ''), 'distanceKm' => pickup_distance_km($o), 'pickupFee' => $fee,
        'courierFee' => (int)($o['courier_fee'] ?? 0),
        'total' => $payable,
    ];
}

// Transfer / e-wallet: pesanan baru boleh berjalan (menuju lokasi, dst.) setelah bukti pembayaran dikonfirmasi KURIR yang ditugaskan.
// Bayar di tempat tidak perlu konfirmasi pembayaran.
// File bukti pembayaran benar-benar ada di server?
function payment_proof_exists($o) {
    return photo_src($o['payment_proof'] ?? '') !== '';
}
// Transfer / e-wallet: pesanan hanya boleh berjalan bila pembayaran terkonfirmasi DAN bukti pembayaran ada.
function payment_needs_confirmation($o) {
    if (($o['payment_method'] ?? 'Tunai') === 'Tunai') return false;
    return ($o['payment_status'] ?? '') !== 'Terkonfirmasi' || !payment_proof_exists($o);
}

function courier_user_id($conn, $courierId) {
    $c = db_one($conn, "SELECT user_id FROM couriers WHERE id = ?", 'i', [$courierId]);
    return $c ? (int)$c['user_id'] : null;
}

// Catat ongkos yang diterima kurir (courier_fee = 100% ongkos, dibayar user langsung ke rekening kurir). Satu pesanan hanya dihitung sekali.
function credit_courier_earning($conn, $orderId) {
    $o = db_one($conn, "SELECT * FROM orders WHERE id = ?", 'i', [$orderId]);
    if (!$o || !$o['courier_id']) return;
    refresh_order_fee($conn, $orderId); // berat akhir sudah final -> hitung ulang sebelum dicatat
    $o = db_one($conn, "SELECT * FROM orders WHERE id = ?", 'i', [$orderId]);
    $amount = (int)($o['courier_fee'] ?? 0);
    if ($amount <= 0) return;
    $r = db_exec($conn, "INSERT IGNORE INTO courier_earnings (courier_id, order_id, amount, payment_method) VALUES (?, ?, ?, ?)",
        'iiis', [$o['courier_id'], $orderId, $amount, $o['payment_method']]);
    if ($r['affected'] > 0) {
        $uid = courier_user_id($conn, $o['courier_id']);
        if ($uid) notify($conn, $uid, 'kurir', 'Ongkos penjemputan masuk',
            'Ongkos ' . rupiah_text($amount) . ' dari pesanan ' . $o['order_code'] . ' sudah diterima langsung di rekeningmu (tercatat di Pendapatan).', 'Sistem');
    }
}

// Cabut pendapatan kurir sebuah pesanan (kurir diganti karena sakit/izin/menolak, atau pesanan batal/ditolak).
function revoke_courier_earning($conn, $orderId) {
    $e = db_one($conn, "SELECT ce.courier_id, ce.amount, o.order_code FROM courier_earnings ce JOIN orders o ON o.id = ce.order_id WHERE ce.order_id = ?", 'i', [(int)$orderId]);
    if (!$e) return;
    db_exec($conn, "DELETE FROM courier_earnings WHERE order_id = ?", 'i', [(int)$orderId]);
    $uid = courier_user_id($conn, (int)$e['courier_id']);
    if ($uid) notify($conn, $uid, 'kurir', 'Ongkos pesanan dialihkan',
        'Ongkos ' . rupiah_text($e['amount']) . ' dari pesanan ' . $e['order_code'] . ' dikurangi dari saldo karena pesanan dialihkan atau dibatalkan.', 'Sistem');
}

function withdrawal_label($method, $status) {
    if ($status === 'Selesai') return $method === 'Cash' ? 'Sudah diambil (Cash)' : 'Sudah dikirim (' . $method . ')';
    if ($status === 'Ditolak') return 'Ditolak';
    return $method === 'Cash' ? 'Menunggu pengambilan di kantor' : 'Menunggu dikirim admin';
}

function withdrawal_row($r) {
    return [
        'id' => (int)$r['id'], 'amount' => (int)$r['amount'], 'method' => $r['method'],
        'provider' => (string)$r['account_provider'], 'number' => (string)$r['account_number'], 'holder' => (string)$r['account_holder'],
        'status' => $r['status'], 'label' => withdrawal_label($r['method'], $r['status']), 'note' => (string)$r['note'],
        'createdAt' => $r['created_at'], 'processedAt' => $r['processed_at'],
    ];
}

// Saldo & riwayat pendapatan kurir. Saldo = total pendapatan - penarikan yang menunggu/selesai.
function courier_wallet($conn, $courierId, $withLists = true) {
    $e = db_one($conn, "SELECT COALESCE(SUM(amount),0) AS total, COUNT(*) AS n FROM courier_earnings WHERE courier_id = ?", 'i', [$courierId]);
    $w = db_one($conn, "SELECT
            COALESCE(SUM(CASE WHEN status IN ('Menunggu','Selesai') THEN amount END),0) AS held,
            COALESCE(SUM(CASE WHEN status = 'Selesai' THEN amount END),0) AS paid,
            COALESCE(SUM(CASE WHEN status = 'Menunggu' THEN amount END),0) AS pending
        FROM courier_withdrawals WHERE courier_id = ?", 'i', [$courierId]);
    $out = ['total' => (int)$e['total'], 'count' => (int)$e['n'], 'withdrawn' => (int)$w['paid'], 'pending' => (int)$w['pending'],
            'balance' => max(0, (int)$e['total'] - (int)$w['held'])];
    if (!$withLists) return $out;
    $out['earnings'] = [];
    foreach (db_all($conn, "SELECT ce.amount, ce.payment_method, ce.created_at, o.order_code, o.pickup_date, o.vehicle, o.pickup_fee, o.distance_km,
                u.name AS user_name FROM courier_earnings ce JOIN orders o ON o.id = ce.order_id JOIN users u ON u.id = o.user_id
            WHERE ce.courier_id = ? ORDER BY ce.id DESC LIMIT 200", 'i', [$courierId]) as $r) {
        $out['earnings'][] = ['code' => $r['order_code'], 'name' => $r['user_name'], 'date' => $r['pickup_date'], 'vehicle' => (string)$r['vehicle'],
            'fee' => (int)$r['pickup_fee'], 'km' => (float)$r['distance_km'], 'amount' => (int)$r['amount'],
            'method' => $r['payment_method'], 'at' => $r['created_at']];
    }
    $out['withdrawals'] = [];
    foreach (db_all($conn, "SELECT * FROM courier_withdrawals WHERE courier_id = ? ORDER BY id DESC LIMIT 100", 'i', [$courierId]) as $r) {
        $out['withdrawals'][] = withdrawal_row($r);
    }
    $out['hub'] = hub_info($conn);
    $out['accounts'] = courier_accounts($conn, $courierId);
    return $out;
}

// ===== Tugas kurir & pesanan user (dipakai saat halaman dibuka DAN saat polling) =====
function kurir_tasks_payload($conn, $courierId) {
    $out = [];
    foreach (array_reverse(order_rows($conn, "o.courier_id = ?", 'i', [$courierId])) as $o) {
        $out[] = [
            'id' => $o['order_code'],
            'name' => htmlspecialchars($o['user_name'], ENT_QUOTES, 'UTF-8'),
            'phone' => htmlspecialchars((string)$o['user_phone'], ENT_QUOTES, 'UTF-8'),
            'address' => htmlspecialchars($o['address'] . ', ' . $o['district'], ENT_QUOTES, 'UTF-8'),
            'addressRaw' => $o['address'] . ', ' . $o['district'],
            'date' => $o['pickup_date'],
            'time' => htmlspecialchars($o['pickup_time'], ENT_QUOTES, 'UTF-8'),
            'types' => htmlspecialchars((string)$o['types'], ENT_QUOTES, 'UTF-8'),
            'estimate' => (float)$o['estimated_weight'],
            'weight' => $o['actual_weight'] !== null ? (float)$o['actual_weight'] : 0,
            'status' => $o['status'],
            'note' => htmlspecialchars((string)$o['notes'], ENT_QUOTES, 'UTF-8'),
            'verified' => $o['verified'],
            'lat' => ($o['latitude'] !== null && $o['longitude'] !== null) ? $o['latitude'] . ', ' . $o['longitude'] : '',
            'photo' => photo_src($o['user_photo'] ?? ''),
            'payMethod' => $o['payment_method'], 'payStatus' => $o['payment_status'],
            'payProof' => photo_src($o['payment_proof'] ?? ''), 'payNote' => (string)($o['payment_note'] ?? ''), 'payTotal' => (int)($o['payment_total'] ?? 0),
            'paidToOther' => (!empty($o['payment_courier_id']) && (int)$o['payment_courier_id'] !== (int)$courierId && $o['payment_status'] === 'Terkonfirmasi')
                ? (function () use ($conn, $o) { $p = courier_public_payload($conn, (int)$o['payment_courier_id']); return $p ? ['name' => $p['name'], 'phone' => $p['phone']] : null; })() : null,
            // Nota hanya dikirim ke kurir untuk pembayaran di tempat (kurir yang menagih uangnya).
            'nota' => $o['payment_method'] === 'Tunai' ? order_nota($conn, $o) : null,
            'cashReceivedAt' => $o['cash_received_at'] ?? null,
            'km' => pickup_distance_km($o),
            'pickupFee' => (int)($o['pickup_fee'] ?? 0), 'courierFee' => (int)($o['courier_fee'] ?? 0), 'vehicle' => (string)($o['vehicle'] ?? ''),
            'estimatedValue' => (float)($o['estimated_value'] ?? $o['total_value'] ?? 0),
            'hasProof' => order_has_pickup_proof($conn, $o['id'], (int)$courierId),
        ];
    }
    return $out;
}

function user_orders_payload($conn, $email) {
    $email = strtolower((string)$email);
    $out = [];
    foreach (order_rows($conn, "u.email = ?", 's', [$email]) as $o) {
        $out[] = [
            'id' => $o['order_code'], 'email' => $email,
            'address' => $o['address'], 'district' => $o['district'],
            'date' => $o['pickup_date'], 'time' => $o['pickup_time'], 'notes' => (string)$o['notes'],
            'types' => $o['types'] ? explode(', ', $o['types']) : [],
            'weight' => $o['actual_weight'] !== null ? (float)$o['actual_weight'] : (float)$o['estimated_weight'],
            'value' => $o['final_value'] !== null ? (int)$o['final_value'] : (int)$o['estimated_value'],
            'status' => $o['status'], 'created' => $o['created_at'], 'courier' => (string)($o['courier_name'] ?? ''),
            'courierPhoto' => photo_src($o['courier_photo'] ?? ''),
            'paymentMethod' => $o['payment_method'], 'paymentStatus' => $o['payment_status'], 'paymentNote' => (string)($o['payment_note'] ?? ''),
            'payTotal' => order_nota($conn, $o)['total'],
            'pickupFee' => (int)($o['pickup_fee'] ?? 0), 'courierFee' => (int)($o['courier_fee'] ?? 0),
            'vehicle' => (string)($o['vehicle'] ?? ''), 'distanceKm' => pickup_distance_km($o),
            'earned' => $o['status'] === 'Selesai',
            'courierPay' => (!empty($o['courier_id']) && $o['payment_method'] !== 'Tunai' && $o['payment_status'] !== 'Terkonfirmasi' && !in_array($o['status'], ['Selesai', 'Ditolak', 'Dibatalkan'], true)) ? courier_public_payload($conn, (int)$o['courier_id']) : null,
            'courierPhone' => (string)($o['courier_phone'] ?? ''),
            'cancelable' => in_array($o['status'], CANCELABLE_STATUSES, true),
            // Chat kurir hanya selama pesanan berjalan; setelah selesai/batal baru tersedia lagi lewat pesanan baru.
            'canChat' => !empty($o['courier_id']) && !in_array($o['status'], ['Selesai', 'Ditolak', 'Dibatalkan'], true),
            'cancelNote' => $o['status'] === 'Dibatalkan' ? (string)($o['reject_reason'] ?? '') : '',
        ];
    }
    return $out;
}

// ===== Notifikasi nyata dari database (admin, user, kurir) =====
function notif_payload($conn, $me, $limit = 60) {
    if (!$me) return ['items' => [], 'unread' => 0];
    $uid = (int)$me['id']; $role = (string)$me['role'];
    $rows = db_all($conn, "SELECT n.id, n.title, n.message, n.type, n.created_at,
            (CASE WHEN n.user_id IS NULL
                  THEN EXISTS(SELECT 1 FROM notification_reads r WHERE r.notification_id = n.id AND r.user_id = ?)
                  ELSE n.is_read END) AS is_read
          FROM notifications n
         WHERE n.user_id = ? OR (n.user_id IS NULL AND n.target_role IN (?, 'semua'))
         ORDER BY n.id DESC LIMIT " . (int)$limit, 'iis', [$uid, $uid, $role]);
    $items = []; $unread = 0;
    foreach ($rows as $r) {
        $read = (int)$r['is_read'] === 1;
        if (!$read) $unread++;
        $items[] = ['id' => (int)$r['id'], 'title' => $r['title'], 'message' => (string)$r['message'],
                    'type' => $r['type'], 'at' => $r['created_at'], 'read' => $read];
    }
    return ['items' => $items, 'unread' => $unread];
}

// $id = 0 -> tandai semua notifikasi milik akun ini sebagai dibaca
function notif_mark_read($conn, $me, $id = 0) {
    $uid = (int)$me['id']; $role = (string)$me['role']; $id = (int)$id;
    $only = $id > 0 ? ' AND n.id = ' . $id : '';
    db_exec($conn, "UPDATE notifications n SET n.is_read = 1 WHERE n.user_id = ?" . $only, 'i', [$uid]);
    db_exec($conn, "INSERT IGNORE INTO notification_reads (notification_id, user_id)
                    SELECT n.id, ? FROM notifications n WHERE n.user_id IS NULL AND n.target_role IN (?, 'semua')" . $only, 'is', [$uid, $role]);
}

// ===== Pusat Bantuan (tanya admin) =====
// Percakapan satu akun (user/kurir) dengan admin. $markRead = true saat pemilik akun membuka halamannya.
function support_user_payload($conn, $uid, $markRead = false) {
    $uid = (int)$uid;
    if ($markRead) db_exec($conn, "UPDATE support_messages SET is_read = 1 WHERE user_id = ? AND sender_role = 'admin'", 'i', [$uid]);
    $rows = db_all($conn, "SELECT id, sender_role, message, created_at, is_read FROM (
            SELECT * FROM support_messages WHERE user_id = ? ORDER BY id DESC LIMIT 100) t ORDER BY id", 'i', [$uid]);
    $msgs = []; $unread = 0;
    foreach ($rows as $r) {
        $fromAdmin = $r['sender_role'] === 'admin';
        if ($fromAdmin && (int)$r['is_read'] === 0) $unread++;
        $ts = strtotime($r['created_at']);
        $msgs[] = ['id' => (int)$r['id'], 'mine' => !$fromAdmin, 'text' => $r['message'],
                   'date' => date('d/m/Y', $ts), 'time' => date('H:i', $ts), 'ts' => $ts];
    }
    return ['messages' => $msgs, 'unread' => $unread];
}

// Daftar percakapan untuk admin (terbaru di atas) + jumlah pesan yang belum dibaca admin
function support_threads_payload($conn) {
    $threads = db_all($conn, "SELECT sm.user_id, u.name, u.email, u.role, u.profile_photo,
            SUM(sm.sender_role <> 'admin' AND sm.is_read = 0) AS unread, MAX(sm.id) AS last_id
        FROM support_messages sm JOIN users u ON u.id = sm.user_id
        GROUP BY sm.user_id, u.name, u.email, u.role, u.profile_photo
        ORDER BY last_id DESC LIMIT 60");
    if (!$threads) return ['threads' => [], 'unread' => 0];
    $ids = array_map(function ($t) { return (int)$t['user_id']; }, $threads);
    $msgsBy = [];
    foreach (db_all($conn, "SELECT id, user_id, sender_role, message, created_at FROM support_messages
            WHERE user_id IN (" . implode(',', $ids) . ") ORDER BY id") as $m) {
        $ts = strtotime($m['created_at']);
        $msgsBy[(int)$m['user_id']][] = ['id' => (int)$m['id'], 'fromAdmin' => $m['sender_role'] === 'admin', 'text' => $m['message'],
            'date' => date('d/m/Y', $ts), 'time' => date('H:i', $ts)];
    }
    $out = []; $total = 0;
    foreach ($threads as $t) {
        $uid = (int)$t['user_id'];
        $list = array_slice($msgsBy[$uid] ?? [], -80);
        $last = $list ? end($list) : null;
        $un = (int)$t['unread']; $total += $un;
        $out[] = ['userId' => $uid, 'name' => $t['name'], 'email' => $t['email'], 'role' => $t['role'] === 'kurir' ? 'Kurir' : 'Pengguna',
            'photo' => photo_src($t['profile_photo']), 'unread' => $un, 'messages' => $list,
            'last' => $last ? $last['text'] : '', 'lastAt' => $last ? ($last['date'] . ' ' . $last['time']) : ''];
    }
    return ['threads' => $out, 'unread' => $total];
}

// Kurir ditugaskan -> beri tahu kurir dan pelanggan
function notify_courier_assigned($conn, $o, $courierId) {
    $uid = courier_user_id($conn, $courierId);
    $cust = db_one($conn, "SELECT name FROM users WHERE id = ?", 'i', [$o['user_id']]);
    $cour = db_one($conn, "SELECT u.name FROM couriers c JOIN users u ON u.id = c.user_id WHERE c.id = ?", 'i', [$courierId]);
    $fresh = db_one($conn, "SELECT payment_method, payment_status, payment_proof, payment_total FROM orders WHERE id = ?", 'i', [(int)$o['id']]);
    $paid = $fresh && $fresh['payment_status'] === 'Terkonfirmasi';
    $cash = $fresh && $fresh['payment_method'] === 'Tunai';
    $hasProof = $fresh && payment_proof_exists($fresh);
    if ($uid) notify($conn, $uid, 'kurir', 'Tugas baru ditugaskan',
        'Pesanan ' . $o['order_code'] . ' dari ' . ($cust['name'] ?? 'pelanggan') . ' — ' . $o['address'] . ', ' . $o['district'] .
        '. Jadwal ' . $o['pickup_date'] . ' ' . $o['pickup_time'] . '. ' .
        ($cash ? 'Pelanggan membayar ongkos ' . rupiah_text($fresh['payment_total']) . ' secara tunai langsung kepadamu saat penjemputan. ' : ($paid ? 'Ongkos sudah dibayar. ' : ($hasProof ? 'Periksa bukti pembayaran ongkos ' . rupiah_text($fresh['payment_total']) . ' di Detail pesanan, lalu konfirmasi atau tolak. ' : 'Pelanggan akan membayar ongkos ke rekeningmu. '))) .
        'Buka Daftar Penjemputan.');
    $msg = 'Kurir ' . ($cour['name'] ?? '') . ' akan menjemput pesanan ' . $o['order_code'] . '.';
    if ($cash) {
        $msg .= ' Siapkan uang tunai ' . rupiah_text($fresh['payment_total']) . ' untuk diberikan langsung ke kurir saat penjemputan.';
    } elseif (!$paid) {
        $acc = courier_accounts($conn, $courierId);
        $parts = [];
        foreach ($acc as $m => $a) if ($a) $parts[] = $m . ' ' . $a['name'] . ' ' . $a['number'] . ' a.n. ' . $a['holder'];
        $msg .= ' Bayar ongkos langsung ke kurir: ' . ($parts ? implode(' / ', $parts) : '(rekening belum diisi)') . ', lalu unggah buktinya di Lacak Pesanan.';
    }
    notify($conn, (int)$o['user_id'], 'user', 'Kurir ditugaskan', $msg);
}

// ===== Uang untuk user dari sampah yang disetor (harga per kg ditentukan admin lewat Jenis & Harga Sampah) =====
function ensure_user_earnings_table($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS user_earnings (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            order_id INT UNSIGNED NOT NULL,
            weight DECIMAL(10,2) NOT NULL DEFAULT 0,
            amount INT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_user_earning_order (order_id),
            KEY idx_user_earning_user (user_id),
            CONSTRAINT user_earnings_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            CONSTRAINT user_earnings_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) { error_log('ensure_user_earnings_table: ' . $e->getMessage()); }
}

// Pesanan selesai -> nilai sampah (berat x harga per kg) dicatat sebagai uang milik user. Satu pesanan hanya dihitung sekali.
// Memakai hasil penimbangan (final_value) bila ada, jika belum memakai estimasi dari form pemesanan.
function credit_user_earning($conn, $orderId) {
    ensure_user_earnings_table($conn);
    $o = db_one($conn, "SELECT * FROM orders WHERE id = ?", 'i', [$orderId]);
    if (!$o) return;
    $amount = (int)($o['final_value'] !== null ? $o['final_value'] : $o['estimated_value']);
    $kg = $o['actual_weight'] !== null ? (float)$o['actual_weight'] : (float)$o['estimated_weight'];
    if ($amount <= 0) return;
    $r = db_exec($conn, "INSERT IGNORE INTO user_earnings (user_id, order_id, weight, amount) VALUES (?, ?, ?, ?)",
        'iidi', [$o['user_id'], $orderId, $kg, $amount]);
    if ($r['affected'] > 0) {
        notify($conn, (int)$o['user_id'], 'user', 'Uang dari sampahmu masuk',
            'Kamu mendapat ' . rupiah_text($amount) . ' dari ' . rtrim(rtrim(number_format($kg, 2, ',', '.'), '0'), ',') . ' kg sampah pada pesanan ' . $o['order_code'] . '.', 'Sistem');
    }
}

// Saldo uang user = total uang dari sampah - penarikan yang menunggu/selesai (sama seperti saldo kurir).
function user_wallet($conn, $userId) {
    ensure_user_earnings_table($conn);
    $e = db_one($conn, "SELECT COALESCE(SUM(amount),0) AS total, COUNT(*) AS n FROM user_earnings WHERE user_id = ?", 'i', [(int)$userId]);
    $w = db_one($conn, "SELECT
            COALESCE(SUM(CASE WHEN status IN ('Menunggu','Selesai') THEN amount END),0) AS held,
            COALESCE(SUM(CASE WHEN status = 'Selesai' THEN amount END),0) AS paid,
            COALESCE(SUM(CASE WHEN status = 'Menunggu' THEN amount END),0) AS pending
        FROM user_withdrawals WHERE user_id = ?", 'i', [(int)$userId]);
    $list = [];
    foreach (db_all($conn, "SELECT ue.amount, ue.weight, ue.created_at, o.order_code FROM user_earnings ue JOIN orders o ON o.id = ue.order_id
            WHERE ue.user_id = ? ORDER BY ue.id DESC LIMIT 100", 'i', [(int)$userId]) as $r) {
        $list[] = ['code' => $r['order_code'], 'weight' => (float)$r['weight'], 'amount' => (int)$r['amount'], 'at' => $r['created_at']];
    }
    $wd = [];
    foreach (db_all($conn, "SELECT * FROM user_withdrawals WHERE user_id = ? ORDER BY id DESC LIMIT 100", 'i', [(int)$userId]) as $r) $wd[] = withdrawal_row($r);
    return ['total' => (int)$e['total'], 'count' => (int)$e['n'], 'items' => $list,
            'withdrawn' => (int)$w['paid'], 'pending' => (int)$w['pending'], 'balance' => max(0, (int)$e['total'] - (int)$w['held']),
            'withdrawals' => $wd, 'hub' => hub_info($conn)];
}

// Jadwal kerja mingguan + sakit/izin semua kurir, dipakai admin untuk melihat siapa bertugas pada hari & jam tertentu.
function courier_duty_payload($conn) {
    ensure_shift_groups($conn);
    $groups = [];
    $modes = [];
    foreach (db_all($conn, "SELECT id, shift_group, shift_mode FROM couriers") as $r) {
        $groups[(int)$r['id']] = $r['shift_group'] === null ? null : (int)$r['shift_group'];
        $modes[(int)$r['id']] = in_array($r['shift_mode'], SHIFT_MODES, true) ? $r['shift_mode'] : 'Bergilir';
    }
    $leaves = [];
    foreach (db_all($conn, "SELECT courier_id, leave_type, date_from, date_to, reason FROM courier_leaves WHERE status = 'Aktif' AND date_to >= CURDATE() - INTERVAL 7 DAY ORDER BY date_from") as $r) {
        $leaves[] = ['courierId' => (int)$r['courier_id'], 'type' => $r['leave_type'], 'from' => $r['date_from'], 'to' => $r['date_to'], 'reason' => (string)$r['reason']];
    }
    return ['groups' => (object)$groups, 'modes' => (object)$modes, 'slots' => shift_slot_labels(), 'leaves' => $leaves, 'shifts' => PICKUP_SHIFTS];
}

// Daftar pengajuan penarikan uang sampah oleh user (untuk admin).
function user_withdrawals_admin($conn) {
    $out = [];
    foreach (db_all($conn, "SELECT uw.*, u.name AS user_name, u.email AS user_email FROM user_withdrawals uw JOIN users u ON u.id = uw.user_id
            ORDER BY (uw.status = 'Menunggu') DESC, uw.id DESC LIMIT 300") as $r) {
        $out[] = withdrawal_row($r) + ['user' => $r['user_name'], 'email' => $r['user_email']];
    }
    return $out;
}

// ===== Penugasan kurir otomatis =====
// ===== Jadwal kerja & izin/sakit kurir =====
// weekday memakai ISO: 1 = Senin ... 7 = Minggu. Kurir yang belum pernah mengatur jadwal dianggap tersedia setiap hari & jam.
const WEEKDAY_NAMES = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

// "08:00 - 11:00" -> [menitMulai, menitSelesai] atau null bila format tidak dikenali.
function parse_pickup_slot($text) {
    if (preg_match('/(\d{1,2})[:.](\d{2})\s*[-–]\s*(\d{1,2})[:.](\d{2})/u', (string)$text, $m)) {
        return [(int)$m[1] * 60 + (int)$m[2], (int)$m[3] * 60 + (int)$m[4]];
    }
    return null;
}

function courier_leave_on($conn, $courierId, $date) {
    $r = db_one($conn, "SELECT leave_type FROM courier_leaves WHERE courier_id = ? AND status = 'Aktif' AND ? BETWEEN date_from AND date_to ORDER BY id DESC LIMIT 1", 'is', [(int)$courierId, $date]);
    return $r ? $r['leave_type'] : '';
}

// ===== Shift kurir: DITENTUKAN ADMIN (Pagi / Siang tetap). Kurir yang belum diatur admin memakai pola Bergilir otomatis. =====
// Hari kerja Senin-Sabtu (Minggu libur). Ada dua shift: Pagi (08:00-12:00) dan Siang (13:00-17:00); istirahat 12:00-13:00.
// Kurir dibagi dua kelompok (0 dan 1) yang seimbang jumlahnya. Tiap pekan kelompok bertukar shift, sehingga semua kurir mendapat
// jam pagi dan siang yang sama banyak. Kurir baru otomatis masuk kelompok yang anggotanya lebih sedikit.
const PICKUP_SHIFTS = ['Pagi' => ['08:00', '12:00'], 'Siang' => ['13:00', '17:00']];
const PICKUP_SLOTS = ['08:00 - 10:00' => 'Pagi', '10:00 - 12:00' => 'Pagi', '13:00 - 15:00' => 'Siang', '15:00 - 17:00' => 'Siang'];
const SHIFT_MODES = ['Bergilir', 'Pagi', 'Siang']; // pilihan yang bisa ditetapkan admin per kurir (Bergilir = pagi/siang bertukar tiap pekan)
const SLOT_CAPACITY_PER_COURIER = 2; // maksimal pesanan per kurir pada satu jam penjemputan
const MAX_ADVANCE_DAYS = 30;         // pemesanan paling jauh 30 hari ke depan
const MIN_LEAD_MINUTES = 0;          // sisa waktu minimum sebelum slot BERAKHIR agar masih bisa dipesan hari ini (0 = selama slot belum berakhir)

function jakarta_now() { return new DateTime('now', new DateTimeZone('Asia/Jakarta')); }

// [hari sejak 1970, hari dalam pekan ISO (1=Senin..7=Minggu), nomor pekan (Senin-awal)] untuk tanggal Y-m-d.
function shift_day_info($date) {
    $days = intdiv((int)strtotime($date . ' 00:00:00 UTC'), 86400);
    return [$days, (($days + 3) % 7) + 1, intdiv($days + 3, 7)];
}

// Kurir yang belum punya kelompok dimasukkan ke kelompok yang lebih sedikit anggotanya (adil untuk kurir baru).
function ensure_shift_groups($conn) {
    $none = db_all($conn, "SELECT id FROM couriers WHERE shift_group IS NULL ORDER BY id");
    if (!$none) return;
    $cnt = [0 => 0, 1 => 0];
    foreach (db_all($conn, "SELECT shift_group AS g, COUNT(*) AS n FROM couriers WHERE shift_group IS NOT NULL AND status = 'Aktif' GROUP BY shift_group") as $r) $cnt[(int)$r['g']] = (int)$r['n'];
    foreach ($none as $r) {
        $g = $cnt[0] <= $cnt[1] ? 0 : 1;
        db_exec($conn, "UPDATE couriers SET shift_group = ? WHERE id = ?", 'ii', [$g, (int)$r['id']]);
        $cnt[$g]++;
    }
}

// 'Pagi' / 'Siang' / 'Libur' untuk seorang kurir pada tanggal tertentu.
function courier_shift_on($conn, $courierId, $date) {
    ensure_shift_groups($conn);
    $r = db_one($conn, "SELECT shift_group, shift_mode FROM couriers WHERE id = ?", 'i', [(int)$courierId]);
    if (!$r) return 'Libur';
    [$days, $wd, $wk] = shift_day_info($date);
    if ($wd === 7) return 'Libur';
    $mode = (string)($r['shift_mode'] ?? 'Bergilir');
    if ($mode === 'Pagi' || $mode === 'Siang') return $mode; // ditetapkan admin
    if ($r['shift_group'] === null) return 'Libur';
    return (($wk + (int)$r['shift_group']) % 2 === 0) ? 'Pagi' : 'Siang';
}

// Admin mengubah shift kurir: pesanan berstatus Ditugaskan (belum berangkat) pada hari mendatang yang jamnya tidak lagi cocok
// dengan shift baru dialihkan otomatis ke kurir lain. Mengembalikan jumlah pesanan yang dialihkan.
function courier_shift_reassign($conn, $courierId) {
    $moved = 0;
    $orders = db_all($conn, "SELECT id, pickup_date, pickup_time FROM orders WHERE courier_id = ? AND status = 'Ditugaskan' AND pickup_date >= CURDATE() ORDER BY pickup_date, id", 'i', [(int)$courierId]);
    foreach ($orders as $r) {
        if (courier_is_available($conn, (int)$courierId, (string)$r['pickup_date'], (string)$r['pickup_time'])) continue;
        $oid = (int)$r['id'];
        db_exec($conn, "INSERT INTO order_declines (order_id, courier_id, reason) VALUES (?, ?, ?)", 'iis', [$oid, (int)$courierId, 'Shift kurir diubah admin']);
        reset_payment_for_new_courier($conn, $oid);
        db_exec($conn, "UPDATE orders SET courier_id = NULL WHERE id = ?", 'i', [$oid]);
        set_status($conn, $oid, 'Diproses', null);
        $moved++;
        if (!auto_assign_courier($conn, $oid)) {
            $o = db_one($conn, "SELECT order_code FROM orders WHERE id = ?", 'i', [$oid]);
            notify($conn, null, 'admin', 'Belum ada kurir pengganti', 'Pesanan ' . $o['order_code'] . ' belum mendapat kurir pengganti setelah shift kurir diubah. Sistem mencoba lagi otomatis.', 'Sistem');
        }
    }
    return $moved;
}

// Shift yang melayani jam penjemputan tertentu (jam lama di data lama dikenali dari jam mulainya).
function slot_shift($slotText) {
    if (isset(PICKUP_SLOTS[$slotText])) return PICKUP_SLOTS[$slotText];
    $s = parse_pickup_slot($slotText);
    return $s ? ($s[0] < 12 * 60 ? 'Pagi' : 'Siang') : null;
}

// Apakah kurir bertugas (shift hari itu cocok dengan jam penjemputan) dan tidak sakit/izin?
function courier_is_available($conn, $courierId, $date, $slotText) {
    if (courier_leave_on($conn, $courierId, $date) !== '') return false;
    $shift = courier_shift_on($conn, $courierId, $date);
    if ($shift === 'Libur') return false;
    $need = slot_shift($slotText);
    return $need === null ? true : $need === $shift;
}

function courier_slot_has_capacity($conn, $courierId, $date, $slot, $exceptOrderId = 0) {
    $r = db_one($conn, "SELECT COUNT(*) AS n FROM orders WHERE courier_id = ? AND pickup_date = ? AND pickup_time = ? AND id <> ? AND status NOT IN ('Selesai','Ditolak','Dibatalkan')",
        'issi', [(int)$courierId, $date, $slot, (int)$exceptOrderId]);
    return (int)$r['n'] < SLOT_CAPACITY_PER_COURIER;
}

// Aturan tanggal penjemputan: tidak boleh terlewat, Minggu libur, maksimal 30 hari ke depan. Mengembalikan teks error atau null.
function pickup_date_error($date) {
    $d = DateTime::createFromFormat('Y-m-d', (string)$date);
    if (!$d || $d->format('Y-m-d') !== $date) return 'Tanggal penjemputan tidak valid.';
    $now = jakarta_now(); $today = $now->format('Y-m-d');
    if ($date < $today) return 'Tanggal penjemputan sudah terlewat. Pilih hari ini atau hari berikutnya.';
    if (shift_day_info($date)[1] === 7) return 'Hari Minggu libur. Pilih hari Senin sampai Sabtu.';
    if ($date > (clone $now)->modify('+' . MAX_ADVANCE_DAYS . ' days')->format('Y-m-d')) return 'Pemesanan paling jauh ' . MAX_ADVANCE_DAYS . ' hari ke depan.';
    return null;
}

function pickup_slot_error($date, $slot) {
    if (!isset(PICKUP_SLOTS[$slot])) return 'Jam penjemputan tidak tersedia.';
    $now = jakarta_now();
    if ($date === $now->format('Y-m-d')) {
        $end = parse_pickup_slot($slot)[1]; // jam yang masih berjalan tetap bisa dipilih; tertutup setelah slot berakhir
        if ($end <= (int)$now->format('H') * 60 + (int)$now->format('i') + MIN_LEAD_MINUTES) return 'Jam ini sudah berakhir. Pilih jam berikutnya atau hari lain.';
    }
    return null;
}

// Validasi rekening bank DAN e-wallet kurir (keduanya wajib). $src berisi bank_provider, bank_number, bank_holder, ew_provider, ew_number, ew_holder.
// Mengembalikan [data, pesanError]; data = ['bank' => [provider, nomor, pemilik], 'ew' => [...]].
function parse_courier_accounts(array $src) {
    $acc = [];
    foreach (['bank' => 'rekening bank', 'ew' => 'e-wallet'] as $k => $label) {
        $pv = mb_substr(trim((string)($src[$k . '_provider'] ?? '')), 0, 50);
        $nm = trim((string)($src[$k . '_number'] ?? ''));
        $hd = mb_substr(trim((string)($src[$k . '_holder'] ?? '')), 0, 100);
        if ($pv === '' || $nm === '' || $hd === '') return [null, 'Nama, nomor, dan nama pemilik ' . $label . ' wajib diisi.'];
        if (!preg_match('/^[0-9][0-9\s\-]{4,29}$/', $nm)) return [null, 'Nomor ' . $label . ' tidak valid (5-30 angka).'];
        $acc[$k] = [$pv, $nm, $hd];
    }
    return [$acc, ''];
}

// Label jam penjemputan per shift, mis. ['Pagi' => ['08.00–10.00', '10.00–12.00'], 'Siang' => [...]] (untuk keterangan di user/admin/kurir).
function shift_slot_labels() {
    $out = ['Pagi' => [], 'Siang' => []];
    foreach (PICKUP_SLOTS as $label => $shift) $out[$shift][] = str_replace([':', ' - '], ['.', '–'], $label);
    return $out;
}

// Alasan jelas kenapa satu jam penjemputan tidak bisa dipilih (dipakai form user).
function slot_unavailable_reason($conn, $date, $slot) {
    $onDuty = [];
    foreach (db_all($conn, "SELECT c.id FROM couriers c JOIN users u ON u.id = c.user_id WHERE c.status = 'Aktif' AND u.status = 'Aktif' AND u.role = 'kurir'") as $r) {
        if (courier_is_available($conn, (int)$r['id'], (string)$date, (string)$slot)) $onDuty[] = (int)$r['id'];
    }
    if (!$onDuty) return 'belum ada kurir yang bertugas pada jam ini';
    $free = array_filter($onDuty, fn($cid) => courier_slot_has_capacity($conn, $cid, (string)$date, (string)$slot));
    if (!$free) return 'kuota kurir pada jam ini sudah penuh';
    return 'kurir yang bertugas belum mengisi rekening pembayaran';
}

// Daftar jam penjemputan untuk satu tanggal beserta ketersediaannya (dipakai form user).
function pickup_slots_payload($conn, $date) {
    $err = pickup_date_error($date);
    if ($err) return ['slots' => [], 'reason' => $err];
    $slots = [];
    foreach (PICKUP_SLOTS as $label => $shift) {
        $e = pickup_slot_error($date, $label);
        $cid = $e ? null : pick_courier_for_slot($conn, $date, $label);
        $slots[] = ['value' => $label, 'label' => str_replace(':', '.', $label), 'shift' => $shift,
                    'shiftHours' => str_replace(':', '.', PICKUP_SHIFTS[$shift][0]) . '–' . str_replace(':', '.', PICKUP_SHIFTS[$shift][1]),
                    'available' => (bool)$cid,
                    'reason' => $e ?: ($cid ? '' : slot_unavailable_reason($conn, $date, $label))];
    }
    return ['slots' => $slots, 'reason' => ''];
}

// Shift kurir 14 hari ke depan + riwayat sakit/izin (ditampilkan di halaman kurir; shift hanya bisa diubah admin).
function courier_schedule_payload($conn, $courierId) {
    ensure_shift_groups($conn);
    $g = db_one($conn, "SELECT shift_group, shift_mode FROM couriers WHERE id = ?", 'i', [(int)$courierId]);
    $up = [];
    $d = jakarta_now();
    for ($i = 0; $i < 14; $i++) {
        $date = $d->format('Y-m-d');
        $shift = courier_shift_on($conn, $courierId, $date);
        $up[] = ['date' => $date, 'day' => WEEKDAY_NAMES[shift_day_info($date)[1]], 'shift' => $shift,
                 'hours' => $shift === 'Libur' ? '' : PICKUP_SHIFTS[$shift][0] . ' – ' . PICKUP_SHIFTS[$shift][1], 'leave' => courier_leave_on($conn, $courierId, $date)];
        $d->modify('+1 day');
    }
    $leaves = [];
    foreach (db_all($conn, "SELECT id, leave_type, date_from, date_to, reason, status FROM courier_leaves WHERE courier_id = ? AND date_to >= CURDATE() - INTERVAL 30 DAY ORDER BY date_from DESC, id DESC LIMIT 50", 'i', [(int)$courierId]) as $r) {
        $leaves[] = ['id' => (int)$r['id'], 'type' => $r['leave_type'], 'from' => $r['date_from'], 'to' => $r['date_to'], 'reason' => (string)$r['reason'], 'status' => $r['status']];
    }
    return ['group' => $g && $g['shift_group'] !== null ? (int)$g['shift_group'] : null, 'mode' => $g && in_array($g['shift_mode'], SHIFT_MODES, true) ? $g['shift_mode'] : 'Bergilir', 'upcoming' => $up, 'leaves' => $leaves, 'shifts' => PICKUP_SHIFTS];
}

// Kurir sakit/izin: pesanan miliknya pada rentang tanggal itu (yang belum dijemput) dialihkan otomatis ke kurir lain.
// Mengembalikan ['moved' => jumlah pesanan dialihkan, 'replaced' => yang sudah mendapat pengganti].
function courier_leave_apply($conn, $courierId, $dateFrom, $dateTo, $type, $reason) {
    db_exec($conn, "INSERT INTO courier_leaves (courier_id, leave_type, date_from, date_to, reason) VALUES (?, ?, ?, ?, ?)",
        'issss', [(int)$courierId, $type, $dateFrom, $dateTo, $reason !== '' ? $reason : null]);
    $moved = 0; $replaced = 0;
    $orders = db_all($conn, "SELECT id FROM orders WHERE courier_id = ? AND status IN ('Ditugaskan','Menuju Lokasi') AND pickup_date BETWEEN ? AND ? ORDER BY pickup_date, id",
        'iss', [(int)$courierId, $dateFrom, $dateTo]);
    foreach ($orders as $r) {
        $oid = (int)$r['id'];
        db_exec($conn, "INSERT INTO order_declines (order_id, courier_id, reason) VALUES (?, ?, ?)", 'iis', [$oid, (int)$courierId, 'Kurir ' . strtolower($type)]);
        reset_payment_for_new_courier($conn, $oid);
        db_exec($conn, "UPDATE orders SET courier_id = NULL WHERE id = ?", 'i', [$oid]);
        set_status($conn, $oid, 'Diproses', null);
        $moved++;
        $o = db_one($conn, "SELECT order_code, user_id FROM orders WHERE id = ?", 'i', [$oid]);
        if (auto_assign_courier($conn, $oid)) {
            $replaced++;
        } else {
            notify($conn, (int)$o['user_id'], 'user', 'Mencarikan kurir pengganti',
                'Kurir untuk pesanan ' . $o['order_code'] . ' berhalangan (' . strtolower($type) . '). Sistem sedang mencarikan kurir lain pada jadwalmu.');
            notify($conn, null, 'admin', 'Belum ada kurir pengganti', 'Pesanan ' . $o['order_code'] . ' belum mendapat kurir pengganti karena kurirnya ' . strtolower($type) . '. Sistem mencoba lagi otomatis.', 'Sistem');
        }
    }
    return ['moved' => $moved, 'replaced' => $replaced];
}

// ===== Rekening pembayaran kurir =====
// User membayar ongkos langsung ke rekening / e-wallet kurir yang ditugaskan, jadi kurir wajib mengisi minimal satu.
function courier_accounts($conn, $courierId) {
    $r = db_one($conn, "SELECT * FROM courier_accounts WHERE courier_id = ?", 'i', [(int)$courierId]);
    $acc = ['Transfer Bank' => null, 'E-Wallet' => null];
    if ($r) {
        if (!empty($r['bank_number'])) $acc['Transfer Bank'] = ['name' => (string)$r['bank_provider'], 'number' => (string)$r['bank_number'], 'holder' => (string)$r['bank_holder']];
        if (!empty($r['ew_number'])) $acc['E-Wallet'] = ['name' => (string)$r['ew_provider'], 'number' => (string)$r['ew_number'], 'holder' => (string)$r['ew_holder']];
    }
    return $acc;
}

// Data kurir yang ditampilkan ke user (nama, telepon, rekening tujuan pembayaran).
function courier_public_payload($conn, $courierId) {
    $c = db_one($conn, "SELECT c.id, u.name, u.phone, u.profile_photo FROM couriers c JOIN users u ON u.id = c.user_id WHERE c.id = ?", 'i', [(int)$courierId]);
    if (!$c) return null;
    return ['id' => (int)$c['id'], 'name' => $c['name'], 'phone' => (string)($c['phone'] ?? ''), 'photo' => photo_src($c['profile_photo'] ?? ''),
            'accounts' => courier_accounts($conn, (int)$c['id'])];
}

// Pembayaran yang belum dikonfirmasi kurir lama harus diulang ke kurir baru. Yang sudah dikonfirmasi tetap sah
// (uangnya sudah di kurir sebelumnya, dan kurir baru diminta mengoordinasikan penerusannya).
function reset_payment_for_new_courier($conn, $orderId) {
    $o = db_one($conn, "SELECT payment_method, payment_status FROM orders WHERE id = ?", 'i', [(int)$orderId]);
    if (!$o || $o['payment_method'] === 'Tunai' || $o['payment_status'] === 'Terkonfirmasi') return;
    db_exec($conn, "UPDATE orders SET payment_status = 'Ditolak', payment_note = ? WHERE id = ?", 'si',
        ['Kurir diganti. Bayar ongkos ke rekening kurir yang baru, lalu unggah bukti pembayaran yang baru.', (int)$orderId]);
}

// Kurir dipilih sistem untuk tanggal & jam penjemputan tertentu: hanya kurir yang SHIFT-nya pada hari itu melayani jam tersebut
// (Minggu libur), tidak sakit/izin, punya rekening, dan belum penuh pada jam itu (maks. SLOT_CAPACITY_PER_COURIER). Dari yang memenuhi,
// dipilih yang paling ringan pada TANGGAL itu agar pembagian tugas merata: (1) paling sedikit pesanan pada tanggal itu,
// (2) paling ringan total berat pada tanggal itu, (3) paling sedikit total pesanan yang pernah ditangani, (4) kode kurir terkecil.
// Kurir nonaktif/diblokir dan kurir yang sudah menolak/berhalangan untuk pesanan itu ($orderId) tidak dipilih.
function pick_courier_for_slot($conn, $date, $time, $orderId = 0, $method = '') {
    ensure_shift_groups($conn);
    $open = "o.status NOT IN ('Selesai','Ditolak','Dibatalkan')";
    $rows = db_all($conn, "SELECT c.id,
            (SELECT COUNT(*) FROM orders o WHERE o.courier_id = c.id AND o.pickup_date = ? AND $open) AS day_n,
            (SELECT COALESCE(SUM(COALESCE(o.actual_weight, o.estimated_weight)),0) FROM orders o WHERE o.courier_id = c.id AND o.pickup_date = ? AND $open) AS day_kg,
            (SELECT COUNT(*) FROM orders o WHERE o.courier_id = c.id AND o.pickup_date = ? AND o.pickup_time = ? AND $open) AS slot_n,
            (SELECT COUNT(*) FROM orders o WHERE o.courier_id = c.id) AS total_n
        FROM couriers c JOIN users u ON u.id = c.user_id
        WHERE c.status = 'Aktif' AND u.status = 'Aktif' AND u.role = 'kurir'
          AND c.id NOT IN (SELECT d.courier_id FROM order_declines d WHERE d.order_id = ?)
        ORDER BY day_n ASC, day_kg ASC, total_n ASC, c.id ASC", 'ssssi', [(string)$date, (string)$date, (string)$date, (string)$time, (int)$orderId]);
    foreach ($rows as $r) {
        $cid = (int)$r['id'];
        if ((int)$r['slot_n'] >= SLOT_CAPACITY_PER_COURIER) continue;
        if (!courier_is_available($conn, $cid, (string)$date, (string)$time)) continue;
        if ($method !== 'Tunai') {
            $acc = courier_accounts($conn, $cid);
            if ($method !== '' ? empty($acc[$method]) : (empty($acc['Transfer Bank']) && empty($acc['E-Wallet']))) continue;
        }
        return $cid;
    }
    return null;
}

function pick_courier_for_order($conn, $orderId) {
    $o = db_one($conn, "SELECT pickup_date, pickup_time, payment_method, payment_status FROM orders WHERE id = ?", 'i', [(int)$orderId]);
    if (!$o) return null;
    // Pembayaran yang sudah dikonfirmasi tidak perlu rekening kurir baru; selain itu rekening metode yang dipakai harus ada.
    $m = ($o['payment_status'] !== 'Terkonfirmasi' && in_array($o['payment_method'], ['Transfer Bank', 'E-Wallet'], true)) ? $o['payment_method'] : '';
    return pick_courier_for_slot($conn, $o['pickup_date'], $o['pickup_time'], (int)$orderId, $m);
}

// Tugaskan satu pesanan ke kurir pilihan sistem. Hanya untuk pesanan yang pembayarannya sah dan belum punya kurir.
// Mengembalikan id kurir, atau null bila belum bisa (pembayaran belum dikonfirmasi / tidak ada kurir tersedia).
function auto_assign_courier($conn, $orderId, $byUserId = null) {
    mysqli_begin_transaction($conn);
    try {
        $o = db_one($conn, "SELECT * FROM orders WHERE id = ? FOR UPDATE", 'i', [(int)$orderId]);
        if (!$o || !empty($o['courier_id']) || !in_array($o['status'], ['Menunggu Konfirmasi', 'Diproses'], true)) {
            mysqli_rollback($conn);
            return null;
        }
        $cid = pick_courier_for_order($conn, $o['id']);
        if (!$cid) { mysqli_rollback($conn); return null; }
        db_exec($conn, "UPDATE orders SET courier_id = ? WHERE id = ?", 'ii', [$cid, $o['id']]);
        set_status($conn, $o['id'], 'Ditugaskan', $byUserId);
        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        error_log('auto_assign_courier: ' . $e->getMessage());
        return null;
    }
    notify_courier_assigned($conn, $o, $cid);
    $cn = db_one($conn, "SELECT u.name FROM couriers c JOIN users u ON u.id = c.user_id WHERE c.id = ?", 'i', [$cid]);
    notify($conn, null, 'admin', 'Kurir dipilih otomatis',
        'Sistem menugaskan ' . ($cn['name'] ?? 'kurir') . ' ke pesanan ' . $o['order_code'] . ' (bertugas pada jadwal tersebut, beban kerja paling ringan). Ongkos dibayar user langsung ke kurir tersebut.', 'Sistem');
    return $cid;
}

// Pesanan berstatus Diproses yang pembayarannya sudah sah tetapi belum punya kurir (mis. tadinya tidak ada kurir tersedia
// atau kurir sebelumnya menolak) dicoba ditugaskan lagi. Aman dipanggil berulang (dipakai saat polling).
function auto_assign_pending($conn) {
    try {
        $rows = db_all($conn, "SELECT id FROM orders WHERE courier_id IS NULL AND status = 'Diproses' ORDER BY id LIMIT 20");
        foreach ($rows as $r) auto_assign_courier($conn, (int)$r['id']);
    } catch (Throwable $e) { error_log('auto_assign_pending: ' . $e->getMessage()); }
}

// Tabel/kolom tambahan (aman dijalankan berulang, tidak bergantung pada penanda schema_payment_v1)
function ensure_extra_schema($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        ensure_proof_table($conn);
        $statusCheck = mysqli_query($conn, "SHOW COLUMNS FROM couriers LIKE 'status'");
        $statusInfo = $statusCheck ? mysqli_fetch_assoc($statusCheck) : null;
        if (!$statusInfo || strpos((string)$statusInfo['Type'], 'Diblokir') === false) mysqli_query($conn, "ALTER TABLE couriers MODIFY status ENUM('Aktif','Tidak aktif','Diblokir') NOT NULL DEFAULT 'Aktif'");
        if (!db_has_column($conn, 'couriers', 'block_reason')) mysqli_query($conn, "ALTER TABLE couriers ADD COLUMN block_reason VARCHAR(255) NULL");
        if (!db_has_column($conn, 'couriers', 'nik_hash')) mysqli_query($conn, "ALTER TABLE couriers ADD COLUMN nik_hash CHAR(64) NULL");
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS courier_applications (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL, email VARCHAR(120) NOT NULL, phone VARCHAR(20) NOT NULL,
            address VARCHAR(255) NOT NULL, nik_hash CHAR(64) NOT NULL,
            ktp_path VARCHAR(255) NOT NULL, kk_path VARCHAR(255) NOT NULL,
            pass_hash VARCHAR(255) NOT NULL, status ENUM('Menunggu Verifikasi','Disetujui','Ditolak','Diblokir') NOT NULL DEFAULT 'Menunggu Verifikasi',
            rejection_reason VARCHAR(255) NULL, user_id INT UNSIGNED NULL,
            reviewed_by INT UNSIGNED NULL, reviewed_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_application_email (email), KEY idx_application_nik (nik_hash),
            CONSTRAINT courier_app_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS notification_reads (
            notification_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            read_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (notification_id, user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!db_has_column($conn, 'orders', 'cash_received_at')) mysqli_query($conn, "ALTER TABLE orders ADD COLUMN cash_received_at DATETIME NULL");
        if (!db_has_column($conn, 'orders', 'cash_received_by')) mysqli_query($conn, "ALTER TABLE orders ADD COLUMN cash_received_by INT UNSIGNED NULL");
        // Pusat Bantuan: percakapan langsung antara user/kurir dan admin
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS support_messages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            sender_role ENUM('user','kurir','admin') NOT NULL,
            sender_id INT UNSIGNED NULL,
            message TEXT NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_support_user (user_id),
            CONSTRAINT support_messages_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Kurir menolak penugasan -> admin harus menugaskan kurir lain
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS order_declines (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_id INT UNSIGNED NOT NULL,
            courier_id INT UNSIGNED NOT NULL,
            reason VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_decline_order (order_id),
            CONSTRAINT order_declines_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
            CONSTRAINT order_declines_courier_fk FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Pembatas percobaan reset kata sandi (tanpa email)
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS reset_attempts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ip VARCHAR(45) NOT NULL,
            email VARCHAR(120) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_reset_ip (ip, created_at),
            KEY idx_reset_email (email, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        mysqli_query($conn, "INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('max_pickup_km', '" . (int)MAX_PICKUP_KM . "')");
        ensure_user_earnings_table($conn);
        // Rekening pembayaran kurir (user membayar ongkos langsung ke kurir) + siapa kurir yang menerima pembayaran
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS courier_accounts (
            courier_id INT UNSIGNED NOT NULL PRIMARY KEY,
            bank_provider VARCHAR(50) NULL, bank_number VARCHAR(40) NULL, bank_holder VARCHAR(100) NULL,
            ew_provider VARCHAR(50) NULL, ew_number VARCHAR(40) NULL, ew_holder VARCHAR(100) NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT courier_accounts_fk FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        foreach (['bank_provider' => 50, 'bank_number' => 40, 'bank_holder' => 100, 'ew_provider' => 50, 'ew_number' => 40, 'ew_holder' => 100] as $col => $len) {
            if (!db_has_column($conn, 'courier_applications', $col)) mysqli_query($conn, "ALTER TABLE courier_applications ADD COLUMN $col VARCHAR($len) NULL");
        }
        if (!db_has_column($conn, 'couriers', 'shift_group')) mysqli_query($conn, "ALTER TABLE couriers ADD COLUMN shift_group TINYINT NULL");
        if (!db_has_column($conn, 'couriers', 'shift_mode')) mysqli_query($conn, "ALTER TABLE couriers ADD COLUMN shift_mode ENUM('Bergilir','Pagi','Siang') NOT NULL DEFAULT 'Bergilir'");
        if (!db_has_column($conn, 'orders', 'payment_courier_id')) mysqli_query($conn, "ALTER TABLE orders ADD COLUMN payment_courier_id INT UNSIGNED NULL");
        // Jadwal kerja mingguan, izin/sakit kurir, dan penarikan uang user
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS courier_schedules (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            courier_id INT UNSIGNED NOT NULL,
            weekday TINYINT UNSIGNED NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            UNIQUE KEY uq_courier_weekday (courier_id, weekday),
            CONSTRAINT courier_schedules_fk FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS courier_leaves (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            courier_id INT UNSIGNED NOT NULL,
            leave_type ENUM('Sakit','Izin') NOT NULL,
            date_from DATE NOT NULL,
            date_to DATE NOT NULL,
            reason VARCHAR(255) NULL,
            status ENUM('Aktif','Dibatalkan') NOT NULL DEFAULT 'Aktif',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_leave_courier (courier_id, date_from, date_to),
            CONSTRAINT courier_leaves_fk FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS user_withdrawals (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            amount INT UNSIGNED NOT NULL,
            method ENUM('Cash','Transfer Bank','E-Wallet') NOT NULL,
            account_provider VARCHAR(50) NULL,
            account_number VARCHAR(40) NULL,
            account_holder VARCHAR(100) NULL,
            status ENUM('Menunggu','Selesai','Ditolak') NOT NULL DEFAULT 'Menunggu',
            note VARCHAR(255) NULL,
            processed_by INT UNSIGNED NULL,
            processed_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_uwd_user (user_id),
            KEY idx_uwd_status (status),
            CONSTRAINT user_withdrawals_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Tarif penjemputan disimpan sebagai JSON di settings; kolom bawaan varchar(255) bisa memotongnya -> jadikan TEXT.
        $sv = mysqli_query($conn, "SHOW COLUMNS FROM settings LIKE 'setting_value'");
        $svi = $sv ? mysqli_fetch_assoc($sv) : null;
        if ($svi && stripos((string)$svi['Type'], 'varchar') !== false) mysqli_query($conn, "ALTER TABLE settings MODIFY setting_value TEXT NULL");
    } catch (Throwable $e) { error_log('ensure_extra_schema: ' . $e->getMessage()); }
}

ensure_schema($conn);
ensure_extra_schema($conn);