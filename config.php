<?php
// Veritabanı bağlantı ayarları
define('DB_HOST', 'hostname');
define('DB_USER', 'username');
define('DB_PASS', 'password');
define('DB_NAME', 'dbname');

// Veritabanı bağlantısı
try {
    $db = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch(PDOException $e) {
    die("Veritabanı bağlantı hatası: " . $e->getMessage());
}

// Oturum başlat
session_start();

// Yardımcı fonksiyonlar
function guvenliCikti($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

function formatPara($tutar) {
    return number_format($tutar, 2, ',', '.') . ' ₺';
}

function formatTarih($tarih) {
    return date('d.m.Y', strtotime($tarih));
}

function girisKontrol() {
    if (!isset($_SESSION['kullanici_id'])) {
        header('Location: login.php');
        exit;
    }
}

// Yeni kullanıcı için varsayılan verileri oluştur
function varsayilanVerileriOlustur($kullanici_id, $db) {
    try {
        $db->beginTransaction();
        
        // Varsayılan sistem ayarları
        $ayarlar = [
            'firma_adi' => '',
            'firma_vergi_no' => '',
            'firma_vergi_dairesi' => '',
            'firma_adres' => '',
            'firma_telefon' => '',
            'firma_email' => '',
            'para_birimi' => 'TRY',
            'varsayilan_kdv' => '20'
        ];
        
        $stmt = $db->prepare("INSERT INTO sistem_ayarlari (kullanici_id, anahtar, deger) VALUES (?, ?, ?)");
        foreach ($ayarlar as $anahtar => $deger) {
            $stmt->execute([$kullanici_id, $anahtar, $deger]);
        }
        
        // Varsayılan işlem türleri
        $islem_turleri = [
            ['Satış Geliri', 'gelir', 'Ürün ve hizmet satışlarından elde edilen gelir'],
            ['Hizmet Geliri', 'gelir', 'Hizmet sunumundan elde edilen gelir'],
            ['Faiz Geliri', 'gelir', 'Banka faizi ve yatırım gelirleri'],
            ['Kira Geliri', 'gelir', 'Gayrimenkul kira gelirleri'],
            ['Diğer Gelirler', 'gelir', 'Diğer gelir kalemleri'],
            ['Personel Gideri', 'gider', 'Maaş, sigorta ve diğer personel giderleri'],
            ['Kira Gideri', 'gider', 'İşyeri ve diğer kira ödemeleri'],
            ['Elektrik/Su/Doğalgaz', 'gider', 'Fatura ödemeleri'],
            ['İletişim Gideri', 'gider', 'Telefon, internet, posta giderleri'],
            ['Kırtasiye Gideri', 'gider', 'Ofis malzemeleri ve kırtasiye'],
            ['Pazarlama Gideri', 'gider', 'Reklam ve tanıtım giderleri'],
            ['Vergi ve Resimler', 'gider', 'Vergi ödemeleri ve resmi harçlar'],
            ['Bakım Onarım', 'gider', 'Bakım, onarım ve tamirat giderleri'],
            ['Diğer Giderler', 'gider', 'Diğer gider kalemleri']
        ];
        
        $stmt = $db->prepare("INSERT INTO islem_turleri (kullanici_id, tur_adi, kategori, aciklama, durum) VALUES (?, ?, ?, ?, 1)");
        foreach ($islem_turleri as $tur) {
            $stmt->execute([$kullanici_id, $tur[0], $tur[1], $tur[2]]);
        }
        
        $db->commit();
        return true;
    } catch(Exception $e) {
        $db->rollBack();
        return false;
    }
}

// Kullanıcı ID'sini al (oturum açıksa)
function getKullaniciId() {
    return $_SESSION['kullanici_id'] ?? null;
}