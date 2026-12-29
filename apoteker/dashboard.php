
<?php
session_start();
date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";

// CEK LOGIN APOTEKER
if (!isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "apoteker") {

    header("Location: ../index.php");
    exit();
}

$nama = $_SESSION["nama"] ?? "Apoteker";
$tanggal = date("d-m-Y");
$jam = (int) date("H");

// SAPAAN OTOMATIS
if ($jam < 11) {
    $sapaan = "Selamat Pagi";
} elseif ($jam < 15) {
    $sapaan = "Selamat Siang";
} elseif ($jam < 18) {
    $sapaan = "Selamat Sore";
} else {
    $sapaan = "Selamat Malam";
}

// FUNGSI HITUNG DATA
function hitungData($koneksi, $query) {
    $hasil = $koneksi->query($query);
    return (int) $hasil->fetch_assoc()["total"];
}

// JUMLAH RESEP MASUK
$resep_masuk = hitungData($koneksi, "
    SELECT COUNT(*) AS total
    FROM resep
    WHERE status = 'Menunggu'
");

// JUMLAH RESEP DIPROSES
$resep_diproses = hitungData($koneksi, "
    SELECT COUNT(*) AS total
    FROM resep
    WHERE status = 'Diproses'
");

// JUMLAH RESEP SELESAI
$resep_selesai = hitungData($koneksi, "
    SELECT COUNT(*) AS total
    FROM resep
    WHERE status = 'Selesai'
");

// JUMLAH DATA OBAT AKTIF
$total_obat = hitungData($koneksi, "
    SELECT COUNT(*) AS total
    FROM obat
    WHERE status = 'aktif'
");

// JUMLAH STOK MENIPIS
$stok_menipis = hitungData($koneksi, "
    SELECT COUNT(*) AS total
    FROM obat
    WHERE stok <= 10
    AND status = 'aktif'
");
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Dashboard Apoteker - SIMRS</title>

    <link rel="stylesheet"
          href="../assets/css/apoteker.css?v=2">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

</head>

<body>

<!-- ==========================
     SIDEBAR
========================== -->

<aside class="sidebar" id="sidebar">

    <div class="sidebar-brand">

        <div class="brand-icon">
            <i class="fa-solid fa-hospital"></i>
        </div>

        <div>
            <h2>SIMRS</h2>
            <small>Portal Apoteker</small>
        </div>

    </div>

    <div class="sidebar-menu">

        <div class="menu-label">
            MENU UTAMA
        </div>

        <a href="dashboard.php" class="menu-item active">

            <i class="fa-solid fa-house"></i>
            <span>Dashboard</span>

        </a>

        <a href="pelayanan_resep.php" class="menu-item">

            <i class="fa-solid fa-prescription"></i>
            <span>Pelayanan Resep</span>

        </a>

        <a href="data_obat.php" class="menu-item">

            <i class="fa-solid fa-capsules"></i>
            <span>Data Obat</span>

        </a>

        <a href="histori_pelayanan.php" class="menu-item">

            <i class="fa-solid fa-clock-rotate-left"></i>
            <span>Histori Pelayanan</span>

        </a>

        <div class="menu-label">
            AKUN
        </div>

        <a href="profil.php" class="menu-item">

            <i class="fa-solid fa-user"></i>
            <span>Profil</span>

        </a>

        <a href="../logout.php"
           class="menu-item logout"
           onclick="return confirm('Yakin ingin logout?')">

            <i class="fa-solid fa-right-from-bracket"></i>
            <span>Logout</span>

        </a>

    </div>

</aside>

<!-- ==========================
     MAIN CONTENT
========================== -->

<main class="main-content">

    <!-- TOPBAR -->

    <header class="topbar">

        <div class="topbar-left">

            <button type="button"
                    class="menu-toggle"
                    onclick="toggleSidebar()">

                <i class="fa-solid fa-bars"></i>

            </button>

            <div>

                <h2>Dashboard Apoteker</h2>

                <p>Portal Pelayanan Farmasi</p>

            </div>

        </div>

        <div class="user-info">

            <div class="user-avatar">

                <i class="fa-solid fa-user-doctor"></i>

            </div>

            <div class="user-detail">

                <strong>
                    <?= htmlspecialchars($nama); ?>
                </strong>

                <small>Apoteker</small>

            </div>

        </div>

    </header>

    <div class="content">

        <!-- WELCOME BANNER -->

        <section class="welcome-banner">

            <div class="welcome-text">

                <span class="welcome-label">

                    <i class="fa-solid fa-heart-pulse"></i>
                    Portal Apoteker

                </span>

                <h1>

                    <?= $sapaan; ?>,
                    <?= htmlspecialchars($nama); ?>!

                </h1>

                <p>

                    Kelola pelayanan resep pasien,
                    persediaan obat, serta histori
                    pelayanan farmasi pasien BPJS
                    maupun pasien umum melalui SIMRS.

                </p>

                <a href="pelayanan_resep.php"
                   class="btn-primary">

                    <i class="fa-solid fa-prescription"></i>
                    Pelayanan Resep

                </a>

            </div>

            <div class="welcome-icon">

                <i class="fa-solid fa-mortar-pestle"></i>

            </div>

        </section>

        <!-- RINGKASAN FARMASI -->

        <div class="section-title">

            <div>

                <h2>Ringkasan Farmasi</h2>

                <p>Informasi pelayanan apotek rumah sakit.</p>

            </div>

            <div class="date-badge">

                <i class="fa-regular fa-calendar"></i>

                <?= $tanggal; ?>

            </div>

        </div>

        <!-- STATISTIK -->

        <div class="stat-grid">

            <!-- RESEP MASUK -->

            <div class="stat-card">

                <div class="stat-icon blue">

                    <i class="fa-solid fa-file-prescription"></i>

                </div>

                <div class="stat-info">

                    <p>Resep Masuk</p>

                    <h3><?= $resep_masuk; ?></h3>

                    <small>Menunggu pelayanan</small>

                </div>

            </div>

            <!-- RESEP SELESAI -->

            <div class="stat-card">

                <div class="stat-icon green">

                    <i class="fa-solid fa-circle-check"></i>

                </div>

                <div class="stat-info">

                    <p>Resep Selesai</p>

                    <h3><?= $resep_selesai; ?></h3>

                    <small>Telah dilayani</small>

                </div>

            </div>

            <!-- DATA OBAT -->

            <div class="stat-card">

                <div class="stat-icon purple">

                    <i class="fa-solid fa-capsules"></i>

                </div>

                <div class="stat-info">

                    <p>Data Obat</p>

                    <h3><?= $total_obat; ?></h3>

                    <small>Jenis obat aktif</small>

                </div>

            </div>

            <!-- STOK MENIPIS -->

            <div class="stat-card">

                <div class="stat-icon orange">

                    <i class="fa-solid fa-triangle-exclamation"></i>

                </div>

                <div class="stat-info">

                    <p>Stok Menipis</p>

                    <h3><?= $stok_menipis; ?></h3>

                    <small>Stok 10 atau kurang</small>

                </div>

            </div>

        </div>

        <!-- MENU CEPAT -->

        <div class="section-title">

            <div>

                <h2>Menu Apoteker</h2>

                <p>Akses layanan farmasi dengan cepat.</p>

            </div>

        </div>

        <div class="quick-grid">

            <!-- PELAYANAN RESEP -->

            <a href="pelayanan_resep.php"
               class="quick-card">

                <div class="quick-icon">

                    <i class="fa-solid fa-prescription"></i>

                </div>

                <h3>Pelayanan Resep</h3>

                <p>
                    Melihat resep dokter, memproses obat,
                    dan melayani pasien BPJS maupun umum.
                </p>

                <span>
                    Buka Menu
                    <i class="fa-solid fa-arrow-right"></i>
                </span>

            </a>

            <!-- DATA OBAT -->

            <a href="data_obat.php"
               class="quick-card">

                <div class="quick-icon">

                    <i class="fa-solid fa-pills"></i>

                </div>

                <h3>Data Obat</h3>

                <p>
                    Mengelola data obat, harga,
                    stok, dan tanggal kedaluwarsa obat.
                </p>

                <span>
                    Buka Menu
                    <i class="fa-solid fa-arrow-right"></i>
                </span>

            </a>

            <!-- HISTORI PELAYANAN -->

            <a href="histori_pelayanan.php"
               class="quick-card">

                <div class="quick-icon">

                    <i class="fa-solid fa-clock-rotate-left"></i>

                </div>

                <h3>Histori Pelayanan</h3>

                <p>
                    Melihat riwayat pelayanan resep pasien
                    BPJS dan pasien umum yang telah selesai.
                </p>

                <span>
                    Buka Menu
                    <i class="fa-solid fa-arrow-right"></i>
                </span>

            </a>

        </div>

    </div>

    <!-- FOOTER -->

    <footer class="footer">

        &copy; <?= date("Y"); ?> SIMRS - Portal Apoteker

    </footer>

</main>

<script>

function toggleSidebar() {

    document.getElementById("sidebar")
        .classList.toggle("show");

}

</script>

</body>
</html>
