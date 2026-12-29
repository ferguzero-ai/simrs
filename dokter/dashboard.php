<?php
session_start();
include '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'dokter') {
    header("Location: ../login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$nama = $_SESSION['nama'];

// Mengambil data dokter dan poli
$dokter = mysqli_fetch_assoc(mysqli_query($koneksi, "
    SELECT dokter.*, poli.nama_poli
    FROM dokter
    LEFT JOIN poli ON dokter.poli_id = poli.id
    WHERE dokter.user_id = $user_id
"));

if (!$dokter) {
    die("Data dokter tidak ditemukan.");
}

$dokter_id = (int) $dokter['id'];
$nama_poli = $dokter['nama_poli'] ?? 'Poli';

// Menentukan halaman dashboard berdasarkan poli
$dashboard_poli = [
    'Poli Umum' => 'dashboard_umum.php',
    'Poli Gigi' => 'dashboard_gigi.php',
    'Poli Anak' => 'dashboard_anak.php',
    'Poli Mata' => 'dashboard_mata.php',
    'Poli Penyakit Dalam' => 'dashboard_penyakit_dalam.php'
];

$halaman_dashboard = $dashboard_poli[$nama_poli] ?? 'dashboard.php';

// Menghitung jumlah pasien
function hitungPasien($koneksi, $dokter_id, $status) {

    $query = mysqli_query($koneksi, "
        SELECT COUNT(*) AS total
        FROM pendaftaran
        WHERE dokter_id = $dokter_id
        AND status = '$status'
    ");

    return mysqli_fetch_assoc($query)['total'];
}

$menunggu = hitungPasien($koneksi, $dokter_id, 'Menunggu');
$diperiksa = hitungPasien($koneksi, $dokter_id, 'Diperiksa');
$selesai = hitungPasien($koneksi, $dokter_id, 'Selesai');

$total = $menunggu + $diperiksa + $selesai;

// Mengambil data pasien sesuai dokter
$pasien = mysqli_query($koneksi, "
    SELECT pendaftaran.*, pasien.nama_pasien
    FROM pendaftaran
    JOIN pasien ON pendaftaran.pasien_id = pasien.id
    WHERE pendaftaran.dokter_id = $dokter_id
    ORDER BY pendaftaran.id DESC
    LIMIT 10
");
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Dashboard <?= htmlspecialchars($nama_poli); ?> - SIMRS
    </title>

    <link rel="stylesheet" href="../assets/css/dokter.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>

<!-- SIDEBAR -->
<aside class="sidebar">

    <div class="brand">

        <div class="brand-icon">
            <i class="fa-solid fa-hospital"></i>
        </div>

        <div>
            <h2>SIMRS</h2>
            <small>Medical System</small>
        </div>

    </div>

    <div class="menu-label">MENU UTAMA</div>

    <nav class="menu">

        <a href="<?= htmlspecialchars($halaman_dashboard); ?>"
           class="active">

            <i class="fa-solid fa-chart-pie"></i>
            Dashboard

        </a>

        <a href="pasien.php">
            <i class="fa-solid fa-users"></i>
            Daftar Pasien
        </a>

        <a href="rekam_medis.php">
            <i class="fa-solid fa-file-medical"></i>
            Rekam Medis
        </a>

    </nav>

    <div class="sidebar-bottom">

        <a href="../logout.php">
            <i class="fa-solid fa-right-from-bracket"></i>
            Logout
        </a>

    </div>

</aside>

<!-- KONTEN UTAMA -->
<main class="main">

    <!-- TOPBAR -->
    <header class="topbar">

        <div>
            <h1>Dashboard <?= htmlspecialchars($nama_poli); ?></h1>
            <p>Sistem Informasi Manajemen Rumah Sakit</p>
        </div>

        <div class="profile">

            <div class="avatar">
                <i class="fa-solid fa-user-doctor"></i>
            </div>

            <div>
                <strong><?= htmlspecialchars($nama); ?></strong>
                <small>Dokter - <?= htmlspecialchars($nama_poli); ?></small>
            </div>

        </div>

    </header>

    <!-- WELCOME -->
    <section class="welcome">

        <div>

            <h2>
                Selamat Datang, <?= htmlspecialchars($nama); ?>!
            </h2>

            <p>
                Kelola pemeriksaan dan pantau data pasien
                pada <?= htmlspecialchars($nama_poli); ?>.
            </p>

            <span class="poli">
                <i class="fa-solid fa-house-medical"></i>
                <?= htmlspecialchars($nama_poli); ?>
            </span>

        </div>

        <i class="fa-solid fa-user-doctor welcome-icon"></i>

    </section>

    <!-- STATISTIK PASIEN -->
    <section class="stats">

        <div class="stat-card">

            <div class="stat-icon blue">
                <i class="fa-solid fa-users"></i>
            </div>

            <div>
                <p>Total Pasien</p>
                <h2><?= $total; ?></h2>
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-icon orange">
                <i class="fa-solid fa-clock"></i>
            </div>

            <div>
                <p>Menunggu</p>
                <h2><?= $menunggu; ?></h2>
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-icon purple">
                <i class="fa-solid fa-stethoscope"></i>
            </div>

            <div>
                <p>Diperiksa</p>
                <h2><?= $diperiksa; ?></h2>
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-icon green">
                <i class="fa-solid fa-circle-check"></i>
            </div>

            <div>
                <p>Selesai</p>
                <h2><?= $selesai; ?></h2>
            </div>

        </div>

    </section>

    <!-- TABEL PASIEN -->
    <section class="table-card">

        <div class="table-header">

            <div>
                <h2>Daftar Pasien</h2>

                <p>
                    <?= mysqli_num_rows($pasien); ?>
                    pendaftaran pasien terbaru
                    <?= htmlspecialchars($nama_poli); ?>
                </p>

            </div>

            <i class="fa-solid fa-clipboard-list"></i>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Nama Pasien</th>
                        <th>Tanggal</th>
                        <th>No. Antrian</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (mysqli_num_rows($pasien) > 0): ?>

                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($pasien)): ?>

                    <tr>

                        <td><?= $no++; ?></td>

                        <td>
                            <?= htmlspecialchars($row['nama_pasien']); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($row['tanggal_daftar']); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($row['no_antrian']); ?>
                        </td>

                        <td>

                            <span class="status <?= htmlspecialchars(strtolower($row['status'])); ?>">

                                <?= htmlspecialchars($row['status']); ?>

                            </span>

                        </td>

                    </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="empty">
                            Belum ada data pasien.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

</body>
</html>