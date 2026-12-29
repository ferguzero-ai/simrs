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

/* ==========================
   FUNGSI
========================== */

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($value) {
    return 'Rp ' . number_format($value, 0, ',', '.');
}

function kembali($pesan, $tipe = 'success') {
    $_SESSION['obat_pesan'] = $pesan;
    $_SESSION['obat_tipe'] = $tipe;

    header("Location: data_obat.php");
    exit();
}

if (empty($_SESSION['csrf_obat'])) {
    $_SESSION['csrf_obat'] = bin2hex(random_bytes(32));
}

/* ==========================
   PROSES TAMBAH DAN EDIT
========================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['csrf_obat'],
        $_POST['csrf'] ?? ''
    )) {
        kembali('Permintaan tidak valid.', 'error');
    }

    $aksi = $_POST['aksi'] ?? '';

    try {

        if ($aksi === 'simpan') {

            $id = (int)($_POST['id'] ?? 0);

            $kode = trim($_POST['kode_obat'] ?? '');
            $nama = trim($_POST['nama_obat'] ?? '');
            $jenis = trim($_POST['jenis_obat'] ?? '');
            $kategori = trim($_POST['kategori'] ?? '');
            $satuan = trim($_POST['satuan'] ?? '');

            $stok = filter_var(
                $_POST['stok'] ?? '',
                FILTER_VALIDATE_INT
            );

            $harga = $_POST['harga'] ?? '';

            $tanggal = !empty($_POST['tanggal_kedaluwarsa'])
                ? $_POST['tanggal_kedaluwarsa']
                : null;

            $status = $_POST['status'] ?? 'aktif';

            if (
                $kode === '' ||
                $nama === '' ||
                $kategori === '' ||
                $satuan === '' ||
                $stok === false ||
                $stok < 0 ||
                !is_numeric($harga) ||
                $harga < 0 ||
                !in_array($status, ['aktif', 'nonaktif'], true)
            ) {
                kembali('Data obat tidak valid.', 'error');
            }

            if (
                strlen($kode) > 20 ||
                strlen($nama) > 100 ||
                strlen($jenis) > 50 ||
                strlen($kategori) > 50 ||
                strlen($satuan) > 20
            ) {
                kembali('Panjang data melebihi batas.', 'error');
            }

            // CEK KODE OBAT DUPLIKAT

            $cek = $koneksi->prepare(
                "SELECT id FROM obat
                 WHERE kode_obat = ? AND id <> ?"
            );

            $cek->bind_param("si", $kode, $id);
            $cek->execute();

            if ($cek->get_result()->num_rows > 0) {
                kembali('Kode obat sudah digunakan.', 'error');
            }

            if ($id > 0) {

                // UPDATE OBAT

                $stmt = $koneksi->prepare(
                    "UPDATE obat SET
                        kode_obat = ?,
                        nama_obat = ?,
                        jenis_obat = ?,
                        kategori = ?,
                        satuan = ?,
                        stok = ?,
                        harga = ?,
                        tanggal_kedaluwarsa = ?,
                        status = ?
                     WHERE id = ?"
                );

                $stmt->bind_param(
                    "sssssidssi",
                    $kode,
                    $nama,
                    $jenis,
                    $kategori,
                    $satuan,
                    $stok,
                    $harga,
                    $tanggal,
                    $status,
                    $id
                );

                $stmt->execute();

                kembali('Data obat berhasil diperbarui.');

            } else {

                // TAMBAH OBAT

                $stmt = $koneksi->prepare(
                    "INSERT INTO obat (
                        kode_obat,
                        nama_obat,
                        jenis_obat,
                        kategori,
                        satuan,
                        stok,
                        harga,
                        tanggal_kedaluwarsa,
                        status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "sssssidss",
                    $kode,
                    $nama,
                    $jenis,
                    $kategori,
                    $satuan,
                    $stok,
                    $harga,
                    $tanggal,
                    $status
                );

                $stmt->execute();

                kembali('Obat baru berhasil ditambahkan.');
            }
        }

        /* ==========================
           AKTIFKAN / NONAKTIFKAN
        ========================== */

        if ($aksi === 'ubah_status') {

            $id = (int)($_POST['id'] ?? 0);

            $stmt = $koneksi->prepare(
                "UPDATE obat
                 SET status = CASE
                    WHEN status = 'aktif'
                    THEN 'nonaktif'
                    ELSE 'aktif'
                 END
                 WHERE id = ?"
            );

            $stmt->bind_param("i", $id);
            $stmt->execute();

            kembali('Status obat berhasil diubah.');
        }

    } catch (mysqli_sql_exception $ex) {

        kembali(
            'Gagal menyimpan data obat. Periksa kembali data yang dimasukkan.',
            'error'
        );
    }
}

/* ==========================
   NOTIFIKASI
========================== */

$pesan = $_SESSION['obat_pesan'] ?? '';
$tipe = $_SESSION['obat_tipe'] ?? '';

unset(
    $_SESSION['obat_pesan'],
    $_SESSION['obat_tipe']
);

/* ==========================
   RINGKASAN OBAT
========================== */

$ringkasan = $koneksi->query(
    "SELECT
        COUNT(*) AS total,

        COALESCE(SUM(status = 'aktif'), 0)
        AS aktif,

        COALESCE(SUM(
            stok <= 10 AND status = 'aktif'
        ), 0) AS menipis,

        COALESCE(SUM(
            tanggal_kedaluwarsa <= DATE_ADD(
                CURDATE(), INTERVAL 30 DAY
            )
            AND status = 'aktif'
        ), 0) AS kedaluwarsa

     FROM obat"
)->fetch_assoc();

/* ==========================
   PENCARIAN DAN FILTER
========================== */

$cari = trim($_GET['cari'] ?? '');
$kategoriFilter = trim($_GET['kategori'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$sql = "SELECT * FROM obat WHERE 1=1";

$types = "";
$params = [];

if ($cari !== '') {

    $sql .= " AND (
        nama_obat LIKE ?
        OR kode_obat LIKE ?
    )";

    $keyword = "%$cari%";

    $types .= "ss";
    $params[] = $keyword;
    $params[] = $keyword;
}

if ($kategoriFilter !== '') {

    $sql .= " AND kategori = ?";
    $types .= "s";
    $params[] = $kategoriFilter;
}

if (in_array($statusFilter, ['aktif', 'nonaktif'], true)) {

    $sql .= " AND status = ?";
    $types .= "s";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY id DESC";

$stmt = $koneksi->prepare($sql);

if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$dataObat = $stmt->get_result();

/* ==========================
   DATA KATEGORI
========================== */

$kategoriList = $koneksi->query(
    "SELECT DISTINCT kategori
     FROM obat
     ORDER BY kategori ASC"
);

/* ==========================
   DATA EDIT
========================== */

$edit = null;

if (isset($_GET['edit'])) {

    $idEdit = (int)$_GET['edit'];

    $stmt = $koneksi->prepare(
        "SELECT * FROM obat WHERE id = ?"
    );

    $stmt->bind_param("i", $idEdit);
    $stmt->execute();

    $edit = $stmt->get_result()->fetch_assoc();
}

$bukaForm = isset($_GET['tambah']) || $edit !== null;

$namaApoteker = $_SESSION['nama'] ?? 'Apoteker';
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Data Obat | SIMRS</title>

    <link rel="stylesheet"
          href="../assets/css/data_obat.css">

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

            <a href="data_obat.php" class="active">
                Data Obat
            </a>

            <a href="histori_pelayanan.php">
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
                <h2>Data Obat</h2>
                <p>Manajemen persediaan obat rumah sakit</p>
            </div>

            <div class="user">
                <div class="avatar">A</div>

                <div>
                    <strong><?= e($namaApoteker) ?></strong>
                    <small>Apoteker</small>
                </div>
            </div>

        </header>

        <!-- NOTIFIKASI -->

        <?php if ($pesan): ?>

            <div class="alert <?= e($tipe) ?>">
                <?= e($pesan) ?>
            </div>

        <?php endif; ?>

        <!-- HEADER HALAMAN -->

        <section class="page-header">

            <div>
                <h1>Manajemen Obat</h1>

                <p>
                    Kelola data obat, harga, stok,
                    dan masa kedaluwarsa.
                </p>
            </div>

            <a href="?tambah=1" class="btn primary">
                + Tambah Obat
            </a>

        </section>

        <!-- KARTU RINGKASAN -->

        <section class="stats">

            <div class="stat-card">

                <span>Total Obat</span>

                <h2><?= (int)$ringkasan['total'] ?></h2>

                <small>Seluruh jenis obat</small>

            </div>

            <div class="stat-card">

                <span>Obat Aktif</span>

                <h2><?= (int)$ringkasan['aktif'] ?></h2>

                <small>Obat yang tersedia di sistem</small>

            </div>

            <div class="stat-card warning">

                <span>Stok Menipis</span>

                <h2><?= (int)$ringkasan['menipis'] ?></h2>

                <small>Stok 10 atau kurang</small>

            </div>

            <div class="stat-card danger">

                <span>Kedaluwarsa</span>

                <h2><?= (int)$ringkasan['kedaluwarsa'] ?></h2>

                <small>Sudah atau 30 hari lagi</small>

            </div>

        </section>

        <!-- FORM TAMBAH / EDIT -->

        <?php if ($bukaForm): ?>

        <section class="panel">

            <div class="panel-title">

                <h2>
                    <?= $edit ? 'Edit Obat' : 'Tambah Obat' ?>
                </h2>

                <a href="data_obat.php" class="close">
                    Tutup
                </a>

            </div>

            <form method="POST" class="form-grid">

                <input type="hidden"
                       name="csrf"
                       value="<?= e($_SESSION['csrf_obat']) ?>">

                <input type="hidden"
                       name="aksi"
                       value="simpan">

                <input type="hidden"
                       name="id"
                       value="<?= (int)($edit['id'] ?? 0) ?>">

                <div class="field">

                    <label>Kode Obat</label>

                    <input type="text"
                           name="kode_obat"
                           maxlength="20"
                           value="<?= e($edit['kode_obat'] ?? '') ?>"
                           placeholder="Contoh: OBT001"
                           required>

                </div>

                <div class="field">

                    <label>Nama Obat</label>

                    <input type="text"
                           name="nama_obat"
                           maxlength="100"
                           value="<?= e($edit['nama_obat'] ?? '') ?>"
                           placeholder="Masukkan nama obat"
                           required>

                </div>

                <div class="field">

                    <label>Jenis Obat</label>

                    <input type="text"
                           name="jenis_obat"
                           maxlength="50"
                           value="<?= e($edit['jenis_obat'] ?? '') ?>"
                           placeholder="Contoh: Tablet">

                </div>

                <div class="field">

                    <label>Kategori</label>

                    <input type="text"
                           name="kategori"
                           maxlength="50"
                           value="<?= e($edit['kategori'] ?? 'Umum') ?>"
                           placeholder="Contoh: Antibiotik"
                           required>

                </div>

                <div class="field">

                    <label>Satuan</label>

                    <select name="satuan" required>

                        <?php
                        $satuanList = [
                            'Tablet',
                            'Kapsul',
                            'Botol',
                            'Strip',
                            'Sachet',
                            'Ampul',
                            'Vial',
                            'Tube',
                            'Box',
                            'Pcs'
                        ];

                        foreach ($satuanList as $satuan):
                        ?>

                            <option
                                value="<?= e($satuan) ?>"
                                <?= ($edit['satuan'] ?? '') === $satuan
                                    ? 'selected' : '' ?>>

                                <?= e($satuan) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="field">

                    <label>Stok Obat</label>

                    <input type="number"
                           name="stok"
                           min="0"
                           value="<?= e($edit['stok'] ?? 0) ?>"
                           required>

                </div>

                <div class="field">

                    <label>Harga per Satuan</label>

                    <input type="number"
                           name="harga"
                           min="0"
                           step="0.01"
                           value="<?= e($edit['harga'] ?? 0) ?>"
                           required>

                </div>

                <div class="field">

                    <label>Tanggal Kedaluwarsa</label>

                    <input type="date"
                           name="tanggal_kedaluwarsa"
                           value="<?= e($edit['tanggal_kedaluwarsa'] ?? '') ?>">

                </div>

                <div class="field">

                    <label>Status Obat</label>

                    <select name="status">

                        <option value="aktif"
                            <?= ($edit['status'] ?? 'aktif') === 'aktif'
                                ? 'selected' : '' ?>>

                            Aktif

                        </option>

                        <option value="nonaktif"
                            <?= ($edit['status'] ?? '') === 'nonaktif'
                                ? 'selected' : '' ?>>

                            Nonaktif

                        </option>

                    </select>

                </div>

                <div class="form-actions">

                    <a href="data_obat.php"
                       class="btn secondary">
                        Batal
                    </a>

                    <button type="submit" class="btn primary">

                        <?= $edit ? 'Simpan Perubahan' : 'Simpan Obat' ?>

                    </button>

                </div>

            </form>

        </section>

        <?php endif; ?>

        <!-- DAFTAR OBAT -->

        <section class="panel">

            <div class="panel-title">

                <h2>Daftar Obat</h2>

                <span class="count">
                    <?= $dataObat->num_rows ?> data
                </span>

            </div>

            <!-- FILTER -->

            <form method="GET" class="filter">

                <input type="text"
                       name="cari"
                       placeholder="Cari nama atau kode obat..."
                       value="<?= e($cari) ?>">

                <select name="kategori">

                    <option value="">Semua Kategori</option>

                    <?php while ($kat = $kategoriList->fetch_assoc()): ?>

                        <option
                            value="<?= e($kat['kategori']) ?>"
                            <?= $kategoriFilter === $kat['kategori']
                                ? 'selected' : '' ?>>

                            <?= e($kat['kategori']) ?>

                        </option>

                    <?php endwhile; ?>

                </select>

                <select name="status">

                    <option value="">Semua Status</option>

                    <option value="aktif"
                        <?= $statusFilter === 'aktif'
                            ? 'selected' : '' ?>>

                        Aktif

                    </option>

                    <option value="nonaktif"
                        <?= $statusFilter === 'nonaktif'
                            ? 'selected' : '' ?>>

                        Nonaktif

                    </option>

                </select>

                <button type="submit" class="btn primary">
                    Cari
                </button>

                <a href="data_obat.php" class="btn secondary">
                    Reset
                </a>

            </form>

            <!-- TABEL -->

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>
                            <th>No</th>
                            <th>Kode</th>
                            <th>Nama Obat</th>
                            <th>Jenis</th>
                            <th>Kategori</th>
                            <th>Stok</th>
                            <th>Satuan</th>
                            <th>Harga</th>
                            <th>Expired</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if ($dataObat->num_rows === 0): ?>

                        <tr>

                            <td colspan="11" class="empty">

                                Belum ada data obat.

                            </td>

                        </tr>

                    <?php endif; ?>

                    <?php
                    $no = 1;
                    $hariIni = date('Y-m-d');
                    $batasExpired = date('Y-m-d', strtotime('+30 days'));

                    while ($obat = $dataObat->fetch_assoc()):
                    ?>

                        <tr>

                            <td><?= $no++ ?></td>

                            <td><?= e($obat['kode_obat']) ?></td>

                            <td>
                                <strong>
                                    <?= e($obat['nama_obat']) ?>
                                </strong>
                            </td>

                            <td><?= e($obat['jenis_obat'] ?: '-') ?></td>

                            <td><?= e($obat['kategori']) ?></td>

                            <td>

                                <?php if ($obat['stok'] <= 10): ?>

                                    <span class="badge orange">
                                        <?= (int)$obat['stok'] ?>
                                    </span>

                                <?php else: ?>

                                    <span class="badge green">
                                        <?= (int)$obat['stok'] ?>
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td><?= e($obat['satuan']) ?></td>

                            <td><?= rupiah($obat['harga']) ?></td>

                            <td>

                                <?php if (!$obat['tanggal_kedaluwarsa']): ?>

                                    -

                                <?php elseif (
                                    $obat['tanggal_kedaluwarsa'] <= $hariIni
                                ): ?>

                                    <span class="badge red">
                                        <?= e($obat['tanggal_kedaluwarsa']) ?>
                                    </span>

                                <?php elseif (
                                    $obat['tanggal_kedaluwarsa'] <= $batasExpired
                                ): ?>

                                    <span class="badge orange">
                                        <?= e($obat['tanggal_kedaluwarsa']) ?>
                                    </span>

                                <?php else: ?>

                                    <?= e($obat['tanggal_kedaluwarsa']) ?>

                                <?php endif; ?>

                            </td>

                            <td>

                                <span class="badge <?= $obat['status'] === 'aktif'
                                    ? 'green' : 'gray' ?>">

                                    <?= e(ucfirst($obat['status'])) ?>

                                </span>

                            </td>

                            <td>

                                <div class="actions">

                                    <a href="?edit=<?= (int)$obat['id'] ?>"
                                       class="btn edit">

                                        Edit

                                    </a>

                                    <form method="POST"
                                          onsubmit="return confirm('Yakin ingin mengubah status obat ini?')">

                                        <input type="hidden"
                                               name="csrf"
                                               value="<?= e($_SESSION['csrf_obat']) ?>">

                                        <input type="hidden"
                                               name="aksi"
                                               value="ubah_status">

                                        <input type="hidden"
                                               name="id"
                                               value="<?= (int)$obat['id'] ?>">

                                        <button type="submit"
                                                class="btn toggle">

                                            <?= $obat['status'] === 'aktif'
                                                ? 'Nonaktifkan'
                                                : 'Aktifkan' ?>

                                        </button>

                                    </form>

                                </div>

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