<?php
require_once 'config.php';
girisKontrol();

$kullanici_id = $_SESSION['kullanici_id'];
$mesaj = '';
$mesaj_tip = '';

// Yeni cari ekleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['cari_ekle'])) {
    try {
        $stmt = $db->prepare("INSERT INTO cariler (kullanici_id, cari_kodu, unvan, cari_tipi, 
                              vergi_dairesi, vergi_no, telefon, email, adres, yetkili_kisi, bakiye, durum) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1)");
        $stmt->execute([
            $kullanici_id,
            $_POST['cari_kodu'],
            $_POST['unvan'],
            $_POST['cari_tipi'],
            $_POST['vergi_dairesi'],
            $_POST['vergi_no'],
            $_POST['telefon'],
            $_POST['email'],
            $_POST['adres'],
            $_POST['yetkili_kisi']
        ]);
        
        $mesaj = 'Cari başarıyla eklendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Cari güncelleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['cari_guncelle'])) {
    try {
        $stmt = $db->prepare("UPDATE cariler SET cari_kodu = ?, unvan = ?, cari_tipi = ?, 
                              vergi_dairesi = ?, vergi_no = ?, telefon = ?, email = ?, 
                              adres = ?, yetkili_kisi = ? 
                              WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([
            $_POST['cari_kodu'],
            $_POST['unvan'],
            $_POST['cari_tipi'],
            $_POST['vergi_dairesi'],
            $_POST['vergi_no'],
            $_POST['telefon'],
            $_POST['email'],
            $_POST['adres'],
            $_POST['yetkili_kisi'],
            $_POST['cari_id'],
            $kullanici_id
        ]);
        
        $mesaj = 'Cari bilgileri güncellendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Cari silme
if (isset($_GET['sil'])) {
    try {
        $stmt = $db->prepare("UPDATE cariler SET durum = 0 WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$_GET['sil'], $kullanici_id]);
        
        $mesaj = 'Cari pasife alındı.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Filtreleme
$filtre_sql = "WHERE kullanici_id = ? AND durum = 1";
$filtre_params = [$kullanici_id];

if (isset($_GET['cari_tipi']) && $_GET['cari_tipi'] != '') {
    $filtre_sql .= " AND cari_tipi = ?";
    $filtre_params[] = $_GET['cari_tipi'];
}

if (isset($_GET['arama']) && $_GET['arama'] != '') {
    $filtre_sql .= " AND (unvan LIKE ? OR cari_kodu LIKE ? OR vergi_no LIKE ?)";
    $arama = '%' . $_GET['arama'] . '%';
    $filtre_params[] = $arama;
    $filtre_params[] = $arama;
    $filtre_params[] = $arama;
}

// Carileri listele (sadece bu kullanıcının)
$stmt = $db->prepare("SELECT * FROM cariler $filtre_sql ORDER BY unvan");
$stmt->execute($filtre_params);
$cariler = $stmt->fetchAll();

// Her cari için bakiye hesapla
foreach ($cariler as &$cari) {
    $stmt = $db->prepare("SELECT 
        SUM(CASE WHEN islem_tipi = 'gelir' THEN toplam_tutar ELSE -toplam_tutar END) as bakiye
        FROM islemler WHERE cari_id = ? AND kullanici_id = ?");
    $stmt->execute([$cari['id'], $kullanici_id]);
    $sonuc = $stmt->fetch();
    $cari['bakiye'] = $sonuc['bakiye'] ?? 0;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cari Hesaplar - Online Muhasebe</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
</head>
<body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>👥 Cari Hesaplar</h1>
            <button class="btn btn-primary" onclick="document.getElementById('yeniCariModal').classList.add('active')">
                + Yeni Cari
            </button>
        </div>
        
        <?php if ($mesaj): ?>
            <div class="alert alert-<?= $mesaj_tip ?>"><?= guvenliCikti($mesaj) ?></div>
        <?php endif; ?>
        
        <!-- Filtreleme -->
        <div class="dashboard-card" style="margin-bottom: 20px;">
            <div class="card-header">
                <h3>Filtrele ve Ara</h3>
            </div>
            <div class="card-body">
                <form method="GET" class="form-grid">
                    <div class="form-group">
                        <label>Cari Tipi</label>
                        <select name="cari_tipi" class="form-control">
                            <option value="">Tümü</option>
                            <option value="musteri" <?= isset($_GET['cari_tipi']) && $_GET['cari_tipi'] == 'musteri' ? 'selected' : '' ?>>Müşteri</option>
                            <option value="tedarikci" <?= isset($_GET['cari_tipi']) && $_GET['cari_tipi'] == 'tedarikci' ? 'selected' : '' ?>>Tedarikçi</option>
                            <option value="diger" <?= isset($_GET['cari_tipi']) && $_GET['cari_tipi'] == 'diger' ? 'selected' : '' ?>>Diğer</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Arama</label>
                        <input type="text" name="arama" class="form-control" placeholder="Ünvan, kod veya vergi no" value="<?= $_GET['arama'] ?? '' ?>">
                    </div>
                    <div class="form-group" style="display: flex; align-items: flex-end; gap: 10px;">
                        <button type="submit" class="btn btn-primary">Ara</button>
                        <a href="cariler.php" class="btn btn-secondary">Temizle</a>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Cariler Tablosu -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>Cari Listesi (<?= count($cariler) ?> kayıt)</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Cari Kodu</th>
                                <th>Ünvan</th>
                                <th>Tip</th>
                                <th>Vergi No</th>
                                <th>Telefon</th>
                                <th>Yetkili</th>
                                <th>Bakiye</th>
                                <th>İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($cariler)): ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 40px;">
                                    Henüz cari kaydınız yok. Yeni cari eklemek için yukarıdaki butona tıklayın.
                                </td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($cariler as $cari): ?>
                            <tr>
                                <td><strong><?= guvenliCikti($cari['cari_kodu']) ?></strong></td>
                                <td><?= guvenliCikti($cari['unvan']) ?></td>
                                <td>
                                    <span class="badge <?= $cari['cari_tipi'] == 'musteri' ? 'badge-success' : ($cari['cari_tipi'] == 'tedarikci' ? 'badge-info' : 'badge-warning') ?>">
                                        <?= ucfirst($cari['cari_tipi']) ?>
                                    </span>
                                </td>
                                <td><?= guvenliCikti($cari['vergi_no']) ?></td>
                                <td><?= guvenliCikti($cari['telefon']) ?></td>
                                <td><?= guvenliCikti($cari['yetkili_kisi']) ?></td>
                                <td class="<?= $cari['bakiye'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                    <strong><?= formatPara($cari['bakiye']) ?></strong>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a href="#" class="action-icon action-edit" 
                                           onclick="document.getElementById('duzenleModal<?= $cari['id'] ?>').classList.add('active'); return false;">✏️</a>
                                        <a href="?sil=<?= $cari['id'] ?>" class="action-icon action-delete" 
                                           onclick="return confirm('Bu cariyi pasife almak istediğinizden emin misiniz?')">🗑️</a>
                                    </div>
                                </td>
                            </tr>
                            
                            <!-- Düzenleme Modal -->
                            <div id="duzenleModal<?= $cari['id'] ?>" class="modal">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h2 class="modal-title">Cari Düzenle</h2>
                                        <span class="close-modal" onclick="document.getElementById('duzenleModal<?= $cari['id'] ?>').classList.remove('active')">&times;</span>
                                    </div>
                                    <form method="POST">
                                        <input type="hidden" name="cari_id" value="<?= $cari['id'] ?>">
                                        
                                        <div class="form-grid">
                                            <div class="form-group">
                                                <label>Cari Kodu *</label>
                                                <input type="text" name="cari_kodu" class="form-control" value="<?= guvenliCikti($cari['cari_kodu']) ?>" required>
                                            </div>
                                            
                                            <div class="form-group">
                                                <label>Cari Tipi *</label>
                                                <select name="cari_tipi" class="form-control" required>
                                                    <option value="musteri" <?= $cari['cari_tipi'] == 'musteri' ? 'selected' : '' ?>>Müşteri</option>
                                                    <option value="tedarikci" <?= $cari['cari_tipi'] == 'tedarikci' ? 'selected' : '' ?>>Tedarikçi</option>
                                                    <option value="diger" <?= $cari['cari_tipi'] == 'diger' ? 'selected' : '' ?>>Diğer</option>
                                                </select>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Ünvan *</label>
                                            <input type="text" name="unvan" class="form-control" value="<?= guvenliCikti($cari['unvan']) ?>" required>
                                        </div>
                                        
                                        <div class="form-grid">
                                            <div class="form-group">
                                                <label>Vergi Dairesi</label>
                                                <input type="text" name="vergi_dairesi" class="form-control" value="<?= guvenliCikti($cari['vergi_dairesi']) ?>">
                                            </div>
                                            
                                            <div class="form-group">
                                                <label>Vergi No / TC</label>
                                                <input type="text" name="vergi_no" class="form-control" value="<?= guvenliCikti($cari['vergi_no']) ?>">
                                            </div>
                                        </div>
                                        
                                        <div class="form-grid">
                                            <div class="form-group">
                                                <label>Telefon</label>
                                                <input type="text" name="telefon" class="form-control" value="<?= guvenliCikti($cari['telefon']) ?>">
                                            </div>
                                            
                                            <div class="form-group">
                                                <label>E-posta</label>
                                                <input type="email" name="email" class="form-control" value="<?= guvenliCikti($cari['email']) ?>">
                                            </div>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Yetkili Kişi</label>
                                            <input type="text" name="yetkili_kisi" class="form-control" value="<?= guvenliCikti($cari['yetkili_kisi']) ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Adres</label>
                                            <textarea name="adres" class="form-control" rows="3"><?= guvenliCikti($cari['adres']) ?></textarea>
                                        </div>
                                        
                                        <button type="submit" name="cari_guncelle" class="btn btn-success" style="width: 100%;">Güncelle</button>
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
    
    <!-- Yeni Cari Modal -->
    <div id="yeniCariModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">Yeni Cari Ekle</h2>
                <span class="close-modal" onclick="document.getElementById('yeniCariModal').classList.remove('active')">&times;</span>
            </div>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Cari Kodu *</label>
                        <input type="text" name="cari_kodu" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Cari Tipi *</label>
                        <select name="cari_tipi" class="form-control" required>
                            <option value="">Seçiniz</option>
                            <option value="musteri">Müşteri</option>
                            <option value="tedarikci">Tedarikçi</option>
                            <option value="diger">Diğer</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Ünvan *</label>
                    <input type="text" name="unvan" class="form-control" required>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Vergi Dairesi</label>
                        <input type="text" name="vergi_dairesi" class="form-control">
                    </div>
                    
                    <div class="form-group">
                        <label>Vergi No / TC</label>
                        <input type="text" name="vergi_no" class="form-control">
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Telefon</label>
                        <input type="text" name="telefon" class="form-control">
                    </div>
                    
                    <div class="form-group">
                        <label>E-posta</label>
                        <input type="email" name="email" class="form-control">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Yetkili Kişi</label>
                    <input type="text" name="yetkili_kisi" class="form-control">
                </div>
                
                <div class="form-group">
                    <label>Adres</label>
                    <textarea name="adres" class="form-control" rows="3"></textarea>
                </div>
                
                <button type="submit" name="cari_ekle" class="btn btn-success" style="width: 100%;">Cari Ekle</button>
            </form>
        </div>
    </div>
    
    <style>
    .btn-secondary {
        background: #95a5a6;
        color: white;
        padding: 10px 20px;
        text-decoration: none;
        border-radius: 6px;
        display: inline-block;
    }
    .btn-secondary:hover {
        background: #7f8c8d;
    }
    </style>
</body>
</html>