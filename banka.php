<?php
require_once 'config.php';
girisKontrol();

$kullanici_id = $_SESSION['kullanici_id'];

$mesaj = '';
$mesaj_tip = '';

// Yeni banka hesabı ekleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['hesap_ekle'])) {
    try {
        // DÜZELTME: 8 parametre, 8 soru işareti
        $stmt = $db->prepare("INSERT INTO banka_hesaplari (kullanici_id, banka_adi, sube, hesap_no, iban, 
                              bakiye, para_birimi, aciklama, durum) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
        $stmt->execute([
            $kullanici_id,
            $_POST['banka_adi'],
            $_POST['sube'],
            $_POST['hesap_no'],
            $_POST['iban'],
            str_replace(',', '.', $_POST['bakiye']),
            $_POST['para_birimi'],
            $_POST['aciklama']
        ]);
        
        $mesaj = 'Banka hesabı başarıyla eklendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Hesap güncelleme
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['hesap_guncelle'])) {
    try {
        $stmt = $db->prepare("UPDATE banka_hesaplari SET banka_adi = ?, sube = ?, hesap_no = ?, 
                              iban = ?, para_birimi = ?, aciklama = ? WHERE id = ?");
        $stmt->execute([
            $_POST['banka_adi'],
            $_POST['sube'],
            $_POST['hesap_no'],
            $_POST['iban'],
            $_POST['para_birimi'],
            $_POST['aciklama'],
            $_POST['hesap_id']
        ]);
        
        $mesaj = 'Hesap bilgileri güncellendi.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Hesap silme (durum = 0)
if (isset($_GET['sil'])) {
    try {
        $stmt = $db->prepare("UPDATE banka_hesaplari SET durum = 0 WHERE id = ?");
        $stmt->execute([$_GET['sil']]);
        
        $mesaj = 'Hesap pasife alındı.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Transfer işlemi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['transfer_yap'])) {
    try {
        $db->beginTransaction();
        
        $kaynak_hesap = $_POST['kaynak_hesap'];
        $hedef_hesap = $_POST['hedef_hesap'];
        $tutar = str_replace(',', '.', $_POST['tutar']);
        $aciklama = $_POST['aciklama'];
        
        // Kaynak hesaptan düş
        $stmt = $db->prepare("UPDATE banka_hesaplari SET bakiye = bakiye - ? WHERE id = ?");
        $stmt->execute([$tutar, $kaynak_hesap]);
        
        // Hedef hesaba ekle
        $stmt = $db->prepare("UPDATE banka_hesaplari SET bakiye = bakiye + ? WHERE id = ?");
        $stmt->execute([$tutar, $hedef_hesap]);
        
        // Transfer kaydı oluştur (islemler tablosuna) - DÜZELTME
        $stmt = $db->prepare("INSERT INTO islemler (kullanici_id, islem_tipi, tur_id, banka_hesap_id, tutar, 
                              kdv_orani, kdv_tutari, toplam_tutar, aciklama, islem_tarihi) 
                              VALUES (?, 'gider', 1, ?, ?, 0, 0, ?, ?, ?)");
        $stmt->execute([$kullanici_id, $kaynak_hesap, $tutar, $tutar, 'Transfer: ' . $aciklama, date('Y-m-d')]);
        
        $stmt = $db->prepare("INSERT INTO islemler (kullanici_id, islem_tipi, tur_id, banka_hesap_id, tutar, 
                              kdv_orani, kdv_tutari, toplam_tutar, aciklama, islem_tarihi) 
                              VALUES (?, 'gelir', 1, ?, ?, 0, 0, ?, ?, ?)");
        $stmt->execute([$kullanici_id, $hedef_hesap, $tutar, $tutar, 'Transfer: ' . $aciklama, date('Y-m-d')]);
        
        $db->commit();
        $mesaj = 'Transfer başarıyla tamamlandı.';
        $mesaj_tip = 'success';
    } catch(Exception $e) {
        $db->rollBack();
        $mesaj = 'Hata: ' . $e->getMessage();
        $mesaj_tip = 'danger';
    }
}

// Hesapları listele
$stmt = $db->prepare("SELECT * FROM banka_hesaplari WHERE durum = 1 AND kullanici_id = ? ORDER BY banka_adi");
$stmt->execute([$kullanici_id]);
$hesaplar = $stmt->fetchAll();

// Toplam bakiye
$toplam_bakiye = array_sum(array_column($hesaplar, 'bakiye'));

// Düzenleme için hesap bilgisi
$duzenlenecek_hesap = null;
if (isset($_GET['duzenle'])) {
    $stmt = $db->prepare("SELECT * FROM banka_hesaplari WHERE id = ?");
    $stmt->execute([$_GET['duzenle']]);
    $duzenlenecek_hesap = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Banka Hesapları - Online Muhasebe</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
</head>
<body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>🏦 Banka Hesapları</h1>
            <div style="display: flex; gap: 10px;">
                <button class="btn btn-primary" onclick="document.getElementById('yeniHesapModal').classList.add('active')">
                    + Yeni Hesap
                </button>
                <button class="btn btn-success" onclick="document.getElementById('transferModal').classList.add('active')">
                    💸 Transfer Yap
                </button>
            </div>
        </div>
        
        <?php if ($mesaj): ?>
            <div class="alert alert-<?= $mesaj_tip ?>"><?= guvenliCikti($mesaj) ?></div>
        <?php endif; ?>
        
        <!-- Toplam Bakiye -->
        <div class="stats-grid" style="margin-bottom: 20px;">
            <div class="stat-card blue">
                <div class="stat-icon">💰</div>
                <div class="stat-details">
                    <div class="stat-label">Toplam Bakiye</div>
                    <div class="stat-value"><?= formatPara($toplam_bakiye) ?></div>
                </div>
            </div>
            <div class="stat-card green">
                <div class="stat-icon">📊</div>
                <div class="stat-details">
                    <div class="stat-label">Aktif Hesap Sayısı</div>
                    <div class="stat-value"><?= count($hesaplar) ?></div>
                </div>
            </div>
        </div>
        
        <!-- Hesaplar Listesi -->
        <div class="dashboard-card">
            <div class="card-header">
                <h3>Banka Hesapları</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Banka Adı</th>
                                <th>Şube</th>
                                <th>Hesap No</th>
                                <th>IBAN</th>
                                <th>Para Birimi</th>
                                <th>Bakiye</th>
                                <th>İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($hesaplar as $hesap): ?>
                            <tr>
                                <td><strong><?= guvenliCikti($hesap['banka_adi']) ?></strong></td>
                                <td><?= guvenliCikti($hesap['sube']) ?></td>
                                <td><?= guvenliCikti($hesap['hesap_no']) ?></td>
                                <td><?= guvenliCikti($hesap['iban']) ?></td>
                                <td><?= guvenliCikti($hesap['para_birimi']) ?></td>
                                <td class="<?= $hesap['bakiye'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                    <strong><?= formatPara($hesap['bakiye']) ?></strong>
                                </td>
                                <td>
                                    <div class="actions">
                                        <a href="?duzenle=<?= $hesap['id'] ?>" class="action-icon action-edit" 
                                           onclick="document.getElementById('duzenleModal<?= $hesap['id'] ?>').classList.add('active'); return false;">✏️</a>
                                        <a href="?sil=<?= $hesap['id'] ?>" class="action-icon action-delete" 
                                           onclick="return confirm('Bu hesabı pasife almak istediğinizden emin misiniz?')">🗑️</a>
                                    </div>
                                </td>
                            </tr>
                            
                            <!-- Düzenleme Modal -->
                            <div id="duzenleModal<?= $hesap['id'] ?>" class="modal">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h2 class="modal-title">Hesap Düzenle</h2>
                                        <span class="close-modal" onclick="document.getElementById('duzenleModal<?= $hesap['id'] ?>').classList.remove('active')">&times;</span>
                                    </div>
                                    <form method="POST">
                                        <input type="hidden" name="hesap_id" value="<?= $hesap['id'] ?>">
                                        
                                        <div class="form-group">
                                            <label>Banka Adı *</label>
                                            <input type="text" name="banka_adi" class="form-control" value="<?= guvenliCikti($hesap['banka_adi']) ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Şube</label>
                                            <input type="text" name="sube" class="form-control" value="<?= guvenliCikti($hesap['sube']) ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Hesap No</label>
                                            <input type="text" name="hesap_no" class="form-control" value="<?= guvenliCikti($hesap['hesap_no']) ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>IBAN</label>
                                            <input type="text" name="iban" class="form-control" value="<?= guvenliCikti($hesap['iban']) ?>" maxlength="26">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Para Birimi *</label>
                                            <select name="para_birimi" class="form-control" required>
                                                <option value="TRY" <?= $hesap['para_birimi'] == 'TRY' ? 'selected' : '' ?>>TRY (₺)</option>
                                                <option value="USD" <?= $hesap['para_birimi'] == 'USD' ? 'selected' : '' ?>>USD ($)</option>
                                                <option value="EUR" <?= $hesap['para_birimi'] == 'EUR' ? 'selected' : '' ?>>EUR (€)</option>
                                            </select>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Açıklama</label>
                                            <textarea name="aciklama" class="form-control" rows="2"><?= guvenliCikti($hesap['aciklama']) ?></textarea>
                                        </div>
                                        
                                        <button type="submit" name="hesap_guncelle" class="btn btn-success" style="width: 100%;">Güncelle</button>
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
    
    <!-- Yeni Hesap Modal -->
    <div id="yeniHesapModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">Yeni Banka Hesabı Ekle</h2>
                <span class="close-modal" onclick="document.getElementById('yeniHesapModal').classList.remove('active')">&times;</span>
            </div>
            <form method="POST">
                <div class="form-group">
                    <label>Banka Adı *</label>
                    <input type="text" name="banka_adi" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label>Şube</label>
                    <input type="text" name="sube" class="form-control">
                </div>
                
                <div class="form-group">
                    <label>Hesap No</label>
                    <input type="text" name="hesap_no" class="form-control">
                </div>
                
                <div class="form-group">
                    <label>IBAN</label>
                    <input type="text" name="iban" class="form-control" placeholder="TR00 0000 0000 0000 0000 0000 00" maxlength="26">
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Başlangıç Bakiyesi *</label>
                        <input type="number" name="bakiye" class="form-control" step="0.01" value="0" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Para Birimi *</label>
                        <select name="para_birimi" class="form-control" required>
                            <option value="TRY">TRY (₺)</option>
                            <option value="USD">USD ($)</option>
                            <option value="EUR">EUR (€)</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Açıklama</label>
                    <textarea name="aciklama" class="form-control" rows="2"></textarea>
                </div>
                
                <button type="submit" name="hesap_ekle" class="btn btn-success" style="width: 100%;">Hesap Ekle</button>
            </form>
        </div>
    </div>
    
    <!-- Transfer Modal -->
    <div id="transferModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">Hesaplar Arası Transfer</h2>
                <span class="close-modal" onclick="document.getElementById('transferModal').classList.remove('active')">&times;</span>
            </div>
            <form method="POST">
                <div class="form-group">
                    <label>Kaynak Hesap *</label>
                    <select name="kaynak_hesap" class="form-control" required>
                        <option value="">Seçiniz</option>
                        <?php foreach ($hesaplar as $hesap): ?>
                        <option value="<?= $hesap['id'] ?>">
                            <?= guvenliCikti($hesap['banka_adi']) ?> - <?= formatPara($hesap['bakiye']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Hedef Hesap *</label>
                    <select name="hedef_hesap" class="form-control" required>
                        <option value="">Seçiniz</option>
                        <?php foreach ($hesaplar as $hesap): ?>
                        <option value="<?= $hesap['id'] ?>">
                            <?= guvenliCikti($hesap['banka_adi']) ?> - <?= formatPara($hesap['bakiye']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Transfer Tutarı *</label>
                    <input type="number" name="tutar" class="form-control" step="0.01" required>
                </div>
                
                <div class="form-group">
                    <label>Açıklama</label>
                    <textarea name="aciklama" class="form-control" rows="2"></textarea>
                </div>
                
                <button type="submit" name="transfer_yap" class="btn btn-success" style="width: 100%;">Transfer Yap</button>
            </form>
        </div>
    </div>
</body>
</html>