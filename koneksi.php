<?php
$conn = mysqli_connect("sql312.infinityfree.com", "if0_43611865", "JFbzUPhDNl", "if0_43611865_recyclehub");
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}
mysqli_set_charset($conn, "utf8mb4");
?>