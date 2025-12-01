<?php
require_once 'config.php';
girisKontrol();

$kullanici_id = $_SESSION['kullanici_id'];
$mesaj = '';
$mesaj_tip = '';

// Yeni stok hareketi ekleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['hareket_ekle'])) {
    try {
        $db->beginTransaction();
        
        $urun_id = $_POST['urun_id'];
        $hareket_tipi = $_POST['hareket_tipi'];
        $miktar = str_replace(',', '.', $_POST['miktar']);
        $birim_fiyat = isset($_POST['birim_fiyat']) ? str_replace(',', '.', $_POST['birim_fiyat']) : 0;
        $toplam_tutar = $miktar * $birim_fiyat;
        $aciklama = $_POST['aciklama'];
        $hareket_tarihi = $_POST['hareket_tarihi'];
        
        // Stok hareketini kaydet
        $stmt = $db->prepare("INSERT INTO stok_hareketleri (kullanici_id, urun_id, hareket_tipi, miktar, 
                              birim_fiyat, toplam_tutar, aciklama, hareket_tarihi) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$kullanici_id, $urun_id, $hareket_tipi, $miktar, $birim_fiyat, $toplam_tutar, 
                        $aciklama, $hareket_tarihi]);
        
        // Ürün stok miktarını güncelle (sadece kullanıcının kendi ürünü)
        if ($hareket_tipi == 'giris') {
            $stmt = $db->prepare("UPDATE urunler SET stok_miktari = stok_miktari + ? WHERE id = ? AND kullanici_id = ?");
        } elseif ($hareket_tipi == 'cikis') {
            $stmt = $db->prepare("UPDATE urunler SET stok_miktari = stok_miktari - ? WHERE id = ? AND kullanici_id = ?");
        } else { // sayim
            $stmt = $db->prepare("UPDATE urunler SET stok_miktari = ? WHERE id = ? AND kullanici_id = ?");
        }
        $stmt->execute([$miktar, $urun_id, $kullanici_id]);
        
        $db->commit();
        $mesaj = 'Stok hareketi başarıyla eklendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $db->rollBack();
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Hareket silme
if (isset($_GET['sil'])) {
    try {
        $id = $_GET['sil'];
        
        $db->beginTransaction();
        
        // Önce hareket bilgisini al (sadece kullanıcının hareketi)
        $stmt = $db->prepare("SELECT * FROM stok_hareketleri WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$id, $kullanici_id]);
        $hareket = $stmt->fetch();
        
        if ($hareket) {
            // Stok miktarını geri al
            if ($hareket['hareket_tipi'] == 'giris') {
                $stmt = $db->prepare("UPDATE urunler SET stok_miktari = stok_miktari - ? WHERE id = ? AND kullanici_id = ?");
            } elseif ($hareket['hareket_tipi'] == 'cikis') {
                $stmt = $db->prepare("UPDATE urunler SET stok_miktari = stok_miktari + ? WHERE id = ? AND kullanici_id = ?");
            }
            
            if ($hareket['hareket_tipi'] != 'sayim') {
                $stmt->execute([$hareket['miktar'], $hareket['urun_id'], $kullanici_id]);
            }
            
            // Hareketi sil
            $stmt = $db->prepare("DELETE FROM stok_hareketleri WHERE id = ? AND kullanici_id = ?");
            $stmt->execute([$id, $kullanici_id]);
        }
        
        $db->commit();
        $mesaj = 'Hareket silindi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $db->rollBack();
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Filtreleme
$filtre_sql = "WHERE sh.kullanici_id = ?";
$filtre_params = [$kullanici_id];

if (isset($_GET['urun_id']) && $_GET['urun_id'] != '') {
    $filtre_sql .= " AND sh.urun_id = ?";
    $filtre_params[] = $_GET['urun_id'];
}

if (isset($_GET['hareket_tipi']) && $_GET['hareket_tipi'] != '') {
    $filtre_sql .= " AND sh.hareket_tipi = ?";
    $filtre_params[] = $_GET['hareket_tipi'];
}

if (isset($_GET['baslangic']) && $_GET['baslangic'] != '') {
    $filtre_sql .= " AND sh.hareket_tarihi >= ?";
    $filtre_params[] = $_GET['baslangic'];
}

if (isset($_GET['bitis']) && $_GET['bitis'] != '') {
    $filtre_sql .= " AND sh.hareket_tarihi <= ?";
    $filtre_params[] = $_GET['bitis'];
}

// Hareketleri listele
$stmt = $db->prepare("SELECT sh.*, u.urun_adi, u.urun_kodu, u.birim
                      FROM stok_hareketleri sh 
                      LEFT JOIN urunler u ON sh.urun_id = u.id
                      $filtre_sql
                      ORDER BY sh.hareket_tarihi DESC, sh.olusturma_tarihi DESC");
$stmt->execute($filtre_params);
$hareketler = $stmt->fetchAll();

// Dropdown verileri
$urunler = $db->prepare("SELECT * FROM urunler WHERE durum = 1 AND kullanici_id = ? ORDER BY urun_adi");
$urunler->execute([$kullanici_id]);
$urunler = $urunler->fetchAll();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stok Hareketleri - Online Muhasebe</title>
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>📊 Stok Hareketleri</h1>
            <button class="btn btn-primary" onclick="document.getElementById('yeniHareketModal').classList.add('active')">
                + Yeni Hareket
            </button>
        </div>
        
        <?php if ($mesaj): ?>
            <div class="alert alert-<?= $mesaj_tip ?>"><?= guvenliCikti($mesaj) ?></div>
        <?php endif; ?>
        
        <!-- Filtreleme -->
        <div class="dashboard-card" style="margin-bottom: 20px;">
            <div class="card-header">
                <h3>Filtrele</h3>
            </div>
            <div class="card-body">
                <form method="GET" class="form-grid">
                    <div class="form-group">
                        <label>Ürün</label>
                        <select name="urun_id" class="form-control">
                            <option value="">Tümü</option>
                            <?php foreach ($urunler as $urun): ?>
                            <option value="<?= $urun['id'] ?>" <?= isset($_GET['urun_id']) && $_GET['urun_id'] == $urun['id'] ? 'selected' : '' ?>>
                                <?= guvenliCikti($urun['urun_adi']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Hareket Tipi</label>
                        <select name="hareket_tipi" class="form-control">
                            <option value="">Tümü</option>
                            <option value="giris" <?= isset($_GET['hareket_tipi']) && $_GET['hareket_tipi'] == 'giris' ? 'selected' : '' ?>>Giriş</option>
                            <option value="cikis" <?= isset($_GET['hareket_tipi']) && $_GET['hareket_tipi'] == 'cikis' ? 'selected' : '' ?>>Çıkış</option>
                            <option value="sayim" <?= isset($_GET['hareket_tipi']) && $_GET['hareket_tipi'] == 'sayim' ? 'selected' : '' ?>>Sayım</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Başlangıç</label>
                        <input type="date" name="baslangic" class="form-control" value="<?= $_GET['baslangic'] ?? '' ?>">
                    </div>
                    <div class="form-group">
                        <label>Bitiş</label>
                        <input type="date" name="bitis" class="form-control" value="<?= $_GET['bitis'] ?? '' ?>">
                    </div>
                    <div class="form-group" style="display: flex; align-items: flex-end; gap: 10px;">
                        <button type="submit" class="btn btn-primary">Filtrele</button>
                        <a href="stok.php" class="btn btn-secondary">Temizle</a>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Hareketler Tablosu -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>Hareket Listesi (<?= count($hareketler) ?> kayıt)</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Tarih</th>
                                <th>Ürün Kodu</th>
                                <th>Ürün Adı</th>
                                <th>Hareket Tipi</th>
                                <th>Miktar</th>
                                <th>Birim Fiyat</th>
                                <th>Toplam</th>
                                <th>Açıklama</th>
                                <th>İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($hareketler as $hareket): ?>
                            <tr>
                                <td><?= formatTarih($hareket['hareket_tarihi']) ?></td>
                                <td><?= guvenliCikti($hareket['urun_kodu']) ?></td>
                                <td><?= guvenliCikti($hareket['urun_adi']) ?></td>
                                <td>
                                    <?php if ($hareket['hareket_tipi'] == 'giris'): ?>
                                        <span class="badge badge-success">Giriş</span>
                                    <?php elseif ($hareket['hareket_tipi'] == 'cikis'): ?>
                                        <span class="badge badge-danger">Çıkış</span>
                                    <?php else: ?>
                                        <span class="badge badge-info">Sayım</span>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= number_format($hareket['miktar'], 2) ?> <?= $hareket['birim'] ?></strong></td>
                                <td><?= formatPara($hareket['birim_fiyat']) ?></td>
                                <td><?= formatPara($hareket['toplam_tutar']) ?></td>
                                <td><?= guvenliCikti($hareket['aciklama']) ?></td>
                                <td>
                                    <div class="actions">
                                        <a href="?sil=<?= $hareket['id'] ?>" class="action-icon action-delete" 
                                           onclick="return confirm('Bu hareketi silmek istediğinizden emin misiniz? Stok miktarı geri alınacaktır.')">🗑️</a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Yeni Hareket Modal -->
    <div id="yeniHareketModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">Yeni Stok Hareketi</h2>
                <span class="close-modal" onclick="document.getElementById('yeniHareketModal').classList.remove('active')">&times;</span>
            </div>
            <form method="POST">
                <div class="form-group">
                    <label>Ürün *</label>
                    <select name="urun_id" class="form-control" required id="urunSelect">
                        <option value="">Seçiniz</option>
                        <?php foreach ($urunler as $urun): ?>
                        <option value="<?= $urun['id'] ?>" 
                                data-stok="<?= $urun['stok_miktari'] ?>" 
                                data-birim="<?= $urun['birim'] ?>"
                                data-alis="<?= $urun['alis_fiyati'] ?>"
                                data-satis="<?= $urun['satis_fiyati'] ?>">
                            <?= guvenliCikti($urun['urun_adi']) ?> (Stok: <?= number_format($urun['stok_miktari'], 2) ?> <?= $urun['birim'] ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Hareket Tipi *</label>
                    <select name="hareket_tipi" class="form-control" required id="hareketTipi">
                        <option value="">Seçiniz</option>
                        <option value="giris">Giriş (Alış)</option>
                        <option value="cikis">Çıkış (Satış)</option>
                        <option value="sayim">Sayım Düzeltmesi</option>
                    </select>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Miktar *</label>
                        <input type="number" name="miktar" class="form-control" step="0.01" required id="miktar">
                    </div>
                    
                    <div class="form-group">
                        <label>Birim Fiyat</label>
                        <input type="number" name="birim_fiyat" class="form-control" step="0.01" id="birimFiyat">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Hareket Tarihi *</label>
                    <input type="date" name="hareket_tarihi" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Açıklama</label>
                    <textarea name="aciklama" class="form-control" rows="3"></textarea>
                </div>
                
                <button type="submit" name="hareket_ekle" class="btn btn-success" style="width: 100%;">Hareket Ekle</button>
            </form>
        </div>
    </div>
    
    <script>
    // Hareket tipine göre birim fiyatı otomatik doldur
    document.getElementById('hareketTipi').addEventListener('change', function() {
        const urunSelect = document.getElementById('urunSelect');
        const selectedOption = urunSelect.selectedOptions[0];
        const birimFiyat = document.getElementById('birimFiyat');
        
        if (selectedOption && selectedOption.value) {
            if (this.value === 'giris') {
                birimFiyat.value = selectedOption.dataset.alis;
            } else if (this.value === 'cikis') {
                birimFiyat.value = selectedOption.dataset.satis;
            } else {
                birimFiyat.value = '';
            }
        }
    });
    
    // Ürün seçildiğinde de fiyatı güncelle
    document.getElementById('urunSelect').addEventListener('change', function() {
        const hareketTipi = document.getElementById('hareketTipi').value;
        const birimFiyat = document.getElementById('birimFiyat');
        
        if (this.value && hareketTipi) {
            if (hareketTipi === 'giris') {
                birimFiyat.value = this.selectedOptions[0].dataset.alis;
            } else if (hareketTipi === 'cikis') {
                birimFiyat.value = this.selectedOptions[0].dataset.satis;
            }
        }
    });
    </script>
</body>
</html>