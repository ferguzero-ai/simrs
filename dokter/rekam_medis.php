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

// Mengambil data dokter dan poli
$queryDokter = mysqli_query($koneksi, "
    SELECT dokter.*, poli.nama_poli
    FROM dokter
    JOIN poli ON dokter.poli_id = poli.id
    WHERE dokter.user_id = $user_id
");

$dokter = mysqli_fetch_assoc($queryDokter);

if (!$dokter) {
    exit("Data dokter tidak ditemukan.");
}

$dokter_id = (int) $dokter['id'];
$poli_id = (int) $dokter['poli_id'];
$nama_poli = $dokter['nama_poli'];

// Menentukan dashboard sesuai poli
$dashboard = 'dashboard.php';

switch (strtolower(trim($nama_poli))) {
    case 'poli umum':
    case 'umum':
        $dashboard = 'dashboard_umum.php';
        break;

    case 'poli gigi':
    case 'gigi':
        $dashboard = 'dashboard_gigi.php';
        break;

    case 'poli anak':
    case 'anak':
        $dashboard = 'dashboard_anak.php';
        break;

    case 'poli mata':
    case 'mata':
        $dashboard = 'dashboard_mata.php';
        break;

    case 'poli penyakit dalam':
    case 'penyakit dalam':
        $dashboard = 'dashboard_penyakit_dalam.php';
        break;
}

// Token keamanan form
if (empty($_SESSION['token_medis'])) {
    $_SESSION['token_medis'] = bin2hex(random_bytes(32));
}

// Proses menyelesaikan pemeriksaan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = (int) ($_POST['id'] ?? 0);

    if (!hash_equals(
        $_SESSION['token_medis'],
        $_POST['token'] ?? ''
    )) {
        exit("Permintaan tidak valid.");
    }

    mysqli_query($koneksi, "
        UPDATE pendaftaran
        SET status = 'Selesai'
        WHERE id = $id
        AND dokter_id = $dokter_id
        AND poli_id = $poli_id
        AND status = 'Diperiksa'
        AND EXISTS (
            SELECT 1 FROM rekam_medis
            WHERE pendaftaran_id = $id
        )
    ");

    if (mysqli_affected_rows($koneksi) > 0) {
        header("Location: rekam_medis.php?success=1");
    } else {
        header("Location: rekam_medis.php?error=1");
    }

    exit();
}

// Pencarian pasien
$cari = trim($_GET['cari'] ?? '');
$keyword = mysqli_real_escape_string($koneksi, $cari);

// Mengambil rekam medis sesuai dokter dan poli
$query = mysqli_query($koneksi, "
    SELECT
        rekam_medis.*,
        pasien.nama_pasien,
        pendaftaran.no_antrian,
        pendaftaran.status,
        pendaftaran.tanggal_daftar
    FROM rekam_medis
    JOIN pendaftaran
        ON rekam_medis.pendaftaran_id = pendaftaran.id
    JOIN pasien
        ON pendaftaran.pasien_id = pasien.id
    WHERE pendaftaran.dokter_id = $dokter_id
    AND pendaftaran.poli_id = $poli_id
    AND pasien.nama_pasien LIKE '%$keyword%'
    ORDER BY rekam_medis.id DESC
");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Rekam Medis - SIMRS</title>

    <link rel="stylesheet" href="../assets/css/dokter.css">
    <link rel="stylesheet" href="../assets/css/rekam_medis.css">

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

        <a href="pasien.php">
            <i class="fa-solid fa-users"></i>
            Daftar Pasien
        </a>

        <a href="rekam_medis.php" class="active">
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
            <h1>Rekam Medis</h1>
            <p>Riwayat pemeriksaan pasien</p>
        </div>

        <div class="profile">

            <div class="avatar">
                <i class="fa-solid fa-user-doctor"></i>
            </div>

            <div>
                <strong><?= htmlspecialchars($nama); ?></strong>
                <small><?= htmlspecialchars($nama_poli); ?></small>
            </div>

        </div>

    </header>

    <section class="medical-banner">

        <div>
            <h2>Manajemen Rekam Medis</h2>

            <p>
                Kelola dan lihat hasil pemeriksaan pasien
                pada <?= htmlspecialchars($nama_poli); ?>.
            </p>
        </div>

        <i class="fa-solid fa-file-medical"></i>

    </section>

    <?php if (isset($_GET['success'])): ?>

        <div class="medical-alert">
            Pemeriksaan berhasil diselesaikan.
        </div>

    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>

        <div class="medical-alert">
            Pemeriksaan gagal diproses.
        </div>

    <?php endif; ?>

    <section class="medical-card">

        <div class="medical-header">

            <div>
                <h2>Riwayat Rekam Medis</h2>

                <p>
                    Data pemeriksaan
                    <?= htmlspecialchars($nama_poli); ?>
                </p>
            </div>

            <form method="GET" class="medical-search">

                <input type="text"
                       name="cari"
                       placeholder="Cari nama pasien..."
                       value="<?= htmlspecialchars($cari); ?>">

                <button type="submit">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </button>

            </form>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Nama Pasien</th>
                        <th>Tanggal Periksa</th>
                        <th>Diagnosis</th>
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
                            <strong>
                                <?= htmlspecialchars($row['nama_pasien']); ?>
                            </strong>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $row['tanggal_periksa']
                                ?? $row['tanggal_daftar']
                            ); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($row['diagnosis'] ?? '-'); ?>
                        </td>

                        <td>
                            <span class="status <?= strtolower($row['status']); ?>">
                                <?= htmlspecialchars($row['status']); ?>
                            </span>
                        </td>

                        <td>

                            <details class="medical-detail">

                                <summary>
                                    <i class="fa-solid fa-eye"></i>
                                    Detail
                                </summary>

                                <div class="detail-content">

                                    <p>
                                        <b>Keluhan:</b><br>
                                        <?= nl2br(htmlspecialchars(
                                            $row['keluhan'] ?? '-'
                                        )); ?>
                                    </p>

                                    <p>
                                        <b>Hasil Pemeriksaan:</b><br>
                                        <?= nl2br(htmlspecialchars(
                                            $row['hasil_pemeriksaan'] ?? '-'
                                        )); ?>
                                    </p>

                                    <p>
                                        <b>Diagnosis:</b><br>
                                        <?= nl2br(htmlspecialchars(
                                            $row['diagnosis'] ?? '-'
                                        )); ?>
                                    </p>

                                    <p>
                                        <b>Tindakan:</b><br>
                                        <?= nl2br(htmlspecialchars(
                                            $row['tindakan'] ?? '-'
                                        )); ?>
                                    </p>

                                    <p>
                                        <b>Catatan Dokter:</b><br>
                                        <?= nl2br(htmlspecialchars(
                                            $row['catatan_dokter'] ?? '-'
                                        )); ?>
                                    </p>

                                </div>

                            </details>

                            <?php if ($row['status'] === 'Diperiksa'): ?>

                                <form method="POST"
                                      class="finish-form"
                                      onsubmit="return confirm('Selesaikan pemeriksaan pasien ini?');">

                                    <input type="hidden"
                                           name="id"
                                           value="<?= (int) $row['pendaftaran_id']; ?>">

                                    <input type="hidden"
                                           name="token"
                                           value="<?= htmlspecialchars($_SESSION['token_medis']); ?>">

                                    <button type="submit"
                                            class="btn-finish">

                                        <i class="fa-solid fa-check"></i>
                                        Selesai

                                    </button>

                                </form>

                            <?php endif; ?>

                        </td>

                    </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            Belum ada rekam medis.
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