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

// ===============================
// AMBIL DATA ANTREAN PASIEN
// ===============================

$stmt = mysqli_prepare($koneksi, "
    SELECT
        p.*,
        ps.nama_pasien,
        d.nama_dokter,
        po.nama_poli
    FROM pendaftaran p

    JOIN pasien ps
        ON p.pasien_id = ps.id

    JOIN dokter d
        ON p.dokter_id = d.id

    JOIN poli po
        ON p.poli_id = po.id

    WHERE ps.user_id = ?

    ORDER BY
        p.tanggal_daftar DESC,
        p.jam_periksa DESC
");

mysqli_stmt_bind_param($stmt, "i", $user_id);

mysqli_stmt_execute($stmt);

$antrean = mysqli_stmt_get_result($stmt);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Antrean Saya</title>

    <link rel="stylesheet"
      href="../assets/css/antrean_pasien.css">

</head>

<body>

<div class="container">

    <a href="dashboard.php" class="btn-back">
        ← Kembali ke Dashboard
    </a>

    <h1>Antrean Saya</h1>

    <p class="subtitle">
        Informasi antrean dan status pemeriksaan Anda.
    </p>

    <?php if (mysqli_num_rows($antrean) > 0): ?>

        <?php while ($a = mysqli_fetch_assoc($antrean)): ?>

            <div class="card-antrean">

                <div class="card-header">

                    <div>

                        <span class="label-nomor">
                            Nomor Antrean
                        </span>

                        <h2>
                            <?= str_pad(
                                $a['no_antrian'],
                                3,
                                '0',
                                STR_PAD_LEFT
                            ) ?>
                        </h2>

                    </div>

                    <span class="status">

                        <?= htmlspecialchars(
                            $a['status']
                        ) ?>

                    </span>

                </div>

                <div class="detail">

                    <div class="detail-item">

                        <span>Nama Pasien</span>

                        <strong>
                            <?= htmlspecialchars(
                                $a['nama_pasien']
                            ) ?>
                        </strong>

                    </div>

                    <div class="detail-item">

                        <span>Poli Tujuan</span>

                        <strong>
                            <?= htmlspecialchars(
                                $a['nama_poli']
                            ) ?>
                        </strong>

                    </div>

                    <div class="detail-item">

                        <span>Dokter</span>

                        <strong>
                            <?= htmlspecialchars(
                                $a['nama_dokter']
                            ) ?>
                        </strong>

                    </div>

                    <div class="detail-item">

                        <span>Tanggal Pemeriksaan</span>

                        <strong>
                            <?= date(
                                'd-m-Y',
                                strtotime($a['tanggal_daftar'])
                            ) ?>
                        </strong>

                    </div>

                    <div class="detail-item">

                        <span>Jam Pemeriksaan</span>

                        <strong>
                            <?= date(
                                'H:i',
                                strtotime($a['jam_periksa'])
                            ) ?> WIB
                        </strong>

                    </div>

                    <div class="detail-item">

                        <span>Jenis Layanan</span>

                        <strong>
                            <?= htmlspecialchars(
                                $a['jenis_layanan']
                            ) ?>
                        </strong>

                    </div>

                </div>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">

            <h3>Belum Ada Antrean</h3>

            <p>
                Anda belum melakukan pendaftaran berobat.
            </p>

            <a href="pendaftaran_pasien.php"
               class="btn-daftar">

                Daftar Berobat

            </a>

        </div>

    <?php endif; ?>

</div>

</body>
</html>

<?php
mysqli_stmt_close($stmt);
?>