
<?php
session_start();
require_once "config/database.php";

$error = "";
$showLogin = false;

// PROSES LOGIN
if ($_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["login"])) {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {

        $error = "Email dan password wajib diisi.";

    } else {

        $stmt = $koneksi->prepare("
            SELECT * FROM users
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $user = $stmt->get_result()->fetch_assoc();

        $valid = false;

        if ($user) {

            $valid = password_verify(
                $password,
                $user["password"]
            );

            // Mendukung password akun lama
            if (!$valid) {

                $valid = hash_equals(
                    $user["password"],
                    $password
                );
            }
        }

        if (!$user || !$valid) {

            $error = "Email atau password salah!";

        } elseif ($user["status"] !== "aktif") {

            $error = "Akun tidak aktif.";

        } else {

            $tujuan = "";

            // KHUSUS DOKTER
            if ($user["role"] === "dokter") {

                $user_id = (int) $user["id"];

                $stmtDokter = $koneksi->prepare("
                    SELECT dokter.*, poli.nama_poli
                    FROM dokter
                    JOIN poli
                    ON dokter.poli_id = poli.id
                    WHERE dokter.user_id = ?
                    LIMIT 1
                ");

                $stmtDokter->bind_param("i", $user_id);
                $stmtDokter->execute();

                $dokter = $stmtDokter
                    ->get_result()
                    ->fetch_assoc();

                if ($dokter) {

                    $dashboardPoli = [

                        "Poli Umum" =>
                        "dokter/dashboard_umum.php",

                        "Poli Gigi" =>
                        "dokter/dashboard_gigi.php",

                        "Poli Anak" =>
                        "dokter/dashboard_anak.php",

                        "Poli Mata" =>
                        "dokter/dashboard_mata.php",

                        "Poli Penyakit Dalam" =>
                        "dokter/dashboard_penyakit_dalam.php"

                    ];

                    $tujuan = $dashboardPoli[
                        $dokter["nama_poli"]
                    ] ?? "dokter/dashboard.php";

                } else {

                    $error = "Data dokter tidak ditemukan!";
                }

                $stmtDokter->close();

            } else {

                // ROLE LAINNYA
                $halaman = [

                    "admin" =>
                    "admin/dashboard.php",

                    "pasien" =>
                    "pasien/dashboard.php",

                    "pendaftaran" =>
                    "pendaftaran/dashboard.php",

                    "apoteker" =>
                    "apoteker/dashboard.php"

                ];

                $tujuan = $halaman[
                    $user["role"]
                ] ?? "";

                if ($tujuan === "") {

                    $error = "Role akun tidak dikenali.";
                }
            }

            // SIMPAN SESSION
            if ($tujuan !== "" && $error === "") {

                session_regenerate_id(true);

                $_SESSION["user_id"] = $user["id"];
                $_SESSION["nama"] = $user["nama"];
                $_SESSION["role"] = $user["role"];

                if ($user["role"] === "dokter") {

                    $_SESSION["dokter_id"] = $dokter["id"];
                    $_SESSION["poli_id"] = $dokter["poli_id"];
                    $_SESSION["nama_poli"] = $dokter["nama_poli"];
                }

                header("Location: " . $tujuan);
                exit();
            }
        }

        $stmt->close();
    }

    // Tampilkan popup hanya jika login gagal
    if ($error !== "") {
        $showLogin = true;
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>SIMRS - Rumah Sakit</title>

    <link rel="stylesheet"
          href="assets/css/home.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

</head>

<body>

<!-- ==========================
     NAVBAR
========================== -->

<header class="navbar">

    <div class="nav-container">

        <a href="index.php" class="brand">

            <div class="brand-icon">
                <i class="fa-solid fa-hospital"></i>
            </div>

            <div>
                <h2>SIMRS</h2>
                <small>Medical System</small>
            </div>

        </a>

        <nav class="nav-menu">

            <a href="index.php" class="active">
                Beranda
            </a>

            <a href="#layanan">
                Layanan Poli
            </a>

            <a href="#tentang">
                Tentang Kami
            </a>

        </nav>

        <div class="nav-actions">

            <?php if (isset($_SESSION["user_id"])): ?>

                <a href="logout.php" class="btn-login">

                    <i class="fa-solid fa-right-from-bracket"></i>
                    Logout

                </a>

            <?php else: ?>

                <button type="button"
                        class="btn-login"
                        onclick="openLogin()">

                    <i class="fa-solid fa-user"></i>
                    Login

                </button>

            <?php endif; ?>

        </div>

    </div>

</header>

<!-- ==========================
     HERO SECTION
========================== -->

<section class="hero">

    <div class="hero-container">

        <div class="hero-content">

            <span class="hero-label">

                <i class="fa-solid fa-heart-pulse"></i>
                Pelayanan Kesehatan Digital

            </span>

            <h1>
                Layanan Kesehatan
                <span>Lebih Mudah</span>
            </h1>

            <p>
                Daftar berobat secara online, pilih dokter,
                tentukan jadwal pemeriksaan, dan dapatkan
                nomor antrean tanpa harus mendaftar di loket.
            </p>

            <div class="hero-buttons">

                <?php if (
                    isset($_SESSION["user_id"]) &&
                    ($_SESSION["role"] ?? "") === "pasien"
                ): ?>

                    <a href="pasien/dashboard.php"
                       class="btn-primary">

                        <i class="fa-solid fa-calendar-check"></i>
                        Daftar Berobat

                    </a>

                <?php elseif (isset($_SESSION["user_id"])): ?>

                    <a href="#layanan" class="btn-primary">

                        <i class="fa-solid fa-hospital"></i>
                        Lihat Layanan

                    </a>

                <?php else: ?>

                    <a href="pasien/register_pasien.php"
                       class="btn-primary">

                        <i class="fa-solid fa-calendar-check"></i>
                        Daftar Berobat

                    </a>

                <?php endif; ?>

                <a href="#layanan" class="btn-secondary">

                    Lihat Layanan
                    <i class="fa-solid fa-arrow-down"></i>

                </a>

            </div>

        </div>

        <!-- GAMBAR UTAMA -->

        <div class="hero-image">

            <img src="assets/images/gambar1.jpg"
                 alt="Gedung Rumah Sakit">

        </div>

    </div>

</section>

<!-- ==========================
     LAYANAN POLI
========================== -->

<section class="services" id="layanan">

    <div class="section-heading">

        <span>LAYANAN KAMI</span>

        <h2>Poli Rumah Sakit</h2>

        <p>
            Pilih layanan poli sesuai kebutuhan kesehatan Anda.
        </p>

    </div>

    <div class="service-grid">

        <div class="service-card">

            <div class="service-icon">
                <i class="fa-solid fa-stethoscope"></i>
            </div>

            <h3>Poli Umum</h3>
            <p>Pemeriksaan kesehatan umum.</p>

        </div>

        <div class="service-card">

            <div class="service-icon">
                <i class="fa-solid fa-tooth"></i>
            </div>

            <h3>Poli Gigi</h3>
            <p>Pelayanan kesehatan gigi dan mulut.</p>

        </div>

        <div class="service-card">

            <div class="service-icon">
                <i class="fa-solid fa-baby"></i>
            </div>

            <h3>Poli Anak</h3>
            <p>Pelayanan kesehatan anak.</p>

        </div>

        <div class="service-card">

            <div class="service-icon">
                <i class="fa-solid fa-eye"></i>
            </div>

            <h3>Poli Mata</h3>
            <p>Pemeriksaan kesehatan mata.</p>

        </div>

        <div class="service-card">

            <div class="service-icon">
                <i class="fa-solid fa-heart-pulse"></i>
            </div>

            <h3>Penyakit Dalam</h3>
            <p>Pemeriksaan penyakit dalam.</p>

        </div>

    </div>

</section>

<!-- ==========================
     TENTANG KAMI
========================== -->

<section class="about" id="tentang">

    <div class="about-container">

        <div>

            <span class="about-label">
                TENTANG KAMI
            </span>

            <h2>
                Sistem Informasi Manajemen Rumah Sakit
            </h2>

            <p>
                SIMRS merupakan sistem pelayanan rumah sakit
                berbasis digital yang memudahkan pasien dalam
                melakukan pendaftaran, memilih jadwal dokter,
                dan memantau antrean pemeriksaan.
            </p>

        </div>

        <i class="fa-solid fa-house-medical"></i>

    </div>

</section>

<!-- ==========================
     FOOTER
========================== -->

<footer>

    <h3>SIMRS</h3>

    <p>Sistem Informasi Manajemen Rumah Sakit</p>

    <small>&copy; <?= date("Y"); ?> SIMRS</small>

</footer>

<!-- ==========================
     POPUP LOGIN
========================== -->

<div class="login-overlay <?= $showLogin ? 'show' : '' ?>"
     id="loginOverlay">

    <div class="login-modal">

        <button type="button"
                class="close-login"
                onclick="closeLogin()"
                aria-label="Tutup login">

            <i class="fa-solid fa-xmark"></i>

        </button>

        <div class="modal-icon">
            <i class="fa-solid fa-hospital"></i>
        </div>

        <h2>Login SIMRS</h2>

        <p class="modal-subtitle">
            Masuk ke akun Anda untuk mengakses
            layanan sistem rumah sakit.
        </p>

        <?php if ($error !== ""): ?>

            <div class="login-error">

                <i class="fa-solid fa-circle-exclamation"></i>

                <?= htmlspecialchars($error); ?>

            </div>

        <?php endif; ?>

        <form method="POST" action="index.php">

            <div class="modal-group">

                <label for="email">
                    Email
                </label>

                <div class="modal-input">

                    <i class="fa-solid fa-envelope"></i>

                    <input type="email"
                           id="email"
                           name="email"
                           placeholder="Masukkan email"
                           value="<?= htmlspecialchars($_POST['email'] ?? ''); ?>"
                           required>

                </div>

            </div>

            <div class="modal-group">

                <label for="password">
                    Password
                </label>

                <div class="modal-input">

                    <i class="fa-solid fa-lock"></i>

                    <input type="password"
                           id="password"
                           name="password"
                           placeholder="Masukkan password"
                           required>

                    <button type="button"
                            class="toggle-password"
                            onclick="togglePassword()">

                        <i class="fa-solid fa-eye"
                           id="eyeIcon"></i>

                    </button>

                </div>

            </div>

            <button type="submit"
                    name="login"
                    class="modal-login-button">

                <i class="fa-solid fa-right-to-bracket"></i>
                Login

            </button>

        </form>

        <div class="modal-register">

            Belum punya akun pasien?

            <a href="pasien/register_pasien.php">
                Daftar Sekarang
            </a>

        </div>

    </div>

</div>

<!-- ==========================
     JAVASCRIPT
========================== -->

<script>

const overlay = document.getElementById("loginOverlay");

// BUKA POPUP LOGIN
function openLogin() {

    overlay.classList.add("show");

    document.body.style.overflow = "hidden";

    document.getElementById("email").focus();

}

// TUTUP POPUP LOGIN
function closeLogin() {

    overlay.classList.remove("show");

    document.body.style.overflow = "";

}

// TAMPILKAN / SEMBUNYIKAN PASSWORD
function togglePassword() {

    const password = document.getElementById("password");
    const icon = document.getElementById("eyeIcon");

    if (password.type === "password") {

        password.type = "text";

        icon.classList.remove("fa-eye");
        icon.classList.add("fa-eye-slash");

    } else {

        password.type = "password";

        icon.classList.remove("fa-eye-slash");
        icon.classList.add("fa-eye");
    }
}

// TUTUP LOGIN JIKA KLIK DI LUAR POPUP
overlay.addEventListener("click", function(e) {

    if (e.target === overlay) {
        closeLogin();
    }

});

// TUTUP LOGIN DENGAN ESC
document.addEventListener("keydown", function(e) {

    if (e.key === "Escape") {
        closeLogin();
    }

});

// KUNCI SCROLL HANYA JIKA LOGIN GAGAL
<?php if ($showLogin): ?>

    document.body.style.overflow = "hidden";

<?php endif; ?>

</script>

</body>
</html>
