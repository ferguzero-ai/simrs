<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

include '../config/database.php';

if (!isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') != 'pasien') {

    header("Location: ../login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];

$query = mysqli_query($koneksi, "
    SELECT pasien.*, users.email
    FROM pasien
    JOIN users ON pasien.user_id = users.id
    WHERE users.id = $user_id
    LIMIT 1
");

$profil = mysqli_fetch_assoc($query);

function tampil($data) {
    return htmlspecialchars(
        (string) ($data ?? '-'),
        ENT_QUOTES,
        'UTF-8'
    );
}

$jk = '-';

if (($profil['jenis_kelamin'] ?? '') == 'L') {
    $jk = 'Laki-laki';
} elseif (($profil['jenis_kelamin'] ?? '') == 'P') {
    $jk = 'Perempuan';
}

$nama = $profil['nama_pasien'] ?? 'Pasien';

$inisial = strtoupper(substr($nama, 0, 1));
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Profil Pasien - SIMRS</title>

    <link rel="stylesheet"
          href="../assets/css/profil-pasien.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>

<div class="dp-layout">

    <!-- SIDEBAR -->

    <aside class="dp-sidebar">

        <div class="dp-brand">

            <i class="fa-solid fa-hospital"></i>

            SIMRS<br>
            Portal Pasien

        </div>

        <nav class="dp-menu">

            <a href="dashboard.php">
                <i class="fa-solid fa-house"></i>
                Dashboard
            </a>

            <a href="pendaftaran.php">
                <i class="fa-solid fa-calendar-plus"></i>
                Daftar Berobat
            </a>

            <a href="antrean.php">
                <i class="fa-solid fa-ticket"></i>
                Antrean Saya
            </a>

            <a href="riwayat.php">
                <i class="fa-solid fa-clock-rotate-left"></i>
                Riwayat Berobat
            </a>

            <a href="profil.php" class="active">
                <i class="fa-solid fa-user"></i>
                Profil Pasien
            </a>

        </nav>

        <a href="../logout.php" class="dp-logout">
            <i class="fa-solid fa-right-from-bracket"></i>
            Logout
        </a>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="dp-main">

        <div class="dp-header">

            <h1>Profil Pasien</h1>

            <div class="dp-user">
                <i class="fa-solid fa-circle-user"></i>
                <?= tampil($nama); ?>
            </div>

        </div>

        <p class="subtitle">
            Informasi data diri pasien
        </p>

        <?php if ($profil) : ?>

        <!-- BANNER PROFIL -->

        <div class="profile-header">

            <div class="avatar">
                <?= tampil($inisial); ?>
            </div>

            <div class="profile-identity">

                <h2>
                    <?= tampil($profil['nama_pasien']); ?>
                </h2>

                <p>
                    <i class="fa-solid fa-id-card"></i>
                    No. Rekam Medis:
                    <?= tampil($profil['no_rekam_medis']); ?>
                </p>

            </div>

        </div>

        <!-- DATA PRIBADI -->

        <div class="profile-card">

            <h3>
                <i class="fa-solid fa-address-card"></i>
                Data Pribadi
            </h3>

            <div class="data-grid">

                <div class="data-item">
                    <span>Nama Lengkap</span>
                    <strong>
                        <?= tampil($profil['nama_pasien']); ?>
                    </strong>
                </div>

                <div class="data-item">
                    <span>NIK</span>
                    <strong>
                        <?= tampil($profil['nik']); ?>
                    </strong>
                </div>

                <div class="data-item">
                    <span>Email</span>
                    <strong>
                        <?= tampil($profil['email']); ?>
                    </strong>
                </div>

                <div class="data-item">
                    <span>Jenis Kelamin</span>
                    <strong>
                        <?= tampil($jk); ?>
                    </strong>
                </div>

                <div class="data-item">
                    <span>Tempat Lahir</span>
                    <strong>
                        <?= tampil($profil['tempat_lahir']); ?>
                    </strong>
                </div>

                <div class="data-item">
                    <span>Tanggal Lahir</span>
                    <strong>
                        <?= !empty($profil['tanggal_lahir'])
                            ? date('d-m-Y', strtotime($profil['tanggal_lahir']))
                            : '-'; ?>
                    </strong>
                </div>

                <div class="data-item">
                    <span>Nomor HP</span>
                    <strong>
                        <?= tampil($profil['no_telepon']); ?>
                    </strong>
                </div>

                <div class="data-item">
                    <span>Golongan Darah</span>
                    <strong>
                        <?= tampil($profil['golongan_darah']); ?>
                    </strong>
                </div>

                <div class="data-item full">
                    <span>Alamat</span>
                    <strong>
                        <?= tampil($profil['alamat']); ?>
                    </strong>
                </div>

            </div>

        </div>

        <?php else : ?>

        <div class="profile-card">
            Data profil pasien belum tersedia.
        </div>

        <?php endif; ?>

    </main>

</div>

</body>
</html>