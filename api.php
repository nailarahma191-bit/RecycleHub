<?php
// Endpoint JSON untuk halaman admin & kurir
// Jika terjadi fatal error PHP, balas JSON (bukan halaman kosong HTTP 500) agar penyebabnya terlihat.
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true) && !headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Error server: ' . $e['message'] . ' (' . basename($e['file']) . ':' . $e['line'] . ')'], JSON_UNESCAPED_UNICODE);
    }
});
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

    case 'courier_application_review':
        require_role_json('admin');
        $id=(int)($in['id']??0); $decision=$in['decision']??''; $reason=trim($in['reason']??'');
        $app=db_one($conn,"SELECT * FROM courier_applications WHERE id=?",'i',[$id]);
        if(!$app || $app['status']!=='Menunggu Verifikasi') json_out(['ok'=>false,'error'=>'Pendaftaran tidak ditemukan atau sudah diperiksa.']);
        $admin=current_user_row($conn); $adminId=(int)($admin['id']??0);
        if($decision==='approve'){
            if(db_one($conn,'SELECT id FROM users WHERE email=?','s',[$app['email']])) json_out(['ok'=>false,'error'=>'Email sudah digunakan akun lain.']);
            if(db_one($conn,"SELECT id FROM courier_applications WHERE nik_hash=? AND status='Diblokir'",'s',[$app['nik_hash']])) json_out(['ok'=>false,'error'=>'Identitas ini tercatat diblokir permanen.']);
            if(db_one($conn,"SELECT id FROM couriers WHERE nik_hash=?",'s',[$app['nik_hash']])) json_out(['ok'=>false,'error'=>'NIK sudah tercatat pada data kurir lain.']);
            mysqli_begin_transaction($conn);
            try{
                $uid=db_exec($conn,"INSERT INTO users (name,email,phone,pass,role,status,address) VALUES (?,?,?,?,'kurir','Aktif',?)",'sssss',[$app['name'],$app['email'],$app['phone'],$app['pass_hash'],$app['address']])['id'];
                $next=(int)db_one($conn,"SELECT COALESCE(MAX(id),0)+1 AS n FROM couriers")['n'];$code='KUR-'.str_pad((string)$next,3,'0',STR_PAD_LEFT);
                $newCid=db_exec($conn,"INSERT INTO couriers (user_id,courier_code,status,nik_hash) VALUES (?,?, 'Aktif', ?)",'iss',[$uid,$code,$app['nik_hash']])['id'];
                if(!empty($app['bank_number'])||!empty($app['ew_number'])) db_exec($conn,"INSERT INTO courier_accounts (courier_id,bank_provider,bank_number,bank_holder,ew_provider,ew_number,ew_holder) VALUES (?,?,?,?,?,?,?)",'issssss',[(int)$newCid,$app['bank_provider'],$app['bank_number'],$app['bank_holder'],$app['ew_provider'],$app['ew_number'],$app['ew_holder']]);
                db_exec($conn,"UPDATE courier_applications SET status='Disetujui',user_id=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?",'iii',[$uid,$adminId,$id]);
                // Notifikasi personal hanya dikirim setelah akun kurir berhasil dibuat.
                db_exec($conn,"INSERT INTO notifications (user_id,target_role,title,message,type) VALUES (?,'kurir',?,?, 'Sistem')",'iss',[$uid,'Pendaftaran Kurir Disetujui','Selamat, pendaftaran kurirmu telah disetujui. Akunmu sudah aktif dan kamu dapat login ke ReCycleHub.']);
                mysqli_commit($conn);
                $courier=db_one($conn,"SELECT courier_code FROM couriers WHERE user_id=?",'i',[$uid]);
            }catch(Throwable $e){mysqli_rollback($conn);error_log('courier_application_review approve: '.$e->getMessage());json_out(['ok'=>false,'error'=>'Gagal menyetujui pendaftaran. Tidak ada perubahan yang disimpan.']);}
        } elseif($decision==='reject'){
            if($reason==='') json_out(['ok'=>false,'error'=>'Alasan penolakan wajib diisi.']);
            db_exec($conn,"UPDATE courier_applications SET status='Ditolak',rejection_reason=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?",'sii',[$reason,$adminId,$id]);
            $courier=null;
        } else json_out(['ok'=>false,'error'=>'Tindakan tidak valid.']);
        $reviewResult=$decision==='approve'
            ? ['decision'=>'approve','name'=>$app['name'],'courier_code'=>$courier['courier_code']??'','notification_sent'=>true]
            : ['decision'=>'reject','name'=>$app['name'],'notification_sent'=>false];
        json_out(['ok'=>true,'review'=>$reviewResult,'data'=>admin_payload($conn)]);

    case 'courier_discipline':
        require_role_json('admin');
        $id=(int)($in['id']??0);$action=$in['decision']??'';$reason=trim($in['reason']??'');
        $c=db_one($conn,"SELECT c.*,u.id AS uid FROM couriers c JOIN users u ON u.id=c.user_id WHERE c.id=?",'i',[$id]);
        if(!$c) json_out(['ok'=>false,'error'=>'Data kurir tidak ditemukan.']);
        if($c['status']==='Diblokir' && $action!=='block') json_out(['ok'=>false,'error'=>'Blokir permanen tidak dapat dibatalkan melalui menu ini.']);
        if($action==='block'){
            if($reason==='') json_out(['ok'=>false,'error'=>'Alasan blokir wajib diisi.']);
            db_exec($conn,"UPDATE couriers SET status='Diblokir',block_reason=? WHERE id=?",'si',[$reason,$id]);
            db_exec($conn,"UPDATE users SET status='Nonaktif' WHERE id=?",'i',[$c['uid']]);
            db_exec($conn,"UPDATE courier_applications SET status='Diblokir',rejection_reason=? WHERE user_id=?",'si',[$reason,$c['uid']]);
        } elseif($action==='deactivate'){
            db_exec($conn,"UPDATE couriers SET status='Tidak aktif' WHERE id=?",'i',[$id]);db_exec($conn,"UPDATE users SET status='Nonaktif' WHERE id=?",'i',[$c['uid']]);
        } elseif($action==='activate'){
            db_exec($conn,"UPDATE couriers SET status='Aktif',block_reason=NULL WHERE id=?",'i',[$id]);db_exec($conn,"UPDATE users SET status='Aktif' WHERE id=?",'i',[$c['uid']]);
        } else json_out(['ok'=>false,'error'=>'Tindakan tidak valid.']);
        json_out(['ok'=>true,'data'=>admin_payload($conn)]);

    case 'courier_shift_set': // admin menentukan shift kurir: Pagi / Siang tetap, atau Bergilir
        require_role_json('admin');
        $id = (int)($in['id'] ?? 0); $mode = (string)($in['mode'] ?? '');
        if (!in_array($mode, SHIFT_MODES, true)) json_out(['ok' => false, 'error' => 'Pilihan shift tidak valid.']);
        $c = db_one($conn, "SELECT c.id, c.status, u.id AS uid FROM couriers c JOIN users u ON u.id = c.user_id WHERE c.id = ?", 'i', [$id]);
        if (!$c) json_out(['ok' => false, 'error' => 'Data kurir tidak ditemukan.']);
        if ($c['status'] === 'Diblokir') json_out(['ok' => false, 'error' => 'Kurir yang diblokir tidak dapat diatur shift-nya.']);
        db_exec($conn, "UPDATE couriers SET shift_mode = ? WHERE id = ?", 'si', [$mode, $id]);
        $moved = courier_shift_reassign($conn, $id);
        $label = $mode === 'Bergilir' ? 'bergilir (pagi dan siang bertukar tiap pekan)' : 'tetap ' . $mode . ' (' . PICKUP_SHIFTS[$mode][0] . '–' . PICKUP_SHIFTS[$mode][1] . ')';
        notify($conn, (int)$c['uid'], 'kurir', 'Shift kerjamu diatur admin', 'Shift kerjamu sekarang ' . $label . ', Senin–Sabtu. Cek menu Shift & Izin untuk jadwal 14 hari ke depan.' .
            ($moved ? ' ' . $moved . ' pesananmu yang tidak sesuai shift baru dialihkan ke kurir lain.' : ''), 'Sistem');
        json_out(['ok' => true, 'moved' => $moved, 'data' => admin_payload($conn)]);

    case 'staff_save': // tambah kurir langsung oleh admin / edit kurir
        require_role_json('admin');
        $id = (int)($in['id'] ?? 0);
        $name = trim($in['name'] ?? ''); $phone = trim($in['phone'] ?? '');
        $status = ($in['status'] ?? '') === 'Tidak aktif' ? 'Tidak aktif' : 'Aktif';
        $ustat = $status === 'Aktif' ? 'Aktif' : 'Nonaktif';
        $nikInput = preg_replace('/\D/', '', (string)($in['nik'] ?? ''));
        if ($nikInput !== '' && !preg_match('/^[0-9]{16}$/', $nikInput)) json_out(['ok'=>false,'error'=>'NIK harus 16 digit.']);
        if ($name === '' || mb_strlen($name) > 100) json_out(['ok' => false, 'error' => 'Nama wajib diisi (maks. 100 karakter).']);
        if ($phone !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) json_out(['ok' => false, 'error' => 'Nomor telepon tidak valid.']);
        if ($id) {
            $existingCourier = db_one($conn, "SELECT status FROM couriers WHERE id=?", 'i', [$id]);
            if (!$existingCourier) json_out(['ok'=>false,'error'=>'Data kurir tidak ditemukan.']);
            if ($existingCourier['status'] === 'Diblokir') json_out(['ok'=>false,'error'=>'Kurir diblokir permanen dan tidak dapat diaktifkan dari form edit.']);
            if ($nikInput !== '') db_exec($conn, "UPDATE couriers SET nik_hash=? WHERE id=?", 'si', [hash('sha256', $nikInput), $id]);
            db_exec($conn, "UPDATE users u JOIN couriers c ON c.user_id = u.id SET u.name=?, u.phone=?, c.status=?, u.status=? WHERE c.id=?", 'ssssi', [$name, $phone, $status, $ustat, $id]);
            json_out(['ok' => true, 'data' => admin_payload($conn)]);
        }
        // Kurir baru: admin langsung membuat akunnya (tanpa menunggu pengajuan KTP/KK).
        $email = strtolower(trim($in['email'] ?? ''));
        valid_email_unique($conn, $email, 0);
        if ($phone === '') json_out(['ok' => false, 'error' => 'Nomor telepon wajib diisi agar kurir dapat dihubungi dan memulihkan kata sandinya.']);
        $pass = trim((string)($in['password'] ?? ''));
        $generated = false;
        if ($pass === '') { // tidak memakai sandi bawaan yang mudah ditebak: buat acak
            $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            $pass = ''; for ($k = 0; $k < 10; $k++) $pass .= $chars[random_int(0, strlen($chars) - 1)];
            $generated = true;
        }
        if (strlen($pass) < 6) json_out(['ok' => false, 'error' => 'Kata sandi minimal 6 karakter.']);
        [$acc, $accErr] = parse_courier_accounts($in); // rekening bank DAN e-wallet wajib sejak kurir dibuat
        if ($accErr !== '') json_out(['ok' => false, 'error' => $accErr]);
        $nikHash = null;
        if ($nikInput !== '') {
            $nikHash = hash('sha256', $nikInput);
            if (db_one($conn, "SELECT id FROM courier_applications WHERE nik_hash=? AND status='Diblokir'", 's', [$nikHash])
                || db_one($conn, "SELECT id FROM couriers WHERE nik_hash=? AND status='Diblokir'", 's', [$nikHash])) json_out(['ok'=>false,'error'=>'Identitas ini tercatat diblokir permanen.']);
            if (db_one($conn, "SELECT id FROM couriers WHERE nik_hash=?", 's', [$nikHash])) json_out(['ok'=>false,'error'=>'NIK sudah tercatat pada data kurir lain.']);
        }
        mysqli_begin_transaction($conn);
        try {
            $uid = db_exec($conn, "INSERT INTO users (name,email,phone,pass,role,status) VALUES (?,?,?,?, 'kurir', ?)",
                'sssss', [$name, $email, $phone, password_hash($pass, PASSWORD_DEFAULT), $ustat])['id'];
            $newCid = db_exec($conn, "INSERT INTO couriers (user_id, courier_code, status, nik_hash) VALUES (?,?,?,?)",
                'isss', [$uid, next_courier_code($conn), $status, $nikHash])['id'];
            db_exec($conn, "INSERT INTO courier_accounts (courier_id, bank_provider, bank_number, bank_holder, ew_provider, ew_number, ew_holder) VALUES (?,?,?,?,?,?,?)",
                'issssss', [(int)$newCid, $acc['bank'][0], $acc['bank'][1], $acc['bank'][2], $acc['ew'][0], $acc['ew'][1], $acc['ew'][2]]);
            mysqli_commit($conn);
        } catch (Throwable $e) { mysqli_rollback($conn); throw $e; }
        json_out(['ok' => true, 'data' => admin_payload($conn), 'account' => ['email' => $email, 'password' => $pass, 'generated' => $generated]]);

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

    case 'tariff_save': // admin mengatur tarif penjemputan (nama kendaraan, batas berat, tarif per km)
        require_role_json('admin');
        if (!is_array($in['tariff'] ?? null)) json_out(['ok' => false, 'error' => 'Data tarif tidak valid.']);
        [$cfg, $err] = normalize_pickup_tariff($in['tariff']);
        if ($err) json_out(['ok' => false, 'error' => $err]);
        save_pickup_tariff($conn, $cfg);
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'order_update': // ubah status + tugaskan kurir
        require_role_json('admin');
        $me = current_user_row($conn);
        $code = $in['code'] ?? ''; $status = $in['status'] ?? ''; $cid = (int)($in['courier_id'] ?? 0);
        $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ?", 's', [$code]);
        if (!$o) json_out(['ok' => false, 'error' => 'Pesanan tidak ditemukan.']);
        if ($cid) { $assignable=db_one($conn, "SELECT status FROM couriers WHERE id=?", 'i', [$cid]); if (!$assignable || $assignable['status']!=='Aktif') json_out(['ok'=>false,'error'=>'Kurir tidak aktif atau diblokir, tidak dapat ditugaskan.']); }
        if ($cid && db_one($conn, "SELECT id FROM order_declines WHERE order_id = ? AND courier_id = ?", 'ii', [$o['id'], $cid])) {
            json_out(['ok' => false, 'error' => 'Kurir ini sudah menolak penugasan pesanan tersebut. Pilih kurir lain.']);
        }
        $progress = ['Menuju Lokasi', 'Tiba di Lokasi', 'Sampah Dijemput'];
        // Pesanan yang sudah selesai dikunci: pendapatan kurir sudah tercatat otomatis.
        if (in_array($o['status'], ['Selesai', 'Ditolak', 'Dibatalkan'], true)) json_out(['ok' => false, 'error' => 'Pesanan yang sudah ' . strtolower($o['status']) . ' tidak dapat diubah lagi.']);
        // Transfer / e-wallet: bukti & nota harus dikonfirmasi dulu sebelum pesanan diproses atau kurir ditugaskan.
        if (in_array($status, ['Diproses', 'Selesai'], true) && payment_needs_confirmation($o)) {
            json_out(['ok' => false, 'error' => 'Pembayaran via ' . $o['payment_method'] . ' belum dikonfirmasi oleh kurir yang ditugaskan.']);
        }
        if ($status === 'Selesai' && !$cid && empty($o['courier_id'])) {
            json_out(['ok' => false, 'error' => 'Tugaskan kurir terlebih dahulu. Pesanan tidak bisa diselesaikan tanpa kurir.']);
        }
        if ($status === 'Selesai') {
            $assignedCourier = $cid ?: (int)$o['courier_id'];
            if (!order_has_pickup_proof($conn, $o['id'], $assignedCourier)) {
                json_out(['ok' => false, 'error' => 'Pesanan belum bisa diselesaikan. Bukti foto penjemputan dari kurir wajib diunggah terlebih dahulu.']);
            }
            if ($cid && (int)$o['courier_id'] !== $cid) {
                json_out(['ok' => false, 'error' => 'Kurir tidak dapat diganti saat menyelesaikan pesanan. Tugaskan kurir terlebih dahulu.']);
            }
        }
        if ($status === 'Menunggu') {
            db_exec($conn, "UPDATE orders SET courier_id = NULL WHERE id = ?", 'i', [$o['id']]);
            set_status($conn, $o['id'], 'Menunggu Konfirmasi', $me['id'] ?? null);
        } elseif ($status === 'Diproses') {
            if ($cid) {
                $newAssign = (int)$o['courier_id'] !== $cid;
                if ($newAssign && !empty($o['courier_id'])) reset_payment_for_new_courier($conn, (int)$o['id']);
                db_exec($conn, "UPDATE orders SET courier_id = ? WHERE id = ?", 'ii', [$cid, $o['id']]);
                if ($newAssign) notify_courier_assigned($conn, $o, $cid);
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
        if (payment_needs_confirmation($o)) json_out(['ok' => false, 'error' => 'Pembayaran pesanan ini belum dikonfirmasi.']);
        $value = (int)round($weight * (int)$wt['price_per_kg']);
        db_exec($conn, "INSERT INTO weighings (order_id, courier_id, waste_type_id, weight, price_per_kg, value) VALUES (?,?,?,?,?,?)",
            'iiidii', [$o['id'], $o['courier_id'], $wt['id'], $weight, $wt['price_per_kg'], $value]);
        db_exec($conn, "UPDATE orders SET actual_weight = (SELECT SUM(weight) FROM weighings WHERE order_id = ?),
                                          final_value = (SELECT SUM(value) FROM weighings WHERE order_id = ?),
                                          verified = 'Terverifikasi' WHERE id = ?", 'iii', [$o['id'], $o['id'], $o['id']]);
        refresh_order_fee($conn, $o['id']);
        // Penimbangan hanya menyimpan berat dan nilai. Pesanan tetap berjalan
        // sampai bukti penjemputan tersedia dan status diselesaikan secara sah.
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'kurir_sync': // dipanggil halaman kurir setiap kali data tugas berubah
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        // Menolak penugasan memakai aksi courier_decline (pesanan kembali ke admin), bukan menutup pesanan.
        $allowed = ['Ditugaskan', 'Menuju Lokasi', 'Tiba di Lokasi', 'Sampah Dijemput', 'Selesai'];
        $flow = ['Ditugaskan' => 1, 'Menuju Lokasi' => 2, 'Tiba di Lokasi' => 3, 'Sampah Dijemput' => 4, 'Selesai' => 5];
        foreach (($in['tasks'] ?? []) as $t) {
            $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ? AND courier_id = ?", 'si', [$t['id'] ?? '', $c['id']]);
            if (!$o || in_array($o['status'], ['Selesai', 'Ditolak', 'Dibatalkan'], true)) continue;

            // Penimbangan per jenis sampah -> tabel weighings (harga diambil dari waste_types, bukan dari klien)
            $items = $t['items'] ?? null;
            if (is_array($items)) {
                $rows = []; $sumW = 0;
                foreach ($items as $name => $kg) {
                    $kg = round(max(0, (float)$kg), 3);
                    if ($kg <= 0) continue;
                    $wt = db_one($conn, "SELECT * FROM waste_types WHERE name = ?", 's', [(string)$name]);
                    if (!$wt) continue;
                    $rows[] = [$wt, $kg]; $sumW += $kg;
                }
                if ($sumW > 0) {
                    $cur = [];
                    foreach (db_all($conn, "SELECT wt.name, SUM(w.weight) AS kg FROM weighings w JOIN waste_types wt ON wt.id = w.waste_type_id WHERE w.order_id = ? GROUP BY wt.name", 'i', [$o['id']]) as $r) $cur[$r['name']] = round((float)$r['kg'], 3);
                    $new = [];
                    foreach ($rows as [$wt, $kg]) $new[$wt['name']] = $kg;
                    $same = count($cur) === count($new);
                    if ($same) foreach ($new as $k => $v) if (!isset($cur[$k]) || abs($cur[$k] - $v) > 0.0005) { $same = false; break; }
                    if (!$same) {
                        db_exec($conn, "DELETE FROM weighings WHERE order_id = ?", 'i', [$o['id']]);
                        $total = 0;
                        foreach ($rows as [$wt, $kg]) {
                            $val = (int)round($kg * (int)$wt['price_per_kg']); $total += $val;
                            db_exec($conn, "INSERT INTO weighings (order_id, courier_id, waste_type_id, weight, price_per_kg, value) VALUES (?,?,?,?,?,?)",
                                'iiidii', [$o['id'], $c['id'], $wt['id'], $kg, $wt['price_per_kg'], $val]);
                        }
                        db_exec($conn, "UPDATE orders SET actual_weight = ?, final_value = ?, verified = 'Menunggu' WHERE id = ?", 'dii', [$sumW, $total, $o['id']]);
                    }
                }
            } else {
                $w = (float)($t['weight'] ?? 0);
                if ($w > 0 && abs($w - (float)($o['actual_weight'] ?? 0)) > 0.0001) {
                    db_exec($conn, "UPDATE orders SET actual_weight = ?, final_value = ?, verified = 'Menunggu' WHERE id = ?",
                        'dii', [$w, max(0, (int)($t['estimatedValue'] ?? 0)), $o['id']]);
                }
            }
            refresh_order_fee($conn, $o['id']); // berat aktual berubah -> kendaraan & pendapatan kurir ikut berubah
            $o = db_one($conn, "SELECT * FROM orders WHERE id = ?", 'i', [$o['id']]);

            // Perubahan status
            $s = $t['status'] ?? '';
            if (in_array($s, $allowed, true) && $s !== $o['status']) {
                $extra = in_array($s, ['Ditolak', 'Dibatalkan'], true);
                if (!$extra && isset($flow[$o['status']]) && $flow[$s] !== $flow[$o['status']] + 1) continue; // hanya boleh maju satu tahap (tidak boleh mundur atau melompat)
                if ($s !== 'Ditugaskan' && payment_needs_confirmation($o)) continue; // konfirmasi bukti pembayaran dulu
                if ($s !== 'Ditugaskan' && !in_array($s, ['Ditolak', 'Dibatalkan'], true) && $o['pickup_date'] > jakarta_now()->format('Y-m-d')) continue; // belum hari penjemputan
                if ($s === 'Selesai') {
                    if (!order_has_pickup_proof($conn, $o['id'], (int)$c['id'])) continue; // wajib ada bukti dari kurir yang ditugaskan
                }
                set_status($conn, $o['id'], $s, $me['id']);
                if ($s === 'Selesai') { // beri tahu admin; untuk tunai, admin perlu menerima setoran uang dari kurir
                    $fresh = db_one($conn, "SELECT * FROM orders WHERE id = ?", 'i', [$o['id']]);
                    $msg = 'Kurir ' . $me['name'] . ' menyelesaikan pesanan ' . $o['order_code'] . ' (total nota ' . rupiah_text(order_nota($conn, $fresh)['total']) . ').';
                    notify($conn, null, 'admin', 'Pesanan selesai dijemput', $msg);
                }
            }
        }
        json_out(['ok' => true]);

    case 'kurir_proof': // unggah bukti penjemputan (multipart/form-data)
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        ensure_proof_table($conn);
        $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ? AND courier_id = ?", 'si', [(string)($_POST['code'] ?? ''), $c['id']]);
        if (!$o) json_out(['ok' => false, 'error' => 'Pesanan tidak ditemukan.'], 404);
        if (in_array($o['status'], ['Selesai', 'Ditolak', 'Dibatalkan'], true)) json_out(['ok' => false, 'error' => 'Pesanan sudah ditutup.']);
        if (!in_array($o['status'], ['Tiba di Lokasi', 'Sampah Dijemput'], true)) json_out(['ok' => false, 'error' => 'Bukti penjemputan baru bisa diunggah setelah statusmu "Tiba di Lokasi".']);
        $waste = save_upload($_FILES['waste_photo'] ?? null, 'proofs');
        if (!$waste) json_out(['ok' => false, 'error' => 'Foto sampah wajib diunggah.']);
        $scale = save_upload($_FILES['scale_photo'] ?? null, 'proofs');
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 1000);
        db_exec($conn, "INSERT INTO order_proofs (order_id, courier_id, waste_photo, scale_photo, note) VALUES (?,?,?,?,?)",
            'iisss', [$o['id'], $c['id'], $waste, $scale, $note]);
        if ($o['status'] === 'Tiba di Lokasi') set_status($conn, $o['id'], 'Sampah Dijemput', $me['id']);
        try { // pemberitahuan ke admin (best-effort)
            db_exec($conn, "INSERT INTO notifications (user_id, target_role, title, message, type) VALUES (NULL, 'admin', ?, ?, 'Pesanan')",
                'ss', ['Bukti penjemputan ' . $o['order_code'], 'Kurir mengirim bukti penjemputan untuk pesanan ' . $o['order_code']]);
        } catch (Throwable $e) {}
        json_out(['ok' => true]);

    case 'kurir_profile': // ubah nama, telepon, foto (multipart/form-data)
        require_role_json('kurir');
        $me = current_user_row($conn);
        $name = trim((string)($_POST['name'] ?? '')); $phone = trim((string)($_POST['phone'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100) json_out(['ok' => false, 'error' => 'Nama wajib diisi (maks. 100 karakter).']);
        if (!preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) json_out(['ok' => false, 'error' => 'Nomor telepon tidak valid.']);
        db_exec($conn, "UPDATE users SET name = ?, phone = ? WHERE id = ?", 'ssi', [$name, $phone, $me['id']]);
        $_SESSION['name'] = $name;
        $photo = !empty($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE ? save_profile_photo($conn, $me['id'], $_FILES['photo']) : null;
        json_out(['ok' => true, 'photo' => $photo]);

    case 'profile_photo': // ganti foto profil saja (admin, user, kurir) - dipanggil otomatis saat foto dipilih
        $role = $_SESSION['role'] ?? '';
        if (!in_array($role, ['admin', 'user', 'kurir'], true)) json_out(['ok' => false, 'error' => 'Sesi habis. Silakan login ulang.'], 403);
        $me = current_user_row($conn);
        if (!$me) json_out(['ok' => false, 'error' => 'Akun tidak ditemukan.'], 403);
        $photo = save_profile_photo($conn, $me['id'], $_FILES['photo'] ?? null);
        json_out(['ok' => true, 'photo' => $photo]);

    // ===== Pembayaran pesanan =====
    case 'payment_confirm': // (tidak dipakai lagi) pembayaran ongkos dikonfirmasi oleh kurir yang ditugaskan
        require_role_json('admin');
        json_out(['ok' => false, 'error' => 'Pembayaran ongkos dikonfirmasi oleh kurir yang ditugaskan, bukan admin.']);
        $me = current_user_row($conn);
        $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ?", 's', [$in['code'] ?? '']);
        if (!$o) json_out(['ok' => false, 'error' => 'Pesanan tidak ditemukan.']);
        if ($o['payment_method'] === 'Tunai') json_out(['ok' => false, 'error' => 'Bayar di tempat tidak perlu dikonfirmasi admin. Langsung tugaskan kurir.']);
        if (in_array($o['status'], ['Selesai', 'Ditolak', 'Dibatalkan'], true)) json_out(['ok' => false, 'error' => 'Pesanan sudah ditutup.']);
        if ($o['payment_status'] !== 'Terkonfirmasi' || !payment_proof_exists($o)) {
            if (empty($o['payment_proof']) || !payment_proof_exists($o)) json_out(['ok' => false, 'error' => 'Bukti pembayaran tidak ditemukan. Pelanggan belum mengunggah bukti, jadi pembayaran belum bisa dikonfirmasi.']);
            if ($o['payment_status'] !== 'Menunggu Verifikasi') json_out(['ok' => false, 'error' => 'Bukti ini sudah ditolak. Tunggu pelanggan mengunggah bukti yang baru.']);
            db_exec($conn, "UPDATE orders SET payment_status = 'Terkonfirmasi', payment_note = NULL, payment_checked_by = ?, payment_checked_at = NOW() WHERE id = ?", 'ii', [$me['id'] ?? null, $o['id']]);
            if ($o['status'] === 'Menunggu Konfirmasi') set_status($conn, $o['id'], 'Diproses', $me['id'] ?? null);
            // Pembayaran ongkos sah -> sistem memilih kurir otomatis (beban kerja paling ringan) dan menampilkannya di halaman user.
            $autoCourier = auto_assign_courier($conn, (int)$o['id'], $me['id'] ?? null);
            if ($autoCourier) {
                notify($conn, $o['user_id'], 'user', 'Pembayaran terkonfirmasi', 'Pembayaran ongkos pesanan ' . $o['order_code'] . ' sudah dikonfirmasi admin. Kurir sudah dipilih otomatis, lihat di Lacak Pesanan.');
            } else {
                notify($conn, $o['user_id'], 'user', 'Pembayaran terkonfirmasi', 'Pembayaran ongkos pesanan ' . $o['order_code'] . ' sudah dikonfirmasi admin. Sistem sedang mencarikan kurir yang tersedia.');
                notify($conn, null, 'admin', 'Belum ada kurir tersedia', 'Pesanan ' . $o['order_code'] . ' sudah dibayar tetapi belum ada kurir aktif yang bisa dipilih. Sistem mencoba lagi otomatis; admin juga bisa menugaskan manual.', 'Sistem');
            }
        }
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'payment_reject': // (tidak dipakai lagi) kurir yang menolak bukti lewat courier_payment_reject
        require_role_json('admin');
        json_out(['ok' => false, 'error' => 'Bukti pembayaran diperiksa oleh kurir yang ditugaskan, bukan admin.']);
        $me = current_user_row($conn);
        $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ?", 's', [$in['code'] ?? '']);
        $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 255);
        if (!$o) json_out(['ok' => false, 'error' => 'Pesanan tidak ditemukan.']);
        if ($reason === '') json_out(['ok' => false, 'error' => 'Tulis alasan penolakan agar pelanggan tahu apa yang harus diperbaiki.']);
        if ($o['payment_method'] === 'Tunai' || in_array($o['status'], ['Selesai', 'Ditolak', 'Dibatalkan'], true) || ($o['payment_status'] !== 'Menunggu Verifikasi' && payment_proof_exists($o))) json_out(['ok' => false, 'error' => 'Bukti pembayaran ini tidak sedang menunggu verifikasi.']);
        db_exec($conn, "UPDATE orders SET payment_status = 'Ditolak', payment_note = ?, payment_checked_by = ?, payment_checked_at = NOW() WHERE id = ?", 'sii', [$reason, $me['id'] ?? null, $o['id']]);
        notify($conn, $o['user_id'], 'user', 'Bukti pembayaran ditolak', 'Bukti pembayaran pesanan ' . $o['order_code'] . ' belum sesuai: ' . $reason . '. Silakan unggah bukti yang benar.');
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'payment_reupload': // user: unggah ulang bukti yang ditolak admin
        require_role_json('user');
        $me = current_user_row($conn);
        $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ? AND user_id = ?", 'si', [(string)($in['code'] ?? ''), $me['id']]);
        if (!$o) json_out(['ok' => false, 'error' => 'Pesanan tidak ditemukan.'], 404);
        if ($o['payment_method'] === 'Tunai' || $o['payment_status'] !== 'Ditolak') json_out(['ok' => false, 'error' => 'Bukti hanya dapat diunggah ulang bila ditolak kurir.']);
        if (in_array($o['status'], ['Selesai', 'Ditolak', 'Dibatalkan'], true)) json_out(['ok' => false, 'error' => 'Pesanan sudah ditutup.']);
        $path = save_data_url_image((string)($in['proof'] ?? ''), 'payments');
        db_exec($conn, "UPDATE orders SET payment_proof = ?, payment_status = 'Menunggu Verifikasi', payment_note = NULL WHERE id = ?", 'si', [$path, $o['id']]);
        $oldProof = (string)$o['payment_proof'];
        if ($oldProof !== '' && strpos($oldProof, 'uploads/payments/') === 0 && strpos($oldProof, '..') === false && is_file(__DIR__ . '/' . $oldProof)) @unlink(__DIR__ . '/' . $oldProof);
        if (!empty($o['courier_id']) && ($cuid = courier_user_id($conn, (int)$o['courier_id']))) notify($conn, $cuid, 'kurir', 'Bukti pembayaran baru', 'Pesanan ' . $o['order_code'] . ' dari ' . $me['name'] . ': bukti baru menunggu kamu periksa.');
        json_out(['ok' => true, 'paymentStatus' => 'Menunggu Verifikasi']);

    // ===== Pendapatan & penarikan kurir =====
    case 'kurir_wallet':
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        json_out(['ok' => true, 'data' => courier_wallet($conn, (int)$c['id'])]);

    case 'withdraw_request': // kurir: tarik pendapatan lewat cash (ambil di kantor) / transfer bank / e-wallet
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        $cid = (int)$c['id'];
        $method = (string)($in['method'] ?? '');
        if (!in_array($method, ['Cash', 'Transfer Bank', 'E-Wallet'], true)) json_out(['ok' => false, 'error' => 'Pilih cara penarikan: Cash, Transfer Bank, atau E-Wallet.']);
        $amount = (int)($in['amount'] ?? 0);
        if ($amount <= 0) json_out(['ok' => false, 'error' => 'Masukkan jumlah penarikan.']);
        $provider = $number = $holder = null;
        if ($method !== 'Cash') {
            $provider = mb_substr(trim((string)($in['provider'] ?? '')), 0, 50);
            $number = trim((string)($in['number'] ?? ''));
            $holder = mb_substr(trim((string)($in['holder'] ?? '')), 0, 100);
            if ($provider === '') json_out(['ok' => false, 'error' => 'Isi nama ' . ($method === 'E-Wallet' ? 'e-wallet (mis. DANA, OVO, GoPay)' : 'bank (mis. BCA, BRI, Mandiri)') . '.']);
            if (!preg_match('/^[0-9][0-9\s\-]{4,29}$/', $number)) json_out(['ok' => false, 'error' => 'Nomor ' . ($method === 'E-Wallet' ? 'e-wallet' : 'rekening') . ' tidak valid (5-30 angka).']);
            if ($holder === '') json_out(['ok' => false, 'error' => 'Isi nama pemilik ' . ($method === 'E-Wallet' ? 'e-wallet' : 'rekening') . '.']);
        }
        mysqli_begin_transaction($conn);
        try {
            db_one($conn, "SELECT id FROM couriers WHERE id = ? FOR UPDATE", 'i', [$cid]); // cegah tarik ganda bersamaan
            $wl = courier_wallet($conn, $cid, false);
            if ($amount > $wl['balance']) { mysqli_rollback($conn); json_out(['ok' => false, 'error' => 'Jumlah melebihi saldo tersedia (' . rupiah_text($wl['balance']) . ').']); }
            db_exec($conn, "INSERT INTO courier_withdrawals (courier_id, amount, method, account_provider, account_number, account_holder) VALUES (?, ?, ?, ?, ?, ?)",
                'iissss', [$cid, $amount, $method, $provider, $number, $holder]);
            mysqli_commit($conn);
        } catch (Throwable $e) { mysqli_rollback($conn); throw $e; }
        $how = $method === 'Cash' ? 'ambil cash di kantor' : 'kirim ke ' . $method . ' ' . $provider . ' ' . $number . ' a.n. ' . $holder;
        notify($conn, null, 'admin', 'Pengajuan penarikan pendapatan', $me['name'] . ' mengajukan penarikan ' . rupiah_text($amount) . ' — ' . $how . '.', 'Sistem');
        json_out(['ok' => true, 'data' => courier_wallet($conn, $cid)]);

    case 'withdraw_process': // admin: tandai cash sudah diambil / transfer sudah dikirim, atau tolak
        require_role_json('admin');
        $me = current_user_row($conn);
        $w = db_one($conn, "SELECT cw.*, c.user_id AS courier_user FROM courier_withdrawals cw JOIN couriers c ON c.id = cw.courier_id WHERE cw.id = ?", 'i', [(int)($in['id'] ?? 0)]);
        if (!$w) json_out(['ok' => false, 'error' => 'Pengajuan tidak ditemukan.']);
        if ($w['status'] !== 'Menunggu') json_out(['ok' => false, 'error' => 'Pengajuan ini sudah diproses.']);
        $decision = (string)($in['decision'] ?? '');
        $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 255);
        if ($decision === 'done') {
            db_exec($conn, "UPDATE courier_withdrawals SET status = 'Selesai', note = ?, processed_by = ?, processed_at = NOW() WHERE id = ?", 'sii', [$note !== '' ? $note : null, $me['id'] ?? null, $w['id']]);
            $msg = $w['method'] === 'Cash'
                ? 'Pendapatan ' . rupiah_text($w['amount']) . ' sudah kamu ambil secara cash di kantor.'
                : 'Pendapatan ' . rupiah_text($w['amount']) . ' sudah dikirim ke ' . $w['method'] . ' ' . $w['account_provider'] . ' ' . $w['account_number'] . '.';
            notify($conn, $w['courier_user'], 'kurir', $w['method'] === 'Cash' ? 'Cash sudah diambil' : 'Pendapatan sudah dikirim', $msg, 'Sistem');
        } elseif ($decision === 'reject') {
            if ($note === '') json_out(['ok' => false, 'error' => 'Tulis alasan penolakan.']);
            db_exec($conn, "UPDATE courier_withdrawals SET status = 'Ditolak', note = ?, processed_by = ?, processed_at = NOW() WHERE id = ?", 'sii', [$note, $me['id'] ?? null, $w['id']]);
            notify($conn, $w['courier_user'], 'kurir', 'Penarikan ditolak', 'Penarikan ' . rupiah_text($w['amount']) . ' ditolak: ' . $note . '. Saldo dikembalikan.', 'Sistem');
        } else {
            json_out(['ok' => false, 'error' => 'Aksi tidak dikenal.']);
        }
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    // ===== Kurir dipilih sistem lebih dulu agar user tahu rekening tujuan pembayaran ongkos =====
    case 'courier_preview':
        require_role_json('user');
        $date = (string)($in['date'] ?? ''); $time = (string)($in['time'] ?? '');
        $p = explode('-', $date);
        if (count($p) !== 3 || !checkdate((int)$p[1], (int)$p[2], (int)$p[0]) || $time === '') json_out(['ok' => true, 'courier' => null, 'reason' => 'Pilih tanggal dan jam penjemputan dulu.']);
        if ($derr = pickup_date_error($date) ?: pickup_slot_error($date, $time)) json_out(['ok' => true, 'courier' => null, 'reason' => $derr]);
        $cid = pick_courier_for_slot($conn, $date, $time);
        json_out(['ok' => true, 'courier' => $cid ? courier_public_payload($conn, $cid) : null,
                  'reason' => $cid ? '' : 'Belum ada kurir yang bertugas pada tanggal dan jam itu. Coba pilih jam atau hari lain.']);

    case 'pickup_slots': // jam penjemputan yang tersedia pada tanggal tertentu (sesuai shift kurir)
        require_role_json('user');
        json_out(['ok' => true] + pickup_slots_payload($conn, (string)($in['date'] ?? '')));

    // ===== Rekening pembayaran kurir (tujuan transfer ongkos dari user) =====
    case 'courier_accounts_save':
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = $me ? db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]) : null;
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        $grp = [];
        foreach (['bank' => 'rekening bank', 'ew' => 'e-wallet'] as $k => $label) {
            $pv = mb_substr(trim((string)($in[$k . '_provider'] ?? '')), 0, 50);
            $nm = trim((string)($in[$k . '_number'] ?? ''));
            $hd = mb_substr(trim((string)($in[$k . '_holder'] ?? '')), 0, 100);
            if ($pv === '' && $nm === '' && $hd === '') { $grp[$k] = [null, null, null]; continue; }
            if ($pv === '' || $nm === '' || $hd === '') json_out(['ok' => false, 'error' => 'Lengkapi nama, nomor, dan nama pemilik ' . $label . ', atau kosongkan semuanya.']);
            if (!preg_match('/^[0-9][0-9\s\-]{4,29}$/', $nm)) json_out(['ok' => false, 'error' => 'Nomor ' . $label . ' tidak valid (5-30 angka).']);
            $grp[$k] = [$pv, $nm, $hd];
        }
        if ($grp['bank'][1] === null || $grp['ew'][1] === null) json_out(['ok' => false, 'error' => 'Rekening bank dan e-wallet keduanya wajib diisi agar pelanggan bisa membayar ongkos ke kamu.']);
        db_exec($conn, "INSERT INTO courier_accounts (courier_id, bank_provider, bank_number, bank_holder, ew_provider, ew_number, ew_holder) VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE bank_provider = VALUES(bank_provider), bank_number = VALUES(bank_number), bank_holder = VALUES(bank_holder),
                ew_provider = VALUES(ew_provider), ew_number = VALUES(ew_number), ew_holder = VALUES(ew_holder)",
            'issssss', [(int)$c['id'], $grp['bank'][0], $grp['bank'][1], $grp['bank'][2], $grp['ew'][0], $grp['ew'][1], $grp['ew'][2]]);
        json_out(['ok' => true, 'data' => courier_wallet($conn, (int)$c['id'])]);

    // ===== Kurir memeriksa bukti pembayaran ongkos (bukan admin) =====
    case 'courier_payment_confirm':
    case 'courier_payment_reject':
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = $me ? db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]) : null;
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ? AND courier_id = ?", 'si', [(string)($in['code'] ?? ''), (int)$c['id']]);
        if (!$o) json_out(['ok' => false, 'error' => 'Pesanan tidak ditemukan atau bukan tugasmu.'], 404);
        if (in_array($o['status'], ['Selesai', 'Ditolak', 'Dibatalkan'], true) || $o['payment_method'] === 'Tunai') json_out(['ok' => false, 'error' => 'Pembayaran pesanan ini tidak perlu diperiksa.']);
        if ($action === 'courier_payment_confirm') {
            if ($o['payment_status'] === 'Terkonfirmasi') json_out(['ok' => true]);
            if (!payment_proof_exists($o)) json_out(['ok' => false, 'error' => 'Pelanggan belum mengunggah bukti pembayaran.']);
            if ($o['payment_status'] !== 'Menunggu Verifikasi') json_out(['ok' => false, 'error' => 'Bukti ini sudah kamu tolak. Tunggu pelanggan mengunggah bukti yang baru.']);
            db_exec($conn, "UPDATE orders SET payment_status = 'Terkonfirmasi', payment_note = NULL, payment_checked_by = ?, payment_checked_at = NOW(), payment_courier_id = ? WHERE id = ?",
                'iii', [$me['id'], (int)$c['id'], $o['id']]);
            credit_courier_earning($conn, (int)$o['id']); // ongkos sudah masuk rekeningmu: dicatat di Pendapatan
            notify($conn, (int)$o['user_id'], 'user', 'Pembayaran diterima kurir', 'Kurir ' . $me['name'] . ' sudah memastikan pembayaran ongkos pesanan ' . $o['order_code'] . '. Pesananmu akan dijemput sesuai jadwal.');
            json_out(['ok' => true]);
        }
        $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 255);
        if ($reason === '') json_out(['ok' => false, 'error' => 'Tulis alasan agar pelanggan tahu apa yang harus diperbaiki.']);
        if ($o['payment_status'] !== 'Menunggu Verifikasi') json_out(['ok' => false, 'error' => 'Bukti pembayaran ini tidak sedang menunggu pemeriksaan.']);
        db_exec($conn, "UPDATE orders SET payment_status = 'Ditolak', payment_note = ?, payment_checked_by = ?, payment_checked_at = NOW() WHERE id = ?", 'sii', [$reason, $me['id'], $o['id']]);
        notify($conn, (int)$o['user_id'], 'user', 'Bukti pembayaran belum sesuai', 'Kurir ' . $me['name'] . ' menolak bukti pembayaran pesanan ' . $o['order_code'] . ': ' . $reason . '. Unggah bukti yang benar di Lacak Pesanan.');
        json_out(['ok' => true]);

    // ===== Jadwal kerja & izin/sakit kurir =====
    case 'courier_schedule_get':
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = $me ? db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]) : null;
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        json_out(['ok' => true, 'data' => courier_schedule_payload($conn, (int)$c['id'])]);

    case 'courier_schedule_save': // shift hanya ditentukan admin (lihat courier_shift_set)
        require_role_json('kurir');
        json_out(['ok' => false, 'error' => 'Shift hanya bisa diubah oleh admin. Gunakan Lapor Sakit/Izin bila berhalangan, atau hubungi admin lewat menu Bantuan.'], 403);

    case 'courier_leave_add': // kurir lapor sakit/izin -> pesanan pada rentang itu dialihkan otomatis ke kurir lain
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = $me ? db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]) : null;
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        $type = (string)($in['type'] ?? '');
        if (!in_array($type, ['Sakit', 'Izin'], true)) json_out(['ok' => false, 'error' => 'Pilih jenis: Sakit atau Izin.']);
        $from = (string)($in['from'] ?? ''); $to = (string)($in['to'] ?? '') ?: $from;
        foreach ([$from, $to] as $dv) {
            $p = explode('-', $dv);
            if (count($p) !== 3 || !checkdate((int)$p[1], (int)$p[2], (int)$p[0])) json_out(['ok' => false, 'error' => 'Tanggal tidak valid.']);
        }
        if ($from < date('Y-m-d')) json_out(['ok' => false, 'error' => 'Tanggal mulai tidak boleh sebelum hari ini.']);
        if ($to < $from) json_out(['ok' => false, 'error' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);
        if ((strtotime($to) - strtotime($from)) / 86400 > 60) json_out(['ok' => false, 'error' => 'Rentang maksimal 60 hari.']);
        $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 255);
        if ($type === 'Izin' && $reason === '') json_out(['ok' => false, 'error' => 'Tulis alasan izin.']);
        $res = courier_leave_apply($conn, (int)$c['id'], $from, $to, $type, $reason);
        notify($conn, null, 'admin', 'Kurir ' . strtolower($type), 'Kurir ' . $me['name'] . ' ' . strtolower($type) . ' pada ' . $from . ($to !== $from ? ' s/d ' . $to : '') .
            ($reason !== '' ? ' (' . $reason . ')' : '') . '. ' . $res['moved'] . ' pesanan dialihkan, ' . $res['replaced'] . ' sudah mendapat kurir pengganti otomatis.', 'Sistem');
        json_out(['ok' => true, 'moved' => $res['moved'], 'replaced' => $res['replaced'], 'data' => courier_schedule_payload($conn, (int)$c['id'])]);

    case 'courier_leave_cancel':
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = $me ? db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]) : null;
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        db_exec($conn, "UPDATE courier_leaves SET status = 'Dibatalkan' WHERE id = ? AND courier_id = ? AND date_to >= CURDATE()", 'ii', [(int)($in['id'] ?? 0), (int)$c['id']]);
        json_out(['ok' => true, 'data' => courier_schedule_payload($conn, (int)$c['id'])]);

    // ===== Penarikan uang dari sampah oleh user (dikonfirmasi admin) =====
    case 'user_withdraw_request':
        require_role_json('user');
        $me = current_user_row($conn);
        if (!$me) json_out(['ok' => false, 'error' => 'Akun tidak ditemukan.'], 403);
        $uid = (int)$me['id'];
        $method = (string)($in['method'] ?? '');
        if ($method !== 'E-Wallet') json_out(['ok' => false, 'error' => 'Penarikan uang sampah hanya lewat e-wallet (OVO, GoPay, atau DANA).']);
        $amount = (int)($in['amount'] ?? 0);
        if ($amount <= 0) json_out(['ok' => false, 'error' => 'Masukkan jumlah penarikan.']);
        if ($amount < MIN_USER_WITHDRAW) json_out(['ok' => false, 'error' => 'Minimal penarikan adalah ' . rupiah_text(MIN_USER_WITHDRAW) . '.']);
        $provider = mb_substr(trim((string)($in['provider'] ?? '')), 0, 50);
        $number = trim((string)($in['number'] ?? ''));
        $holder = mb_substr(trim((string)($in['holder'] ?? '')), 0, 100);
        if (!in_array($provider, ['OVO', 'GoPay', 'DANA'], true)) json_out(['ok' => false, 'error' => 'Pilih e-wallet tujuan: OVO, GoPay, atau DANA.']);
        if (!preg_match('/^[0-9][0-9\s\-]{4,29}$/', $number)) json_out(['ok' => false, 'error' => 'Nomor e-wallet tidak valid (5-30 angka).']);
        if ($holder === '') json_out(['ok' => false, 'error' => 'Isi nama pemilik e-wallet.']);
        mysqli_begin_transaction($conn);
        try {
            db_one($conn, "SELECT id FROM users WHERE id = ? FOR UPDATE", 'i', [$uid]); // cegah tarik ganda bersamaan
            $wl = user_wallet($conn, $uid);
            if ($amount > $wl['balance']) { mysqli_rollback($conn); json_out(['ok' => false, 'error' => 'Jumlah melebihi saldo tersedia (' . rupiah_text($wl['balance']) . ').']); }
            db_exec($conn, "INSERT INTO user_withdrawals (user_id, amount, method, account_provider, account_number, account_holder) VALUES (?, ?, ?, ?, ?, ?)",
                'iissss', [$uid, $amount, $method, $provider, $number, $holder]);
            mysqli_commit($conn);
        } catch (Throwable $e) { mysqli_rollback($conn); throw $e; }
        $how = 'kirim ke e-wallet ' . $provider . ' ' . $number . ' a.n. ' . $holder;
        notify($conn, null, 'admin', 'Pengajuan penarikan uang sampah', $me['name'] . ' mengajukan penarikan ' . rupiah_text($amount) . ' dari uang sampah — ' . $how . '.', 'Sistem');
        json_out(['ok' => true, 'wallet' => user_wallet($conn, $uid)]);

    case 'user_withdraw_process': // admin: konfirmasi uang sudah diberikan / dikirim sesuai nominal, atau tolak
        require_role_json('admin');
        $me = current_user_row($conn);
        $w = db_one($conn, "SELECT * FROM user_withdrawals WHERE id = ?", 'i', [(int)($in['id'] ?? 0)]);
        if (!$w) json_out(['ok' => false, 'error' => 'Pengajuan tidak ditemukan.']);
        if ($w['status'] !== 'Menunggu') json_out(['ok' => false, 'error' => 'Pengajuan ini sudah diproses.']);
        $decision = (string)($in['decision'] ?? '');
        $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 255);
        if ($decision === 'done') {
            db_exec($conn, "UPDATE user_withdrawals SET status = 'Selesai', note = ?, processed_by = ?, processed_at = NOW() WHERE id = ?", 'sii', [$note !== '' ? $note : null, $me['id'] ?? null, $w['id']]);
            $msg = $w['method'] === 'Cash'
                ? 'Uang sampah ' . rupiah_text($w['amount']) . ' sudah kamu ambil secara cash di kantor.'
                : 'Uang sampah ' . rupiah_text($w['amount']) . ' sudah dikirim ke ' . $w['method'] . ' ' . $w['account_provider'] . ' ' . $w['account_number'] . '.';
            notify($conn, (int)$w['user_id'], 'user', $w['method'] === 'Cash' ? 'Penarikan cash selesai' : 'Penarikan uang selesai', $msg, 'Sistem');
        } elseif ($decision === 'reject') {
            if ($note === '') json_out(['ok' => false, 'error' => 'Tulis alasan penolakan.']);
            db_exec($conn, "UPDATE user_withdrawals SET status = 'Ditolak', note = ?, processed_by = ?, processed_at = NOW() WHERE id = ?", 'sii', [$note, $me['id'] ?? null, $w['id']]);
            notify($conn, (int)$w['user_id'], 'user', 'Penarikan ditolak', 'Penarikan ' . rupiah_text($w['amount']) . ' ditolak: ' . $note . '. Saldo dikembalikan.', 'Sistem');
        } else {
            json_out(['ok' => false, 'error' => 'Aksi tidak dikenal.']);
        }
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'kurir_change_password':
        require_role_json('kurir');
        $me = current_user_row($conn);
        $cur = (string)($in['current'] ?? ''); $new = (string)($in['password'] ?? '');
        if (!password_verify($cur, $me['pass'])) json_out(['ok' => false, 'error' => 'Kata sandi saat ini salah.']);
        if (strlen($new) < 8) json_out(['ok' => false, 'error' => 'Kata sandi baru minimal 8 karakter.']);
        db_exec($conn, "UPDATE users SET pass = ? WHERE id = ?", 'si', [password_hash($new, PASSWORD_DEFAULT), $me['id']]);
        json_out(['ok' => true]);

    case 'kurir_change_email': // fitur "Ganti Akun"
        require_role_json('kurir');
        $me = current_user_row($conn);
        $email = strtolower(trim((string)($in['email'] ?? '')));
        if (!password_verify((string)($in['password'] ?? ''), $me['pass'])) json_out(['ok' => false, 'error' => 'Kata sandi saat ini salah.']);
        valid_email_unique($conn, $email, $me['id']);
        db_exec($conn, "UPDATE users SET email = ? WHERE id = ?", 'si', [$email, $me['id']]);
        $_SESSION['email'] = $email; // current_user_row() mengenali pengguna lewat email di sesi
        json_out(['ok' => true]);

    case 'chat_data':
    case 'chat_send':
    case 'chat_delete':
        $role = $_SESSION['role'] ?? '';
        if (!in_array($role, ['user', 'kurir'], true)) json_out(['ok' => false, 'error' => 'Sesi habis. Silakan login ulang.'], 403);
        $me = current_user_row($conn);
        if ($action === 'chat_send') {
            $text = trim((string)($in['text'] ?? ''));
            if ($text === '' || mb_strlen($text) > 1000) json_out(['ok' => false, 'error' => 'Pesan kosong atau terlalu panjang.']);
            $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ?", 's', [$in['code'] ?? '']);
            if (!$o || !$o['courier_id']) json_out(['ok' => false, 'error' => 'Chat tersedia setelah kurir ditugaskan.']);
            if (in_array($o['status'], ['Selesai', 'Ditolak', 'Dibatalkan'], true)) {
                json_out(['ok' => false, 'error' => 'Pesanan sudah selesai/ditutup. Riwayat chat tetap tersimpan, tetapi pesan baru tidak dapat dikirim.']);
            }
            if ($role === 'user') {
                $ok = (int)$o['user_id'] === (int)$me['id'];
            } else {
                $c = db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
                $ok = $c && (int)$c['id'] === (int)$o['courier_id'];
            }
            if (!$ok) json_out(['ok' => false, 'error' => 'Tidak diizinkan.'], 403);
            db_exec($conn, "INSERT INTO messages (order_id, sender_id, message) VALUES (?, ?, ?)", 'iis', [$o['id'], $me['id'], $text]);
        }
        if ($action === 'chat_delete') { // hapus pesan milik sendiri
            $m = db_one($conn, "SELECT m.id, o.order_code FROM messages m JOIN orders o ON o.id = m.order_id WHERE m.id = ? AND m.sender_id = ?", 'ii', [(int)($in['id'] ?? 0), $me['id']]);
            if (!$m || $m['order_code'] !== (string)($in['code'] ?? '')) json_out(['ok' => false, 'error' => 'Pesan tidak ditemukan atau bukan milikmu.'], 403);
            db_exec($conn, "DELETE FROM messages WHERE id = ? AND sender_id = ?", 'ii', [$m['id'], $me['id']]);
        }
        json_out(['ok' => true, 'data' => chat_payload($conn)]);

    // ===== Setoran tunai, pengumuman, notifikasi, sinkronisasi =====
    case 'cash_receive': // admin: uang tunai (bayar di tempat) sudah diserahkan kurir
        require_role_json('admin');
        $me = current_user_row($conn);
        $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ?", 's', [$in['code'] ?? '']);
        if (!$o) json_out(['ok' => false, 'error' => 'Pesanan tidak ditemukan.']);
        if ($o['payment_method'] !== 'Tunai') json_out(['ok' => false, 'error' => 'Hanya untuk pesanan bayar di tempat.']);
        if ($o['status'] !== 'Selesai') json_out(['ok' => false, 'error' => 'Pesanan belum selesai dijemput.']);
        if (!empty($o['cash_received_at'])) json_out(['ok' => false, 'error' => 'Setoran tunai pesanan ini sudah dicatat.']);
        db_exec($conn, "UPDATE orders SET cash_received_at = NOW(), cash_received_by = ? WHERE id = ?", 'ii', [$me['id'] ?? null, $o['id']]);
        $uid = $o['courier_id'] ? courier_user_id($conn, $o['courier_id']) : null;
        if ($uid) notify($conn, $uid, 'kurir', 'Setoran tunai diterima',
            'Admin sudah menerima uang tunai ' . rupiah_text(order_nota($conn, $o)['total']) . ' untuk pesanan ' . $o['order_code'] . '.', 'Sistem');
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'announce_save': // admin: kirim pengumuman ke semua / user / kurir / admin
        require_role_json('admin');
        $title = mb_substr(trim((string)($in['title'] ?? '')), 0, 150);
        $body = mb_substr(trim((string)($in['body'] ?? '')), 0, 1000);
        $target = in_array($in['target'] ?? '', ['semua', 'user', 'kurir', 'admin'], true) ? $in['target'] : 'semua';
        if ($title === '' || $body === '') json_out(['ok' => false, 'error' => 'Judul dan isi pengumuman wajib diisi.']);
        db_exec($conn, "INSERT INTO notifications (user_id, target_role, title, message, type) VALUES (NULL, ?, ?, ?, 'Pengumuman')", 'sss', [$target, $title, $body]);
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'notif_list':
    case 'notif_read':
        if (!in_array($_SESSION['role'] ?? '', ['admin', 'user', 'kurir'], true)) json_out(['ok' => false, 'error' => 'Sesi habis. Silakan login ulang.'], 403);
        $me = current_user_row($conn);
        if (!$me) json_out(['ok' => false, 'error' => 'Akun tidak ditemukan.'], 403);
        if ($action === 'notif_read') {
            $nid = (int)($in['id'] ?? 0);
            if (empty($in['all']) && $nid <= 0) json_out(['ok' => false, 'error' => 'Notifikasi tidak dikenal.']);
            notif_mark_read($conn, $me, !empty($in['all']) ? 0 : $nid);
        }
        json_out(['ok' => true, 'data' => notif_payload($conn, $me)]);

    case 'user_sync': // dipanggil halaman user tiap beberapa detik: pesanan & notifikasi terbaru
        require_role_json('user');
        $me = current_user_row($conn);
        if (!$me) json_out(['ok' => false, 'error' => 'Akun tidak ditemukan.'], 403);
        auto_assign_pending($conn);
        json_out(['ok' => true, 'orders' => user_orders_payload($conn, $me['email']), 'notif' => notif_payload($conn, $me),
                  'totalWeight' => (float)($me['total_weight'] ?? 0), 'wallet' => user_wallet($conn, (int)$me['id']),
                  'tariff' => tariff_payload($conn)]);

    case 'kurir_tasks': // dipanggil halaman kurir tiap beberapa detik: tugas & notifikasi terbaru
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = $me ? db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]) : null;
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        auto_assign_pending($conn);
        json_out(['ok' => true, 'tasks' => kurir_tasks_payload($conn, (int)$c['id']), 'notif' => notif_payload($conn, $me)]);

    // ===== Pembatalan pesanan oleh pelanggan =====
    case 'order_cancel':
        require_role_json('user');
        $me = current_user_row($conn);
        if (!$me) json_out(['ok' => false, 'error' => 'Akun tidak ditemukan.'], 403);
        $code = (string)($in['code'] ?? '');
        mysqli_begin_transaction($conn);
        try {
            $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ? AND user_id = ? FOR UPDATE", 'si', [$code, $me['id']]);
            if (!$o) { mysqli_rollback($conn); json_out(['ok' => false, 'error' => 'Pesanan tidak ditemukan.'], 404); }
            if (!in_array($o['status'], CANCELABLE_STATUSES, true)) {
                mysqli_rollback($conn);
                json_out(['ok' => false, 'error' => 'Pesanan tidak dapat dibatalkan lagi karena sudah berstatus "' . $o['status'] . '". Hubungi admin lewat Pusat Bantuan bila ada kendala.']);
            }
            $paidOnline = $o['payment_method'] !== 'Tunai' && in_array($o['payment_status'], ['Menunggu Verifikasi', 'Terkonfirmasi'], true);
            $courierId = (int)($o['courier_id'] ?? 0);
            db_exec($conn, "UPDATE orders SET reject_reason = ?, payment_note = ? WHERE id = ?", 'ssi',
                ['Dibatalkan oleh pelanggan', $paidOnline ? 'Dibatalkan pelanggan. Uang pembayaran tidak dapat dikembalikan.' : null, $o['id']]);
            set_status($conn, $o['id'], 'Dibatalkan', $me['id']);
            mysqli_commit($conn);
        } catch (Throwable $e) { mysqli_rollback($conn); throw $e; }
        notify($conn, null, 'admin', 'Pesanan dibatalkan pelanggan',
            'Pesanan ' . $o['order_code'] . ' dibatalkan oleh ' . $me['name'] . '.' . ($paidOnline ? ' Pembayaran ' . $o['payment_method'] . ' tidak dikembalikan sesuai ketentuan.' : '') . ($courierId ? ' Kurir yang ditugaskan sudah diberi tahu.' : ''));
        if ($courierId && ($cuid = courier_user_id($conn, $courierId))) {
            notify($conn, $cuid, 'kurir', 'Penugasan dibatalkan', 'Pesanan ' . $o['order_code'] . ' dibatalkan oleh pelanggan. Tidak perlu menjemput.');
        }
        json_out(['ok' => true, 'refund' => false, 'orders' => user_orders_payload($conn, $me['email'])]);

    // ===== Kurir menolak penugasan -> admin menugaskan kurir lain =====
    case 'courier_decline':
        require_role_json('kurir');
        $me = current_user_row($conn);
        $c = db_one($conn, "SELECT id FROM couriers WHERE user_id = ?", 'i', [$me['id']]);
        if (!$c) json_out(['ok' => false, 'error' => 'Akun ini belum terdaftar sebagai kurir.'], 403);
        $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 255);
        if ($reason === '') json_out(['ok' => false, 'error' => 'Tulis alasan menolak penugasan agar admin bisa mencarikan kurir lain.']);
        mysqli_begin_transaction($conn);
        try {
            $o = db_one($conn, "SELECT * FROM orders WHERE order_code = ? AND courier_id = ? FOR UPDATE", 'si', [(string)($in['code'] ?? ''), $c['id']]);
            if (!$o) { mysqli_rollback($conn); json_out(['ok' => false, 'error' => 'Pesanan tidak ditemukan.'], 404); }
            if ($o['status'] !== 'Ditugaskan') {
                mysqli_rollback($conn);
                json_out(['ok' => false, 'error' => 'Penugasan hanya bisa ditolak sebelum kamu mulai menjemput (status Ditugaskan).']);
            }
            if ($o['payment_status'] === 'Terkonfirmasi') {
                mysqli_rollback($conn);
                json_out(['ok' => false, 'error' => 'Kamu sudah mengonfirmasi pembayaran ongkos pesanan ini, jadi tidak bisa menolaknya. Bila berhalangan, gunakan Lapor Sakit/Izin.']);
            }
            db_exec($conn, "INSERT INTO order_declines (order_id, courier_id, reason) VALUES (?, ?, ?)", 'iis', [$o['id'], $c['id'], $reason]);
            reset_payment_for_new_courier($conn, (int)$o['id']);
            db_exec($conn, "UPDATE orders SET courier_id = NULL WHERE id = ?", 'i', [$o['id']]);
            set_status($conn, $o['id'], 'Diproses', $me['id']);
            mysqli_commit($conn);
        } catch (Throwable $e) { mysqli_rollback($conn); throw $e; }
        notify($conn, null, 'admin', 'Kurir menolak penugasan',
            'Kurir ' . $me['name'] . ' menolak pesanan ' . $o['order_code'] . ' (alasan: ' . $reason . '). Sistem mencarikan kurir pengganti otomatis.');
        $replacement = auto_assign_courier($conn, (int)$o['id']); // kurir yang menolak otomatis dikecualikan
        if (!$replacement) {
            notify($conn, (int)$o['user_id'], 'user', 'Mencarikan kurir pengganti',
                'Kurir untuk pesanan ' . $o['order_code'] . ' berhalangan. Sistem sedang mencarikan kurir lain, pesananmu tetap berjalan.');
            notify($conn, null, 'admin', 'Belum ada kurir pengganti', 'Pesanan ' . $o['order_code'] . ' belum mendapat kurir pengganti. Sistem mencoba lagi otomatis; admin juga bisa menugaskan manual.', 'Sistem');
        }
        json_out(['ok' => true]);

    // ===== Pusat Bantuan: tanya langsung ke admin =====
    case 'support_data':
    case 'support_send':
        $role = $_SESSION['role'] ?? '';
        if (!in_array($role, ['user', 'kurir'], true)) json_out(['ok' => false, 'error' => 'Sesi habis. Silakan login ulang.'], 403);
        $me = current_user_row($conn);
        if (!$me) json_out(['ok' => false, 'error' => 'Akun tidak ditemukan.'], 403);
        if ($action === 'support_send') {
            $text = trim((string)($in['text'] ?? ''));
            if ($text === '' || mb_strlen($text) > 1000) json_out(['ok' => false, 'error' => 'Pertanyaan kosong atau lebih dari 1.000 karakter.']);
            $recent = db_one($conn, "SELECT COUNT(*) AS n FROM support_messages WHERE user_id = ? AND sender_role <> 'admin' AND created_at > (NOW() - INTERVAL 1 MINUTE)", 'i', [$me['id']]);
            if ((int)$recent['n'] >= 10) json_out(['ok' => false, 'error' => 'Terlalu banyak pesan dalam waktu singkat. Tunggu sebentar lalu coba lagi.']);
            $hadUnread = db_one($conn, "SELECT id FROM support_messages WHERE user_id = ? AND sender_role <> 'admin' AND is_read = 0 LIMIT 1", 'i', [$me['id']]);
            db_exec($conn, "INSERT INTO support_messages (user_id, sender_role, sender_id, message) VALUES (?, ?, ?, ?)", 'isis', [$me['id'], $role, $me['id'], $text]);
            if (!$hadUnread) { // satu notifikasi per rangkaian pertanyaan yang belum dibaca admin
                notify($conn, null, 'admin', 'Pertanyaan baru di Pusat Bantuan', $me['name'] . ' (' . ($role === 'kurir' ? 'kurir' : 'pengguna') . '): ' . mb_substr($text, 0, 120), 'Sistem');
            }
        }
        json_out(['ok' => true, 'data' => support_user_payload($conn, $me['id'], !empty($in['open']) || $action === 'support_send')]);

    case 'support_reply': // admin menjawab pertanyaan user/kurir
        require_role_json('admin');
        $uid = (int)($in['user_id'] ?? 0);
        $text = trim((string)($in['text'] ?? ''));
        $target = db_one($conn, "SELECT id, role FROM users WHERE id = ? AND role IN ('user','kurir')", 'i', [$uid]);
        if (!$target) json_out(['ok' => false, 'error' => 'Penanya tidak ditemukan.']);
        if ($text === '' || mb_strlen($text) > 1000) json_out(['ok' => false, 'error' => 'Jawaban kosong atau lebih dari 1.000 karakter.']);
        $me = current_user_row($conn);
        db_exec($conn, "INSERT INTO support_messages (user_id, sender_role, sender_id, message, is_read) VALUES (?, 'admin', ?, ?, 0)", 'iis', [$uid, $me['id'] ?? null, $text]);
        db_exec($conn, "UPDATE support_messages SET is_read = 1 WHERE user_id = ? AND sender_role <> 'admin'", 'i', [$uid]);
        notify($conn, $uid, $target['role'], 'Admin menjawab pertanyaanmu', mb_substr($text, 0, 140) . ' — buka Pusat Bantuan untuk membaca selengkapnya.', 'Sistem');
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    case 'support_read': // admin membuka percakapan -> tandai sudah dibaca
        require_role_json('admin');
        db_exec($conn, "UPDATE support_messages SET is_read = 1 WHERE user_id = ? AND sender_role <> 'admin'", 'i', [(int)($in['user_id'] ?? 0)]);
        json_out(['ok' => true, 'data' => admin_payload($conn)]);

    // ===== Lupa kata sandi tanpa email (verifikasi nomor telepon terdaftar) =====
    case 'password_reset':
        $email = strtolower(trim((string)($in['email'] ?? '')));
        $norm = function ($p) { $d = preg_replace('/\D/', '', (string)$p); return strncmp($d, '62', 2) === 0 ? '0' . substr($d, 2) : $d; };
        $phone = $norm($in['phone'] ?? '');
        $new = (string)($in['password'] ?? ''); $confirm = (string)($in['confirm'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($phone) < 8) json_out(['ok' => false, 'error' => 'Isi email akun dan nomor telepon yang terdaftar.']);
        if (strlen($new) < 6) json_out(['ok' => false, 'error' => 'Kata sandi baru minimal 6 karakter.']);
        if ($new !== $confirm) json_out(['ok' => false, 'error' => 'Konfirmasi kata sandi baru tidak sama.']);
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $tries = db_one($conn, "SELECT SUM(email = ?) AS by_email, SUM(ip = ?) AS by_ip FROM reset_attempts WHERE created_at > (NOW() - INTERVAL 15 MINUTE)", 'ss', [$email, $ip]);
        if ((int)$tries['by_email'] >= 5 || (int)$tries['by_ip'] >= 10) {
            json_out(['ok' => false, 'error' => 'Terlalu banyak percobaan. Coba lagi dalam 15 menit atau hubungi admin.'], 429);
        }
        $u = db_one($conn, "SELECT id, name, role, status, phone FROM users WHERE email = ?", 's', [$email]);
        $match = $u && in_array($u['role'], ['user', 'kurir'], true) && ($u['status'] ?? 'Aktif') === 'Aktif'
              && $norm($u['phone'] ?? '') !== '' && hash_equals($norm($u['phone']), $phone);
        if (!$match) {
            db_exec($conn, "INSERT INTO reset_attempts (ip, email) VALUES (?, ?)", 'ss', [$ip, $email]);
            json_out(['ok' => false, 'error' => 'Email dan nomor telepon tidak cocok dengan data akun. Jika masih gagal, hubungi admin.']);
        }
        db_exec($conn, "UPDATE users SET pass = ? WHERE id = ?", 'si', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        db_exec($conn, "DELETE FROM reset_attempts WHERE email = ?", 's', [$email]);
        notify($conn, (int)$u['id'], $u['role'], 'Kata sandi diubah', 'Kata sandi akunmu baru saja diatur ulang. Jika bukan kamu, segera hubungi admin.', 'Sistem');
        json_out(['ok' => true, 'role' => $u['role']]);

    default:
        json_out(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
    }
} catch (Throwable $e) {
    error_log('api.php [' . $action . ']: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Terjadi kesalahan server.'], 500);
}