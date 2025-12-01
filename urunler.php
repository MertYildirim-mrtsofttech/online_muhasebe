<?php
require_once 'config.php';
girisKontrol();

$kullanici_id = $_SESSION['kullanici_id'];
$mesaj = '';
$mesaj_tip = '';

// Yeni ürün ekleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['urun_ekle'])) {
    try {
        $stmt = $db->prepare("INSERT INTO urunler (kullanici_id, urun_kodu, urun_adi, kategori, birim, 
                              alis_fiyati, satis_fiyati, kdv_orani, stok_miktari, min_stok, 
                              aciklama, durum) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
        $stmt->execute([
            $kullanici_id,
            $_POST['urun_kodu'],
            $_POST['urun_adi'],
            $_POST['kategori'],
            $_POST['birim'],
            str_replace(',', '.', $_POST['alis_fiyati']),
            str_replace(',', '.', $_POST['satis_fiyati']),
            str_replace(',', '.', $_POST['kdv_orani']),
            str_replace(',', '.', $_POST['stok_miktari']),
            str_replace(',', '.', $_POST['min_stok']),
            $_POST['aciklama']
        ]);
        
        $mesaj = 'Ürün başarıyla eklendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Ürün güncelleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['urun_guncelle'])) {
    try {
        $stmt = $db->prepare("UPDATE urunler SET urun_kodu = ?, urun_adi = ?, kategori = ?, 
                              birim = ?, alis_fiyati = ?, satis_fiyati = ?, kdv_orani = ?, 
                              min_stok = ?, aciklama = ? WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([
            $_POST['urun_kodu'],
            $_POST['urun_adi'],
            $_POST['kategori'],
            $_POST['birim'],
            str_replace(',', '.', $_POST['alis_fiyati']),
            str_replace(',', '.', $_POST['satis_fiyati']),
            str_replace(',', '.', $_POST['kdv_orani']),
            str_replace(',', '.', $_POST['min_stok']),
            $_POST['aciklama'],
            $_POST['urun_id'],
            $kullanici_id
        ]);
        
        $mesaj = 'Ürün bilgileri güncellendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Ürün silme
if (isset($_GET['sil'])) {
    try {
        $stmt = $db->prepare("UPDATE urunler SET durum = 0 WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$_GET['sil'], $kullanici_id]);
        
        $mesaj = 'Ürün pasife alındı.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Filtreleme
$filtre_sql = "WHERE durum = 1 AND kullanici_id = ?";
$filtre_params = [$kullanici_id];

if (isset($_GET['kategori']) && $_GET['kategori'] != '') {
    $filtre_sql .= " AND kategori = ?";
    $filtre_params[] = $_GET['kategori'];
}

if (isset($_GET['arama']) && $_GET['arama'] != '') {
    $filtre_sql .= " AND (urun_adi LIKE ? OR urun_kodu LIKE ?)";
    $arama = '%' . $_GET['arama'] . '%';
    $filtre_params[] = $arama;
    $filtre_params[] = $arama;
}

// Ürünleri listele
$stmt = $db->prepare("SELECT * FROM urunler $filtre_sql ORDER BY urun_adi");
$stmt->execute($filtre_params);
$urunler = $stmt->fetchAll();

// Kategorileri listele
$kategoriler_stmt = $db->prepare("SELECT DISTINCT kategori FROM urunler WHERE durum = 1 AND kullanici_id = ? ORDER BY kategori");
$kategoriler_stmt->execute([$kullanici_id]);
$kategoriler = $kategoriler_stmt->fetchAll();

// Düşük stok uyarısı
$dusuk_stok = [];
foreach ($urunler as $urun) {
    if ($urun['stok_miktari'] <= $urun['min_stok']) {
        $dusuk_stok[] = $urun;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ürün Yönetimi - Online Muhasebe</title>
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>📦 Ürün Yönetimi</h1>
            <button class="btn btn-primary" onclick="document.getElementById('yeniUrunModal').classList.add('active')">
                + Yeni Ürün
            </button>
        </div>
        
        <?php if ($mesaj): ?>
            <div class="alert alert-<?= $mesaj_tip ?>"><?= guvenliCikti($mesaj) ?></div>
        <?php endif; ?>
        
        <?php if (count($dusuk_stok) > 0): ?>
            <div class="alert alert-warning">
                <strong>⚠️ Düşük Stok Uyarısı:</strong> <?= count($dusuk_stok) ?> ürün minimum stok seviyesinin altında!
            </div>
        <?php endif; ?>
        
        <!-- Filtreleme -->
        <div class="dashboard-card" style="margin-bottom: 20px;">
            <div class="card-header">
                <h3>Filtrele ve Ara</h3>
            </div>
            <div class="card-body">
                <form method="GET" class="form-grid">
                    <div class="form-group">
                        <label>Kategori</label>
                        <select name="kategori" class="form-control">
                            <option value="">Tümü</option>
                            <?php foreach ($kategoriler as $kat): ?>
                            <option value="<?= guvenliCikti($kat['kategori']) ?>" <?= isset($_GET['kategori']) && $_GET['kategori'] == $kat['kategori'] ? 'selected' : '' ?>>
                                <?= guvenliCikti($kat['kategori']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Arama</label>
                        <input type="text" name="arama" class="form-control" placeholder="Ürün adı veya kodu" value="<?= $_GET['arama'] ?? '' ?>">
                    </div>
                    <div class="form-group" style="display: flex; align-items: flex-end; gap: 10px;">
                        <button type="submit" class="btn btn-primary">Ara</button>
                        <a href="urunler.php" class="btn btn-secondary">Temizle</a>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- İstatistikler -->
        <div class="stats-grid" style="margin-bottom: 20px;">
            <div class="stat-card blue">
                <div class="stat-icon">📦</div>
                <div class="stat-details">
                    <div class="stat-label">Toplam Ürün</div>
                    <div class="stat-value"><?= count($urunler) ?></div>
                </div>
            </div>
            <div class="stat-card orange">
                <div class="stat-icon">⚠️</div>
                <div class="stat-details">
                    <div class="stat-label">Düşük Stok</div>
                    <div class="stat-value"><?= count($dusuk_stok) ?></div>
                </div>
            </div>
        </div>
        
        <!-- Ürünler Tablosu -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>Ürün Listesi (<?= count($urunler) ?> kayıt)</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Ürün Kodu</th>
                                <th>Ürün Adı</th>
                                <th>Kategori</th>
                                <th>Birim</th>
                                <th>Alış Fiyatı</th>
                                <th>Satış Fiyatı</th>
                                <th>KDV</th>
                                <th>Stok</th>
                                <th>İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($urunler as $urun): ?>
                            <tr class="<?= $urun['stok_miktari'] <= $urun['min_stok'] ? 'bg-warning-light' : '' ?>">
                                <td><strong><?= guvenliCikti($urun['urun_kodu']) ?></strong></td>
                                <td><?= guvenliCikti($urun['urun_adi']) ?></td>
                                <td><?= guvenliCikti($urun['kategori']) ?></td>
                                <td><?= guvenliCikti($urun['birim']) ?></td>
                                <td><?= formatPara($urun['alis_fiyati']) ?></td>
                                <td><?= formatPara($urun['satis_fiyati']) ?></td>
                                <td>%<?= $urun['kdv_orani'] ?></td>
                                <td>
                                    <strong><?= number_format($urun['stok_miktari'], 2) ?></strong>
                                    <?php if ($urun['stok_miktari'] <= $urun['min_stok']): ?>
                                        <span class="badge badge-warning">Düşük!</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a href="#" class="action-icon action-edit" 
                                           onclick="document.getElementById('duzenleModal<?= $urun['id'] ?>').classList.add('active'); return false;">✏️</a>
                                        <a href="?sil=<?= $urun['id'] ?>" class="action-icon action-delete" 
                                           onclick="return confirm('Bu ürünü pasife almak istediğinizden emin misiniz?')">🗑️</a>
                                    </div>
                                </td>
                            </tr>
                            
                            <!-- Düzenleme Modal -->
                            <div id="duzenleModal<?= $urun['id'] ?>" class="modal">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h2 class="modal-title">Ürün Düzenle</h2>
                                        <span class="close-modal" onclick="document.getElementById('duzenleModal<?= $urun['id'] ?>').classList.remove('active')">&times;</span>
                                    </div>
                                    <form method="POST">
                                        <input type="hidden" name="urun_id" value="<?= $urun['id'] ?>">
                                        
                                        <div class="form-grid">
                                            <div class="form-group">
                                                <label>Ürün Kodu *</label>
                                                <input type="text" name="urun_kodu" class="form-control" value="<?= guvenliCikti($urun['urun_kodu']) ?>" required>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label>Kategori *</label>
                                                <input type="text" name="kategori" class="form-control" value="<?= guvenliCikti($urun['kategori']) ?>" required>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Ürün Adı *</label>
                                            <input type="text" name="urun_adi" class="form-control" value="<?= guvenliCikti($urun['urun_adi']) ?>" required>
                                        </div>
                                        
                                        <div class="form-grid">
                                            <div class="form-group">
                                                <label>Birim *</label>
                                                <select name="birim" class="form-control" required>
                                                    <option value="Adet" <?= $urun['birim'] == 'Adet' ? 'selected' : '' ?>>Adet</option>
                                                    <option value="Kg" <?= $urun['birim'] == 'Kg' ? 'selected' : '' ?>>Kg</option>
                                                    <option value="Lt" <?= $urun['birim'] == 'Lt' ? 'selected' : '' ?>>Lt</option>
                                                    <option value="M" <?= $urun['birim'] == 'M' ? 'selected' : '' ?>>M</option>
                                                    <option value="M2" <?= $urun['birim'] == 'M2' ? 'selected' : '' ?>>M²</option>
                                                    <option value="M3" <?= $urun['birim'] == 'M3' ? 'selected' : '' ?>>M³</option>
                                                    <option value="Paket" <?= $urun['birim'] == 'Paket' ? 'selected' : '' ?>>Paket</option>
                                                </select>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label>KDV Oranı (%) *</label>
                                                <input type="number" name="kdv_orani" class="form-control" step="0.01" value="<?= $urun['kdv_orani'] ?>" required>
                                            </div>
                                        </div>
                                        
                                        <div class="form-grid">
                                            <div class="form-group">
                                                <label>Alış Fiyatı *</label>
                                                <input type="number" name="alis_fiyati" class="form-control" step="0.01" value="<?= $urun['alis_fiyati'] ?>" required>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label>Satış Fiyatı *</label>
                                                <input type="number" name="satis_fiyati" class="form-control" step="0.01" value="<?= $urun['satis_fiyati'] ?>" required>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Minimum Stok Miktarı *</label>
                                            <input type="number" name="min_stok" class="form-control" step="0.01" value="<?= $urun['min_stok'] ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Açıklama</label>
                                            <textarea name="aciklama" class="form-control" rows="2"><?= guvenliCikti($urun['aciklama']) ?></textarea>
                                        </div>
                                        
                                        <button type="submit" name="urun_guncelle" class="btn btn-success" style="width: 100%;">Güncelle</button>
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
    
    <!-- Yeni Ürün Modal -->
    <div id="yeniUrunModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">Yeni Ürün Ekle</h2>
                <span class="close-modal" onclick="document.getElementById('yeniUrunModal').classList.remove('active')">&times;</span>
            </div>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Ürün Kodu *</label>
                        <input type="text" name="urun_kodu" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Kategori *</label>
                        <input type="text" name="kategori" class="form-control" list="kategoriler" required>
                        <datalist id="kategoriler">
                            <?php foreach ($kategoriler as $kat): ?>
                            <option value="<?= guvenliCikti($kat['kategori']) ?>">
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Ürün Adı *</label>
                    <input type="text" name="urun_adi" class="form-control" required>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Birim *</label>
                        <select name="birim" class="form-control" required>
                            <option value="Adet">Adet</option>
                            <option value="Kg">Kg</option>
                            <option value="Lt">Lt</option>
                            <option value="M">M</option>
                            <option value="M2">M²</option>
                            <option value="M3">M³</option>
                            <option value="Paket">Paket</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>KDV Oranı (%) *</label>
                        <input type="number" name="kdv_orani" class="form-control" step="0.01" value="20" required>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Alış Fiyatı *</label>
                        <input type="number" name="alis_fiyati" class="form-control" step="0.01" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Satış Fiyatı *</label>
                        <input type="number" name="satis_fiyati" class="form-control" step="0.01" required>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Başlangıç Stok Miktarı *</label>
                        <input type="number" name="stok_miktari" class="form-control" step="0.01" value="0" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Minimum Stok Miktarı *</label>
                        <input type="number" name="min_stok" class="form-control" step="0.01" value="10" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Açıklama</label>
                    <textarea name="aciklama" class="form-control" rows="2"></textarea>
                </div>
                
                <button type="submit" name="urun_ekle" class="btn btn-success" style="width: 100%;">Ürün Ekle</button>
            </form>
        </div>
    </div>
    
    <style>
        .bg-warning-light {
            background-color: #fff3cd !important;
        }
    </style>
</body>
</html>