<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

require_once "../config/database.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// CEK LOGIN APOTEKER
if (!isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'apoteker') {

    header("Location: ../index.php");
    exit();
}

/* ==========================
   FUNGSI
========================== */

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($angka) {
    return "Rp " . number_format(
        (float) $angka, 0, ',', '.'
    );
}

function tanggalIndo($tanggal) {
    return empty($tanggal)
        ? "-"
        : date('d-m-Y', strtotime($tanggal));
}

function ambilSatu($db, $sql, $types, ...$params) {

    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();

    $hasil = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $hasil;
}

function jalankan($db, $sql, $types, ...$params) {

    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();

    $jumlah = $stmt->affected_rows;

    $stmt->close();

    return $jumlah;
}

$pesan = $_SESSION['pesan_apoteker'] ?? '';
unset($_SESSION['pesan_apoteker']);

$error = "";

if (empty($_SESSION['token_apoteker'])) {

    $_SESSION['token_apoteker'] =
        bin2hex(random_bytes(32));
}

/* ==========================
   PROSES PELAYANAN
========================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['token'] ?? '';
    $id_daftar = (int) ($_POST['id_pendaftaran'] ?? 0);
    $aksi = $_POST['aksi'] ?? '';

    if (!is_string($token) ||
        !hash_equals($_SESSION['token_apoteker'], $token)) {

        $error = "Permintaan tidak valid.";

    } elseif ($id_daftar <= 0) {

        $error = "Pendaftaran tidak valid.";

    } else {

        try {

            $koneksi->begin_transaction();

            // AMBIL DATA PASIEN

            $pasien = ambilSatu(
                $koneksi,
                "SELECT
                    p.id,
                    p.status,
                    p.jenis_penjamin,
                    rm.id AS id_rm,
                    pl.tarif_dokter,
                    pl.biaya_administrasi

                 FROM pendaftaran p

                 JOIN rekam_medis rm
                    ON rm.pendaftaran_id = p.id

                 JOIN poli pl
                    ON p.poli_id = pl.id

                 WHERE p.id = ?

                 AND p.status IN ('Diperiksa', 'Selesai')

                 FOR UPDATE",
                "i",
                $id_daftar
            );

            if (!$pasien) {

                throw new Exception(
                    "Data pasien belum tersedia."
                );
            }

            $id_rm = (int) $pasien['id_rm'];

            $isBPJS = strtoupper(trim(
                $pasien['jenis_penjamin']
            )) === 'BPJS';

            // CEK RESEP

            $resep = ambilSatu(
                $koneksi,
                "SELECT id, status
                 FROM resep
                 WHERE rekam_medis_id = ?
                 LIMIT 1
                 FOR UPDATE",
                "i",
                $id_rm
            );

            // CEK PEMBAYARAN

            $bayar = ambilSatu(
                $koneksi,
                "SELECT *
                 FROM pembayaran
                 WHERE pendaftaran_id = ?
                 LIMIT 1
                 FOR UPDATE",
                "i",
                $id_daftar
            );

            if ($bayar && $bayar['status'] === 'Lunas') {

                throw new Exception(
                    "Pembayaran pasien sudah selesai."
                );
            }

            /* ======================
               MULAI PROSES RESEP
            ====================== */

            if ($aksi === 'proses') {

                if (!$resep ||
                    $resep['status'] !== 'Menunggu') {

                    throw new Exception(
                        "Resep tidak dapat diproses."
                    );
                }

                jalankan(
                    $koneksi,
                    "UPDATE resep
                     SET status = 'Diproses'
                     WHERE id = ?",
                    "i",
                    $resep['id']
                );

                $pesanBaru = "Resep sedang diproses.";
            }

            /* ======================
               OBAT SIAP
            ====================== */

            elseif ($aksi === 'siap') {

                if (!$resep ||
                    $resep['status'] !== 'Diproses') {

                    throw new Exception(
                        "Resep belum dalam proses."
                    );
                }

                jalankan(
                    $koneksi,
                    "UPDATE resep
                     SET status = 'Siap Diambil'
                     WHERE id = ?",
                    "i",
                    $resep['id']
                );

                $pesanBaru = "Obat siap diserahkan.";
            }

            /* ======================
               SELESAIKAN PEMBAYARAN
            ====================== */

            elseif ($aksi === 'selesai') {

                if ($resep &&
                    $resep['status'] !== 'Siap Diambil') {

                    throw new Exception(
                        "Obat belum siap diserahkan."
                    );
                }

                // BIAYA ADMINISTRASI

                $biayaAdmin = (float)
                    $pasien['biaya_administrasi'];

                // JASA DOKTER

                $biayaDokter = (float)
                    $pasien['tarif_dokter'];

                // BIAYA TINDAKAN MEDIS

                $tindakan = ambilSatu(
                    $koneksi,
                    "SELECT COALESCE(SUM(subtotal), 0)
                        AS total
                     FROM detail_tindakan
                     WHERE rekam_medis_id = ?",
                    "i",
                    $id_rm
                );

                $biayaTindakan = (float)
                    $tindakan['total'];

                // RINCIAN OBAT

                $stmt = $koneksi->prepare("
                    SELECT
                        obat_id,
                        SUM(jumlah) AS jumlah,
                        SUM(subtotal) AS subtotal

                    FROM detail_resep

                    WHERE rekam_medis_id = ?

                    GROUP BY obat_id
                    ORDER BY obat_id
                ");

                $stmt->bind_param("i", $id_rm);
                $stmt->execute();

                $hasil = $stmt->get_result();

                $daftarObat = [];
                $totalObat = 0;

                while ($ob = $hasil->fetch_assoc()) {

                    $daftarObat[] = $ob;

                    $totalObat +=
                        (float) $ob['subtotal'];
                }

                $stmt->close();

                // TOTAL BIAYA

                $totalBiaya =
                    $biayaAdmin +
                    $biayaDokter +
                    $biayaTindakan +
                    $totalObat;

                // SIMULASI BPJS

                $totalTagihan = $isBPJS
                    ? 0
                    : $totalBiaya;

                $metode = 'BPJS';

                /* ======================
                   PEMBAYARAN UMUM
                ====================== */

                if (!$isBPJS) {

                    $metode = $_POST['metode'] ?? '';

                    if (!in_array(
                        $metode,
                        ['Tunai', 'QRIS'],
                        true
                    )) {

                        throw new Exception(
                            "Pilih metode pembayaran."
                        );
                    }

                    // PEMBAYARAN TUNAI

                    if ($metode === 'Tunai') {

                        $uang = $_POST['uang_diterima'] ?? '';

                        if (!is_numeric($uang) ||
                            (float) $uang < $totalTagihan) {

                            throw new Exception(
                                "Uang yang diterima tidak mencukupi."
                            );
                        }
                    }

                    // PEMBAYARAN QRIS

                    if ($metode === 'QRIS' &&
                        empty($_POST['verifikasi_qris'])) {

                        throw new Exception(
                            "Verifikasi pembayaran QRIS terlebih dahulu."
                        );
                    }
                }

                /* ======================
                   KURANGI STOK OBAT
                ====================== */

                foreach ($daftarObat as $ob) {

                    $obatId = (int) $ob['obat_id'];
                    $jumlah = (int) $ob['jumlah'];

                    if ($jumlah <= 0) {

                        throw new Exception(
                            "Jumlah obat tidak valid."
                        );
                    }

                    $stok = ambilSatu(
                        $koneksi,
                        "SELECT id, nama_obat, stok
                         FROM obat
                         WHERE id = ?
                         FOR UPDATE",
                        "i",
                        $obatId
                    );

                    if (!$stok ||
                        (int) $stok['stok'] < $jumlah) {

                        throw new Exception(
                            "Stok obat tidak mencukupi: " .
                            ($stok['nama_obat'] ?? 'Obat tidak ditemukan')
                        );
                    }

                    jalankan(
                        $koneksi,
                        "UPDATE obat
                         SET stok = stok - ?
                         WHERE id = ?",
                        "ii",
                        $jumlah,
                        $obatId
                    );
                }

                /* ======================
                   SIMPAN PEMBAYARAN
                ====================== */

                if ($bayar) {

                    jalankan(
                        $koneksi,
                        "UPDATE pembayaran

                         SET biaya_administrasi = ?,
                             biaya_periksa = ?,
                             biaya_tindakan = ?,
                             biaya_obat = ?,
                             total_bayar = ?,
                             metode_pembayaran = ?,
                             status = 'Lunas',
                             tanggal_bayar = NOW()

                         WHERE id = ?",
                        "dddddsi",
                        $biayaAdmin,
                        $biayaDokter,
                        $biayaTindakan,
                        $totalObat,
                        $totalTagihan,
                        $metode,
                        $bayar['id']
                    );

                } else {

                    jalankan(
                        $koneksi,
                        "INSERT INTO pembayaran (
                            pendaftaran_id,
                            biaya_administrasi,
                            biaya_periksa,
                            biaya_tindakan,
                            biaya_obat,
                            total_bayar,
                            metode_pembayaran,
                            status,
                            tanggal_bayar
                         )

                         VALUES (
                            ?, ?, ?, ?, ?, ?, ?,
                            'Lunas', NOW()
                         )",
                        "iddddds",
                        $id_daftar,
                        $biayaAdmin,
                        $biayaDokter,
                        $biayaTindakan,
                        $totalObat,
                        $totalTagihan,
                        $metode
                    );
                }

                // SELESAIKAN RESEP

                if ($resep) {

                    jalankan(
                        $koneksi,
                        "UPDATE resep
                         SET status = 'Selesai'
                         WHERE id = ?",
                        "i",
                        $resep['id']
                    );
                }

                // SELESAIKAN PENDAFTARAN

                jalankan(
                    $koneksi,
                    "UPDATE pendaftaran
                     SET status = 'Selesai'
                     WHERE id = ?",
                    "i",
                    $id_daftar
                );

                $pesanBaru =
                    "Pelayanan berhasil diselesaikan. " .
                    "Pembayaran tercatat dan stok obat diperbarui.";
            }

            else {

                throw new Exception("Aksi tidak valid.");
            }

            $koneksi->commit();

            $_SESSION['pesan_apoteker'] = $pesanBaru;

            header(
                "Location: pelayanan_resep.php?detail=" .
                $id_daftar
            );

            exit();

        } catch (Throwable $ex) {

            $koneksi->rollback();

            $error = $ex->getMessage();
        }
    }
}

/* ==========================
   FILTER
========================== */

$cari = trim($_GET['cari'] ?? '');
$tanggal = $_GET['tanggal'] ?? '';
$poli_id = (int) ($_GET['poli'] ?? 0);
$detail_id = (int) ($_GET['detail'] ?? 0);

$poli = $koneksi->query("
    SELECT id, nama_poli
    FROM poli
    WHERE status = 'aktif'
    ORDER BY nama_poli ASC
");

/* ==========================
   DATA PASIEN
========================== */

$sql = "
    SELECT
        p.id AS id_pendaftaran,
        p.no_antrian,
        p.tanggal_daftar,
        p.jam_periksa,
        p.jenis_penjamin,
        p.nomor_bpjs,
        p.jenis_layanan,

        rm.id AS rekam_medis_id,

        r.id AS id_resep,
        r.status AS status_resep,
        r.catatan,

        ps.nama_pasien,
        ps.no_rekam_medis,
        ps.nik,
        ps.jenis_kelamin,
        ps.tempat_lahir,
        ps.tanggal_lahir,
        ps.alamat,
        ps.no_telepon,
        ps.golongan_darah,

        d.nama_dokter,
        pl.nama_poli,

        pl.tarif_dokter AS biaya_dokter,
        pl.biaya_administrasi,

        COALESCE(
            (
                SELECT SUM(dr.subtotal)
                FROM detail_resep dr
                WHERE dr.rekam_medis_id = rm.id
            ), 0
        ) AS total_obat,

        COALESCE(
            (
                SELECT SUM(dt.subtotal)
                FROM detail_tindakan dt
                WHERE dt.rekam_medis_id = rm.id
            ), 0
        ) AS biaya_tindakan,

        (
            SELECT pb.total_bayar
            FROM pembayaran pb
            WHERE pb.pendaftaran_id = p.id
            AND pb.status = 'Lunas'
            LIMIT 1
        ) AS total_lunas

    FROM pendaftaran p

    JOIN rekam_medis rm
        ON rm.pendaftaran_id = p.id

    LEFT JOIN resep r
        ON r.rekam_medis_id = rm.id

    JOIN pasien ps
        ON p.pasien_id = ps.id

    JOIN dokter d
        ON p.dokter_id = d.id

    JOIN poli pl
        ON p.poli_id = pl.id

    WHERE p.status IN ('Diperiksa', 'Selesai')
";

$params = [];
$types = "";

if ($cari !== '') {

    $sql .= " AND (
        ps.nama_pasien LIKE ?
        OR CAST(p.no_antrian AS CHAR) LIKE ?
        OR ps.no_rekam_medis LIKE ?
    )";

    $keyword = "%" . $cari . "%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;

    $types .= "sss";
}

if ($tanggal !== '') {

    $sql .= " AND p.tanggal_daftar = ?";

    $params[] = $tanggal;
    $types .= "s";
}

if ($poli_id > 0) {

    $sql .= " AND p.poli_id = ?";

    $params[] = $poli_id;
    $types .= "i";
}

$sql .= " ORDER BY p.tanggal_daftar DESC, p.id DESC";

$stmt = $koneksi->prepare($sql);

if ($types !== "") {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$data = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Pelayanan Resep | SIMRS</title>

    <link rel="stylesheet"
          href="../assets/css/pelayanan_resep.css">

</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <div class="brand">
            <h2>SIMRS</h2>
            <p>Portal Apoteker</p>
        </div>

        <nav>

            <a href="dashboard.php">
                Dashboard
            </a>

            <a href="pelayanan_resep.php" class="active">
                Pelayanan Resep
            </a>

            <a href="data_obat.php">
                Data Obat
            </a>

            <a href="histori_pelayanan.php">
                Histori Pelayanan
            </a>

            <a href="profil.php">
                Profil
            </a>

            <a href="../logout.php" class="logout">
                Logout
            </a>

        </nav>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="content">

        <div class="page-header">

            <div>

                <h1>Pelayanan Resep</h1>

                <p>
                    Kelola resep, pembayaran,
                    dan penyerahan obat pasien.
                </p>

            </div>

        </div>

        <?php if ($pesan): ?>

            <div class="alert success">
                <?= e($pesan); ?>
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="alert danger">
                <?= e($error); ?>
            </div>

        <?php endif; ?>

        <!-- FILTER -->

        <div class="filter-card">

            <form method="GET" class="filter-form">

                <div class="field">

                    <label>Cari Pasien</label>

                    <input
                        type="text"
                        name="cari"
                        placeholder="Nama / No antrean / No RM"
                        value="<?= e($cari); ?>"
                    >

                </div>

                <div class="field">

                    <label>Tanggal</label>

                    <input
                        type="date"
                        name="tanggal"
                        value="<?= e($tanggal); ?>"
                    >

                </div>

                <div class="field">

                    <label>Poli</label>

                    <select name="poli">

                        <option value="0">
                            Semua Poli
                        </option>

                        <?php while ($pl = $poli->fetch_assoc()): ?>

                            <option
                                value="<?= (int) $pl['id']; ?>"
                                <?= $poli_id == $pl['id']
                                    ? 'selected' : ''; ?>
                            >

                                <?= e($pl['nama_poli']); ?>

                            </option>

                        <?php endwhile; ?>

                    </select>

                </div>

                <button type="submit" class="btn">
                    Cari
                </button>

                <a href="pelayanan_resep.php"
                   class="btn secondary">
                    Reset
                </a>

            </form>

        </div>

        <!-- DAFTAR PASIEN -->

        <div class="table-card">

            <div class="table-header">

                <h2>Daftar Pelayanan Pasien</h2>

                <span class="count">
                    <?= $data->num_rows; ?> Pasien
                </span>

            </div>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>No. Antrean</th>
                            <th>Pasien</th>
                            <th>Dokter</th>
                            <th>Poli</th>
                            <th>Penjamin</th>
                            <th>Total Tagihan</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php while ($row = $data->fetch_assoc()): ?>

                        <?php

                        $id = (int) $row['id_pendaftaran'];
                        $id_rm = (int) $row['rekam_medis_id'];

                        $adaResep = !empty($row['id_resep']);

                        $isBPJS = strtoupper(trim(
                            $row['jenis_penjamin']
                        )) === 'BPJS';

                        $totalObat = (float)
                            $row['total_obat'];

                        $biayaDokter = (float)
                            $row['biaya_dokter'];

                        $biayaAdmin = (float)
                            $row['biaya_administrasi'];

                        $biayaTindakan = (float)
                            $row['biaya_tindakan'];

                        $totalBiaya =
                            $biayaDokter +
                            $biayaAdmin +
                            $biayaTindakan +
                            $totalObat;

                        $ditanggung = $isBPJS
                            ? $totalBiaya
                            : 0;

                        $tagihan = $isBPJS
                            ? 0
                            : $totalBiaya;

                        $status = $adaResep
                            ? $row['status_resep']
                            : 'Menunggu';

                        if ($row['total_lunas'] !== null) {

                            $status = 'Selesai';

                            $tagihan = (float)
                                $row['total_lunas'];
                        }

                        $kelas = [
                            'Menunggu' => 'waiting',
                            'Diproses' => 'processing',
                            'Siap Diambil' => 'ready',
                            'Selesai' => 'finished'
                        ];

                        $statusClass =
                            $kelas[$status] ?? 'waiting';

                        ?>

                        <tr>

                            <td>

                                <strong>
                                    <?= e($row['no_antrian']); ?>
                                </strong>

                            </td>

                            <td>

                                <strong>
                                    <?= e($row['nama_pasien']); ?>
                                </strong>

                                <small>
                                    RM: <?= e($row['no_rekam_medis']); ?>
                                </small>

                            </td>

                            <td>
                                <?= e($row['nama_dokter']); ?>
                            </td>

                            <td>
                                <?= e($row['nama_poli']); ?>
                            </td>

                            <td>

                                <span class="penjamin">
                                    <?= e($row['jenis_penjamin']); ?>
                                </span>

                            </td>

                            <td>

                                <strong>
                                    <?= rupiah($tagihan); ?>
                                </strong>

                            </td>

                            <td>

                                <span class="status <?= $statusClass; ?>">
                                    <?= e($status); ?>
                                </span>

                            </td>

                            <td>

                                <button
                                    type="button"
                                    class="btn-detail"
                                    onclick="document.getElementById('detail<?= $id; ?>').showModal()"
                                >

                                    <?= $status === 'Menunggu'
                                        ? 'Proses Pasien'
                                        : 'Detail'; ?>

                                </button>

                            </td>

                        </tr>

                        <?php

                        // RINCIAN OBAT

                        $detail = $koneksi->prepare("
                            SELECT
                                dr.jumlah,
                                dr.dosis,
                                dr.aturan_pakai,
                                dr.subtotal,
                                o.nama_obat,
                                o.satuan,
                                o.harga,
                                o.stok

                            FROM detail_resep dr

                            JOIN obat o
                                ON dr.obat_id = o.id

                            WHERE dr.rekam_medis_id = ?
                        ");

                        $detail->bind_param("i", $id_rm);
                        $detail->execute();

                        $obat = $detail->get_result();

                        // RINCIAN TINDAKAN

                        $stmtT = $koneksi->prepare("
                            SELECT
                                tm.nama_tindakan,
                                dt.jumlah,
                                dt.tarif,
                                dt.subtotal

                            FROM detail_tindakan dt

                            JOIN tindakan_medis tm
                                ON dt.tindakan_id = tm.id

                            WHERE dt.rekam_medis_id = ?
                        ");

                        $stmtT->bind_param("i", $id_rm);
                        $stmtT->execute();

                        $tindakan = $stmtT->get_result();

                        ?>

                        <!-- MODAL DETAIL -->

                        <dialog id="detail<?= $id; ?>">

                            <div class="modal-header">

                                <h2>Detail Pelayanan Pasien</h2>

                                <button
                                    type="button"
                                    class="close"
                                    onclick="this.closest('dialog').close()"
                                >
                                    &times;
                                </button>

                            </div>

                            <!-- ANTREAN -->

                            <div class="queue-box">

                                <div>

                                    <small>No. Antrean</small>

                                    <h1>
                                        <?= e($row['no_antrian']); ?>
                                    </h1>

                                </div>

                                <span class="<?= $isBPJS
                                    ? 'cap-bpjs'
                                    : 'cap-umum'; ?>">

                                    <?= $isBPJS ? 'BPJS' : 'UMUM'; ?>

                                </span>

                            </div>

                            <!-- IDENTITAS PASIEN -->

                            <div class="patient-info">

                                <h3>Identitas Pasien</h3>

                                <div class="info-grid">

                                    <p>
                                        <b>Nama Pasien</b>
                                        <?= e($row['nama_pasien']); ?>
                                    </p>

                                    <p>
                                        <b>No. Rekam Medis</b>
                                        <?= e($row['no_rekam_medis']); ?>
                                    </p>

                                    <p>
                                        <b>NIK</b>
                                        <?= e($row['nik'] ?: '-'); ?>
                                    </p>

                                    <p>
                                        <b>Jenis Kelamin</b>
                                        <?= e($row['jenis_kelamin'] ?: '-'); ?>
                                    </p>

                                    <p>
                                        <b>Tempat, Tanggal Lahir</b>

                                        <?= e($row['tempat_lahir'] ?: '-'); ?>,

                                        <?= tanggalIndo($row['tanggal_lahir']); ?>
                                    </p>

                                    <p>
                                        <b>No. Telepon</b>
                                        <?= e($row['no_telepon'] ?: '-'); ?>
                                    </p>

                                    <p>
                                        <b>Golongan Darah</b>
                                        <?= e($row['golongan_darah'] ?: '-'); ?>
                                    </p>

                                    <p>
                                        <b>Alamat</b>
                                        <?= e($row['alamat'] ?: '-'); ?>
                                    </p>

                                </div>

                            </div>

                            <!-- INFORMASI PEMERIKSAAN -->

                            <div class="patient-info">

                                <h3>Informasi Pemeriksaan</h3>

                                <div class="info-grid">

                                    <p>
                                        <b>Poli</b>
                                        <?= e($row['nama_poli']); ?>
                                    </p>

                                    <p>
                                        <b>Dokter</b>
                                        <?= e($row['nama_dokter']); ?>
                                    </p>

                                    <p>
                                        <b>Tanggal Daftar</b>
                                        <?= tanggalIndo($row['tanggal_daftar']); ?>
                                    </p>

                                    <p>
                                        <b>Jam Pemeriksaan</b>
                                        <?= e($row['jam_periksa'] ?: '-'); ?>
                                    </p>

                                    <p>
                                        <b>Jenis Layanan</b>
                                        <?= e($row['jenis_layanan']); ?>
                                    </p>

                                    <p>

                                        <b>Status Pelayanan</b>

                                        <span class="status <?= $statusClass; ?>">
                                            <?= e($status); ?>
                                        </span>

                                    </p>

                                    <?php if ($isBPJS): ?>

                                        <p>
                                            <b>Nomor BPJS</b>
                                            <?= e($row['nomor_bpjs'] ?: '-'); ?>
                                        </p>

                                    <?php endif; ?>

                                </div>

                            </div>

                            <!-- TINDAKAN MEDIS -->

                            <h3>Rincian Tindakan Medis</h3>

                            <div class="table-wrapper">

                                <table>

                                    <thead>

                                        <tr>
                                            <th>Tindakan</th>
                                            <th>Jumlah</th>
                                            <th>Tarif</th>
                                            <th>Subtotal</th>
                                        </tr>

                                    </thead>

                                    <tbody>

                                        <?php if ($tindakan->num_rows === 0): ?>

                                            <tr>
                                                <td colspan="4">
                                                    Tidak ada tindakan medis.
                                                </td>
                                            </tr>

                                        <?php endif; ?>

                                        <?php while ($t = $tindakan->fetch_assoc()): ?>

                                            <tr>

                                                <td>
                                                    <?= e($t['nama_tindakan']); ?>
                                                </td>

                                                <td>
                                                    <?= e($t['jumlah']); ?>
                                                </td>

                                                <td>
                                                    <?= rupiah($t['tarif']); ?>
                                                </td>

                                                <td>
                                                    <?= rupiah($t['subtotal']); ?>
                                                </td>

                                            </tr>

                                        <?php endwhile; ?>

                                    </tbody>

                                </table>

                            </div>

                            <!-- DAFTAR OBAT -->

                            <h3>Daftar Resep Obat</h3>

                            <?php if (!$adaResep || $obat->num_rows === 0): ?>

                                <div class="bpjs-notice">

                                    <strong>
                                        Tanpa Resep Obat
                                    </strong>

                                    <p>
                                        Pasien tetap dapat menyelesaikan
                                        pembayaran administrasi, dokter,
                                        dan tindakan medis.
                                    </p>

                                </div>

                            <?php else: ?>

                                <div class="table-wrapper">

                                    <table>

                                        <thead>

                                            <tr>
                                                <th>Obat</th>
                                                <th>Jumlah</th>
                                                <th>Dosis</th>
                                                <th>Aturan Pakai</th>
                                                <th>Subtotal</th>
                                            </tr>

                                        </thead>

                                        <tbody>

                                        <?php while ($ob = $obat->fetch_assoc()): ?>

                                            <tr>

                                                <td>
                                                    <?= e($ob['nama_obat']); ?>
                                                </td>

                                                <td>

                                                    <?= e($ob['jumlah']); ?>

                                                    <?= e($ob['satuan']); ?>

                                                </td>

                                                <td>
                                                    <?= e($ob['dosis']); ?>
                                                </td>

                                                <td>
                                                    <?= e($ob['aturan_pakai']); ?>
                                                </td>

                                                <td>
                                                    <?= rupiah($ob['subtotal']); ?>
                                                </td>

                                            </tr>

                                        <?php endwhile; ?>

                                        </tbody>

                                    </table>

                                </div>

                            <?php endif; ?>

                            <?php if (!empty($row['catatan'])): ?>

                                <div class="patient-info">

                                    <h3>Catatan Dokter</h3>

                                    <p>
                                        <?= nl2br(e($row['catatan'])); ?>
                                    </p>

                                </div>

                            <?php endif; ?>

                            <!-- RINCIAN PEMBAYARAN -->

                            <div class="payment-box">

                                <h3>Rincian Pembayaran</h3>

                                <div class="payment-line">

                                    <span>Biaya Administrasi</span>

                                    <strong>
                                        <?= rupiah($biayaAdmin); ?>
                                    </strong>

                                </div>

                                <div class="payment-line">

                                    <span>Jasa Dokter</span>

                                    <strong>
                                        <?= rupiah($biayaDokter); ?>
                                    </strong>

                                </div>

                                <div class="payment-line">

                                    <span>Biaya Tindakan Medis</span>

                                    <strong>
                                        <?= rupiah($biayaTindakan); ?>
                                    </strong>

                                </div>

                                <div class="payment-line">

                                    <span>Biaya Obat</span>

                                    <strong>
                                        <?= rupiah($totalObat); ?>
                                    </strong>

                                </div>

                                <hr>

                                <div class="payment-line">

                                    <span>Total Biaya Pelayanan</span>

                                    <strong>
                                        <?= rupiah($totalBiaya); ?>
                                    </strong>

                                </div>

                                <?php if ($isBPJS): ?>

                                    <div class="payment-line">

                                        <span>Ditanggung BPJS</span>

                                        <strong>
                                            <?= rupiah($ditanggung); ?>
                                        </strong>

                                    </div>

                                    <div class="bpjs-notice">

                                        <strong>
                                            Ditanggung BPJS
                                        </strong>

                                        <p>
                                            Seluruh biaya pelayanan
                                            ditanggung BPJS dalam simulasi ini.
                                        </p>

                                    </div>

                                <?php endif; ?>

                                <div class="total-tagihan">

                                    <small>
                                        Total Tagihan Pasien
                                    </small>

                                    <h2>
                                        <?= rupiah($tagihan); ?>
                                    </h2>

                                </div>

                            </div>

                            <!-- FORM AKSI -->

                            <?php if ($status !== 'Selesai'): ?>

                                <form method="POST"
                                      id="form<?= $id; ?>">

                                    <input
                                        type="hidden"
                                        name="token"
                                        value="<?= e($_SESSION['token_apoteker']); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="id_pendaftaran"
                                        value="<?= $id; ?>"
                                    >

                                    <!-- MULAI PROSES -->

                                    <?php if ($adaResep && $status === 'Menunggu'): ?>

                                        <div class="modal-actions">

                                            <button
                                                type="button"
                                                class="btn secondary"
                                                onclick="this.closest('dialog').close()"
                                            >
                                                Tutup
                                            </button>

                                            <button
                                                type="submit"
                                                name="aksi"
                                                value="proses"
                                                class="btn"
                                            >
                                                Mulai Proses Resep
                                            </button>

                                        </div>

                                    <!-- OBAT SEDANG DIPROSES -->

                                    <?php elseif ($adaResep && $status === 'Diproses'): ?>

                                        <div class="modal-actions">

                                            <button
                                                type="button"
                                                class="btn secondary"
                                                onclick="this.closest('dialog').close()"
                                            >
                                                Tutup
                                            </button>

                                            <button
                                                type="submit"
                                                name="aksi"
                                                value="siap"
                                                class="btn"
                                            >
                                                Obat Siap Diambil
                                            </button>

                                        </div>

                                    <!-- PEMBAYARAN -->

                                    <?php else: ?>

                                        <?php if (!$isBPJS): ?>

                                            <div class="payment-box">

                                                <h3>Metode Pembayaran</h3>

                                                <label for="metode<?= $id; ?>">
                                                    Pilih Metode
                                                </label>

                                                <select
                                                    name="metode"
                                                    id="metode<?= $id; ?>"
                                                    required
                                                    onchange="ubahMetode(<?= $id; ?>)"
                                                >

                                                    <option value="">
                                                        Pilih pembayaran
                                                    </option>

                                                    <option value="Tunai">
                                                        Tunai
                                                    </option>

                                                    <option value="QRIS">
                                                        Non Tunai - QRIS
                                                    </option>

                                                </select>

                                                <!-- TUNAI -->

                                                <div
                                                    id="tunai<?= $id; ?>"
                                                    class="metode-panel"
                                                    hidden
                                                >

                                                    <label>
                                                        Uang Diterima
                                                    </label>

                                                    <input
                                                        type="number"
                                                        name="uang_diterima"
                                                        id="uang<?= $id; ?>"
                                                        min="<?= $tagihan; ?>"
                                                        step="1"
                                                        oninput="hitungKembalian(<?= $id; ?>, <?= $tagihan; ?>)"
                                                        disabled
                                                    >

                                                    <div class="payment-line">

                                                        <span>Kembalian</span>

                                                        <strong id="kembalian<?= $id; ?>">
                                                            Rp 0
                                                        </strong>

                                                    </div>

                                                </div>

                                                <!-- QRIS -->

                                                <div
                                                    id="qris<?= $id; ?>"
                                                    class="metode-panel qris-box"
                                                    hidden
                                                >

                                                    <h3>Scan QRIS</h3>

                                                    <p>
                                                        Scan menggunakan
                                                        aplikasi pembayaran.
                                                    </p>

                                                    <img
                                                        src="../assets/img/qris.png"
                                                        alt="QRIS Simulasi Rumah Sakit"
                                                    >

                                                    <h2>
                                                        <?= rupiah($tagihan); ?>
                                                    </h2>

                                                    <label class="verifikasi">

                                                        <input
                                                            type="checkbox"
                                                            name="verifikasi_qris"
                                                            value="1"
                                                            id="verifikasi<?= $id; ?>"
                                                            disabled
                                                        >

                                                        Pembayaran sudah
                                                        diperiksa dan diterima

                                                    </label>

                                                </div>

                                            </div>

                                        <?php endif; ?>

                                        <div class="modal-actions">

                                            <button
                                                type="button"
                                                class="btn secondary"
                                                onclick="this.closest('dialog').close()"
                                            >
                                                Tutup
                                            </button>

                                            <button
                                                type="submit"
                                                name="aksi"
                                                value="selesai"
                                                class="btn"
                                                onclick="return confirm('Konfirmasi penyelesaian pelayanan dan pembayaran?')"
                                            >

                                                <?= $isBPJS
                                                    ? 'Konfirmasi Pelayanan'
                                                    : 'Konfirmasi Pembayaran'; ?>

                                            </button>

                                        </div>

                                    <?php endif; ?>

                                </form>

                            <?php else: ?>

                                <div class="bpjs-notice">

                                    <strong>
                                        Pelayanan Selesai
                                    </strong>

                                    <p>
                                        Pembayaran sudah tercatat
                                        dan pelayanan telah selesai.
                                    </p>

                                </div>

                                <div class="modal-actions">

                                    <button
                                        type="button"
                                        class="btn secondary"
                                        onclick="this.closest('dialog').close()"
                                    >
                                        Tutup
                                    </button>

                                </div>

                            <?php endif; ?>

                        </dialog>

                        <?php

                        $detail->close();
                        $stmtT->close();

                        ?>

                    <?php endwhile; ?>

                    <?php if ($data->num_rows === 0): ?>

                        <tr>

                            <td colspan="8" class="empty">
                                Belum ada pasien yang selesai diperiksa.
                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>

</div>

<script>

/* ==========================
   PILIH METODE PEMBAYARAN
========================== */

function ubahMetode(id) {

    const metode =
        document.getElementById('metode' + id).value;

    const tunai =
        document.getElementById('tunai' + id);

    const qris =
        document.getElementById('qris' + id);

    const uang =
        document.getElementById('uang' + id);

    const verifikasi =
        document.getElementById('verifikasi' + id);

    tunai.hidden = metode !== 'Tunai';
    qris.hidden = metode !== 'QRIS';

    uang.disabled = metode !== 'Tunai';
    uang.required = metode === 'Tunai';

    verifikasi.disabled = metode !== 'QRIS';
    verifikasi.required = metode === 'QRIS';

    if (metode !== 'QRIS') {
        verifikasi.checked = false;
    }
}

/* ==========================
   HITUNG KEMBALIAN
========================== */

function hitungKembalian(id, total) {

    const uang = Number(
        document.getElementById('uang' + id).value
    );

    const kembali = Math.max(0, uang - total);

    document.getElementById(
        'kembalian' + id
    ).textContent =
        'Rp ' + kembali.toLocaleString('id-ID');
}

</script>

<!-- BUKA DETAIL SETELAH PROSES -->

<?php if ($detail_id > 0): ?>

<script>

const dialogPasien = document.getElementById(
    'detail<?= $detail_id; ?>'
);

if (dialogPasien) {
    dialogPasien.showModal();
}

</script>

<?php endif; ?>

</body>
</html>