
<?php
$halaman_aktif = basename($_SERVER['PHP_SELF']);
?>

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

        <a href="dashboard.php"
           class="menu-item <?= $halaman_aktif === 'dashboard.php' ? 'active' : ''; ?>">

            <i class="fa-solid fa-house"></i>
            <span>Dashboard</span>

        </a>

        <a href="pelayanan_resep.php"
           class="menu-item <?= $halaman_aktif === 'pelayanan_resep.php' ? 'active' : ''; ?>">

            <i class="fa-solid fa-prescription"></i>
            <span>Pelayanan Resep</span>

        </a>

        <a href="data_obat.php"
           class="menu-item <?= $halaman_aktif === 'data_obat.php' ? 'active' : ''; ?>">

            <i class="fa-solid fa-capsules"></i>
            <span>Data Obat</span>

        </a>

        <a href="histori_pelayanan.php"
           class="menu-item <?= $halaman_aktif === 'histori_pelayanan.php' ? 'active' : ''; ?>">

            <i class="fa-solid fa-clock-rotate-left"></i>
            <span>Histori Pelayanan</span>

        </a>

        <div class="menu-label">
            AKUN
        </div>

        <a href="profil.php"
           class="menu-item <?= $halaman_aktif === 'profil.php' ? 'active' : ''; ?>">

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
