<?php
session_start();
require_once 'koneksi.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($email) || empty($password)) {
        echo "<script>alert('Email dan password tidak boleh kosong!'); window.location='re_user.php?page=login';</script>";
        exit();
    }

    $stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE email = ?");

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        if ($user) {

            if (password_verify($password, $user['pass']) || $password === $user['pass']) {

                if (($user['status'] ?? 'Aktif') !== 'Aktif') {
                    echo "<script>alert('Akun kamu dinonaktifkan. Hubungi admin.'); window.location='re_user.php?page=login';</script>";
                    exit();
                }

                if ($user['role'] === 'kurir') {
                    $cs = mysqli_prepare($conn, "SELECT status FROM couriers WHERE user_id = ?");
                    mysqli_stmt_bind_param($cs, "i", $user['id']);
                    mysqli_stmt_execute($cs);
                    $crow = mysqli_fetch_assoc(mysqli_stmt_get_result($cs));
                    if ($crow && $crow['status'] !== 'Aktif') {
                        echo "<script>alert('Akun kurir kamu dinonaktifkan. Hubungi admin.'); window.location='re_user.php?page=login';</script>";
                        exit();
                    }
                }

                session_regenerate_id(true);
                $_SESSION['email'] = $user['email'];
                $_SESSION['name'] = $user['name'];
                $_SESSION['role'] = $user['role'];

                if ($user['role'] == 'admin') {
                    header("Location: re_admin.php");
                } elseif ($user['role'] == 'kurir') {
                    header("Location: re_kurir.php");
                } elseif ($user['role'] == 'user') {
                    header("Location: re_user.php");
                }

                exit();

            } else {
                echo "<script>alert('Password salah!'); window.location='re_user.php?page=login';</script>";
            }

        } else {
            echo "<script>alert('Email tidak ditemukan!'); window.location='re_user.php?page=login';</script>";
        }

        mysqli_stmt_close($stmt);

    } else {
        echo "Gagal memproses query database.";
    }
}

mysqli_close($conn);
?>