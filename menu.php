<style>
    
    

/* Mobil cihazlar için stil (max-width: 768px) */
@media (max-width: 768px) {
    .sidebar {
        width: 100%;  /* Menü tam genişlikte olacak */
        position: fixed;
        top: 0;
        left: 0;
        bottom: 0;
        transform: translateX(-100%); /* Başlangıçta menü gizli */
        transition: transform 0.3s ease-in-out;
    }

    .sidebar.mobile-active {
        transform: translateX(0); /* Menü açıldığında sola kayar */
    }

    .user-info {
        display: none; /* Sayfa ilk yüklendiğinde ve mobilde kullanıcı bilgisi gizli */
        margin-left:15%;
    }

    .sidebar.mobile-active .user-info {
        display: flex; /* Menü açıldığında kullanıcı bilgisi görünür */
    }

}

</style>

<nav class="sidebar">
    <div class="logo" style="margin-top:15%;">
        <h2>Online Muhasebe</h2>
    </div>
    
    <ul class="menu">
        <li><a href="index.php" class="<?= basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : '' ?>">
            <span class="icon">🏠</span> Ana Sayfa
        </a></li>
        
        <li class="menu-section">Gelir/Gider</li>
        <li><a href="islemler.php" class="<?= basename($_SERVER['PHP_SELF']) == 'islemler.php' ? 'active' : '' ?>">
            <span class="icon">💰</span> İşlemler
        </a></li>
        <li><a href="faturalar.php" class="<?= basename($_SERVER['PHP_SELF']) == 'faturalar.php' ? 'active' : '' ?>">
            <span class="icon">📄</span> Faturalar
        </a></li>
        
        <li class="menu-section">Finans</li>
        <li><a href="banka.php" class="<?= basename($_SERVER['PHP_SELF']) == 'banka.php' ? 'active' : '' ?>">
            <span class="icon">🏦</span> Banka Hesapları
        </a></li>
        <li><a href="odemeler.php" class="<?= basename($_SERVER['PHP_SELF']) == 'odemeler.php' ? 'active' : '' ?>">
            <span class="icon">💳</span> Ödemeler
        </a></li>
        
        <li class="menu-section">Stok</li>
        <li><a href="urunler.php" class="<?= basename($_SERVER['PHP_SELF']) == 'urunler.php' ? 'active' : '' ?>">
            <span class="icon">📦</span> Ürünler
        </a></li>
        <li><a href="stok.php" class="<?= basename($_SERVER['PHP_SELF']) == 'stok.php' ? 'active' : '' ?>">
            <span class="icon">📊</span> Stok Hareketleri
        </a></li>
        
        <li class="menu-section">Cari</li>
        <li><a href="cariler.php" class="<?= basename($_SERVER['PHP_SELF']) == 'cariler.php' ? 'active' : '' ?>">
            <span class="icon">👥</span> Cariler
        </a></li>
        
        <li class="menu-section">Raporlar</li>
        <li><a href="raporlar.php" class="<?= basename($_SERVER['PHP_SELF']) == 'raporlar.php' ? 'active' : '' ?>">
            <span class="icon">📈</span> Raporlar
        </a></li>
        <li><a href="butce.php" class="<?= basename($_SERVER['PHP_SELF']) == 'butce.php' ? 'active' : '' ?>">
            <span class="icon">📋</span> Bütçe
        </a></li>
        
        <li class="menu-section">Ayarlar</li>
        <li><a href="ayarlar.php" class="<?= basename($_SERVER['PHP_SELF']) == 'ayarlar.php' ? 'active' : '' ?>">
            <span class="icon">⚙️</span> Sistem Ayarları
        </a></li>
    </ul>
<br>
    <center><p style="font-size:10px;color:white;">© MRT Soft&Tech.Tüm Hakları Saklıdır.</p></center>
    
    <div class="user-info" style="position: fixed;
top: 0;
left: 0;
right: auto; /* Sağdan herhangi bir mesafe olmaması için */
bottom: auto; /* Alttan herhangi bir mesafe olmaması için */
padding: 20px;
display: flex;
background:transparent;
align-items: center;
gap: 10px;">
        <div class="user-avatar"><?= strtoupper(substr($_SESSION['ad_soyad'], 0, 1)) ?></div>
        <div class="user-details">
            <div class="user-name"><?= guvenliCikti($_SESSION['ad_soyad']) ?></div>
            <div class="user-role"><?= guvenliCikti($_SESSION['email']) ?></div>
        </div>
        <a href="logout.php" class="btn-logout" title="Çıkış">🚪</a>
    </div>
</nav>

<div class="mobile-menu-toggle" onclick="toggleMobileMenu()">☰</div>

<script>
function toggleMobileMenu() {
    const sidebar = document.querySelector('.sidebar');
    const userInfo = document.querySelector('.user-info');

    // Menü açıldığında sidebar'a mobile-active sınıfı ekleniyor
    sidebar.classList.toggle('mobile-active');
    
    // Eğer sidebar 'mobile-active' sınıfına sahipse, user-info'yu göster
    if (sidebar.classList.contains('mobile-active')) {
        userInfo.style.display = 'flex'; // Menü açıldığında user-info görünür
    } else {
        userInfo.style.display = 'none'; // Menü kapandığında user-info gizlenir
    }
}


</script>