<?php
// Menyimpan pesanan penjemputan dari dashboard user (dipanggil lewat fetch, balasan JSON)
require_once __DIR__ . '/lib.php';
require_role_json('user');

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) json_out(['ok' => false, 'error' => 'Data tidak valid.'], 400);

$address  = trim($in['address'] ?? '');
$district = trim($in['district'] ?? '');
$date     = trim($in['date'] ?? '');
$time     = trim($in['time'] ?? '');
$notes    = trim($in['notes'] ?? '');
$types    = is_array($in['types'] ?? null) ? $in['types'] : [];
$weight   = (float)($in['weight'] ?? 0);
$value    = (int)($in['value'] ?? 0);

$d = DateTime::createFromFormat('Y-m-d', $date);
if ($address === '' || $district === '' || $time === '' || !$d || $d->format('Y-m-d') !== $date) {
    json_out(['ok' => false, 'error' => 'Alamat, kecamatan, tanggal, dan waktu wajib diisi dengan benar.']);
}
$minKg = (float)setting($conn, 'min_weight_kg', 1);
if ($weight < $minKg) json_out(['ok' => false, 'error' => "Berat minimal $minKg kg."]);
if (!$types) json_out(['ok' => false, 'error' => 'Pilih minimal satu jenis sampah.']);

$user = current_user_row($conn);
if (!$user || $user['status'] !== 'Aktif') json_out(['ok' => false, 'error' => 'Akun tidak aktif.'], 403);

try {
    mysqli_begin_transaction($conn);

    $code = '';
    for ($i = 0; $i < 5; $i++) {
        $code = 'RCH' . substr((string)round(microtime(true) * 1000), -8) . random_int(0, 9);
        if (!db_one($conn, "SELECT id FROM orders WHERE order_code = ?", 's', [$code])) break;
    }

    $r = db_exec($conn,
        "INSERT INTO orders (order_code, user_id, address, district, pickup_date, pickup_time, notes, estimated_weight, estimated_value)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'sisssssdi', [$code, $user['id'], $address, $district, $date, $time, $notes, $weight, $value]);
    $orderId = $r['id'];

    foreach (array_unique($types) as $name) {
        $name = trim((string)$name);
        if ($name === '') continue;
        $wt = db_one($conn, "SELECT id FROM waste_types WHERE name = ?", 's', [$name]);
        if (!$wt) {
            $price = $weight > 0 ? (int)round($value / $weight) : 1000;
            $wtId = db_exec($conn, "INSERT INTO waste_types (name, category, price_per_kg) VALUES (?, ?, ?)",
                'ssi', [$name, $name, $price])['id'];
        } else {
            $wtId = $wt['id'];
        }
        db_exec($conn, "INSERT INTO order_items (order_id, waste_type_id) VALUES (?, ?)", 'ii', [$orderId, $wtId]);
    }

    db_exec($conn, "INSERT INTO order_status_logs (order_id, status, changed_by) VALUES (?, 'Menunggu Konfirmasi', ?)",
        'ii', [$orderId, $user['id']]);
    db_exec($conn, "INSERT INTO notifications (user_id, target_role, title, message, type) VALUES (NULL, 'admin', 'Pesanan baru masuk', ?, 'Pesanan')",
        's', ["Pesanan $code dari " . $user['name']]);

    mysqli_commit($conn);
    json_out(['ok' => true, 'code' => $code]);
} catch (Throwable $e) {
    mysqli_rollback($conn);
    json_out(['ok' => false, 'error' => 'Gagal menyimpan pesanan.'], 500);
}