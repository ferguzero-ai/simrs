<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

require_once "../config/database.php";

if (!isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'apoteker') {

    header("Location: ../index.php");
    exit();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($value) {
    return 'Rp ' . number_format(
        (float)$value, 0, ',', '.'
    );
}

function tanggalIndo($tanggal) {
    if (!$tanggal) return '-';
    return date('d-m-Y H:i', strtotime($tanggal));
}

$cari = trim($_GET['cari'] ?? '');
$penjamin = $_GET['penjamin'] ?? '';
$poli = (int)($_GET['poli'] ?? 0);
$tanggal = $_GET['tanggal'] ?? '';

$namaApoteker = $_SESSION['nama'] ?? 'Apoteker';

/* ==========================
   RINGKASAN PELAYANAN
========================== */

$ringkasan = $koneksi->query("
    SELECT
        COUNT(*) AS total,

        COALESCE(SUM(
            p.jenis_penjamin = 'BPJS'
        ), 0) AS bpjs,

        COALESCE(SUM(
            p.jenis_penjamin = 'Umum'
        ), 0) AS umum,

        COALESCE(SUM(
            DATE(r.tanggal_resep) = CURDATE()
        ), 0) AS hari_ini

    FROM resep r

    JOIN rekam_medis rm
        ON r.rekam_medis_id = rm.id

    JOIN pendaftaran p
        ON rm.pendaftaran_id = p.id

    WHERE r.status = 'Selesai'
")->fetch_assoc();

/* ==========================
   DATA POLI
========================== */

$dataPoli = $koneksi->query("
    SELECT id, nama_poli
    FROM poli
    ORDER BY nama_poli ASC
");

/* ==========================
   QUERY HISTORI
========================== */

$sql = "
    SELECT
        r.id AS resep_id,
        r.rekam_medis_id,
        r.tanggal_resep,
        r.status AS status_resep,
        r.catatan,

        p.id AS pendaftaran_id,
        p.no_antrian,
        p.jenis_penjamin,
        p.nomor_bpjs,
        p.jenis_layanan,

        ps.nama_pasien,
        ps.no_rekam_medis,

        d.nama_dokter,
        pl.nama_poli,

        pb.biaya_periksa,
        pb.biaya_obat,
        pb.biaya_administrasi,
        pb.biaya_tindakan,
        pb.total_bayar,
        pb.metode_pembayaran,
        pb.status AS status_bayar,
        pb.tanggal_bayar

    FROM resep r

    JOIN rekam_medis rm
        ON r.rekam_medis_id = rm.id

    JOIN pendaftaran p
        ON rm.pendaftaran_id = p.id

    JOIN pasien ps
        ON p.pasien_id = ps.id

    JOIN dokter d
        ON p.dokter_id = d.id

    JOIN poli pl
        ON p.poli_id = pl.id

    LEFT JOIN pembayaran pb
        ON pb.id = (
            SELECT MAX(pb2.id)
            FROM pembayaran pb2
            WHERE pb2.pendaftaran_id = p.id
        )

    WHERE r.status = 'Selesai'
";

$types = "";
$params = [];

/* ==========================
   FILTER PENCARIAN
========================== */

if ($cari !== '') {

    $sql .= " AND (
        ps.nama_pasien LIKE ?
        OR ps.no_rekam_medis LIKE ?
        OR CAST(p.no_antrian AS CHAR) LIKE ?
    )";

    $keyword = "%$cari%";

    $types .= "sss";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if (in_array($penjamin, ['BPJS', 'Umum'], true)) {

    $sql .= " AND p.jenis_penjamin = ?";

    $types .= "s";
    $params[] = $penjamin;
}

if ($poli > 0) {

    $sql .= " AND p.poli_id = ?";

    $types .= "i";
    $params[] = $poli;
}

if ($tanggal !== '') {

    $sql .= " AND DATE(r.tanggal_resep) = ?";

    $types .= "s";
    $params[] = $tanggal;
}

$sql .= " ORDER BY r.tanggal_resep DESC, r.id DESC";

$stmt = $koneksi->prepare($sql);

if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$dataHistori = $stmt->get_result();

/* ==========================
   DETAIL PELAYANAN
========================== */

$detail = null;
$detailObat = null;

if (isset($_GET['detail'])) {

    $id = (int)$_GET['detail'];

    $stmtDetail = $koneksi->prepare("
        SELECT
            r.id AS resep_id,
            r.rekam_medis_id,
            r.tanggal_resep,
            r.catatan,

            p.no_antrian,
            p.jenis_penjamin,
            p.nomor_bpjs,
            p.jenis_layanan,

            ps.nama_pasien,
            ps.no_rekam_medis,

            d.nama_dokter,
            pl.nama_poli,

            pb.biaya_periksa,
            pb.biaya_obat,
            pb.biaya_administrasi,
            pb.biaya_tindakan,
            pb.total_bayar,
            pb.metode_pembayaran,
            pb.status AS status_bayar

        FROM resep r

        JOIN rekam_medis rm
            ON r.rekam_medis_id = rm.id

        JOIN pendaftaran p
            ON rm.pendaftaran_id = p.id

        JOIN pasien ps
            ON p.pasien_id = ps.id

        JOIN dokter d
            ON p.dokter_id = d.id

        JOIN poli pl
            ON p.poli_id = pl.id

        LEFT JOIN pembayaran pb
            ON pb.id = (
                SELECT MAX(pb2.id)
                FROM pembayaran pb2
                WHERE pb2.pendaftaran_id = p.id
            )

        WHERE r.id = ?
        AND r.status = 'Selesai'
    ");

    $stmtDetail->bind_param("i", $id);
    $stmtDetail->execute();

    $detail = $stmtDetail->get_result()->fetch_assoc();

    if ($detail) {

        $rmId = (int)$detail['rekam_medis_id'];

        $stmtObat = $koneksi->prepare("
            SELECT
                o.nama_obat,
                o.satuan,
                dr.jumlah,
                dr.dosis,
                dr.aturan_pakai,
                dr.subtotal

            FROM detail_resep dr

            JOIN obat o ON dr.obat_id = o.id

            WHERE dr.rekam_medis_id = ?

            ORDER BY dr.id ASC
        ");

        $stmtObat->bind_param("i", $rmId);
        $stmtObat->execute();

        $detailObat = $stmtObat->get_result();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Histori Pelayanan | SIMRS</title>

    <link rel="stylesheet"
          href="../assets/css/histori_pelayanan.css?v=1">
</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <div class="brand">
            <div class="brand-icon">✚</div>

            <div>
                <h2>SIMRS</h2>
                <small>Portal Apoteker</small>
            </div>
        </div>

        <nav class="menu">

            <a href="dashboard.php">
                Dashboard
            </a>

            <a href="pelayanan_resep.php">
                Pelayanan Resep
            </a>

            <a href="data_obat.php">
                Data Obat
            </a>

            <a href="histori_pelayanan.php" class="active">
                Histori Pelayanan
            </a>

            <a href="profil.php">
                Profil
            </a>

        </nav>

        <a href="../logout.php" class="logout">
            Logout
        </a>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main">

        <header class="topbar">

            <div>
                <h2>Histori Pelayanan</h2>
                <p>Riwayat pelayanan obat pasien</p>
            </div>

            <div class="user">

                <div class="avatar">A</div>

                <div>
                    <strong><?= e($namaApoteker) ?></strong>
                    <small>Apoteker</small>
                </div>

            </div>

        </header>

        <section class="page-header">

            <h1>Histori Pelayanan</h1>

            <p>
                Daftar pasien yang telah menyelesaikan
                pelayanan obat.
            </p>

        </section>

        <!-- RINGKASAN -->

        <section class="stats">

            <div class="stat-card">
                <span>Total Pelayanan</span>
                <h2><?= (int)$ringkasan['total'] ?></h2>
                <small>Seluruh pelayanan selesai</small>
            </div>

            <div class="stat-card">
                <span>Pasien BPJS</span>
                <h2><?= (int)$ringkasan['bpjs'] ?></h2>
                <small>Penjamin BPJS</small>
            </div>

            <div class="stat-card">
                <span>Pasien Umum</span>
                <h2><?= (int)$ringkasan['umum'] ?></h2>
                <small>Penjamin umum</small>
            </div>

            <div class="stat-card">
                <span>Hari Ini</span>
                <h2><?= (int)$ringkasan['hari_ini'] ?></h2>
                <small>Pelayanan hari ini</small>
            </div>

        </section>

        <!-- DETAIL PELAYANAN -->

        <?php if ($detail): ?>

        <section class="panel detail-panel">

            <div class="panel-title">

                <h2>Detail Pelayanan</h2>

                <a href="histori_pelayanan.php"
                   class="btn secondary">
                    Tutup
                </a>

            </div>

            <div class="detail-grid">

                <div>
                    <small>Nama Pasien</small>
                    <strong><?= e($detail['nama_pasien']) ?></strong>
                </div>

                <div>
                    <small>No. Rekam Medis</small>
                    <strong><?= e($detail['no_rekam_medis']) ?></strong>
                </div>

                <div>
                    <small>Nomor Antrean</small>
                    <strong><?= e($detail['no_antrian']) ?></strong>
                </div>

                <div>
                    <small>Tanggal Resep</small>
                    <strong><?= e(tanggalIndo($detail['tanggal_resep'])) ?></strong>
                </div>

                <div>
                    <small>Poli</small>
                    <strong><?= e($detail['nama_poli']) ?></strong>
                </div>

                <div>
                    <small>Dokter</small>
                    <strong><?= e($detail['nama_dokter']) ?></strong>
                </div>

                <div>
                    <small>Penjamin</small>
                    <strong><?= e($detail['jenis_penjamin']) ?></strong>
                </div>

                <div>
                    <small>Jenis Layanan</small>
                    <strong><?= e($detail['jenis_layanan']) ?></strong>
                </div>

                <?php if ($detail['jenis_penjamin'] === 'BPJS'): ?>

                <div>
                    <small>Nomor BPJS</small>
                    <strong><?= e($detail['nomor_bpjs'] ?: '-') ?></strong>
                </div>

                <?php endif; ?>

                <div>
                    <small>Status Pelayanan</small>
                    <strong class="badge green">Selesai</strong>
                </div>

            </div>

            <h3 class="sub-title">Rincian Obat</h3>

            <div class="table-wrap">

                <table>

                    <thead>
                        <tr>
                            <th>Nama Obat</th>
                            <th>Jumlah</th>
                            <th>Dosis</th>
                            <th>Aturan Pakai</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($detailObat->num_rows === 0): ?>

                        <tr>
                            <td colspan="5">
                                Tidak ada rincian obat.
                            </td>
                        </tr>

                    <?php endif; ?>

                    <?php while ($obat = $detailObat->fetch_assoc()): ?>

                        <tr>

                            <td><?= e($obat['nama_obat']) ?></td>

                            <td>
                                <?= (int)$obat['jumlah'] ?>
                                <?= e($obat['satuan']) ?>
                            </td>

                            <td><?= e($obat['dosis'] ?: '-') ?></td>

                            <td><?= e($obat['aturan_pakai'] ?: '-') ?></td>

                            <td><?= rupiah($obat['subtotal']) ?></td>

                        </tr>

                    <?php endwhile; ?>

                    </tbody>

                </table>

            </div>

            <h3 class="sub-title">Informasi Biaya</h3>

            <?php if ($detail['status_bayar'] !== null): ?>

            <div class="biaya-list">

                <p>
                    Biaya dokter:
                    <strong><?= rupiah($detail['biaya_periksa']) ?></strong>
                </p>

                <p>
                    Biaya obat:
                    <strong><?= rupiah($detail['biaya_obat']) ?></strong>
                </p>

                <p>
                    Administrasi:
                    <strong><?= rupiah($detail['biaya_administrasi']) ?></strong>
                </p>

                <p>
                    Biaya tindakan:
                    <strong><?= rupiah($detail['biaya_tindakan']) ?></strong>
                </p>

                <p>
                    Total tercatat:
                    <strong><?= rupiah($detail['total_bayar']) ?></strong>
                </p>

                <?php if ($detail['jenis_penjamin'] === 'Umum'): ?>

                <p>
                    Metode pembayaran:
                    <strong>
                        <?= e($detail['metode_pembayaran'] ?: '-') ?>
                    </strong>
                </p>

                <p>
                    Status pembayaran:
                    <strong><?= e($detail['status_bayar']) ?></strong>
                </p>

                <?php else: ?>

                <p class="info">
                    Penjamin BPJS. Status klaim tidak
                    ditentukan oleh status pembayaran pasien.
                </p>

                <?php endif; ?>

            </div>

            <?php else: ?>

                <p class="info">
                    Data pembayaran belum tercatat.
                </p>

            <?php endif; ?>

            <button type="button"
                    class="btn primary print-btn"
                    onclick="window.print()">
                Cetak Bukti Pelayanan
            </button>

        </section>

        <?php endif; ?>

        <!-- DAFTAR HISTORI -->

        <section class="panel histori-panel">

            <div class="panel-title">

                <h2>Daftar Histori</h2>

                <span class="count">
                    <?= $dataHistori->num_rows ?> data
                </span>

            </div>

            <!-- FILTER -->

            <form method="GET" class="filter">

                <input type="text"
                       name="cari"
                       placeholder="Cari pasien / antrean / RM..."
                       value="<?= e($cari) ?>">

                <select name="penjamin">

                    <option value="">Semua Penjamin</option>

                    <option value="BPJS"
                        <?= $penjamin === 'BPJS' ? 'selected' : '' ?>>
                        BPJS
                    </option>

                    <option value="Umum"
                        <?= $penjamin === 'Umum' ? 'selected' : '' ?>>
                        Umum
                    </option>

                </select>

                <select name="poli">

                    <option value="">Semua Poli</option>

                    <?php while ($pl = $dataPoli->fetch_assoc()): ?>

                        <option
                            value="<?= (int)$pl['id'] ?>"
                            <?= $poli === (int)$pl['id']
                                ? 'selected' : '' ?>>

                            <?= e($pl['nama_poli']) ?>

                        </option>

                    <?php endwhile; ?>

                </select>

                <input type="date"
                       name="tanggal"
                       value="<?= e($tanggal) ?>">

                <button type="submit" class="btn primary">
                    Cari
                </button>

                <a href="histori_pelayanan.php"
                   class="btn secondary">
                    Reset
                </a>

            </form>

            <!-- TABEL -->

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>
                            <th>No</th>
                            <th>Tanggal Resep</th>
                            <th>No. Antrean</th>
                            <th>Pasien</th>
                            <th>Poli</th>
                            <th>Dokter</th>
                            <th>Penjamin</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if ($dataHistori->num_rows === 0): ?>

                        <tr>

                            <td colspan="9" class="empty">
                                Belum ada histori pelayanan.
                            </td>

                        </tr>

                    <?php endif; ?>

                    <?php
                    $no = 1;

                    while ($h = $dataHistori->fetch_assoc()):
                    ?>

                        <tr>

                            <td><?= $no++ ?></td>

                            <td>
                                <?= e(tanggalIndo($h['tanggal_resep'])) ?>
                            </td>

                            <td><?= e($h['no_antrian']) ?></td>

                            <td>

                                <strong>
                                    <?= e($h['nama_pasien']) ?>
                                </strong>

                                <small class="subtext">
                                    <?= e($h['no_rekam_medis']) ?>
                                </small>

                            </td>

                            <td><?= e($h['nama_poli']) ?></td>

                            <td><?= e($h['nama_dokter']) ?></td>

                            <td>

                                <span class="badge <?= $h['jenis_penjamin'] === 'BPJS'
                                    ? 'blue' : 'orange' ?>">

                                    <?= e($h['jenis_penjamin']) ?>

                                </span>

                            </td>

                            <td>
                                <span class="badge green">
                                    Selesai
                                </span>
                            </td>

                            <td>

                                <a class="btn detail-btn"
                                   href="?detail=<?= (int)$h['resep_id'] ?>">
                                    Detail
                                </a>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>