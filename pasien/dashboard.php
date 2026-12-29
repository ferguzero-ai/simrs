<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

include '../config/database.php';

if (!isset($_SESSION['user_id']) ||
    $_SESSION['role'] != 'pasien') {

    header("Location: login_pasien.php");
    exit();
}

$nama = $_SESSION['nama'] ?? 'Pasien';
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Dashboard Pasien - SIMRS</title>

    <link rel="stylesheet" href="../assets/css/dashboard_pasien.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>

<div class="dp-layout">

    <!-- SIDEBAR -->
    <aside class="dp-sidebar">

        <div class="dp-brand">
            <i class="fa-solid fa-hospital"></i>

            <div>
                <h2>SIMRS</h2>
                <small>Portal Pasien</small>
            </div>
        </div>

        <nav class="dp-menu">

            <a href="dashboard.php" class="active">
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

            <a href="profil.php">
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

        <header class="dp-header">

            <h2>Dashboard Pasien</h2>

            <div class="dp-user">
                <i class="fa-solid fa-circle-user"></i>

                <?= htmlspecialchars($nama) ?>
            </div>

        </header>

        <!-- WELCOME -->
        <section class="dp-welcome">

            <h1>
                Selamat Datang,
                <?= htmlspecialchars($nama) ?>
            </h1>

            <p>
                Kelola pendaftaran berobat dan pantau
                antrean pemeriksaan melalui portal pasien.
            </p>

            <a href="pendaftaran.php" class="dp-btn">
                <i class="fa-solid fa-calendar-plus"></i>
                Daftar Berobat
            </a>

        </section>

        <!-- INFORMASI PELAYANAN -->
        <section class="dp-info">

            <h2>Informasi Pelayanan</h2>

            <div class="dp-cards">

                <!-- ANTREAN -->
                <div class="dp-card">

                    <div class="dp-icon">
                        <i class="fa-solid fa-ticket"></i>
                    </div>

                    <h3>Antrean Saya</h3>

                    <p>
                        Lihat nomor antrean pemeriksaan.
                    </p>

                    <a href="antrean.php">
                        Lihat Antrean →
                    </a>

                </div>

                <!-- JADWAL -->
                <div class="dp-card">

                    <div class="dp-icon">
                        <i class="fa-solid fa-calendar-days"></i>
                    </div>

                    <h3>Jadwal Pemeriksaan</h3>

                    <p>
                        Lihat jadwal pemeriksaan Anda.
                    </p>

                    <a href="antrean.php">
                        Lihat Jadwal →
                    </a>

                </div>

                <!-- RIWAYAT -->
                <div class="dp-card">

                    <div class="dp-icon">
                        <i class="fa-solid fa-file-medical"></i>
                    </div>

                    <h3>Riwayat Berobat</h3>

                    <p>
                        Lihat riwayat pemeriksaan sebelumnya.
                    </p>

                    <a href="riwayat.php">
                        Lihat Riwayat →
                    </a>

                </div>

            </div>

        </section>

    </main>

</div>

</body>
</html>