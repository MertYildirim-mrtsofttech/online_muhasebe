<?php
require_once 'config.php';
girisKontrol();

$kullanici_id = $_SESSION['kullanici_id'];
$mesaj = '';
$mesaj_tip = '';

// Yeni bütçe ekleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['butce_ekle'])) {
    try {
        $stmt = $db->prepare("INSERT INTO butce (kullanici_id, yil, ay, kategori, butce_tipi, hedef_tutar, aciklama) 
                              VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $kullanici_id,
            $_POST['yil'],
            $_POST['ay'],
            $_POST['kategori'],
            $_POST['butce_tipi'],
            str_replace(',', '.', $_POST['hedef_tutar']),
            $_POST['aciklama']
        ]);
        
        $mesaj = 'Bütçe başarıyla eklendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Bütçe güncelleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['butce_guncelle'])) {
    try {
        $stmt = $db->prepare("UPDATE butce SET hedef_tutar = ?, aciklama = ? WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([
            str_replace(',', '.', $_POST['hedef_tutar']),
            $_POST['aciklama'],
            $_POST['butce_id'],
            $kullanici_id
        ]);
        
        $mesaj = 'Bütçe güncellendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Bütçe silme
if (isset($_GET['sil'])) {
    try {
        $stmt = $db->prepare("DELETE FROM butce WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$_GET['sil'], $kullanici_id]);
        
        $mesaj = 'Bütçe silindi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Seçili yıl ve ay
$secili_yil = $_GET['yil'] ?? date('Y');
$secili_ay = $_GET['ay'] ?? date('m');

// Bütçeleri listele ve gerçekleşme oranlarını hesapla
$stmt = $db->prepare("SELECT * FROM butce WHERE yil = ? AND ay = ? AND kullanici_id = ? ORDER BY butce_tipi, kategori");
$stmt->execute([$secili_yil, $secili_ay, $kullanici_id]);
$butceler = $stmt->fetchAll();

// Her bütçe için gerçekleşen tutarı hesapla
foreach ($butceler as &$butce) {
    $tarih_basi = $secili_yil . '-' . str_pad($secili_ay, 2, '0', STR_PAD_LEFT) . '-01';
    $tarih_sonu = date('Y-m-t', strtotime($tarih_basi));
    
    $stmt = $db->prepare("SELECT COALESCE(SUM(toplam_tutar), 0) as toplam 
                          FROM islemler i 
                          LEFT JOIN islem_turleri it ON i.tur_id = it.id
                          WHERE it.tur_adi = ? AND i.islem_tipi = ? 
                          AND i.islem_tarihi BETWEEN ? AND ? AND i.kullanici_id = ?");
    $stmt->execute([$butce['kategori'], $butce['butce_tipi'], $tarih_basi, $tarih_sonu, $kullanici_id]);
    $sonuc = $stmt->fetch();
    
    $butce['gerceklesen_tutar'] = $sonuc['toplam'];
    $butce['oran'] = $butce['hedef_tutar'] > 0 ? ($butce['gerceklesen_tutar'] / $butce['hedef_tutar']) * 100 : 0;
    
    // Gerçekleşen tutarı da veritabanına kaydet
    $stmt = $db->prepare("UPDATE butce SET gerceklesen_tutar = ? WHERE id = ? AND kullanici_id = ?");
    $stmt->execute([$butce['gerceklesen_tutar'], $butce['id'], $kullanici_id]);
}

// İşlem türlerini listele
$islem_turleri = $db->prepare("SELECT * FROM islem_turleri WHERE durum = 1 AND kullanici_id = ? ORDER BY kategori, tur_adi");
$islem_turleri->execute([$kullanici_id]);
$islem_turleri = $islem_turleri->fetchAll();

// Özet istatistikler
$toplam_hedef_gelir = 0;
$toplam_gerceklesen_gelir = 0;
$toplam_hedef_gider = 0;
$toplam_gerceklesen_gider = 0;

foreach ($butceler as $butce) {
    if ($butce['butce_tipi'] == 'gelir') {
        $toplam_hedef_gelir += $butce['hedef_tutar'];
        $toplam_gerceklesen_gelir += $butce['gerceklesen_tutar'];
    } else {
        $toplam_hedef_gider += $butce['hedef_tutar'];
        $toplam_gerceklesen_gider += $butce['gerceklesen_tutar'];
    }
}

$aylar = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 
          'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bütçe Yönetimi - Online Muhasebe</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
</head>
<body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>📋 Bütçe Yönetimi</h1>
            <button class="btn btn-primary" onclick="document.getElementById('yeniButceModal').classList.add('active')">
                + Yeni Bütçe
            </button>
        </div>
        
        <?php if ($mesaj): ?>
            <div class="alert alert-<?= $mesaj_tip ?>"><?= guvenliCikti($mesaj) ?></div>
        <?php endif; ?>
        
        <!-- Dönem Seçimi -->
        <div class="dashboard-card" style="margin-bottom: 20px;">
            <div class="card-header">
                <h3>Dönem Seçimi</h3>
            </div>
            <div class="card-body">
                <form method="GET" class="form-grid">
                    <div class="form-group">
                        <label>Yıl</label>
                        <select name="yil" class="form-control">
                            <?php for($y = date('Y') - 2; $y <= date('Y') + 2; $y++): ?>
                            <option value="<?= $y ?>" <?= $secili_yil == $y ? 'selected' : '' ?>><?= $y ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Ay</label>
                        <select name="ay" class="form-control">
                            <?php for($a = 1; $a <= 12; $a++): ?>
                            <option value="<?= str_pad($a, 2, '0', STR_PAD_LEFT) ?>" <?= $secili_ay == str_pad($a, 2, '0', STR_PAD_LEFT) ? 'selected' : '' ?>>
                                <?= $aylar[$a-1] ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group" style="display: flex; align-items: flex-end;">
                        <button type="submit" class="btn btn-primary">Görüntüle</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Özet Kartlar -->
        <div class="stats-grid" style="margin-bottom: 20px;">
            <div class="stat-card green">
                <div class="stat-icon">💰</div>
                <div class="stat-details">
                    <div class="stat-label">Gelir Bütçesi</div>
                    <div class="stat-value"><?= formatPara($toplam_hedef_gelir) ?></div>
                    <small>Gerçekleşen: <?= formatPara($toplam_gerceklesen_gelir) ?> 
                        (<?= $toplam_hedef_gelir > 0 ? round(($toplam_gerceklesen_gelir / $toplam_hedef_gelir) * 100) : 0 ?>%)</small>
                </div>
            </div>
            
            <div class="stat-card red">
                <div class="stat-icon">💸</div>
                <div class="stat-details">
                    <div class="stat-label">Gider Bütçesi</div>
                    <div class="stat-value"><?= formatPara($toplam_hedef_gider) ?></div>
                    <small>Gerçekleşen: <?= formatPara($toplam_gerceklesen_gider) ?> 
                        (<?= $toplam_hedef_gider > 0 ? round(($toplam_gerceklesen_gider / $toplam_hedef_gider) * 100) : 0 ?>%)</small>
                </div>
            </div>
            
            <div class="stat-card blue">
                <div class="stat-icon">📊</div>
                <div class="stat-details">
                    <div class="stat-label">Net Bütçe</div>
                    <div class="stat-value"><?= formatPara($toplam_hedef_gelir - $toplam_hedef_gider) ?></div>
                    <small>Gerçekleşen: <?= formatPara($toplam_gerceklesen_gelir - $toplam_gerceklesen_gider) ?></small>
                </div>
            </div>
        </div>
        
        <!-- Bütçe Tablosu -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>Bütçe Detayları - <?= $aylar[$secili_ay-1] ?> <?= $secili_yil ?></h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Kategori</th>
                                <th>Tip</th>
                                <th>Hedef Tutar</th>
                                <th>Gerçekleşen</th>
                                <th>Fark</th>
                                <th>Oran</th>
                                <th>İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($butceler)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 30px;">
                                    Bu dönem için bütçe tanımlanmamış.
                                </td>
                            </tr>
                            <?php else: ?>
                                <?php foreach ($butceler as $butce): ?>
                                <tr>
                                    <td><strong><?= guvenliCikti($butce['kategori']) ?></strong></td>
                                    <td>
                                        <span class="badge <?= $butce['butce_tipi'] == 'gelir' ? 'badge-success' : 'badge-danger' ?>">
                                            <?= ucfirst($butce['butce_tipi']) ?>
                                        </span>
                                    </td>
                                    <td><?= formatPara($butce['hedef_tutar']) ?></td>
                                    <td><?= formatPara($butce['gerceklesen_tutar']) ?></td>
                                    <td class="<?php 
                                        $fark = $butce['hedef_tutar'] - $butce['gerceklesen_tutar'];
                                        if ($butce['butce_tipi'] == 'gelir') {
                                            // Gelirde fazla olması iyi (yeşil), eksik olması kötü (kırmızı)
                                            echo $fark <= 0 ? 'text-success' : 'text-danger';
                                        } else {
                                            // Giderde az olması iyi (yeşil), fazla olması kötü (kırmızı)
                                            echo $fark >= 0 ? 'text-success' : 'text-danger';
                                        }
                                    ?>">
                                        <?= $fark < 0 ? '+' : '-' ?><?= formatPara(abs($fark)) ?>
                                    </td>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <div style="flex: 1; background: #e0e0e0; height: 20px; border-radius: 10px; overflow: hidden;">
                                                <div style="width: <?= min($butce['oran'], 100) ?>%; height: 100%; 
                                                     background: <?= $butce['oran'] > 100 ? '#27ae60' : ($butce['oran'] > 80 ? '#f39c12' : '#e74c3c') ?>;">
                                                </div>
                                            </div>
                                            <strong><?= round($butce['oran']) ?>%</strong>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="actions">
                                            <a href="#" class="action-icon action-edit" 
                                               onclick="document.getElementById('duzenleModal<?= $butce['id'] ?>').classList.add('active'); return false;">✏️</a>
                                            <a href="?sil=<?= $butce['id'] ?>&yil=<?= $secili_yil ?>&ay=<?= $secili_ay ?>" 
                                               class="action-icon action-delete" 
                                               onclick="return confirm('Bu bütçeyi silmek istediğinizden emin misiniz?')">🗑️</a>
                                        </div>
                                    </td>
                                </tr>
                                
                                <!-- Düzenleme Modal -->
                                <div id="duzenleModal<?= $butce['id'] ?>" class="modal">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h2 class="modal-title">Bütçe Düzenle</h2>
                                            <span class="close-modal" onclick="document.getElementById('duzenleModal<?= $butce['id'] ?>').classList.remove('active')">&times;</span>
                                        </div>
                                        <form method="POST">
                                            <input type="hidden" name="butce_id" value="<?= $butce['id'] ?>">
                                            
                                            <div class="form-group">
                                                <label>Kategori</label>
                                                <input type="text" class="form-control" value="<?= guvenliCikti($butce['kategori']) ?>" disabled>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label>Hedef Tutar *</label>
                                                <input type="number" name="hedef_tutar" class="form-control" step="0.01" value="<?= $butce['hedef_tutar'] ?>" required>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label>Açıklama</label>
                                                <textarea name="aciklama" class="form-control" rows="2"><?= guvenliCikti($butce['aciklama']) ?></textarea>
                                            </div>
                                            
                                            <button type="submit" name="butce_guncelle" class="btn btn-success" style="width: 100%;">Güncelle</button>
                                        </form>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Yeni Bütçe Modal -->
    <div id="yeniButceModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">Yeni Bütçe Ekle</h2>
                <span class="close-modal" onclick="document.getElementById('yeniButceModal').classList.remove('active')">&times;</span>
            </div>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Yıl *</label>
                        <select name="yil" class="form-control" required>
                            <?php for($y = date('Y') - 1; $y <= date('Y') + 2; $y++): ?>
                            <option value="<?= $y ?>" <?= $y == $secili_yil ? 'selected' : '' ?>><?= $y ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Ay *</label>
                        <select name="ay" class="form-control" required>
                            <?php for($a = 1; $a <= 12; $a++): ?>
                            <option value="<?= str_pad($a, 2, '0', STR_PAD_LEFT) ?>" <?= $a == $secili_ay ? 'selected' : '' ?>>
                                <?= $aylar[$a-1] ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Bütçe Tipi *</label>
                    <select name="butce_tipi" class="form-control" required id="butceTipi">
                        <option value="">Seçiniz</option>
                        <option value="gelir">Gelir</option>
                        <option value="gider">Gider</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Kategori (İşlem Türü) *</label>
                    <select name="kategori" class="form-control" required id="kategoriSelect">
                        <option value="">Önce bütçe tipi seçin</option>
                        <?php foreach ($islem_turleri as $tur): ?>
                        <option value="<?= guvenliCikti($tur['tur_adi']) ?>" data-tip="<?= $tur['kategori'] ?>">
                            <?= guvenliCikti($tur['tur_adi']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Hedef Tutar *</label>
                    <input type="number" name="hedef_tutar" class="form-control" step="0.01" required>
                </div>
                
                <div class="form-group">
                    <label>Açıklama</label>
                    <textarea name="aciklama" class="form-control" rows="2"></textarea>
                </div>
                
                <button type="submit" name="butce_ekle" class="btn btn-success" style="width: 100%;">Bütçe Ekle</button>
            </form>
        </div>
    </div>
    
    <script>
    document.getElementById('butceTipi').addEventListener('change', function() {
        const tip = this.value;
        const select = document.getElementById('kategoriSelect');
        const options = select.querySelectorAll('option');
        
        options.forEach(option => {
            if (option.value === '') {
                option.style.display = 'block';
                option.textContent = 'Seçiniz';
            } else {
                const dataTip = option.getAttribute('data-tip');
                option.style.display = (dataTip === tip) ? 'block' : 'none';
            }
        });
        
        select.value = '';
    });
    </script>
</body>
</html>