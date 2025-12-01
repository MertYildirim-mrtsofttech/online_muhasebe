<?php
require_once 'config.php';
girisKontrol();

$kullanici_id = $_SESSION['kullanici_id'];
$mesaj = '';
$mesaj_tip = '';

// Yeni fatura ekleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['fatura_ekle'])) {
    try {
        $db->beginTransaction();
        
        $fatura_no = $_POST['fatura_no'];
        $fatura_tipi = $_POST['fatura_tipi'];
        $cari_id = $_POST['cari_id'];
        $fatura_tarihi = $_POST['fatura_tarihi'];
        $vade_tarihi = $_POST['vade_tarihi'];
        $aciklama = $_POST['aciklama'];
        
        // Fatura başlığını ekle
        $stmt = $db->prepare("INSERT INTO faturalar (kullanici_id, fatura_no, fatura_tipi, cari_id, fatura_tarihi, 
                              vade_tarihi, aciklama, durum) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, 'bekliyor')");
        $stmt->execute([$kullanici_id, $fatura_no, $fatura_tipi, $cari_id, $fatura_tarihi, $vade_tarihi, $aciklama]);
        $fatura_id = $db->lastInsertId();
        
        // Fatura kalemlerini ekle
        $ara_toplam = 0;
        $toplam_kdv = 0;
        
        if (isset($_POST['urun_id']) && is_array($_POST['urun_id'])) {
            for ($i = 0; $i < count($_POST['urun_id']); $i++) {
                $urun_id = $_POST['urun_id'][$i];
                $miktar = str_replace(',', '.', $_POST['miktar'][$i]);
                $birim_fiyat = str_replace(',', '.', $_POST['birim_fiyat'][$i]);
                $kdv_orani = str_replace(',', '.', $_POST['kdv_orani'][$i]);
                
                $tutar = $miktar * $birim_fiyat;
                $kdv_tutari = $tutar * ($kdv_orani / 100);
                $toplam = $tutar + $kdv_tutari;
                
                $stmt = $db->prepare("INSERT INTO fatura_kalemleri (fatura_id, urun_id, miktar, 
                                      birim_fiyat, kdv_orani, tutar, kdv_tutari, toplam) 
                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$fatura_id, $urun_id, $miktar, $birim_fiyat, $kdv_orani, $tutar, $kdv_tutari, $toplam]);
                
                $ara_toplam += $tutar;
                $toplam_kdv += $kdv_tutari;
            }
        }
        
        // Fatura toplamlarını güncelle
        $stmt = $db->prepare("UPDATE faturalar SET ara_toplam = ?, kdv_toplam = ?, 
                              genel_toplam = ? WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$ara_toplam, $toplam_kdv, ($ara_toplam + $toplam_kdv), $fatura_id, $kullanici_id]);
        
        $db->commit();
        $mesaj = 'Fatura başarıyla eklendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $db->rollBack();
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Fatura durumu güncelleme
if (isset($_GET['durum_guncelle'])) {
    try {
        $id = $_GET['durum_guncelle'];
        $yeni_durum = $_GET['yeni_durum'];
        
        $stmt = $db->prepare("UPDATE faturalar SET durum = ?, odeme_tarihi = ? 
                              WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$yeni_durum, ($yeni_durum == 'odendi' ? date('Y-m-d') : null), $id, $kullanici_id]);
        
        $mesaj = 'Fatura durumu güncellendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Fatura silme
if (isset($_GET['sil'])) {
    try {
        $id = $_GET['sil'];
        
        $db->beginTransaction();
        
        // Önce faturanın kullanıcıya ait olduğunu kontrol et
        $stmt = $db->prepare("SELECT id FROM faturalar WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$id, $kullanici_id]);
        if ($stmt->fetch()) {
            $stmt = $db->prepare("DELETE FROM fatura_kalemleri WHERE fatura_id = ?");
            $stmt->execute([$id]);
            
            $stmt = $db->prepare("DELETE FROM faturalar WHERE id = ? AND kullanici_id = ?");
            $stmt->execute([$id, $kullanici_id]);
        }
        
        $db->commit();
        
        $mesaj = 'Fatura silindi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $db->rollBack();
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Filtreleme
$filtre_sql = "WHERE f.kullanici_id = ?";
$filtre_params = [$kullanici_id];

if (isset($_GET['fatura_tipi']) && $_GET['fatura_tipi'] != '') {
    $filtre_sql .= " AND f.fatura_tipi = ?";
    $filtre_params[] = $_GET['fatura_tipi'];
}

if (isset($_GET['durum']) && $_GET['durum'] != '') {
    $filtre_sql .= " AND f.durum = ?";
    $filtre_params[] = $_GET['durum'];
}

// Faturaları listele
$stmt = $db->prepare("SELECT f.*, c.unvan
                      FROM faturalar f 
                      LEFT JOIN cariler c ON f.cari_id = c.id
                      $filtre_sql
                      ORDER BY f.fatura_tarihi DESC, f.olusturma_tarihi DESC");
$stmt->execute($filtre_params);
$faturalar = $stmt->fetchAll();

// Dropdown verileri
$stmt = $db->prepare("SELECT * FROM cariler WHERE durum = 1 AND kullanici_id = ? ORDER BY unvan");
$stmt->execute([$kullanici_id]);
$cariler = $stmt->fetchAll();

$stmt = $db->prepare("SELECT * FROM urunler WHERE durum = 1 AND kullanici_id = ? ORDER BY urun_adi");
$stmt->execute([$kullanici_id]);
$urunler = $stmt->fetchAll();

// İstatistikler
$toplam_bekleyen = 0;
$toplam_odenen = 0;
foreach ($faturalar as $fatura) {
    if ($fatura['durum'] == 'bekliyor') {
        $toplam_bekleyen += $fatura['genel_toplam'];
    } elseif ($fatura['durum'] == 'odendi') {
        $toplam_odenen += $fatura['genel_toplam'];
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faturalar - Online Muhasebe</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
</head>
<body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>📄 Fatura Yönetimi</h1>
            <button class="btn btn-primary" onclick="document.getElementById('yeniFaturaModal').classList.add('active')">
                + Yeni Fatura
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
                        <label>Fatura Tipi</label>
                        <select name="fatura_tipi" class="form-control">
                            <option value="">Tümü</option>
                            <option value="alis" <?= isset($_GET['fatura_tipi']) && $_GET['fatura_tipi'] == 'alis' ? 'selected' : '' ?>>Alış Faturası</option>
                            <option value="satis" <?= isset($_GET['fatura_tipi']) && $_GET['fatura_tipi'] == 'satis' ? 'selected' : '' ?>>Satış Faturası</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Durum</label>
                        <select name="durum" class="form-control">
                            <option value="">Tümü</option>
                            <option value="bekliyor" <?= isset($_GET['durum']) && $_GET['durum'] == 'bekliyor' ? 'selected' : '' ?>>Bekliyor</option>
                            <option value="odendi" <?= isset($_GET['durum']) && $_GET['durum'] == 'odendi' ? 'selected' : '' ?>>Ödendi</option>
                            <option value="iptal" <?= isset($_GET['durum']) && $_GET['durum'] == 'iptal' ? 'selected' : '' ?>>İptal</option>
                        </select>
                    </div>
                    <div class="form-group" style="display: flex; align-items: flex-end; gap: 10px;">
                        <button type="submit" class="btn btn-primary">Filtrele</button>
                        <a href="faturalar.php" class="btn btn-secondary">Temizle</a>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Özet İstatistikler -->
        <div class="stats-grid" style="margin-bottom: 20px;">
            <div class="stat-card orange">
                <div class="stat-icon">⏳</div>
                <div class="stat-details">
                    <div class="stat-label">Bekleyen Faturalar</div>
                    <div class="stat-value"><?= formatPara($toplam_bekleyen) ?></div>
                </div>
            </div>
            <div class="stat-card green">
                <div class="stat-icon">✅</div>
                <div class="stat-details">
                    <div class="stat-label">Ödenen Faturalar</div>
                    <div class="stat-value"><?= formatPara($toplam_odenen) ?></div>
                </div>
            </div>
        </div>
        
        <!-- Faturalar Tablosu -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>Fatura Listesi (<?= count($faturalar) ?> kayıt)</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Fatura No</th>
                                <th>Tarih</th>
                                <th>Vade</th>
                                <th>Tip</th>
                                <th>Cari</th>
                                <th>Tutar</th>
                                <th>Durum</th>
                                <th>İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($faturalar as $fatura): ?>
                            <tr>
                                <td><strong><?= guvenliCikti($fatura['fatura_no']) ?></strong></td>
                                <td><?= formatTarih($fatura['fatura_tarihi']) ?></td>
                                <td><?= formatTarih($fatura['vade_tarihi']) ?></td>
                                <td>
                                    <span class="badge <?= $fatura['fatura_tipi'] == 'satis' ? 'badge-success' : 'badge-info' ?>">
                                        <?= $fatura['fatura_tipi'] == 'satis' ? 'Satış' : 'Alış' ?>
                                    </span>
                                </td>
                                <td><?= guvenliCikti($fatura['unvan']) ?></td>
                                <td><strong><?= formatPara($fatura['genel_toplam']) ?></strong></td>
                                <td>
                                    <?php if ($fatura['durum'] == 'bekliyor'): ?>
                                        <span class="badge badge-warning">Bekliyor</span>
                                    <?php elseif ($fatura['durum'] == 'odendi'): ?>
                                        <span class="badge badge-success">Ödendi</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">İptal</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="actions">
                                        <?php if ($fatura['durum'] == 'bekliyor'): ?>
                                            <a href="?durum_guncelle=<?= $fatura['id'] ?>&yeni_durum=odendi" 
                                               class="btn btn-sm btn-success" 
                                               onclick="return confirm('Fatura ödenmiş olarak işaretlensin mi?')">Ödendi</a>
                                        <?php endif; ?>
                                        <a href="?sil=<?= $fatura['id'] ?>" class="action-icon action-delete" 
                                           onclick="return confirm('Bu faturayı silmek istediğinizden emin misiniz?')">🗑️</a>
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
    
    <!-- Yeni Fatura Modal -->
    <div id="yeniFaturaModal" class="modal">
        <div class="modal-content" style="max-width: 900px;">
            <div class="modal-header">
                <h2 class="modal-title">Yeni Fatura Ekle</h2>
                <span class="close-modal" onclick="document.getElementById('yeniFaturaModal').classList.remove('active')">&times;</span>
            </div>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Fatura No *</label>
                        <input type="text" name="fatura_no" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Fatura Tipi *</label>
                        <select name="fatura_tipi" class="form-control" required>
                            <option value="">Seçiniz</option>
                            <option value="satis">Satış Faturası</option>
                            <option value="alis">Alış Faturası</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Cari *</label>
                        <select name="cari_id" class="form-control" required>
                            <option value="">Seçiniz</option>
                            <?php foreach ($cariler as $cari): ?>
                            <option value="<?= $cari['id'] ?>"><?= guvenliCikti($cari['unvan']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Fatura Tarihi *</label>
                        <input type="date" name="fatura_tarihi" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Vade Tarihi *</label>
                        <input type="date" name="vade_tarihi" class="form-control" value="<?= date('Y-m-d', strtotime('+30 days')) ?>" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Açıklama</label>
                    <textarea name="aciklama" class="form-control" rows="2"></textarea>
                </div>
                
                <hr>
                <h3>Fatura Kalemleri</h3>
                
                <div id="faturaKalemleri">
                    <div class="kalem-row" style="display: grid; grid-template-columns: 2fr 1fr 1fr 1fr 40px; gap: 10px; margin-bottom: 10px;">
                        <div class="form-group">
                            <label>Ürün *</label>
                            <select name="urun_id[]" class="form-control" required>
                                <option value="">Seçiniz</option>
                                <?php foreach ($urunler as $urun): ?>
                                <option value="<?= $urun['id'] ?>" data-fiyat="<?= $urun['satis_fiyati'] ?>" data-kdv="<?= $urun['kdv_orani'] ?>">
                                    <?= guvenliCikti($urun['urun_adi']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Miktar *</label>
                            <input type="number" name="miktar[]" class="form-control" step="0.01" value="1" required>
                        </div>
                        <div class="form-group">
                            <label>Birim Fiyat *</label>
                            <input type="number" name="birim_fiyat[]" class="form-control" step="0.01" required>
                        </div>
                        <div class="form-group">
                            <label>KDV (%) *</label>
                            <input type="number" name="kdv_orani[]" class="form-control" step="0.01" value="20" required>
                        </div>
                        <div style="display: flex; align-items: flex-end;">
                            <button type="button" class="btn btn-danger btn-sm" onclick="this.parentElement.parentElement.remove()">🗑️</button>
                        </div>
                    </div>
                </div>
                
                <button type="button" class="btn btn-secondary" onclick="kalemEkle()">+ Kalem Ekle</button>
                
                <hr>
                <button type="submit" name="fatura_ekle" class="btn btn-success" style="width: 100%;">Faturayı Kaydet</button>
            </form>
        </div>
    </div>
    
    <script>
    function kalemEkle() {
        const kalemlerId = document.getElementById('faturaKalemleri');
        const yeniKalem = kalemlerId.firstElementChild.cloneNode(true);
        kalemlerId.appendChild(yeniKalem);
    }
    
    // Ürün seçildiğinde fiyat ve KDV'yi otomatik doldur
    document.addEventListener('change', function(e) {
        if (e.target.name === 'urun_id[]') {
            const option = e.target.selectedOptions[0];
            const row = e.target.closest('.kalem-row');
            if (option && option.dataset.fiyat) {
                row.querySelector('input[name="birim_fiyat[]"]').value = option.dataset.fiyat;
                row.querySelector('input[name="kdv_orani[]"]').value = option.dataset.kdv;
            }
        }
    });
    </script>
</body>
</html>