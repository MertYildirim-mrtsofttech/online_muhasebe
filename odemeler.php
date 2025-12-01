<?php
require_once 'config.php';
girisKontrol();

$kullanici_id = $_SESSION['kullanici_id'];
$mesaj = '';
$mesaj_tip = '';

// Yeni ödeme ekleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['odeme_ekle'])) {
    try {
        $db->beginTransaction();
        
        $stmt = $db->prepare("INSERT INTO odemeler (kullanici_id, odeme_tipi, fatura_id, cari_id, banka_hesap_id, 
                              tutar, odeme_yontemi, aciklama, odeme_tarihi, vade_tarihi, durum) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'bekliyor')");
        $stmt->execute([
            $kullanici_id,
            $_POST['odeme_tipi'],
            $_POST['fatura_id'] ?: null,
            $_POST['cari_id'] ?: null,
            $_POST['banka_hesap_id'] ?: null,
            str_replace(',', '.', $_POST['tutar']),
            $_POST['odeme_yontemi'],
            $_POST['aciklama'],
            $_POST['odeme_tarihi'],
            $_POST['vade_tarihi'] ?: null
        ]);
        
        $db->commit();
        $mesaj = 'Ödeme kaydı başarıyla eklendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $db->rollBack();
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Ödeme durumu güncelleme
if (isset($_GET['durum_guncelle'])) {
    try {
        $id = $_GET['durum_guncelle'];
        $yeni_durum = $_GET['yeni_durum'];
        
        $db->beginTransaction();
        
        // Ödeme bilgisini al (sadece kullanıcının kendi ödemesi)
        $stmt = $db->prepare("SELECT * FROM odemeler WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$id, $kullanici_id]);
        $odeme = $stmt->fetch();
        
        if ($odeme) {
            // Ödeme durumunu güncelle
            $stmt = $db->prepare("UPDATE odemeler SET durum = ? WHERE id = ? AND kullanici_id = ?");
            $stmt->execute([$yeni_durum, $id, $kullanici_id]);
            
            // Eğer ödendi olarak işaretlendiyse ve banka hesabı varsa, bakiyeyi güncelle
            if ($yeni_durum == 'odendi' && $odeme['banka_hesap_id']) {
                $stmt = $db->prepare("UPDATE banka_hesaplari SET bakiye = bakiye - ? 
                                      WHERE id = ? AND kullanici_id = ?");
                $stmt->execute([$odeme['tutar'], $odeme['banka_hesap_id'], $kullanici_id]);
            }
            
            $db->commit();
            $mesaj = 'Ödeme durumu güncellendi.';
            $mesaj_tip = 'success';
        } else {
            $mesaj = 'Ödeme bulunamadı veya erişim yetkiniz yok.';
            $mesaj_tip = 'danger';
        }
    } catch(Exception $e) {
        $db->rollBack();
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Ödeme silme
if (isset($_GET['sil'])) {
    try {
        $stmt = $db->prepare("DELETE FROM odemeler WHERE id = ? AND kullanici_id = ?");
        $stmt->execute([$_GET['sil'], $kullanici_id]);
        
        $mesaj = 'Ödeme kaydı silindi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Filtreleme
$filtre_sql = "WHERE o.kullanici_id = ?";
$filtre_params = [$kullanici_id];

if (isset($_GET['durum']) && $_GET['durum'] != '') {
    $filtre_sql .= " AND o.durum = ?";
    $filtre_params[] = $_GET['durum'];
}

if (isset($_GET['odeme_yontemi']) && $_GET['odeme_yontemi'] != '') {
    $filtre_sql .= " AND o.odeme_yontemi = ?";
    $filtre_params[] = $_GET['odeme_yontemi'];
}

// Ödemeleri listele
$stmt = $db->prepare("SELECT o.*, c.unvan, b.banka_adi, f.fatura_no
                      FROM odemeler o 
                      LEFT JOIN cariler c ON o.cari_id = c.id
                      LEFT JOIN banka_hesaplari b ON o.banka_hesap_id = b.id
                      LEFT JOIN faturalar f ON o.fatura_id = f.id
                      $filtre_sql
                      ORDER BY o.vade_tarihi DESC, o.odeme_tarihi DESC");
$stmt->execute($filtre_params);
$odemeler = $stmt->fetchAll();

// Dropdown verileri (sadece kullanıcının verileri)
$cariler = $db->prepare("SELECT * FROM cariler WHERE durum = 1 AND kullanici_id = ? ORDER BY unvan");
$cariler->execute([$kullanici_id]);
$cariler = $cariler->fetchAll();

$banka_hesaplari = $db->prepare("SELECT * FROM banka_hesaplari WHERE durum = 1 AND kullanici_id = ? ORDER BY banka_adi");
$banka_hesaplari->execute([$kullanici_id]);
$banka_hesaplari = $banka_hesaplari->fetchAll();

$faturalar = $db->prepare("SELECT * FROM faturalar WHERE durum != 'odendi' AND kullanici_id = ? ORDER BY fatura_tarihi DESC");
$faturalar->execute([$kullanici_id]);
$faturalar = $faturalar->fetchAll();

// İstatistikler
$toplam_bekleyen = 0;
$toplam_odenen = 0;
$vadesi_gecen = 0;

foreach ($odemeler as $odeme) {
    if ($odeme['durum'] == 'bekliyor') {
        $toplam_bekleyen += $odeme['tutar'];
        if (strtotime($odeme['vade_tarihi']) < time()) {
            $vadesi_gecen += $odeme['tutar'];
        }
    } elseif ($odeme['durum'] == 'odendi') {
        $toplam_odenen += $odeme['tutar'];
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ödeme Takibi - Online Muhasebe</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
</head>
<body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>💳 Ödeme Takibi</h1>
            <button class="btn btn-primary" onclick="document.getElementById('yeniOdemeModal').classList.add('active')">
                + Yeni Ödeme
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
                        <label>Durum</label>
                        <select name="durum" class="form-control">
                            <option value="">Tümü</option>
                            <option value="bekliyor" <?= isset($_GET['durum']) && $_GET['durum'] == 'bekliyor' ? 'selected' : '' ?>>Bekliyor</option>
                            <option value="odendi" <?= isset($_GET['durum']) && $_GET['durum'] == 'odendi' ? 'selected' : '' ?>>Ödendi</option>
                            <option value="iptal" <?= isset($_GET['durum']) && $_GET['durum'] == 'iptal' ? 'selected' : '' ?>>İptal</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Ödeme Yöntemi</label>
                        <select name="odeme_yontemi" class="form-control">
                            <option value="">Tümü</option>
                            <option value="nakit" <?= isset($_GET['odeme_yontemi']) && $_GET['odeme_yontemi'] == 'nakit' ? 'selected' : '' ?>>Nakit</option>
                            <option value="havale" <?= isset($_GET['odeme_yontemi']) && $_GET['odeme_yontemi'] == 'havale' ? 'selected' : '' ?>>Havale/EFT</option>
                            <option value="kart" <?= isset($_GET['odeme_yontemi']) && $_GET['odeme_yontemi'] == 'kart' ? 'selected' : '' ?>>Kredi Kartı</option>
                            <option value="cek" <?= isset($_GET['odeme_yontemi']) && $_GET['odeme_yontemi'] == 'cek' ? 'selected' : '' ?>>Çek</option>
                            <option value="senet" <?= isset($_GET['odeme_yontemi']) && $_GET['odeme_yontemi'] == 'senet' ? 'selected' : '' ?>>Senet</option>
                        </select>
                    </div>
                    <div class="form-group" style="display: flex; align-items: flex-end; gap: 10px;">
                        <button type="submit" class="btn btn-primary">Filtrele</button>
                        <a href="odemeler.php" class="btn btn-secondary">Temizle</a>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- İstatistikler -->
        <div class="stats-grid" style="margin-bottom: 20px;">
            <div class="stat-card orange">
                <div class="stat-icon">⏳</div>
                <div class="stat-details">
                    <div class="stat-label">Bekleyen Ödemeler</div>
                    <div class="stat-value"><?= formatPara($toplam_bekleyen) ?></div>
                </div>
            </div>
            <div class="stat-card red">
                <div class="stat-icon">⚠️</div>
                <div class="stat-details">
                    <div class="stat-label">Vadesi Geçen</div>
                    <div class="stat-value"><?= formatPara($vadesi_gecen) ?></div>
                </div>
            </div>
            <div class="stat-card green">
                <div class="stat-icon">✅</div>
                <div class="stat-details">
                    <div class="stat-label">Ödenen</div>
                    <div class="stat-value"><?= formatPara($toplam_odenen) ?></div>
                </div>
            </div>
        </div>
        
        <!-- Ödemeler Tablosu -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>Ödeme Listesi (<?= count($odemeler) ?> kayıt)</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Ödeme Tarihi</th>
                                <th>Vade</th>
                                <th>Tip</th>
                                <th>Cari/Fatura</th>
                                <th>Tutar</th>
                                <th>Yöntem</th>
                                <th>Durum</th>
                                <th>İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($odemeler as $odeme): ?>
                            <tr class="<?= $odeme['durum'] == 'bekliyor' && strtotime($odeme['vade_tarihi']) < time() ? 'bg-warning-light' : '' ?>">
                                <td><?= formatTarih($odeme['odeme_tarihi']) ?></td>
                                <td>
                                    <?= $odeme['vade_tarihi'] ? formatTarih($odeme['vade_tarihi']) : '-' ?>
                                    <?php if ($odeme['durum'] == 'bekliyor' && $odeme['vade_tarihi'] && strtotime($odeme['vade_tarihi']) < time()): ?>
                                        <span class="badge badge-danger">Gecikmiş!</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-info"><?= ucfirst($odeme['odeme_tipi']) ?></span>
                                </td>
                                <td>
                                    <?= $odeme['unvan'] ? guvenliCikti($odeme['unvan']) : guvenliCikti($odeme['fatura_no']) ?>
                                </td>
                                <td><strong><?= formatPara($odeme['tutar']) ?></strong></td>
                                <td><?= ucfirst($odeme['odeme_yontemi']) ?></td>
                                <td>
                                    <?php if ($odeme['durum'] == 'bekliyor'): ?>
                                        <span class="badge badge-warning">Bekliyor</span>
                                    <?php elseif ($odeme['durum'] == 'odendi'): ?>
                                        <span class="badge badge-success">Ödendi</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">İptal</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="actions">
                                        <?php if ($odeme['durum'] == 'bekliyor'): ?>
                                            <a href="?durum_guncelle=<?= $odeme['id'] ?>&yeni_durum=odendi" 
                                               class="btn btn-sm btn-success" 
                                               onclick="return confirm('Ödeme yapıldı olarak işaretlensin mi?')">Öde</a>
                                        <?php endif; ?>
                                        <a href="?sil=<?= $odeme['id'] ?>" class="action-icon action-delete" 
                                           onclick="return confirm('Bu ödeme kaydını silmek istediğinizden emin misiniz?')">🗑️</a>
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
    
    <!-- Yeni Ödeme Modal -->
    <div id="yeniOdemeModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">Yeni Ödeme Ekle</h2>
                <span class="close-modal" onclick="document.getElementById('yeniOdemeModal').classList.remove('active')">&times;</span>
            </div>
            <form method="POST">
                <div class="form-group">
                    <label>Ödeme Tipi *</label>
                    <select name="odeme_tipi" class="form-control" required>
                        <option value="">Seçiniz</option>
                        <option value="fatura">Fatura Ödemesi</option>
                        <option value="borc">Borç Ödemesi</option>
                        <option value="diger">Diğer</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Fatura</label>
                    <select name="fatura_id" class="form-control">
                        <option value="">Seçiniz</option>
                        <?php foreach ($faturalar as $fatura): ?>
                        <option value="<?= $fatura['id'] ?>">
                            <?= guvenliCikti($fatura['fatura_no']) ?> - <?= formatPara($fatura['genel_toplam']) ?>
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
                        <option value="<?= $banka['id'] ?>">
                            <?= guvenliCikti($banka['banka_adi']) ?> - <?= formatPara($banka['bakiye']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Ödeme Yöntemi *</label>
                    <select name="odeme_yontemi" class="form-control" required>
                        <option value="">Seçiniz</option>
                        <option value="nakit">Nakit</option>
                        <option value="havale">Havale/EFT</option>
                        <option value="kart">Kredi Kartı</option>
                        <option value="cek">Çek</option>
                        <option value="senet">Senet</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Tutar *</label>
                    <input type="number" name="tutar" class="form-control" step="0.01" required>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Ödeme Tarihi *</label>
                        <input type="date" name="odeme_tarihi" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Vade Tarihi</label>
                        <input type="date" name="vade_tarihi" class="form-control">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Açıklama</label>
                    <textarea name="aciklama" class="form-control" rows="3"></textarea>
                </div>
                
                <button type="submit" name="odeme_ekle" class="btn btn-success" style="width: 100%;">Ödeme Ekle</button>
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