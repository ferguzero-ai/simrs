<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

include '../config/database.php';

if (!isset($_SESSION['user_id']) ||
    $_SESSION['role'] != 'pasien') {

    header("Location: login_pasien.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$nama = $_SESSION['nama'];

// Mengambil data pasien
$stmt = mysqli_prepare($koneksi, "
    SELECT id FROM pasien WHERE user_id = ?
");

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$pasien = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt)
);

mysqli_stmt_close($stmt);

if (!$pasien) {
    exit("Data pasien tidak ditemukan.");
}

$pasien_id = (int) $pasien['id'];

// Mengambil histori berobat
$stmt = mysqli_prepare($koneksi, "
    SELECT
        p.tanggal_daftar,
        p.jam_periksa,
        p.no_antrian,
        p.status,
        poli.nama_poli,
        dokter.nama_dokter
    FROM pendaftaran p
    JOIN poli ON p.poli_id = poli.id
    JOIN dokter ON p.dokter_id = dokter.id
    WHERE p.pasien_id = ?
    AND p.status = 'Selesai'
    ORDER BY p.tanggal_daftar DESC, p.id DESC
");

mysqli_stmt_bind_param($stmt, "i", $pasien_id);
mysqli_stmt_execute($stmt);

$riwayat = mysqli_stmt_get_result($stmt);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Histori Berobat - SIMRS</title>

    <link rel="stylesheet"
          href="../assets/css/riwayat_pasien.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>

<div class="rp-container">

    <header class="rp-header">

        <div>
            <h1>Histori Berobat</h1>
            <p>Riwayat kunjungan pemeriksaan Anda.</p>
        </div>

        <a href="dashboard.php" class="rp-back">
            <i class="fa-solid fa-arrow-left"></i>
            Dashboard
        </a>

    </header>

    <section class="rp-card">

        <h2>
            <i class="fa-solid fa-clock-rotate-left"></i>
            Riwayat Pemeriksaan
        </h2>

        <div class="rp-table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Jam</th>
                        <th>No. Antrean</th>
                        <th>Poli</th>
                        <th>Dokter</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (mysqli_num_rows($riwayat) > 0): ?>

                    <?php while ($r = mysqli_fetch_assoc($riwayat)): ?>

                    <tr>

                        <td>
                            <?= date('d-m-Y',
                                strtotime($r['tanggal_daftar'])) ?>
                        </td>

                        <td>
                            <?= $r['jam_periksa']
                                ? htmlspecialchars(substr(
                                    $r['jam_periksa'], 0, 5
                                  )) . ' WIB'
                                : '-' ?>
                        </td>

                        <td>
                            <?= str_pad(
                                $r['no_antrian'], 3, '0',
                                STR_PAD_LEFT
                            ) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($r['nama_poli']) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($r['nama_dokter']) ?>
                        </td>

                        <td>
                            <span class="rp-status">
                                <?= htmlspecialchars($r['status']) ?>
                            </span>
                        </td>

                    </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="rp-empty">

                            <i class="fa-solid fa-folder-open"></i>

                            <p>Belum ada histori berobat.</p>

                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>

</body>
</html>