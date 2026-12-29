<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

include '../config/database.php';

if (!isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'dokter') {

    header("Location: ../login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$nama = $_SESSION['nama'] ?? 'Dokter';
$id = (int) ($_GET['id'] ?? 0);

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($angka) {
    return 'Rp ' . number_format(
        $angka, 0, ',', '.'
    );
}

// DATA DOKTER DAN POLI

$queryDokter = mysqli_query($koneksi, "
    SELECT dokter.*, poli.nama_poli
    FROM dokter
    JOIN poli ON dokter.poli_id = poli.id
    WHERE dokter.user_id = $user_id
");

$dokter = mysqli_fetch_assoc($queryDokter);

$dokter_id = (int) ($dokter['id'] ?? 0);
$poli_id = (int) ($dokter['poli_id'] ?? 0);
$nama_poli = $dokter['nama_poli'] ?? '';

if (!$dokter_id || !$poli_id) {
    exit("Data dokter atau poli tidak ditemukan.");
}

// DASHBOARD DOKTER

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

// TOKEN FORM

if (empty($_SESSION['token_pemeriksaan'])) {
    $_SESSION['token_pemeriksaan'] =
        bin2hex(random_bytes(32));
}

$pesan = "";
$data = null;

// DAFTAR PASIEN

$pasien = mysqli_query($koneksi, "
    SELECT
        pendaftaran.*,
        pasien.nama_pasien,
        poli.nama_poli
    FROM pendaftaran
    JOIN pasien
        ON pendaftaran.pasien_id = pasien.id
    JOIN poli
        ON pendaftaran.poli_id = poli.id
    WHERE pendaftaran.dokter_id = $dokter_id
    AND pendaftaran.poli_id = $poli_id
    AND pendaftaran.status = 'Menunggu'
    ORDER BY pendaftaran.id ASC
");

// DAFTAR OBAT

$obat = mysqli_query($koneksi, "
    SELECT *
    FROM obat
    WHERE status = 'aktif'
    AND stok > 0
    AND (
        tanggal_kedaluwarsa IS NULL
        OR tanggal_kedaluwarsa >= CURDATE()
    )
    ORDER BY nama_obat ASC
");

$daftar_obat = mysqli_fetch_all(
    $obat,
    MYSQLI_ASSOC
);

// DAFTAR TINDAKAN MEDIS

$queryTindakan = mysqli_query($koneksi, "
    SELECT *
    FROM tindakan_medis
    WHERE poli_id = $poli_id
    AND status = 'aktif'
    ORDER BY nama_tindakan ASC
");

$daftar_tindakan = mysqli_fetch_all(
    $queryTindakan,
    MYSQLI_ASSOC
);

// DATA PASIEN YANG DIPILIH

if ($id > 0) {

    $query = mysqli_query($koneksi, "
        SELECT
            pendaftaran.*,
            pasien.nama_pasien,
            poli.nama_poli
        FROM pendaftaran
        JOIN pasien
            ON pendaftaran.pasien_id = pasien.id
        JOIN poli
            ON pendaftaran.poli_id = poli.id
        WHERE pendaftaran.id = $id
        AND pendaftaran.dokter_id = $dokter_id
        AND pendaftaran.poli_id = $poli_id
        AND pendaftaran.status = 'Menunggu'
    ");

    $data = mysqli_fetch_assoc($query);

    if (!$data) {
        $pesan = "Pasien tidak ditemukan atau sudah diperiksa.";
    }
}

// PROSES SIMPAN PEMERIKSAAN

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $data) {

    if (!hash_equals(
        $_SESSION['token_pemeriksaan'],
        $_POST['token'] ?? ''
    )) {
        exit("Permintaan tidak valid.");
    }

    $keluhan = trim($_POST['keluhan'] ?? '');
    $hasil = trim($_POST['hasil_pemeriksaan'] ?? '');
    $diagnosis = trim($_POST['diagnosis'] ?? '');
    $tindakan = trim($_POST['tindakan'] ?? '');
    $catatan = trim($_POST['catatan_dokter'] ?? '');

    $obat_id = $_POST['obat_id'] ?? [];
    $jumlah = $_POST['jumlah'] ?? [];
    $dosis = $_POST['dosis'] ?? [];
    $aturan = $_POST['aturan_pakai'] ?? [];

    $tindakan_id = $_POST['tindakan_id'] ?? [];
    $jumlah_tindakan = $_POST['jumlah_tindakan'] ?? [];

    $resep_valid = [];
    $total_obat = [];
    $tindakan_valid = [];
    $total_tindakan = 0;

    if ($keluhan == '' ||
        $hasil == '' ||
        $diagnosis == '' ||
        $tindakan == '') {

        $pesan = "Lengkapi seluruh data pemeriksaan.";
    }

    // VALIDASI RESEP OBAT

    if ($pesan == '') {

        foreach ($obat_id as $i => $oid) {

            $oid = (int) $oid;
            $jml = (int) ($jumlah[$i] ?? 0);

            $ds = trim($dosis[$i] ?? '');
            $at = trim($aturan[$i] ?? '');

            if ($oid <= 0 ||
                $jml <= 0 ||
                $ds == '' ||
                $at == '') {

                $pesan = "Lengkapi seluruh data resep obat.";
                break;
            }

            if (!isset($total_obat[$oid])) {
                $total_obat[$oid] = 0;
            }

            $total_obat[$oid] += $jml;

            $cek = mysqli_query($koneksi, "
                SELECT id
                FROM obat
                WHERE id = $oid
                AND status = 'aktif'
                AND stok >= {$total_obat[$oid]}
                AND (
                    tanggal_kedaluwarsa IS NULL
                    OR tanggal_kedaluwarsa >= CURDATE()
                )
            ");

            if (!$cek || mysqli_num_rows($cek) == 0) {

                $pesan = "Obat tidak tersedia atau stok tidak mencukupi.";
                break;
            }

            $resep_valid[] = [
                'obat_id' => $oid,
                'jumlah' => $jml,
                'dosis' => $ds,
                'aturan' => $at
            ];
        }
    }

    // VALIDASI TINDAKAN MEDIS

    if ($pesan == '') {

        foreach ($tindakan_id as $i => $tid) {

            $tid = (int) $tid;
            $jml = (int) ($jumlah_tindakan[$i] ?? 0);

            if ($tid <= 0 || $jml <= 0) {

                $pesan = "Lengkapi data tindakan medis.";
                break;
            }

            $cek = mysqli_query($koneksi, "
                SELECT *
                FROM tindakan_medis
                WHERE id = $tid
                AND poli_id = $poli_id
                AND status = 'aktif'
            ");

            $t = mysqli_fetch_assoc($cek);

            if (!$t) {

                $pesan = "Tindakan medis tidak tersedia.";
                break;
            }

            $tarif = (float) $t['tarif'];
            $subtotal = $tarif * $jml;

            $total_tindakan += $subtotal;

            $tindakan_valid[] = [
                'id' => $tid,
                'jumlah' => $jml,
                'tarif' => $tarif,
                'subtotal' => $subtotal
            ];
        }
    }

    // SIMPAN KE DATABASE

    if ($pesan == '') {

        mysqli_begin_transaction($koneksi);

        try {

            // UPDATE STATUS PASIEN

            $update = mysqli_query($koneksi, "
                UPDATE pendaftaran
                SET status = 'Diperiksa'
                WHERE id = $id
                AND dokter_id = $dokter_id
                AND poli_id = $poli_id
                AND status = 'Menunggu'
            ");

            if (!$update ||
                mysqli_affected_rows($koneksi) != 1) {

                throw new Exception(
                    "Status pasien gagal diperbarui."
                );
            }

            // SIMPAN REKAM MEDIS

            $stmt = mysqli_prepare($koneksi, "
                INSERT INTO rekam_medis (
                    pendaftaran_id,
                    keluhan,
                    hasil_pemeriksaan,
                    diagnosis,
                    tindakan,
                    catatan_dokter
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");

            mysqli_stmt_bind_param(
                $stmt,
                "isssss",
                $id,
                $keluhan,
                $hasil,
                $diagnosis,
                $tindakan,
                $catatan
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(
                    "Rekam medis gagal disimpan."
                );
            }

            $rekam_medis_id = mysqli_insert_id($koneksi);

            mysqli_stmt_close($stmt);

            // SIMPAN TINDAKAN MEDIS

            $stmt = mysqli_prepare($koneksi, "
                INSERT INTO detail_tindakan (
                    rekam_medis_id,
                    tindakan_id,
                    jumlah,
                    tarif,
                    subtotal
                ) VALUES (?, ?, ?, ?, ?)
            ");

            foreach ($tindakan_valid as $t) {

                $tid = $t['id'];
                $jml = $t['jumlah'];
                $tarif = $t['tarif'];
                $subtotal = $t['subtotal'];

                mysqli_stmt_bind_param(
                    $stmt,
                    "iiidd",
                    $rekam_medis_id,
                    $tid,
                    $jml,
                    $tarif,
                    $subtotal
                );

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception(
                        "Tindakan medis gagal disimpan."
                    );
                }
            }

            mysqli_stmt_close($stmt);

            // SIMPAN RESEP OBAT

            if (count($resep_valid) > 0) {

                $stmt = mysqli_prepare($koneksi, "
                    INSERT INTO resep (
                        rekam_medis_id,
                        status
                    ) VALUES (?, 'Menunggu')
                ");

                mysqli_stmt_bind_param(
                    $stmt,
                    "i",
                    $rekam_medis_id
                );

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception(
                        "Resep gagal disimpan."
                    );
                }

                mysqli_stmt_close($stmt);

                // SIMPAN DETAIL RESEP

                $stmt = mysqli_prepare($koneksi, "
                    INSERT INTO detail_resep (
                        rekam_medis_id,
                        obat_id,
                        jumlah,
                        dosis,
                        aturan_pakai,
                        subtotal
                    )
                    SELECT
                        ?,
                        id,
                        ?,
                        ?,
                        ?,
                        harga * ?
                    FROM obat
                    WHERE id = ?
                    AND status = 'aktif'
                    AND stok >= ?
                ");

                foreach ($resep_valid as $r) {

                    $oid = $r['obat_id'];
                    $jml = $r['jumlah'];
                    $ds = $r['dosis'];
                    $at = $r['aturan'];

                    mysqli_stmt_bind_param(
                        $stmt,
                        "iissiii",
                        $rekam_medis_id,
                        $jml,
                        $ds,
                        $at,
                        $jml,
                        $oid,
                        $jml
                    );

                    if (!mysqli_stmt_execute($stmt) ||
                        mysqli_stmt_affected_rows($stmt) != 1) {

                        throw new Exception(
                            "Detail resep gagal disimpan."
                        );
                    }
                }

                mysqli_stmt_close($stmt);
            }

            // UPDATE BIAYA TINDAKAN
            // JIKA TAGIHAN SUDAH TERSEDIA

            $stmt = mysqli_prepare($koneksi, "
                UPDATE pembayaran
                SET biaya_tindakan = ?
                WHERE pendaftaran_id = ?
                AND status = 'Belum Lunas'
            ");

            mysqli_stmt_bind_param(
                $stmt,
                "di",
                $total_tindakan,
                $id
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(
                    "Biaya tindakan gagal diperbarui."
                );
            }

            mysqli_stmt_close($stmt);

            // COMMIT

            mysqli_commit($koneksi);

            $_SESSION['token_pemeriksaan'] =
                bin2hex(random_bytes(32));

            header("Location: pemeriksaan.php?success=1");
            exit();

        } catch (Throwable $e) {

            mysqli_rollback($koneksi);

            $pesan = "Gagal menyimpan pemeriksaan: "
                . $e->getMessage();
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

    <title>Pemeriksaan Pasien - SIMRS</title>

    <link rel="stylesheet"
          href="../assets/css/dokter.css">

    <link rel="stylesheet"
          href="../assets/css/pemeriksaan.css?v=6">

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

        <a href="<?= e($dashboard); ?>">
            <i class="fa-solid fa-chart-pie"></i>
            Dashboard
        </a>

        <a href="pasien.php">
            <i class="fa-solid fa-users"></i>
            Daftar Pasien
        </a>

        <a href="pemeriksaan.php" class="active">
            <i class="fa-solid fa-stethoscope"></i>
            Pemeriksaan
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

    <header class="topbar">

        <div>

            <h1>Pemeriksaan Pasien</h1>

            <p>
                Kelola pemeriksaan, tindakan medis,
                dan resep obat pasien
            </p>

        </div>

        <div class="profile">

            <div class="avatar">
                <i class="fa-solid fa-user-doctor"></i>
            </div>

            <div>

                <strong><?= e($nama); ?></strong>

                <small><?= e($nama_poli); ?></small>

            </div>

        </div>

    </header>

    <!-- NOTIFIKASI BERHASIL -->

    <?php if (isset($_GET['success']) &&
              $_GET['success'] == 1): ?>

        <div class="alert-success">

            <i class="fa-solid fa-circle-check"></i>

            Pemeriksaan berhasil disimpan.
            Rekam medis, tindakan medis, dan resep
            telah tersimpan untuk proses selanjutnya.

        </div>

    <?php endif; ?>

    <!-- NOTIFIKASI ERROR -->

    <?php if ($pesan != ''): ?>

        <div class="alert-error">

            <i class="fa-solid fa-circle-exclamation"></i>

            <?= e($pesan); ?>

        </div>

    <?php endif; ?>

    <?php if ($id == 0 || !$data): ?>

    <!-- ANTREAN PASIEN -->

    <section class="table-card">

        <div class="table-header">

            <div>

                <h2>Antrean Pemeriksaan</h2>

                <p>
                    Daftar pasien <?= e($nama_poli); ?>
                    yang menunggu pemeriksaan
                </p>

            </div>

            <i class="fa-solid fa-stethoscope"></i>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>No.</th>
                        <th>Nama Pasien</th>
                        <th>No. Antrean</th>
                        <th>Poli</th>
                        <th>Tanggal</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (mysqli_num_rows($pasien) > 0): ?>

                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($pasien)): ?>

                    <tr>

                        <td><?= $no++; ?></td>

                        <td><?= e($row['nama_pasien']); ?></td>

                        <td><?= e($row['no_antrian']); ?></td>

                        <td><?= e($row['nama_poli']); ?></td>

                        <td><?= e($row['tanggal_daftar']); ?></td>

                        <td>
                            <span class="status menunggu">
                                Menunggu
                            </span>
                        </td>

                        <td>

                            <a href="pemeriksaan.php?id=<?= (int)$row['id']; ?>"
                               class="btn-periksa">

                                <i class="fa-solid fa-stethoscope"></i>
                                Periksa

                            </a>

                        </td>

                    </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="7" class="empty">

                            Tidak ada pasien yang menunggu pemeriksaan.

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <?php else: ?>

    <!-- TOMBOL KEMBALI -->

    <a href="pemeriksaan.php" class="btn-kembali">

        <i class="fa-solid fa-arrow-left"></i>
        Kembali ke Antrean

    </a>

    <!-- IDENTITAS PASIEN -->

    <section class="info-pasien">

        <div class="info-title">

            <i class="fa-solid fa-id-card"></i>
            <h2>Identitas Pasien</h2>

        </div>

        <div class="info-grid">

            <div>
                <small>Nama Pasien</small>
                <strong><?= e($data['nama_pasien']); ?></strong>
            </div>

            <div>
                <small>Nomor Antrean</small>
                <strong><?= e($data['no_antrian']); ?></strong>
            </div>

            <div>
                <small>Poli</small>
                <strong><?= e($data['nama_poli']); ?></strong>
            </div>

            <div>
                <small>Tanggal Daftar</small>
                <strong><?= e($data['tanggal_daftar']); ?></strong>
            </div>

            <div>
                <small>Jenis Kunjungan</small>
                <strong><?= e($data['jenis_kunjungan']); ?></strong>
            </div>

            <div>
                <small>Jenis Penjamin</small>
                <strong><?= e($data['jenis_penjamin']); ?></strong>
            </div>

            <div>
                <small>Status</small>
                <strong><?= e($data['status']); ?></strong>
            </div>

        </div>

    </section>

    <!-- FORM PEMERIKSAAN -->

    <section class="form-card">

        <div class="form-heading">

            <i class="fa-solid fa-notes-medical"></i>

            <div>

                <h2>Form Pemeriksaan</h2>

                <p>Masukkan hasil pemeriksaan pasien</p>

            </div>

        </div>

        <form method="POST">

            <input type="hidden"
                   name="token"
                   value="<?= e($_SESSION['token_pemeriksaan']); ?>">

            <div class="form-group">

                <label>Keluhan Pasien</label>

                <textarea name="keluhan"
                          rows="3"
                          required><?= e($_POST['keluhan'] ?? $data['keluhan_awal'] ?? ''); ?></textarea>

            </div>

            <div class="form-group">

                <label>Hasil Pemeriksaan</label>

                <textarea name="hasil_pemeriksaan"
                          rows="4"
                          placeholder="Masukkan hasil pemeriksaan..."
                          required><?= e($_POST['hasil_pemeriksaan'] ?? ''); ?></textarea>

            </div>

            <div class="form-group">

                <label>Diagnosis</label>

                <textarea name="diagnosis"
                          rows="3"
                          placeholder="Masukkan diagnosis..."
                          required><?= e($_POST['diagnosis'] ?? ''); ?></textarea>

            </div>

            <div class="form-group">

                <label>Catatan Tindakan Medis</label>

                <textarea name="tindakan"
                          rows="3"
                          placeholder="Jelaskan tindakan yang dilakukan..."
                          required><?= e($_POST['tindakan'] ?? ''); ?></textarea>

            </div>

            <div class="form-group">

                <label>Catatan Dokter</label>

                <textarea name="catatan_dokter"
                          rows="3"
                          placeholder="Catatan tambahan..."><?= e($_POST['catatan_dokter'] ?? ''); ?></textarea>

            </div>

            <!-- TINDAKAN MEDIS -->

            <div class="resep-section">

                <div class="resep-heading">

                    <div>

                        <h2>
                            <i class="fa-solid fa-kit-medical"></i>
                            Tindakan Medis
                        </h2>

                        <p>
                            Pilih tindakan medis sesuai poli.
                            Tarif otomatis masuk ke tagihan.
                        </p>

                    </div>

                    <button type="button"
                            class="btn-tambah-obat"
                            onclick="tambahTindakan()">

                        <i class="fa-solid fa-plus"></i>
                        Tambah Tindakan

                    </button>

                </div>

                <div id="daftar-tindakan"></div>

                <div class="total-tindakan">

                    <strong>Total Biaya Tindakan</strong>

                    <h2 id="total-tindakan">Rp 0</h2>

                </div>

            </div>

            <!-- RESEP OBAT -->

            <div class="resep-section">

                <div class="resep-heading">

                    <div>

                        <h2>
                            <i class="fa-solid fa-prescription"></i>
                            Resep Obat
                        </h2>

                        <p>
                            Tambahkan obat jika diperlukan.
                            Resep dikirim ke apoteker.
                        </p>

                    </div>

                    <button type="button"
                            class="btn-tambah-obat"
                            onclick="tambahObat()">

                        <i class="fa-solid fa-plus"></i>
                        Tambah Obat

                    </button>

                </div>

                <div id="daftar-resep"></div>

            </div>

            <!-- TOMBOL FORM -->

            <div class="form-actions">

                <a href="pemeriksaan.php"
                   class="btn-batal">

                    Batal

                </a>

                <button type="submit"
                        class="btn-simpan">

                    <i class="fa-solid fa-floppy-disk"></i>
                    Simpan Pemeriksaan

                </button>

            </div>

        </form>

    </section>

    <?php endif; ?>

</main>

<!-- TEMPLATE TINDAKAN MEDIS -->

<template id="template-tindakan">

    <div class="obat-item tindakan-item">

        <div class="obat-header">

            <strong>Detail Tindakan</strong>

            <button type="button"
                    class="btn-hapus-obat"
                    onclick="this.closest('.tindakan-item').remove(); hitungTindakan();">

                <i class="fa-solid fa-trash"></i>
                Hapus

            </button>

        </div>

        <div class="form-group">

            <label>Jenis Tindakan</label>

            <select name="tindakan_id[]"
                    onchange="hitungTindakan()"
                    required>

                <option value="">
                    Pilih tindakan medis
                </option>

                <?php foreach ($daftar_tindakan as $t): ?>

                    <option
                        value="<?= (int)$t['id']; ?>"
                        data-tarif="<?= (float)$t['tarif']; ?>">

                        <?= e($t['nama_tindakan']); ?>
                        - <?= rupiah($t['tarif']); ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="form-group">

            <label>Jumlah Tindakan</label>

            <input type="number"
                   name="jumlah_tindakan[]"
                   min="1"
                   value="1"
                   oninput="hitungTindakan()"
                   required>

        </div>

        <div class="form-group">

            <label>Subtotal</label>

            <strong class="subtotal-tindakan">
                Rp 0
            </strong>

        </div>

    </div>

</template>

<!-- TEMPLATE OBAT -->

<template id="template-obat">

    <div class="obat-item">

        <div class="obat-header">

            <strong>Detail Obat</strong>

            <button type="button"
                    class="btn-hapus-obat"
                    onclick="this.closest('.obat-item').remove()">

                <i class="fa-solid fa-trash"></i>
                Hapus

            </button>

        </div>

        <div class="form-group">

            <label>Nama Obat</label>

            <select name="obat_id[]" required>

                <option value="">Pilih obat</option>

                <?php foreach ($daftar_obat as $o): ?>

                    <option value="<?= (int)$o['id']; ?>">

                        <?= e($o['nama_obat']); ?>
                        - <?= e($o['satuan']); ?>
                        (Stok: <?= (int)$o['stok']; ?>)

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="resep-grid">

            <div class="form-group">

                <label>Jumlah Obat</label>

                <input type="number"
                       name="jumlah[]"
                       min="1"
                       placeholder="Jumlah"
                       required>

            </div>

            <div class="form-group">

                <label>Dosis</label>

                <input type="text"
                       name="dosis[]"
                       placeholder="Masukkan dosis"
                       required>

            </div>

        </div>

        <div class="form-group">

            <label>Aturan Pakai</label>

            <input type="text"
                   name="aturan_pakai[]"
                   placeholder="Masukkan aturan pakai"
                   required>

        </div>

    </div>

</template>

<script>

// TAMBAH OBAT

function tambahObat() {

    const template = document.getElementById(
        'template-obat'
    );

    const container = document.getElementById(
        'daftar-resep'
    );

    container.appendChild(
        template.content.cloneNode(true)
    );
}

// TAMBAH TINDAKAN

function tambahTindakan() {

    const template = document.getElementById(
        'template-tindakan'
    );

    const container = document.getElementById(
        'daftar-tindakan'
    );

    container.appendChild(
        template.content.cloneNode(true)
    );

    hitungTindakan();
}

// FORMAT RUPIAH

function rupiah(angka) {

    return 'Rp ' + angka.toLocaleString('id-ID');
}

// HITUNG BIAYA TINDAKAN

function hitungTindakan() {

    let total = 0;

    document.querySelectorAll('.tindakan-item')
        .forEach(function(item) {

        const select = item.querySelector(
            '[name="tindakan_id[]"]'
        );

        const jumlah = item.querySelector(
            '[name="jumlah_tindakan[]"]'
        );

        const option = select.options[
            select.selectedIndex
        ];

        const tarif = Number(
            option?.dataset.tarif || 0
        );

        const qty = Math.max(
            0, Number(jumlah.value || 0)
        );

        const subtotal = tarif * qty;

        item.querySelector('.subtotal-tindakan')
            .textContent = rupiah(subtotal);

        total += subtotal;
    });

    document.getElementById('total-tindakan')
        .textContent = rupiah(total);
}

</script>

</body>
</html>