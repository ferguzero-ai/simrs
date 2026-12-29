<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once '../config/database.php';

$error = '';
$sukses = '';

$nama = '';
$nik = '';
$jk = '';
$email = '';

/* ==========================
   FUNGSI ESCAPE HTML
========================== */

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* ==========================
   PROSES REGISTRASI
========================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nama = trim($_POST['nama'] ?? '');
    $nik = trim($_POST['nik'] ?? '');
    $jk = $_POST['jenis_kelamin'] ?? '';
    $email = trim($_POST['email'] ?? '');

    $password = $_POST['password'] ?? '';
    $konfirmasi = $_POST['konfirmasi'] ?? '';

    /* ==========================
       VALIDASI DATA
    ========================== */

    if (
        $nama === '' ||
        $nik === '' ||
        $jk === '' ||
        $email === '' ||
        $password === '' ||
        $konfirmasi === ''
    ) {

        $error = 'Semua data wajib diisi.';

    } elseif (!preg_match('/^[0-9]{16}$/', $nik)) {

        $error = 'NIK harus terdiri dari 16 digit angka.';

    } elseif (!in_array($jk, ['L', 'P'], true)) {

        $error = 'Jenis kelamin tidak valid.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = 'Format email tidak valid.';

    } elseif (strlen($password) < 8) {

        $error = 'Password minimal 8 karakter.';

    } elseif ($password !== $konfirmasi) {

        $error = 'Konfirmasi password tidak sesuai.';

    } else {

        $transaksi_aktif = false;

        try {

            /* ==========================
               CEK EMAIL
            ========================== */

            $stmt = mysqli_prepare(
                $koneksi,
                "SELECT id FROM users
                 WHERE email = ?
                 LIMIT 1"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "s",
                $email
            );

            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);

            $email_ada = mysqli_stmt_num_rows($stmt) > 0;

            mysqli_stmt_close($stmt);

            /* ==========================
               CEK NIK
            ========================== */

            $stmt = mysqli_prepare(
                $koneksi,
                "SELECT id FROM pasien
                 WHERE nik = ?
                 LIMIT 1"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "s",
                $nik
            );

            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);

            $nik_ada = mysqli_stmt_num_rows($stmt) > 0;

            mysqli_stmt_close($stmt);

            /* ==========================
               VALIDASI DUPLIKAT
            ========================== */

            if ($email_ada) {

                $error = 'Email sudah terdaftar.';

            } elseif ($nik_ada) {

                $error = 'NIK sudah terdaftar.';

            } else {

                /* ==========================
                   GENERATE PASSWORD
                ========================== */

                $hash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                /* ==========================
                   GENERATE USERNAME
                ========================== */

                $username = 'psn_' .
                    bin2hex(random_bytes(8));

                /* ==========================
                   GENERATE NO REKAM MEDIS
                ========================== */

                $no_rekam_medis = 'RM' .
                    strtoupper(bin2hex(random_bytes(9)));

                $role = 'pasien';
                $status = 'aktif';

                /* ==========================
                   MULAI TRANSAKSI
                ========================== */

                mysqli_begin_transaction($koneksi);

                $transaksi_aktif = true;

                /* ==========================
                   SIMPAN AKUN USERS
                ========================== */

                $stmt = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO users
                    (
                        nama,
                        username,
                        password,
                        email,
                        role,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "ssssss",
                    $nama,
                    $username,
                    $hash,
                    $email,
                    $role,
                    $status
                );

                mysqli_stmt_execute($stmt);

                $user_id = mysqli_insert_id($koneksi);

                mysqli_stmt_close($stmt);

                /* ==========================
                   SIMPAN DATA PASIEN
                ========================== */

                $stmt = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO pasien
                    (
                        user_id,
                        nik,
                        no_rekam_medis,
                        nama_pasien,
                        jenis_kelamin
                    )
                    VALUES (?, ?, ?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "issss",
                    $user_id,
                    $nik,
                    $no_rekam_medis,
                    $nama,
                    $jk
                );

                mysqli_stmt_execute($stmt);

                mysqli_stmt_close($stmt);

                /* ==========================
                   COMMIT TRANSAKSI
                ========================== */

                mysqli_commit($koneksi);

                $transaksi_aktif = false;

                $sukses = 'Registrasi berhasil! Silakan login.';

                /* ==========================
                   RESET FORM
                ========================== */

                $nama = '';
                $nik = '';
                $jk = '';
                $email = '';
            }

        } catch (Throwable $e) {

            if ($transaksi_aktif) {
                mysqli_rollback($koneksi);
            }

            error_log($e->getMessage());

            $error = 'Registrasi gagal. Silakan coba kembali.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Registrasi Pasien - SIMRS</title>

    <link rel="stylesheet"
          href="../assets/css/register_pasien.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

</head>

<body>

<div class="register-container">

    <div class="register-card">

        <!-- HEADER -->

        <div class="register-header">

            <div class="register-icon">
                <i class="fa-solid fa-user-plus"></i>
            </div>

            <h1>Registrasi Pasien</h1>

            <p>
                Buat akun untuk mendaftar berobat secara online.
            </p>

        </div>

        <!-- NOTIFIKASI ERROR -->

        <?php if ($error !== ''): ?>

            <div class="alert-error">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <!-- NOTIFIKASI BERHASIL -->

        <?php if ($sukses !== ''): ?>

            <div class="alert-success">
                <?= e($sukses) ?>
            </div>

        <?php endif; ?>

        <!-- FORM REGISTRASI -->

        <form method="POST">

            <!-- NAMA -->

            <div class="form-group">

                <label for="nama">Nama Lengkap</label>

                <input type="text"
                       id="nama"
                       name="nama"
                       maxlength="100"
                       value="<?= e($nama) ?>"
                       placeholder="Masukkan nama lengkap"
                       required>

            </div>

            <!-- NIK -->

            <div class="form-group">

                <label for="nik">NIK</label>

                <input type="text"
                       id="nik"
                       name="nik"
                       maxlength="16"
                       pattern="[0-9]{16}"
                       inputmode="numeric"
                       value="<?= e($nik) ?>"
                       placeholder="Masukkan 16 digit NIK"
                       required>

            </div>

            <!-- JENIS KELAMIN -->

            <div class="form-group">

                <label for="jenis_kelamin">
                    Jenis Kelamin
                </label>

                <select id="jenis_kelamin"
                        name="jenis_kelamin"
                        required>

                    <option value="">
                        Pilih jenis kelamin
                    </option>

                    <option value="L"
                        <?= $jk === 'L' ? 'selected' : '' ?>>
                        Laki-laki
                    </option>

                    <option value="P"
                        <?= $jk === 'P' ? 'selected' : '' ?>>
                        Perempuan
                    </option>

                </select>

            </div>

            <!-- EMAIL -->

            <div class="form-group">

                <label for="email">Email</label>

                <input type="email"
                       id="email"
                       name="email"
                       maxlength="100"
                       value="<?= e($email) ?>"
                       placeholder="Masukkan email"
                       required>

            </div>

            <!-- PASSWORD -->

            <div class="form-group">

                <label for="password">Password</label>

                <input type="password"
                       id="password"
                       name="password"
                       minlength="8"
                       autocomplete="new-password"
                       placeholder="Minimal 8 karakter"
                       required>

            </div>

            <!-- KONFIRMASI PASSWORD -->

            <div class="form-group">

                <label for="konfirmasi">
                    Konfirmasi Password
                </label>

                <input type="password"
                       id="konfirmasi"
                       name="konfirmasi"
                       minlength="8"
                       autocomplete="new-password"
                       placeholder="Ulangi password"
                       required>

            </div>

            <!-- TOMBOL DAFTAR -->

            <button type="submit" class="btn-register">

                <i class="fa-solid fa-user-plus"></i>

                Daftar Akun

            </button>

        </form>

        <!-- LOGIN -->

        <div class="login-link">

            Sudah punya akun?

            <a href="login_pasien.php">
                Login di sini
            </a>

        </div>

        <!-- KEMBALI -->

        <div class="back-link">

            <a href="../index.php">

                <i class="fa-solid fa-arrow-left"></i>

                Kembali ke Beranda

            </a>

        </div>

    </div>

</div>

</body>
</html>