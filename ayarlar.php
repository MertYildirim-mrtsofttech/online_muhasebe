<?php
require_once 'config.php';

// Kullanıcı girişi kontrolü
if (!isset($_SESSION['kullanici_id'])) {
    header('Location: login.php');
    exit;
}

$kullanici_id = $_SESSION['kullanici_id'];
$mesaj = '';
$mesaj_tip = '';

// Sistem ayarlarını güncelleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['ayarlar_guncelle'])) {
    try {
        $ayarlar = [
            'firma_adi' => $_POST['firma_adi'],
            'firma_vergi_no' => $_POST['firma_vergi_no'],
            'firma_vergi_dairesi' => $_POST['firma_vergi_dairesi'],
            'firma_adres' => $_POST['firma_adres'],
            'firma_telefon' => $_POST['firma_telefon'],
            'firma_email' => $_POST['firma_email'],
            'para_birimi' => $_POST['para_birimi'],
            'varsayilan_kdv' => $_POST['varsayilan_kdv']
        ];
        
        foreach ($ayarlar as $anahtar => $deger) {
            $stmt = $db->prepare("UPDATE sistem_ayarlari SET deger = ? WHERE anahtar = ? AND kullanici_id = ?");
            $stmt->execute([$deger, $anahtar, $kullanici_id]);
        }
        
        $mesaj = 'Ayarlar başarıyla güncellendi.';
        $mesaj_tip = 'success';
        
        header('Location: ayarlar.php?success=1');
        exit;
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Yeni işlem türü ekleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tur_ekle'])) {
    try {
        $stmt = $db->prepare("INSERT INTO islem_turleri (tur_adi, kategori, aciklama, durum, kullanici_id) 
                              VALUES (?, ?, ?, 1, ?)");
        $stmt->execute([
            $_POST['tur_adi'],
            $_POST['kategori'],
            $_POST['aciklama'],
            $kullanici_id
        ]);
        
        $mesaj = 'İşlem türü başarıyla eklendi.';
        $mesaj_tip = 'success';
        
        header('Location: ayarlar.php?success=2');
        exit;
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// İşlem türü güncelleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['tur_guncelle'])) {
    try {
        $stmt = $db->prepare("UPDATE islem_turleri SET tur_adi = ?, kategori = ?, aciklama = ? 
                              WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([
            $_POST['tur_adi'],
            $_POST['kategori'],
            $_POST['aciklama'],
            $_POST['tur_id'],
            $kullanici_id
        ]);
        
        $mesaj = 'İşlem türü güncellendi.';
        $mesaj_tip = 'success';
        
        header('Location: ayarlar.php?success=3');
        exit;
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// İşlem türü durumu değiştirme
if (isset($_GET['durum_degistir'])) {
    try {
        $stmt = $db->prepare("UPDATE islem_turleri SET durum = NOT durum 
                              WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$_GET['durum_degistir'], $kullanici_id]);
        
        header('Location: ayarlar.php?success=4');
        exit;
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Başarı mesajları
if (isset($_GET['success'])) {
    switch($_GET['success']) {
        case '1': $mesaj = 'Ayarlar başarıyla güncellendi.'; break;
        case '2': $mesaj = 'İşlem türü başarıyla eklendi.'; break;
        case '3': $mesaj = 'İşlem türü güncellendi.'; break;
        case '4': $mesaj = 'İşlem türü durumu değiştirildi.'; break;
    }
    $mesaj_tip = 'success';
}

// Sistem ayarlarını çek
$ayarlar = [];
$stmt = $db->prepare("SELECT * FROM sistem_ayarlari WHERE kullanici_id = ?");
$stmt->execute([$kullanici_id]);
while ($row = $stmt->fetch()) {
    $ayarlar[$row['anahtar']] = $row['deger'];
}

// İşlem türlerini listele
$stmt = $db->prepare("SELECT * FROM islem_turleri WHERE kullanici_id = ? ORDER BY kategori, tur_adi");
$stmt->execute([$kullanici_id]);
$islem_turleri = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Ayarları - Online Muhasebe</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
</head>
<body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>⚙️ Sistem Ayarları</h1>
        </div>
        
        <?php if ($mesaj): ?>
            <div class="alert alert-<?= $mesaj_tip ?>"><?= guvenliCikti($mesaj) ?></div>
        <?php endif; ?>
        
        <div class="dashboard-grid">
            <!-- Firma Bilgileri -->
            <div class="dashboard-card">
                <div class="card-header">
                    <h3>Firma Bilgileri</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="ayarlar.php">
                        <div class="form-group">
                            <label>Firma Adı</label>
                            <input type="text" name="firma_adi" class="form-control" 
                                   value="<?= guvenliCikti($ayarlar['firma_adi'] ?? '') ?>">
                        </div>
                        
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Vergi Numarası</label>
                                <input type="text" name="firma_vergi_no" class="form-control" 
                                       value="<?= guvenliCikti($ayarlar['firma_vergi_no'] ?? '') ?>">
                            </div>
                            
                            <div class="form-group">
                                <label>Vergi Dairesi</label>
                                <input type="text" name="firma_vergi_dairesi" class="form-control" 
                                       value="<?= guvenliCikti($ayarlar['firma_vergi_dairesi'] ?? '') ?>">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Adres</label>
                            <textarea name="firma_adres" class="form-control" rows="2"><?= guvenliCikti($ayarlar['firma_adres'] ?? '') ?></textarea>
                        </div>
                        
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Telefon</label>
                                <input type="text" name="firma_telefon" class="form-control" 
                                       value="<?= guvenliCikti($ayarlar['firma_telefon'] ?? '') ?>">
                            </div>
                            
                            <div class="form-group">
                                <label>E-posta</label>
                                <input type="email" name="firma_email" class="form-control" 
                                       value="<?= guvenliCikti($ayarlar['firma_email'] ?? '') ?>">
                            </div>
                        </div>
                        
                        <hr>
                        <h4>Genel Ayarlar</h4>
                        
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Para Birimi</label>
                                <select name="para_birimi" class="form-control">
                                    <option value="TRY" <?= ($ayarlar['para_birimi'] ?? 'TRY') == 'TRY' ? 'selected' : '' ?>>TRY (₺)</option>
                                    <option value="USD" <?= ($ayarlar['para_birimi'] ?? '') == 'USD' ? 'selected' : '' ?>>USD ($)</option>
                                    <option value="EUR" <?= ($ayarlar['para_birimi'] ?? '') == 'EUR' ? 'selected' : '' ?>>EUR (€)</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label>Varsayılan KDV Oranı (%)</label>
                                <input type="number" name="varsayilan_kdv" class="form-control" step="0.01"
                                       value="<?= guvenliCikti($ayarlar['varsayilan_kdv'] ?? '20') ?>">
                            </div>
                        </div>
                        
                        <button type="submit" name="ayarlar_guncelle" class="btn btn-success" style="width: 100%; margin-top: 10px;">
                            💾 Ayarları Kaydet
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- İşlem Türleri -->
            <div class="dashboard-card">
                <div class="card-header">
                    <h3>İşlem Türleri</h3>
                    <button class="btn btn-sm btn-primary" onclick="document.getElementById('yeniTurModal').classList.add('active')">
                        + Yeni Tür
                    </button>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Tür Adı</th>
                                    <th>Kategori</th>
                                    <th>Durum</th>
                                    <th>İşlemler</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($islem_turleri as $tur): ?>
                                <tr class="<?= $tur['durum'] == 0 ? 'bg-gray-light' : '' ?>">
                                    <td><strong><?= guvenliCikti($tur['tur_adi']) ?></strong></td>
                                    <td>
                                        <span class="badge <?= $tur['kategori'] == 'gelir' ? 'badge-success' : 'badge-danger' ?>">
                                            <?= ucfirst($tur['kategori']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($tur['durum'] == 1): ?>
                                            <span class="badge badge-success">Aktif</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">Pasif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="actions">
                                            <a href="#" class="action-icon action-edit" 
                                               onclick="document.getElementById('duzenleModal<?= $tur['id'] ?>').classList.add('active'); return false;">✏️</a>
                                            
                                            <a href="ayarlar.php?durum_degistir=<?= $tur['id'] ?>" 
                                               class="btn btn-sm <?= $tur['durum'] == 1 ? 'btn-danger' : 'btn-success' ?>" 
                                               onclick="return confirm('Durum değiştirilsin mi?')">
                                                <?= $tur['durum'] == 1 ? 'Pasif Yap' : 'Aktif Yap' ?>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                
                                <!-- Düzenleme Modal -->
                                <div id="duzenleModal<?= $tur['id'] ?>" class="modal">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h2 class="modal-title">İşlem Türü Düzenle</h2>
                                            <span class="close-modal" onclick="document.getElementById('duzenleModal<?= $tur['id'] ?>').classList.remove('active')">&times;</span>
                                        </div>
                                        <form method="POST" action="ayarlar.php">
                                            <input type="hidden" name="tur_id" value="<?= $tur['id'] ?>">
                                            
                                            <div class="form-group">
                                                <label>Tür Adı *</label>
                                                <input type="text" name="tur_adi" class="form-control" 
                                                       value="<?= guvenliCikti($tur['tur_adi']) ?>" required>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label>Kategori *</label>
                                                <select name="kategori" class="form-control" required>
                                                    <option value="gelir" <?= $tur['kategori'] == 'gelir' ? 'selected' : '' ?>>Gelir</option>
                                                    <option value="gider" <?= $tur['kategori'] == 'gider' ? 'selected' : '' ?>>Gider</option>
                                                </select>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label>Açıklama</label>
                                                <textarea name="aciklama" class="form-control" rows="2"><?= guvenliCikti($tur['aciklama']) ?></textarea>
                                            </div>
                                            
                                            <button type="submit" name="tur_guncelle" class="btn btn-success" style="width: 100%;">Güncelle</button>
                                        </form>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Sistem Bilgileri -->
        <div class="dashboard-card" style="margin-top: 20px;">
            <div class="card-header">
                <h3>Hesap İstatistikleri</h3>
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div>
                        <strong>Toplam İşlem:</strong> 
                        <?php 
                        $stmt = $db->prepare("SELECT COUNT(*) FROM islemler WHERE kullanici_id = ?");
                        $stmt->execute([$kullanici_id]);
                        echo $stmt->fetchColumn();
                        ?>
                    </div>
                    <div>
                        <strong>Toplam Cari:</strong> 
                        <?php 
                        $stmt = $db->prepare("SELECT COUNT(*) FROM cariler WHERE durum = 1 AND kullanici_id = ?");
                        $stmt->execute([$kullanici_id]);
                        echo $stmt->fetchColumn();
                        ?>
                    </div>
                    <div>
                        <strong>Toplam Ürün:</strong> 
                        <?php 
                        $stmt = $db->prepare("SELECT COUNT(*) FROM urunler WHERE durum = 1 AND kullanici_id = ?");
                        $stmt->execute([$kullanici_id]);
                        echo $stmt->fetchColumn();
                        ?>
                    </div>
                    <div>
                        <strong>İşlem Türü:</strong> 
                        <?php 
                        $stmt = $db->prepare("SELECT COUNT(*) FROM islem_turleri WHERE durum = 1 AND kullanici_id = ?");
                        $stmt->execute([$kullanici_id]);
                        echo $stmt->fetchColumn();
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Yeni İşlem Türü Modal -->
    <div id="yeniTurModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">Yeni İşlem Türü Ekle</h2>
                <span class="close-modal" onclick="document.getElementById('yeniTurModal').classList.remove('active')">&times;</span>
            </div>
            <form method="POST" action="ayarlar.php">
                <div class="form-group">
                    <label>Tür Adı *</label>
                    <input type="text" name="tur_adi" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label>Kategori *</label>
                    <select name="kategori" class="form-control" required>
                        <option value="">Seçiniz</option>
                        <option value="gelir">Gelir</option>
                        <option value="gider">Gider</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Açıklama</label>
                    <textarea name="aciklama" class="form-control" rows="2"></textarea>
                </div>
                
                <button type="submit" name="tur_ekle" class="btn btn-success" style="width: 100%;">İşlem Türü Ekle</button>
            </form>
        </div>
    </div>
    
    <style>
        .bg-gray-light {
            background-color: #f5f5f5 !important;
            opacity: 0.7;
        }
    </style>
</body>
</html>