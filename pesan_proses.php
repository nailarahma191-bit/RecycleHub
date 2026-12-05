<?php
define('RH_ROLE', 'user');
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
$lat      = isset($in['latitude'])  && is_numeric($in['latitude'])  ? (float)$in['latitude']  : null;
$lng      = isset($in['longitude']) && is_numeric($in['longitude']) ? (float)$in['longitude'] : null;
$distKm   = (float)($in['distanceKm'] ?? 0);
// Ongkos penjemputan dibayar langsung ke kurir yang bertugas: lewat Transfer Bank / E-Wallet ke rekening kurir (dengan bukti),
// atau tunai langsung kepada kurir saat penjemputan.
$method   = (string)($in['paymentMethod'] ?? '');
if (!in_array($method, ['Tunai', 'Transfer Bank', 'E-Wallet'], true)) {
    json_out(['ok' => false, 'error' => 'Pilih cara bayar ongkos: Transfer Bank, E-Wallet, atau Tunai langsung ke kurir.']);
}
$needsProof = $method !== 'Tunai';

$d = DateTime::createFromFormat('Y-m-d', $date);
if ($address === '' || $district === '' || $time === '' || !$d || $d->format('Y-m-d') !== $date) {
    json_out(['ok' => false, 'error' => 'Alamat, kecamatan, tanggal, dan waktu wajib diisi dengan benar.']);
}

// Rincian sampah per jenis: harga SELALU diambil dari database (bukan dari klien) agar nota & nilai pembayaran tidak bisa dimanipulasi.
$lines = [];
foreach ((is_array($in['wasteDetails'] ?? null) ? $in['wasteDetails'] : []) as $row) {
    $name = trim((string)($row['type'] ?? ''));
    $kg = round((float)($row['weight'] ?? 0), 2);
    if ($name === '' || $kg <= 0) continue;
    $wt = db_one($conn, "SELECT id, name, price_per_kg, status FROM waste_types WHERE name = ?", 's', [$name]);
    if (!$wt) json_out(['ok' => false, 'error' => "Jenis sampah \"$name\" tidak dikenal."]);
    if ($wt['status'] !== 'Aktif') json_out(['ok' => false, 'error' => "Jenis sampah \"$name\" sedang tidak tersedia."]);
    if (isset($lines[$wt['id']])) { $lines[$wt['id']]['kg'] += $kg; continue; }
    $lines[$wt['id']] = ['id' => (int)$wt['id'], 'name' => $wt['name'], 'price' => (int)$wt['price_per_kg'], 'kg' => $kg];
}
if ($lines) {
    $weight = 0; $value = 0;
    foreach ($lines as &$ln) { $ln['subtotal'] = (int)round($ln['kg'] * $ln['price']); $weight += $ln['kg']; $value += $ln['subtotal']; }
    unset($ln);
    $weight = round($weight, 2);
}

$minKg = (float)setting($conn, 'min_weight_kg', 1);
if ($weight < $minKg) json_out(['ok' => false, 'error' => "Berat minimal $minKg kg."]);
if (!$types && !$lines) json_out(['ok' => false, 'error' => 'Pilih minimal satu jenis sampah.']);
if ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
    json_out(['ok' => false, 'error' => 'Titik lokasi penjemputan belum valid. Pilih lokasi melalui peta atau GPS.']);
}
// Jarak rute dihitung di browser; server memastikan tidak lebih kecil dari jarak garis lurus ke ReCycleHub.
$straightKm = haversine_km($lat, $lng, HUB_LAT, HUB_LON);
// Layanan hanya untuk area Jabodetabek.
if (!in_jabodetabek($lat, $lng)) {
    json_out(['ok' => false, 'error' => 'Lokasi penjemputan berada di luar jangkauan. Penjemputan hanya melayani area Jabodetabek (Jakarta, Bogor, Depok, Tangerang, Bekasi).']);
}
if ($distKm < $straightKm) $distKm = $straightKm;
$distKm = round(min($distKm, 9999), 2);

// Ongkos penjemputan dihitung server dari tarif yang diatur admin (jarak + berat). Inilah satu-satunya nominal yang dibayar user di muka.
// Uang dari sampah (berat x harga per kg) justru DITERIMA user setelah pesanan selesai, jadi tidak ikut dibayar.
$fee = calc_pickup_fee($weight, $distKm, $conn)['total'];
if ($fee <= 0) json_out(['ok' => false, 'error' => 'Ongkos penjemputan belum bisa dihitung. Pilih ulang lokasi penjemputan pada peta.']);

$user = current_user_row($conn);
if (!$user || $user['status'] !== 'Aktif') json_out(['ok' => false, 'error' => 'Akun tidak aktif.'], 403);

// Aturan jadwal: tanggal tidak boleh terlewat, Minggu libur, jam harus salah satu jam shift. Pesanan hari berikutnya
// tetap diproses pada tanggal yang dijadwalkan.
if ($e = pickup_date_error($date)) json_out(['ok' => false, 'error' => $e]);
if ($e = pickup_slot_error($date, $time)) json_out(['ok' => false, 'error' => $e]);
// Kurir dipilih sistem lebih dulu (lewat pratinjau di form) agar user tahu rekening tujuan pembayarannya.
// Di sini dipastikan kurir itu masih bertugas pada tanggal & jam tersebut dan punya rekening untuk metode yang dipilih.
$courierId = (int)($in['courierId'] ?? 0);
$cRow = $courierId ? db_one($conn, "SELECT c.id FROM couriers c JOIN users u ON u.id = c.user_id WHERE c.id = ? AND c.status = 'Aktif' AND u.status = 'Aktif' AND u.role = 'kurir'", 'i', [$courierId]) : null;
if (!$cRow || !courier_is_available($conn, $courierId, $date, $time) || !courier_slot_has_capacity($conn, $courierId, $date, $time) || ($method !== 'Tunai' && empty(courier_accounts($conn, $courierId)[$method]))) {
    json_out(['ok' => false, 'error' => 'Kurir yang dipilih sistem sudah tidak tersedia untuk jadwal atau metode pembayaran ini. Pilih ulang tanggal/jam, lalu bayar ke kurir yang baru ditampilkan.']);
}

// Transfer / e-wallet wajib menyertakan bukti pembayaran.
$proofPath = null;
if ($needsProof) {
    $proofData = (string)($in['paymentProof'] ?? '');
    if ($proofData === '') json_out(['ok' => false, 'error' => 'Upload bukti ' . ($method === 'E-Wallet' ? 'pembayaran e-wallet' : 'transfer') . ' terlebih dahulu.']);
    $proofPath = save_data_url_image($proofData, 'payments');
    if (!$proofPath || !is_file(__DIR__ . '/' . $proofPath)) json_out(['ok' => false, 'error' => 'Bukti pembayaran gagal tersimpan. Pesanan tidak dibuat, silakan unggah ulang bukti.']);
}
// Ongkos dibayar di muka langsung ke rekening kurir yang terpilih; kurir itulah yang memeriksa bukti (bukan admin).
$payStatus = $needsProof ? 'Menunggu Verifikasi' : 'Bayar di Tempat';
$payTotal = $fee; // yang dibayar di muka = ongkos penjemputan saja

try {
    mysqli_begin_transaction($conn);

    $code = '';
    for ($i = 0; $i < 5; $i++) {
        $code = 'RCH' . substr((string)round(microtime(true) * 1000), -8) . random_int(0, 9);
        if (!db_one($conn, "SELECT id FROM orders WHERE order_code = ?", 's', [$code])) break;
    }

    $r = db_exec($conn,
        "INSERT INTO orders (order_code, user_id, address, district, latitude, longitude, distance_km, pickup_date, pickup_time, notes,
                             estimated_weight, estimated_value, payment_method, payment_status, payment_proof, payment_total)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'sissdddsssdisssi', [$code, $user['id'], $address, $district, $lat, $lng, $distKm, $date, $time, $notes,
                             $weight, $value, $method, $payStatus, $proofPath, $payTotal]);
    $orderId = $r['id'];
    refresh_order_fee($conn, $orderId); // kendaraan + biaya penjemputan + pendapatan kurir (estimasi)

    if ($lines) {
        foreach ($lines as $ln) {
            db_exec($conn, "INSERT INTO order_items (order_id, waste_type_id, est_weight, price_per_kg, subtotal) VALUES (?, ?, ?, ?, ?)",
                'iidii', [$orderId, $ln['id'], $ln['kg'], $ln['price'], $ln['subtotal']]);
        }
    } else { // klien lama tanpa rincian: simpan jenis saja
        foreach (array_unique($types) as $name) {
            $name = trim((string)$name);
            if ($name === '') continue;
            $wt = db_one($conn, "SELECT id FROM waste_types WHERE name = ?", 's', [$name]);
            if (!$wt) json_out(['ok' => false, 'error' => "Jenis sampah \"$name\" tidak dikenal."]);
            db_exec($conn, "INSERT INTO order_items (order_id, waste_type_id) VALUES (?, ?)", 'ii', [$orderId, $wt['id']]);
        }
    }

    db_exec($conn, "INSERT INTO order_status_logs (order_id, status, changed_by) VALUES (?, 'Menunggu Konfirmasi', ?)",
        'ii', [$orderId, $user['id']]);
    db_exec($conn, "UPDATE orders SET courier_id = ? WHERE id = ?", 'ii', [$courierId, $orderId]);
    set_status($conn, $orderId, 'Ditugaskan', $user['id']); // langsung ke kurir terpilih, tanpa konfirmasi admin

    mysqli_commit($conn);
} catch (Throwable $e) {
    mysqli_rollback($conn);
    if ($proofPath) @unlink(__DIR__ . '/' . $proofPath);
    error_log('pesan_proses: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Gagal menyimpan pesanan.'], 500);
}

// Pesanan sudah tersimpan dan langsung ditugaskan ke kurir pilihan sistem.
try { notify_courier_assigned($conn, db_one($conn, "SELECT * FROM orders WHERE id = ?", 'i', [(int)$orderId]), $courierId); } catch (Throwable $e) { error_log('pesan_proses notify: ' . $e->getMessage()); }
$cour = db_one($conn, "SELECT u.name FROM couriers c JOIN users u ON u.id = c.user_id WHERE c.id = ?", 'i', [$courierId]);
notify($conn, null, 'admin', 'Pesanan baru, kurir dipilih otomatis',
    "Pesanan $code dari " . $user['name'] . " ditugaskan otomatis ke " . ($cour['name'] ?? 'kurir') . ". Ongkos " . rupiah_text($payTotal) . ($needsProof ? " dibayar langsung ke kurir via $method dan diperiksa oleh kurir tersebut." : " dibayar tunai langsung ke kurir saat penjemputan.") . " Jadwal $date $time.", 'Sistem');
json_out(['ok' => true, 'code' => $code, 'paymentStatus' => $payStatus, 'total' => $payTotal, 'courier' => $cour['name'] ?? '']);
