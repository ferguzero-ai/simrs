<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

include '../config/database.php';

if (!isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'pasien') {

    header("Location: login_pasien.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$error = '';

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function namaHari($tanggal)
{
    $hari = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu'
    ];

    return $hari[date('l', strtotime($tanggal))];
}

// ===============================
// DATA PASIEN
// ===============================

$stmt = mysqli_prepare($koneksi, "
    SELECT * FROM pasien
    WHERE user_id = ?
");

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$pasien = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt)
);

mysqli_stmt_close($stmt);

if (!$pasien) {
    die("Data pasien tidak ditemukan.");
}

$pasien_id = (int) $pasien['id'];

// ===============================
// DAFTAR POLI
// ===============================

$poli = mysqli_query($koneksi, "
    SELECT * FROM poli
    WHERE status = 'Aktif'
    ORDER BY nama_poli ASC
");

// ===============================
// DAFTAR DOKTER
// ===============================

$dokter = mysqli_query($koneksi, "
    SELECT dokter.*, poli.nama_poli
    FROM dokter
    JOIN poli ON dokter.poli_id = poli.id
    WHERE dokter.status = 'Aktif'
    AND poli.status = 'Aktif'
    ORDER BY dokter.nama_dokter ASC
");

// ===============================
// CEK JADWAL DAN KUOTA
// ===============================

if (isset($_GET['cek_jadwal'])) {

    $dokter_id = (int) ($_GET['dokter_id'] ?? 0);
    $tanggal = $_GET['tanggal'] ?? '';

    $hasil = [];

    if ($dokter_id > 0 &&
        $tanggal >= date('Y-m-d') &&
        strtotime($tanggal) !== false) {

        $hari = namaHari($tanggal);

        $stmt = mysqli_prepare($koneksi, "
            SELECT * FROM jadwal_dokter
            WHERE dokter_id = ?
            AND hari = ?
            AND status = 'Aktif'
            ORDER BY jam_mulai ASC
        ");

        mysqli_stmt_bind_param(
            $stmt, "is", $dokter_id, $hari
        );

        mysqli_stmt_execute($stmt);

        $jadwal = mysqli_stmt_get_result($stmt);

        while ($j = mysqli_fetch_assoc($jadwal)) {

            $mulai = strtotime(
                $tanggal . ' ' . $j['jam_mulai']
            );

            $selesai = strtotime(
                $tanggal . ' ' . $j['jam_selesai']
            );

            while ($mulai + 1800 <= $selesai) {

                $jam = date('H:i:s', $mulai);

                if ($mulai > time()) {

                    $cek = mysqli_prepare($koneksi, "
                        SELECT COUNT(*) AS jumlah
                        FROM pendaftaran
                        WHERE dokter_id = ?
                        AND tanggal_daftar = ?
                        AND jam_periksa = ?
                        AND LOWER(status) <> 'batal'
                    ");

                    mysqli_stmt_bind_param(
                        $cek, "iss",
                        $dokter_id, $tanggal, $jam
                    );

                    mysqli_stmt_execute($cek);

                    $data = mysqli_fetch_assoc(
                        mysqli_stmt_get_result($cek)
                    );

                    $sisa = max(
                        0,
                        3 - (int) $data['jumlah']
                    );

                    mysqli_stmt_close($cek);

                    $hasil[] = [
                        'jam' => $jam,
                        'sisa' => $sisa
                    ];
                }

                $mulai += 1800;
            }
        }

        mysqli_stmt_close($stmt);
    }

    header('Content-Type: application/json');
    echo json_encode($hasil);
    exit();
}

// ===============================
// PROSES PENDAFTARAN
// ===============================

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $poli_id = (int) ($_POST['poli_id'] ?? 0);
    $dokter_id = (int) ($_POST['dokter_id'] ?? 0);

    $tanggal = $_POST['tanggal'] ?? '';
    $jam = $_POST['jam'] ?? '';

    $keluhan = trim($_POST['keluhan_awal'] ?? '');

    $jenis_kunjungan = $_POST['jenis_kunjungan'] ?? '';
    $jenis_layanan = $_POST['jenis_layanan'] ?? '';
    $jenis_penjamin = $_POST['jenis_penjamin'] ?? '';

    $nomor_bpjs = trim($_POST['nomor_bpjs'] ?? '');
    $nomor_rujukan = trim($_POST['nomor_rujukan'] ?? '');

    $pilihan_kunjungan = [
        'Baru',
        'Lama',
        'Rujukan'
    ];

    $pilihan_layanan = [
        'Konsultasi Dokter',
        'Pemeriksaan Kesehatan',
        'Kontrol Ulang'
    ];

    $pilihan_penjamin = [
        'Umum',
        'BPJS',
        'Asuransi Swasta'
    ];

    if (!$poli_id || !$dokter_id ||
        !$tanggal || !$jam || !$keluhan ||
        !$jenis_kunjungan || !$jenis_layanan ||
        !$jenis_penjamin) {

        $error = "Lengkapi seluruh data pendaftaran.";

    } elseif (
        !in_array($jenis_kunjungan, $pilihan_kunjungan, true) ||
        !in_array($jenis_layanan, $pilihan_layanan, true) ||
        !in_array($jenis_penjamin, $pilihan_penjamin, true)
    ) {

        $error = "Pilihan pendaftaran tidak valid.";

    } elseif ($tanggal < date('Y-m-d') ||
              strtotime($tanggal) === false) {

        $error = "Tanggal pemeriksaan tidak valid.";

    } elseif ($jenis_penjamin == 'BPJS' && !$nomor_bpjs) {

        $error = "Nomor BPJS wajib diisi.";

    } elseif ($jenis_kunjungan == 'Rujukan' && !$nomor_rujukan) {

        $error = "Nomor rujukan wajib diisi.";

    } else {

        $hari = namaHari($tanggal);

        // ===============================
        // PERIKSA DOKTER DAN POLI
        // ===============================

        $stmt = mysqli_prepare($koneksi, "
            SELECT dokter.id,
                   dokter.nama_dokter,
                   poli.nama_poli
            FROM dokter
            JOIN poli ON dokter.poli_id = poli.id
            WHERE dokter.id = ?
            AND dokter.poli_id = ?
            AND dokter.status = 'Aktif'
            AND poli.status = 'Aktif'
        ");

        mysqli_stmt_bind_param(
            $stmt, "ii", $dokter_id, $poli_id
        );

        mysqli_stmt_execute($stmt);

        $valid_dokter = mysqli_fetch_assoc(
            mysqli_stmt_get_result($stmt)
        );

        mysqli_stmt_close($stmt);

        if (!$valid_dokter) {

            $error = "Dokter tidak sesuai dengan poli.";

        } else {

            // ===============================
            // CEK JADWAL PRAKTIK
            // ===============================

            $stmt = mysqli_prepare($koneksi, "
                SELECT * FROM jadwal_dokter
                WHERE dokter_id = ?
                AND hari = ?
                AND status = 'Aktif'
                AND jam_mulai <= ?
                AND jam_selesai >= ADDTIME(?, '00:30:00')
                AND MOD(
                    TIME_TO_SEC(TIMEDIFF(?, jam_mulai)),
                    1800
                ) = 0
            ");

            mysqli_stmt_bind_param(
                $stmt, "issss",
                $dokter_id, $hari, $jam, $jam, $jam
            );

            mysqli_stmt_execute($stmt);

            $jadwal = mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmt)
            );

            mysqli_stmt_close($stmt);

            if (!$jadwal) {

                $error = "Dokter tidak praktik pada jadwal tersebut.";

            } elseif (strtotime($tanggal . ' ' . $jam) <= time()) {

                $error = "Jam pemeriksaan sudah terlewat.";

            } else {

                // ===============================
                // CEK PENDAFTARAN GANDA
                // ===============================

                $cekGanda = mysqli_prepare($koneksi, "
                    SELECT id FROM pendaftaran
                    WHERE pasien_id = ?
                    AND dokter_id = ?
                    AND poli_id = ?
                    AND tanggal_daftar = ?
                    AND jam_periksa = ?
                    AND LOWER(status) <> 'batal'
                    LIMIT 1
                ");

                mysqli_stmt_bind_param(
                    $cekGanda, "iiiss",
                    $pasien_id, $dokter_id, $poli_id, $tanggal, $jam
                );

                mysqli_stmt_execute($cekGanda);

                $sudahDaftar = mysqli_num_rows(
                    mysqli_stmt_get_result($cekGanda)
                ) > 0;

                mysqli_stmt_close($cekGanda);

                if ($sudahDaftar) {

                    $error = "Anda sudah terdaftar pada jadwal pemeriksaan ini. Pendaftaran ganda tidak diperbolehkan.";

                } else {

                    // ===============================
                    // CEK KUOTA PASIEN
                    // ===============================

                    $stmt = mysqli_prepare($koneksi, "
                        SELECT COUNT(*) AS jumlah
                        FROM pendaftaran
                        WHERE dokter_id = ?
                        AND tanggal_daftar = ?
                        AND jam_periksa = ?
                        AND LOWER(status) <> 'batal'
                    ");

                    mysqli_stmt_bind_param(
                        $stmt, "iss",
                        $dokter_id, $tanggal, $jam
                    );

                    mysqli_stmt_execute($stmt);

                    $data = mysqli_fetch_assoc(
                        mysqli_stmt_get_result($stmt)
                    );

                    mysqli_stmt_close($stmt);

                    if ((int) $data['jumlah'] >= 3) {

                        $error = "Kuota pada jam ini sudah penuh.";

                    } else {

                        // ===============================
                        // NOMOR ANTREAN OTOMATIS
                        // ===============================

                        $stmt = mysqli_prepare($koneksi, "
                            SELECT MAX(no_antrian) AS nomor
                            FROM pendaftaran
                            WHERE poli_id = ?
                            AND tanggal_daftar = ?
                        ");

                        mysqli_stmt_bind_param(
                            $stmt, "is", $poli_id, $tanggal
                        );

                        mysqli_stmt_execute($stmt);

                        $data = mysqli_fetch_assoc(
                            mysqli_stmt_get_result($stmt)
                        );

                        $no_antrian = (int) $data['nomor'] + 1;

                        mysqli_stmt_close($stmt);

                        $status = 'Menunggu';

                        // ===============================
                        // SIMPAN PENDAFTARAN
                        // ===============================

                        $stmt = mysqli_prepare($koneksi, "
                            INSERT INTO pendaftaran (
                                pasien_id,
                                dokter_id,
                                poli_id,
                                tanggal_daftar,
                                jam_periksa,
                                no_antrian,
                                keluhan_awal,
                                jenis_kunjungan,
                                jenis_layanan,
                                jenis_penjamin,
                                nomor_bpjs,
                                nomor_rujukan,
                                status
                            ) VALUES (
                                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                            )
                        ");

                        mysqli_stmt_bind_param(
                            $stmt,
                            "iiississsssss",
                            $pasien_id,
                            $dokter_id,
                            $poli_id,
                            $tanggal,
                            $jam,
                            $no_antrian,
                            $keluhan,
                            $jenis_kunjungan,
                            $jenis_layanan,
                            $jenis_penjamin,
                            $nomor_bpjs,
                            $nomor_rujukan,
                            $status
                        );

                        if (mysqli_stmt_execute($stmt)) {

                            // ===============================
                            // BUKTI PENDAFTARAN
                            // ===============================

                            $_SESSION['bukti_pendaftaran'] = [
                                'id' => mysqli_insert_id($koneksi),
                                'nama_pasien' => $pasien['nama_pasien'],
                                'no_antrian' => $no_antrian,
                                'nama_dokter' => $valid_dokter['nama_dokter'],
                                'nama_poli' => $valid_dokter['nama_poli'],
                                'tanggal' => $tanggal,
                                'jam' => $jam,
                                'jenis_kunjungan' => $jenis_kunjungan,
                                'jenis_layanan' => $jenis_layanan,
                                'jenis_penjamin' => $jenis_penjamin,
                                'status' => $status
                            ];

                            mysqli_stmt_close($stmt);

                            header("Location: pendaftaran.php?berhasil=1");
                            exit();

                        } else {

                            $error = "Pendaftaran gagal disimpan.";
                        }

                        mysqli_stmt_close($stmt);
                    }
                }
            }
        }
    }
}

// ===============================
// AMBIL BUKTI PENDAFTARAN
// ===============================

$bukti = null;

if (isset($_GET['berhasil']) &&
    isset($_SESSION['bukti_pendaftaran'])) {

    $bukti = $_SESSION['bukti_pendaftaran'];

    unset($_SESSION['bukti_pendaftaran']);
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Pendaftaran Pasien</title>

    <link rel="stylesheet"
          href="../assets/css/pendaftaran_pasien.css">
</head>

<body>

<div class="container">

    <a href="dashboard.php" class="btn-back">
        ← Kembali ke Dashboard
    </a>

    <?php if ($bukti): ?>

        <div class="success-card">

            <div class="success-icon">✓</div>

            <h2>Pendaftaran Berhasil</h2>

            <p class="success-description">
                Pendaftaran berobat Anda telah berhasil
                disimpan. Silakan datang sesuai jadwal pemeriksaan.
            </p>

            <div class="queue-box">

                <span>Nomor Antrean</span>

                <h1>
                    <?= str_pad(
                        $bukti['no_antrian'],
                        3,
                        '0',
                        STR_PAD_LEFT
                    ) ?>
                </h1>

            </div>

            <div class="receipt">

                <h3>Detail Pendaftaran</h3>

                <div class="receipt-row">
                    <span>Nama Pasien</span>
                    <strong><?= e($bukti['nama_pasien']) ?></strong>
                </div>

                <div class="receipt-row">
                    <span>Poli Tujuan</span>
                    <strong><?= e($bukti['nama_poli']) ?></strong>
                </div>

                <div class="receipt-row">
                    <span>Dokter</span>
                    <strong><?= e($bukti['nama_dokter']) ?></strong>
                </div>

                <div class="receipt-row">
                    <span>Tanggal Pemeriksaan</span>
                    <strong>
                        <?= date('d-m-Y', strtotime($bukti['tanggal'])) ?>
                    </strong>
                </div>

                <div class="receipt-row">
                    <span>Jam Pemeriksaan</span>
                    <strong>
                        <?= e(substr($bukti['jam'], 0, 5)) ?> WIB
                    </strong>
                </div>

                <div class="receipt-row">
                    <span>Jenis Kunjungan</span>
                    <strong><?= e($bukti['jenis_kunjungan']) ?></strong>
                </div>

                <div class="receipt-row">
                    <span>Jenis Layanan</span>
                    <strong><?= e($bukti['jenis_layanan']) ?></strong>
                </div>

                <div class="receipt-row">
                    <span>Penjamin</span>
                    <strong><?= e($bukti['jenis_penjamin']) ?></strong>
                </div>

                <div class="receipt-row">
                    <span>Status</span>
                    <strong class="status-menunggu">
                        <?= e($bukti['status']) ?>
                    </strong>
                </div>

            </div>

            <a href="antrean.php" class="btn-antrean">
                Lihat Antrean Saya
            </a>

            <a href="dashboard.php" class="btn-dashboard">
                Kembali ke Dashboard
            </a>

        </div>

    <?php else: ?>

        <h1>Pendaftaran Berobat</h1>

        <p>Silakan lengkapi data pendaftaran pemeriksaan.</p>

        <?php if ($error != ''): ?>

            <div class="alert-error">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <form method="POST" id="formPendaftaran">

            <h3>Data Pasien</h3>

            <label>Nama Lengkap</label>

            <input type="text"
                   value="<?= e($pasien['nama_pasien']) ?>"
                   readonly>

            <label>NIK</label>

            <input type="text"
                   value="<?= e($pasien['nik']) ?>"
                   readonly>

            <h3>Data Pemeriksaan</h3>

            <label>Poli Tujuan</label>

            <select name="poli_id" id="poli" required>

                <option value="">Pilih Poli</option>

                <?php while ($p = mysqli_fetch_assoc($poli)): ?>

                    <option value="<?= $p['id'] ?>"
                        <?= ($_POST['poli_id'] ?? '') == $p['id']
                            ? 'selected' : '' ?>>

                        <?= e($p['nama_poli']) ?>

                    </option>

                <?php endwhile; ?>

            </select>

            <label>Dokter</label>

            <select name="dokter_id" id="dokter" required>

                <option value="">Pilih Dokter</option>

                <?php while ($d = mysqli_fetch_assoc($dokter)): ?>

                    <option
                        value="<?= $d['id'] ?>"
                        data-poli="<?= $d['poli_id'] ?>"
                        <?= ($_POST['dokter_id'] ?? '') == $d['id']
                            ? 'selected' : '' ?>>

                        <?= e($d['nama_dokter']) ?>

                    </option>

                <?php endwhile; ?>

            </select>

            <label>Tanggal Pemeriksaan</label>

            <input type="date"
                   name="tanggal"
                   id="tanggal"
                   min="<?= date('Y-m-d') ?>"
                   value="<?= e($_POST['tanggal'] ?? '') ?>"
                   required>

            <label>Jam Pemeriksaan</label>

            <select name="jam" id="jam" required>

                <option value="">
                    Pilih Jam Pemeriksaan
                </option>

            </select>

            <small id="infoJadwal"></small>

            <label>Keluhan Awal</label>

            <textarea name="keluhan_awal"
                      placeholder="Masukkan keluhan awal"
                      required><?= e($_POST['keluhan_awal'] ?? '') ?></textarea>

            <h3>Informasi Kunjungan</h3>

            <label>Jenis Kunjungan</label>

            <select name="jenis_kunjungan"
                    id="kunjungan" required>

                <option value="">Pilih Jenis Kunjungan</option>

                <option value="Baru"
                    <?= ($_POST['jenis_kunjungan'] ?? '') == 'Baru'
                        ? 'selected' : '' ?>>
                    Pasien Baru
                </option>

                <option value="Lama"
                    <?= ($_POST['jenis_kunjungan'] ?? '') == 'Lama'
                        ? 'selected' : '' ?>>
                    Pasien Lama
                </option>

                <option value="Rujukan"
                    <?= ($_POST['jenis_kunjungan'] ?? '') == 'Rujukan'
                        ? 'selected' : '' ?>>
                    Pasien Rujukan
                </option>

            </select>

            <div id="dataRujukan" style="display:none;">

                <label>Nomor Rujukan</label>

                <input type="text"
                       name="nomor_rujukan"
                       id="nomor_rujukan"
                       placeholder="Masukkan nomor rujukan"
                       value="<?= e($_POST['nomor_rujukan'] ?? '') ?>">

            </div>

            <label>Jenis Layanan</label>

            <select name="jenis_layanan" required>

                <option value="">Pilih Layanan</option>

                <option value="Konsultasi Dokter"
                    <?= ($_POST['jenis_layanan'] ?? '') == 'Konsultasi Dokter'
                        ? 'selected' : '' ?>>
                    Konsultasi Dokter
                </option>

                <option value="Pemeriksaan Kesehatan"
                    <?= ($_POST['jenis_layanan'] ?? '') == 'Pemeriksaan Kesehatan'
                        ? 'selected' : '' ?>>
                    Pemeriksaan Kesehatan
                </option>

                <option value="Kontrol Ulang"
                    <?= ($_POST['jenis_layanan'] ?? '') == 'Kontrol Ulang'
                        ? 'selected' : '' ?>>
                    Kontrol Ulang
                </option>

            </select>

            <label>Jenis Penjamin</label>

            <select name="jenis_penjamin"
                    id="penjamin" required>

                <option value="">Pilih Penjamin</option>

                <option value="Umum"
                    <?= ($_POST['jenis_penjamin'] ?? '') == 'Umum'
                        ? 'selected' : '' ?>>
                    Umum (Mandiri)
                </option>

                <option value="BPJS"
                    <?= ($_POST['jenis_penjamin'] ?? '') == 'BPJS'
                        ? 'selected' : '' ?>>
                    BPJS Kesehatan
                </option>

                <option value="Asuransi Swasta"
                    <?= ($_POST['jenis_penjamin'] ?? '') == 'Asuransi Swasta'
                        ? 'selected' : '' ?>>
                    Asuransi Swasta
                </option>

            </select>

            <div id="dataBPJS" style="display:none;">

                <label>Nomor BPJS</label>

                <input type="text"
                       name="nomor_bpjs"
                       id="nomor_bpjs"
                       placeholder="Masukkan nomor BPJS"
                       value="<?= e($_POST['nomor_bpjs'] ?? '') ?>">

            </div>

            <button type="submit" id="btnKonfirmasi">
                Konfirmasi Pendaftaran
            </button>

        </form>

    <?php endif; ?>

</div>

<script>

const poli = document.getElementById('poli');
const dokter = document.getElementById('dokter');
const tanggal = document.getElementById('tanggal');
const jam = document.getElementById('jam');
const info = document.getElementById('infoJadwal');

if (poli && dokter && tanggal && jam) {

    const daftarDokter = Array.from(dokter.options)
        .filter(option => option.value !== '')
        .map(option => option.cloneNode(true));

    const dokterAwal = dokter.value;

    const jamAwal = <?= json_encode($_POST['jam'] ?? '') ?>;

    let permintaan = 0;

    function resetJam() {

        jam.innerHTML =
            '<option value="">Pilih Jam Pemeriksaan</option>';

        info.textContent = '';
    }

    function filterDokter() {

        dokter.innerHTML =
            '<option value="">Pilih Dokter</option>';

        daftarDokter.forEach(option => {

            if (option.dataset.poli === poli.value) {

                dokter.appendChild(option.cloneNode(true));
            }
        });

        resetJam();
    }

    async function cekJadwal() {

        const nomorPermintaan = ++permintaan;

        resetJam();

        if (!dokter.value || !tanggal.value) {
            return;
        }

        info.textContent = 'Memeriksa jadwal praktik...';

        const url =
            'pendaftaran.php?cek_jadwal=1'
            + '&dokter_id=' + encodeURIComponent(dokter.value)
            + '&tanggal=' + encodeURIComponent(tanggal.value);

        try {

            const response = await fetch(url);

            if (!response.ok) {
                throw new Error('Gagal memuat jadwal');
            }

            const data = await response.json();

            if (nomorPermintaan !== permintaan) {
                return;
            }

            if (data.length === 0) {

                info.textContent =
                    'Dokter tidak praktik atau jadwal sudah lewat.';

                return;
            }

            let tersedia = 0;

            data.forEach(item => {

                const option = document.createElement('option');

                option.value = item.jam;

                option.textContent =
                    item.jam.substring(0, 5)
                    + ' - Sisa '
                    + item.sisa
                    + ' pasien';

                if (item.sisa <= 0) {

                    option.disabled = true;

                    option.textContent =
                        item.jam.substring(0, 5) + ' - Penuh';

                } else {

                    tersedia++;
                }

                jam.appendChild(option);
            });

            if (jamAwal) {
                jam.value = jamAwal;
            }

            info.textContent = tersedia > 0
                ? 'Pilih jam pemeriksaan yang tersedia.'
                : 'Seluruh kuota jadwal sudah penuh.';

        } catch (error) {

            info.textContent = 'Gagal memuat jadwal praktik.';
        }
    }

    poli.addEventListener('change', function() {

        permintaan++;
        filterDokter();
    });

    dokter.addEventListener('change', cekJadwal);

    tanggal.addEventListener('change', cekJadwal);

    filterDokter();

    if (dokterAwal) {

        dokter.value = dokterAwal;
        cekJadwal();
    }

    // ===============================
    // PENJAMIN BPJS
    // ===============================

    const penjamin = document.getElementById('penjamin');

    const kunjungan = document.getElementById('kunjungan');

    function aturPenjamin() {

        const bpjs = penjamin.value === 'BPJS';

        document.getElementById('dataBPJS')
            .style.display = bpjs ? 'block' : 'none';

        const inputBPJS = document.getElementById('nomor_bpjs');

        inputBPJS.required = bpjs;
        inputBPJS.disabled = !bpjs;
    }

    // ===============================
    // PASIEN RUJUKAN
    // ===============================

    function aturRujukan() {

        const rujukan = kunjungan.value === 'Rujukan';

        document.getElementById('dataRujukan')
            .style.display = rujukan ? 'block' : 'none';

        const inputRujukan =
            document.getElementById('nomor_rujukan');

        inputRujukan.required = rujukan;
        inputRujukan.disabled = !rujukan;
    }

    penjamin.addEventListener('change', aturPenjamin);

    kunjungan.addEventListener('change', aturRujukan);

    aturPenjamin();
    aturRujukan();

    // ===============================
    // KONFIRMASI PENDAFTARAN
    // ===============================

    document.getElementById('formPendaftaran')
        .addEventListener('submit', function(event) {

            if (!confirm('Yakin ingin melakukan pendaftaran?')) {

                event.preventDefault();
                return;
            }

            const tombol = document.getElementById('btnKonfirmasi');

            tombol.disabled = true;
            tombol.textContent = 'Memproses Pendaftaran...';
        });
}

</script>

</body>
</html>