<?php
require_once 'config.php';
girisKontrol();

// KRİTİK: Kullanıcı ID'sini al ve MUTLAKA kullan
$kullanici_id = $_SESSION['kullanici_id'];

$mesaj = '';
$mesaj_tip = '';

// Yeni işlem ekleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['islem_ekle'])) {
    try {
        $islem_tipi = $_POST['islem_tipi'];
        $tur_id = $_POST['tur_id'];
        $cari_id = $_POST['cari_id'] ?: null;
        $banka_hesap_id = $_POST['banka_hesap_id'] ?: null;
        $tutar = str_replace(',', '.', $_POST['tutar']);
        $kdv_orani = str_replace(',', '.', $_POST['kdv_orani']);
        $kdv_tutari = $tutar * ($kdv_orani / 100);
        $toplam_tutar = $tutar + $kdv_tutari;
        $aciklama = $_POST['aciklama'];
        $islem_tarihi = $_POST['islem_tarihi'];
        
        // GÜVENLİK: Seçilen tür/cari/banka bu kullanıcıya ait mi kontrol et
        $stmt = $db->prepare("SELECT id FROM islem_turleri WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$tur_id, $kullanici_id]);
        if (!$stmt->fetch()) {
            throw new Exception('Geçersiz işlem türü seçimi!');
        }
        
        if ($cari_id) {
            $stmt = $db->prepare("SELECT id FROM cariler WHERE id = ? AND kullanici_id = ?");
            $stmt->execute([$cari_id, $kullanici_id]);
            if (!$stmt->fetch()) {
                throw new Exception('Geçersiz cari seçimi!');
            }
        }
        
        if ($banka_hesap_id) {
            $stmt = $db->prepare("SELECT id FROM banka_hesaplari WHERE id = ? AND kullanici_id = ?");
            $stmt->execute([$banka_hesap_id, $kullanici_id]);
            if (!$stmt->fetch()) {
                throw new Exception('Geçersiz banka hesabı seçimi!');
            }
        }
        
        // İşlem ekle (kullanici_id dahil)
        $stmt = $db->prepare("INSERT INTO islemler (kullanici_id, islem_tipi, tur_id, cari_id, banka_hesap_id, 
                              tutar, kdv_orani, kdv_tutari, toplam_tutar, aciklama, islem_tarihi) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$kullanici_id, $islem_tipi, $tur_id, $cari_id, $banka_hesap_id, $tutar, $kdv_orani, 
                        $kdv_tutari, $toplam_tutar, $aciklama, $islem_tarihi]);
        
        // Banka bakiyesini güncelle (GÜVENLİK: kullanici_id kontrolü ile)
        if ($banka_hesap_id) {
            $miktar = $islem_tipi == 'gelir' ? $toplam_tutar : -$toplam_tutar;
            $stmt = $db->prepare("UPDATE banka_hesaplari SET bakiye = bakiye + ? 
                                 WHERE id = ? AND kullanici_id = ?");
            $stmt->execute([$miktar, $banka_hesap_id, $kullanici_id]);
        }
        
        $mesaj = 'İşlem başarıyla eklendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// İşlem silme
if (isset($_GET['sil'])) {
    try {
        $id = $_GET['sil'];
        
        // GÜVENLİK: Önce işlemin bu kullanıcıya ait olduğunu kontrol et
        $stmt = $db->prepare("SELECT * FROM islemler WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$id, $kullanici_id]);
        $islem = $stmt->fetch();
        
        if (!$islem) {
            throw new Exception('Bu işlemi silme yetkiniz yok!');
        }
        
        if ($islem['banka_hesap_id']) {
            // Banka bakiyesini geri al (GÜVENLİK: kullanici_id kontrolü ile)
            $miktar = $islem['islem_tipi'] == 'gelir' ? -$islem['toplam_tutar'] : $islem['toplam_tutar'];
            $stmt = $db->prepare("UPDATE banka_hesaplari SET bakiye = bakiye + ? 
                                 WHERE id = ? AND kullanici_id = ?");
            $stmt->execute([$miktar, $islem['banka_hesap_id'], $kullanici_id]);
        }
        
        // İşlemi sil (GÜVENLİK: kullanici_id kontrolü ile)
        $stmt = $db->prepare("DELETE FROM islemler WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$id, $kullanici_id]);
        
        $mesaj = 'İşlem silindi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Filtreleme
$filtre_sql = "WHERE i.kullanici_id = ?";
$filtre_params = [$kullanici_id];

if (isset($_GET['islem_tipi']) && $_GET['islem_tipi'] != '') {
    $filtre_sql .= " AND i.islem_tipi = ?";
    $filtre_params[] = $_GET['islem_tipi'];
}

if (isset($_GET['baslangic']) && $_GET['baslangic'] != '') {
    $filtre_sql .= " AND i.islem_tarihi >= ?";
    $filtre_params[] = $_GET['baslangic'];
}

if (isset($_GET['bitis']) && $_GET['bitis'] != '') {
    $filtre_sql .= " AND i.islem_tarihi <= ?";
    $filtre_params[] = $_GET['bitis'];
}

// İşlemleri listele (GÜVENLİK: sadece bu kullanıcının işlemleri)
$stmt = $db->prepare("SELECT i.*, it.tur_adi, c.unvan, b.banka_adi, k.ad_soyad as kullanici_adi
                      FROM islemler i 
                      LEFT JOIN islem_turleri it ON i.tur_id = it.id
                      LEFT JOIN cariler c ON i.cari_id = c.id
                      LEFT JOIN banka_hesaplari b ON i.banka_hesap_id = b.id
                      LEFT JOIN kullanicilar k ON i.kullanici_id = k.id
                      $filtre_sql
                      ORDER BY i.islem_tarihi DESC, i.olusturma_tarihi DESC");
$stmt->execute($filtre_params);
$islemler = $stmt->fetchAll();

// Dropdown verileri (GÜVENLİK: sadece bu kullanıcının verileri)
$stmt = $db->prepare("SELECT * FROM islem_turleri WHERE durum = 1 AND kullanici_id = ? ORDER BY kategori, tur_adi");
$stmt->execute([$kullanici_id]);
$turler = $stmt->fetchAll();

$stmt = $db->prepare("SELECT * FROM cariler WHERE durum = 1 AND kullanici_id = ? ORDER BY unvan");
$stmt->execute([$kullanici_id]);
$cariler = $stmt->fetchAll();

$stmt = $db->prepare("SELECT * FROM banka_hesaplari WHERE durum = 1 AND kullanici_id = ? ORDER BY banka_adi");
$stmt->execute([$kullanici_id]);
$banka_hesaplari = $stmt->fetchAll();

// Toplam istatistikler
$toplam_gelir = 0;
$toplam_gider = 0;
foreach ($islemler as $islem) {
    if ($islem['islem_tipi'] == 'gelir') {
        $toplam_gelir += $islem['toplam_tutar'];
    } else {
        $toplam_gider += $islem['toplam_tutar'];
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gelir/Gider İşlemleri - Online Muhasebe</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
</head>
<body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>💰 Gelir/Gider İşlemleri</h1>
            <button class="btn btn-primary" onclick="document.getElementById('yeniIslemModal').classList.add('active')">
                + Yeni İşlem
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
                        <label>İşlem Tipi</label>
                        <select name="islem_tipi" class="form-control">
                            <option value="">Tümü</option>
                            <option value="gelir" <?= isset($_GET['islem_tipi']) && $_GET['islem_tipi'] == 'gelir' ? 'selected' : '' ?>>Gelir</option>
                            <option value="gider" <?= isset($_GET['islem_tipi']) && $_GET['islem_tipi'] == 'gider' ? 'selected' : '' ?>>Gider</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Başlangıç Tarihi</label>
                        <input type="date" name="baslangic" class="form-control" value="<?= $_GET['baslangic'] ?? '' ?>">
                    </div>
                    <div class="form-group">
                        <label>Bitiş Tarihi</label>
                        <input type="date" name="bitis" class="form-control" value="<?= $_GET['bitis'] ?? '' ?>">
                    </div>
                    <div class="form-group" style="display: flex; align-items: flex-end; gap: 10px;">
                        <button type="submit" class="btn btn-primary">Filtrele</button>
                        <a href="islemler.php" class="btn btn-secondary">Temizle</a>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Özet İstatistikler -->
        <div class="stats-grid" style="margin-bottom: 20px;">
            <div class="stat-card green">
                <div class="stat-icon">💰</div>
                <div class="stat-details">
                    <div class="stat-label">Toplam Gelir</div>
                    <div class="stat-value"><?= formatPara($toplam_gelir) ?></div>
                </div>
            </div>
            <div class="stat-card red">
                <div class="stat-icon">💸</div>
                <div class="stat-details">
                    <div class="stat-label">Toplam Gider</div>
                    <div class="stat-value"><?= formatPara($toplam_gider) ?></div>
                </div>
            </div>
            <div class="stat-card blue">
                <div class="stat-icon">📊</div>
                <div class="stat-details">
                    <div class="stat-label">Net Durum</div>
                    <div class="stat-value"><?= formatPara($toplam_gelir - $toplam_gider) ?></div>
                </div>
            </div>
        </div>
        
        <!-- İşlemler Tablosu -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>İşlem Listesi (<?= count($islemler) ?> kayıt)</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Tarih</th>
                                <th>Tür</th>
                                <th>Kategori</th>
                                <th>Cari</th>
                                <th>Banka</th>
                                <th>Tutar</th>
                                <th>KDV</th>
                                <th>Toplam</th>
                                <th>İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($islemler as $islem): ?>
                            <tr>
                                <td><?= formatTarih($islem['islem_tarihi']) ?></td>
                                <td>
                                    <span class="badge <?= $islem['islem_tipi'] == 'gelir' ? 'badge-success' : 'badge-danger' ?>">
                                        <?= ucfirst($islem['islem_tipi']) ?>
                                    </span>
                                </td>
                                <td><?= guvenliCikti($islem['tur_adi']) ?></td>
                                <td><?= guvenliCikti($islem['unvan'] ?? '-') ?></td>
                                <td><?= guvenliCikti($islem['banka_adi'] ?? '-') ?></td>
                                <td><?= formatPara($islem['tutar']) ?></td>
                                <td>%<?= $islem['kdv_orani'] ?></td>
                                <td class="<?= $islem['islem_tipi'] == 'gelir' ? 'text-success' : 'text-danger' ?>">
                                    <strong><?= formatPara($islem['toplam_tutar']) ?></strong>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a href="?sil=<?= $islem['id'] ?>" class="action-icon action-delete" 
                                           onclick="return confirm('Bu işlemi silmek istediğinizden emin misiniz?')">🗑️</a>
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
    
    <!-- Yeni İşlem Modal -->
    <div id="yeniIslemModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">Yeni İşlem Ekle</h2>
                <span class="close-modal" onclick="document.getElementById('yeniIslemModal').classList.remove('active')">&times;</span>
            </div>
            <form method="POST">
                <div class="form-group">
                    <label>İşlem Tipi *</label>
                    <select name="islem_tipi" class="form-control" required onchange="filtreTurler(this.value)">
                        <option value="">Seçiniz</option>
                        <option value="gelir">Gelir</option>
                        <option value="gider">Gider</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Kategori *</label>
                    <select name="tur_id" id="turSelect" class="form-control" required>
                        <option value="">Önce işlem tipi seçin</option>
                        <?php foreach ($turler as $tur): ?>
                        <option value="<?= $tur['id'] ?>" data-kategori="<?= $tur['kategori'] ?>">
                            <?= guvenliCikti($tur['tur_adi']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Cari</label>
                    <select name="cari_id" class="form-control">
                        <option value="">Seçiniz</option>
                        <?php foreach ($cariler as $cari): ?>
                        <option value="<?= $cari['id'] ?>"><?= guvenliCikti($cari['unvan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Banka Hesabı</label>
                    <select name="banka_hesap_id" class="form-control">
                        <option value="">Seçiniz</option>
                        <?php foreach ($banka_hesaplari as $banka): ?>
                        <option value="<?= $banka['id'] ?>"><?= guvenliCikti($banka['banka_adi']) ?> - <?= formatPara($banka['bakiye']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Tutar *</label>
                        <input type="number" name="tutar" class="form-control" step="0.01" required>
                    </div>
                    
                    <div class="form-group">
                        <label>KDV Oranı (%) *</label>
                        <input type="number" name="kdv_orani" class="form-control" value="20" step="0.01" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>İşlem Tarihi *</label>
                    <input type="date" name="islem_tarihi" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Açıklama</label>
                    <textarea name="aciklama" class="form-control" rows="3"></textarea>
                </div>
                
                <button type="submit" name="islem_ekle" class="btn btn-success" style="width: 100%;">Kaydet</button>
            </form>
        </div>
    </div>
    
    <script>
    function filtreTurler(tip) {
        const select = document.getElementById('turSelect');
        const options = select.querySelectorAll('option');
        
        options.forEach(option => {
            if (option.value === '') {
                option.style.display = 'block';
                option.textContent = 'Seçiniz';
            } else {
                const kategori = option.getAttribute('data-kategori');
                option.style.display = (kategori === tip) ? 'block' : 'none';
            }
        });
        
        select.value = '';
    }
    </script>
</body>
</html>