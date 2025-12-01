<?php
require_once 'config.php';
girisKontrol();

// KRİTİK: Her zaman oturumdaki kullanıcı ID'sini kullan
$kullanici_id = $_SESSION['kullanici_id'];

// Dashboard istatistikleri
$bugun = date('Y-m-d');
$ay_basi = date('Y-m-01');
$yil_basi = date('Y-01-01');

// Aylık gelir - SADECE BU KULLANICININ
$stmt = $db->prepare("SELECT COALESCE(SUM(toplam_tutar), 0) as toplam FROM islemler 
                      WHERE islem_tipi = 'gelir' AND islem_tarihi >= ? AND kullanici_id = ?");
$stmt->execute([$ay_basi, $kullanici_id]);
$aylik_gelir = $stmt->fetch()['toplam'];

// Aylık gider - SADECE BU KULLANICININ
$stmt = $db->prepare("SELECT COALESCE(SUM(toplam_tutar), 0) as toplam FROM islemler 
                      WHERE islem_tipi = 'gider' AND islem_tarihi >= ? AND kullanici_id = ?");
$stmt->execute([$ay_basi, $kullanici_id]);
$aylik_gider = $stmt->fetch()['toplam'];

// Toplam banka bakiyesi - SADECE BU KULLANICININ
$stmt = $db->prepare("SELECT COALESCE(SUM(bakiye), 0) as toplam FROM banka_hesaplari 
                      WHERE durum = 1 AND kullanici_id = ?");
$stmt->execute([$kullanici_id]);
$toplam_bakiye = $stmt->fetch()['toplam'];

// Bekleyen faturalar - SADECE BU KULLANICININ
$stmt = $db->prepare("SELECT COUNT(*) as sayi FROM faturalar 
                      WHERE durum != 'odendi' AND durum != 'iptal' AND kullanici_id = ?");
$stmt->execute([$kullanici_id]);
$bekleyen_faturalar = $stmt->fetch()['sayi'];

// Son işlemler - SADECE BU KULLANICININ
$stmt = $db->prepare("SELECT i.*, it.tur_adi, c.unvan 
                      FROM islemler i 
                      LEFT JOIN islem_turleri it ON i.tur_id = it.id
                      LEFT JOIN cariler c ON i.cari_id = c.id
                      WHERE i.kullanici_id = ?
                      ORDER BY i.olusturma_tarihi DESC LIMIT 10");
$stmt->execute([$kullanici_id]);
$son_islemler = $stmt->fetchAll();

// Aylık grafik verileri (son 6 ay) - SADECE BU KULLANICININ
$grafik_data = [];
for ($i = 5; $i >= 0; $i--) {
    $tarih = date('Y-m-01', strtotime("-$i months"));
    $ay_sonu = date('Y-m-t', strtotime($tarih));
    
    $stmt = $db->prepare("SELECT 
        COALESCE(SUM(CASE WHEN islem_tipi = 'gelir' THEN toplam_tutar ELSE 0 END), 0) as gelir,
        COALESCE(SUM(CASE WHEN islem_tipi = 'gider' THEN toplam_tutar ELSE 0 END), 0) as gider
        FROM islemler 
        WHERE islem_tarihi BETWEEN ? AND ? AND kullanici_id = ?");
    $stmt->execute([$tarih, $ay_sonu, $kullanici_id]);
    $veri = $stmt->fetch();
    
    $aylar = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 
              'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    $ay_no = (int)date('m', strtotime($tarih)) - 1;
    
    $grafik_data[] = [
        'ay' => $aylar[$ay_no],
        'gelir' => $veri['gelir'],
        'gider' => $veri['gider']
    ];
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ana Sayfa - Online Muhasebe</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
</head>
<body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>📊 Dashboard</h1>
            <p>Hoş geldiniz, <?= guvenliCikti($_SESSION['ad_soyad']) ?></p>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card green">
                <div class="stat-icon">💰</div>
                <div class="stat-details">
                    <div class="stat-label">Aylık Gelir</div>
                    <div class="stat-value"><?= formatPara($aylik_gelir) ?></div>
                </div>
            </div>
            
            <div class="stat-card red">
                <div class="stat-icon">💸</div>
                <div class="stat-details">
                    <div class="stat-label">Aylık Gider</div>
                    <div class="stat-value"><?= formatPara($aylik_gider) ?></div>
                </div>
            </div>
            
            <div class="stat-card blue">
                <div class="stat-icon">🏦</div>
                <div class="stat-details">
                    <div class="stat-label">Toplam Bakiye</div>
                    <div class="stat-value"><?= formatPara($toplam_bakiye) ?></div>
                </div>
            </div>
            
            <div class="stat-card orange">
                <div class="stat-icon">📄</div>
                <div class="stat-details">
                    <div class="stat-label">Bekleyen Faturalar</div>
                    <div class="stat-value"><?= $bekleyen_faturalar ?></div>
                </div>
            </div>
        </div>
        
        <div class="dashboard-grid">
            <div class="dashboard-card">
                <div class="card-header">
                    <h3>Gelir/Gider Grafiği (Son 6 Ay)</h3>
                </div>
                <div class="card-body">
                    <canvas id="gelirGiderChart"></canvas>
                </div>
            </div>
            
            <div class="dashboard-card">
                <div class="card-header">
                    <h3>Son İşlemler</h3>
                </div>
                <div class="card-body">
                    <?php if (empty($son_islemler)): ?>
                        <p style="text-align: center; padding: 20px; color: #666;">
                            Henüz işlem kaydı bulunmuyor. Yeni işlem eklemek için menüden "İşlemler" sayfasına gidin.
                        </p>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Tarih</th>
                                    <th>Tür</th>
                                    <th>Açıklama</th>
                                    <th>Tutar</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($son_islemler as $islem): ?>
                                <tr>
                                    <td><?= formatTarih($islem['islem_tarihi']) ?></td>
                                    <td>
                                        <span class="badge <?= $islem['islem_tipi'] == 'gelir' ? 'badge-success' : 'badge-danger' ?>">
                                            <?= ucfirst($islem['islem_tipi']) ?>
                                        </span>
                                    </td>
                                    <td><?= guvenliCikti($islem['tur_adi'] ?? $islem['aciklama']) ?></td>
                                    <td class="<?= $islem['islem_tipi'] == 'gelir' ? 'text-success' : 'text-danger' ?>">
                                        <?= formatPara($islem['toplam_tutar']) ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Grafik verileri
        const grafikData = <?= json_encode($grafik_data) ?>;
        
        const ctx = document.getElementById('gelirGiderChart').getContext('2d');
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: grafikData.map(d => d.ay),
                datasets: [{
                    label: 'Gelir',
                    data: grafikData.map(d => d.gelir),
                    backgroundColor: 'rgba(75, 192, 192, 0.6)',
                    borderColor: 'rgba(75, 192, 192, 1)',
                    borderWidth: 1
                }, {
                    label: 'Gider',
                    data: grafikData.map(d => d.gider),
                    backgroundColor: 'rgba(255, 99, 132, 0.6)',
                    borderColor: 'rgba(255, 99, 132, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return value.toLocaleString('tr-TR') + ' ₺';
                            }
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.dataset.label + ': ' + 
                                       context.parsed.y.toLocaleString('tr-TR') + ' ₺';
                            }
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>