<?php
session_start();
include '../config/database.php';

if (!isset($_SESSION['user_id']) ||
    $_SESSION['role'] != 'dokter') {

    header("Location: ../login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$nama = $_SESSION['nama'];

// Mengambil data dokter yang sedang login
$queryDokter = mysqli_query($koneksi, "
    SELECT dokter.*, poli.nama_poli
    FROM dokter
    LEFT JOIN poli
        ON dokter.poli_id = poli.id
    WHERE dokter.user_id = $user_id
");

$dokter = mysqli_fetch_assoc($queryDokter);

$dokter_id = (int) ($dokter['id'] ?? 0);
$poli_id = (int) ($dokter['poli_id'] ?? 0);
$nama_poli = $dokter['nama_poli'] ?? 'Belum ditentukan';

// Menentukan dashboard berdasarkan poli
$dashboard = 'dashboard.php';

switch (strtolower(trim($nama_poli))) {
    case 'poli umum':
        $dashboard = 'dashboard_umum.php';
        break;

    case 'poli gigi':
        $dashboard = 'dashboard_gigi.php';
        break;

    case 'poli anak':
        $dashboard = 'dashboard_anak.php';
        break;

    case 'poli mata':
        $dashboard = 'dashboard_mata.php';
        break;

    case 'poli penyakit dalam':
        $dashboard = 'dashboard_penyakit_dalam.php';
        break;
}

// Pencarian pasien
$cari = trim($_GET['cari'] ?? '');
$keyword = mysqli_real_escape_string($koneksi, $cari);

// Mengambil pasien sesuai dokter dan poli
$query = mysqli_query($koneksi, "
    SELECT
        pendaftaran.*,
        pasien.nama_pasien
    FROM pendaftaran
    JOIN pasien
        ON pendaftaran.pasien_id = pasien.id
    WHERE pendaftaran.dokter_id = $dokter_id
    AND pendaftaran.poli_id = $poli_id
    AND pasien.nama_pasien LIKE '%$keyword%'
    ORDER BY pendaftaran.id DESC
");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
    content="width=device-width, initial-scale=1.0">

    <title>Daftar Pasien - SIMRS</title>

    <link rel="stylesheet"
    href="../assets/css/dokter.css">

    <link rel="stylesheet"
    href="../assets/css/pasien-dokter.css">

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>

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

        <a href="<?= htmlspecialchars($dashboard); ?>">
            <i class="fa-solid fa-chart-pie"></i>
            Dashboard
        </a>

        <a href="pasien.php" class="active">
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

<main class="main">

    <header class="topbar">

        <div>
            <h1>Daftar Pasien</h1>
            <p>Kelola antrean dan pemeriksaan pasien</p>
        </div>

        <div class="profile">

            <div class="avatar">
                <i class="fa-solid fa-user-doctor"></i>
            </div>

            <div>
                <strong>
                    <?= htmlspecialchars($nama); ?>
                </strong>

                <small>
                    <?= htmlspecialchars($nama_poli); ?>
                </small>
            </div>

        </div>

    </header>

    <section class="patient-banner">

        <div>
            <h2>
                Manajemen Pasien
                <?= htmlspecialchars($nama_poli); ?>
            </h2>

            <p>
                Lihat daftar pasien yang terdaftar
                dan mulai pemeriksaan.
            </p>
        </div>

        <i class="fa-solid fa-user-group"></i>

    </section>

    <?php if (isset($_GET['success']) &&
              $_GET['success'] == 1): ?>

        <div class="alert-success">
            <i class="fa-solid fa-circle-check"></i>
            Pemeriksaan berhasil disimpan!
        </div>

    <?php endif; ?>

    <section class="patient-card">

        <div class="patient-header">

            <div>
                <h2>Data Pasien</h2>
                <p>
                    Daftar pasien
                    <?= htmlspecialchars($nama_poli); ?>
                </p>
            </div>

            <form method="GET" class="search-box">

                <i class="fa-solid fa-magnifying-glass"></i>

                <input type="text"
                    name="cari"
                    placeholder="Cari nama pasien..."
                    value="<?= htmlspecialchars($cari); ?>">

                <button type="submit">
                    Cari
                </button>

            </form>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>No. Antrean</th>
                        <th>Nama Pasien</th>
                        <th>Tanggal</th>
                        <th>Keluhan</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (mysqli_num_rows($query) > 0): ?>

                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($query)): ?>

                    <tr>

                        <td><?= $no++; ?></td>

                        <td>
                            <span class="queue-number">
                                <?= htmlspecialchars($row['no_antrian']); ?>
                            </span>
                        </td>

                        <td>
                            <strong>
                                <?= htmlspecialchars($row['nama_pasien']); ?>
                            </strong>
                        </td>

                        <td>
                            <?= htmlspecialchars($row['tanggal_daftar']); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($row['keluhan_awal']); ?>
                        </td>

                        <td>
                            <span class="status <?= htmlspecialchars(strtolower($row['status'])); ?>">
                                <?= htmlspecialchars($row['status']); ?>
                            </span>
                        </td>

                        <td>

                            <?php if ($row['status'] == 'Menunggu'): ?>

                                <a class="btn-periksa"
                                href="pemeriksaan.php?id=<?= (int)$row['id']; ?>">

                                    <i class="fa-solid fa-stethoscope"></i>
                                    Periksa

                                </a>

                            <?php else: ?>

                                <span class="no-action">-</span>

                            <?php endif; ?>

                        </td>

                    </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7" class="empty">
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