<?php
require_once 'config.php';
girisKontrol();

$kullanici_id = $_SESSION['kullanici_id'];

// Tarih aralığı ayarla
$baslangic = $_GET['baslangic'] ?? date('Y-m-01');
$bitis = $_GET['bitis'] ?? date('Y-m-t');

// Gelir/Gider Özeti
$stmt = $db->prepare("SELECT 
    COALESCE(SUM(CASE WHEN islem_tipi = 'gelir' THEN toplam_tutar ELSE 0 END), 0) as toplam_gelir,
    COALESCE(SUM(CASE WHEN islem_tipi = 'gider' THEN toplam_tutar ELSE 0 END), 0) as toplam_gider,
    COALESCE(SUM(CASE WHEN islem_tipi = 'gelir' THEN kdv_tutari ELSE 0 END), 0) as gelir_kdv,
    COALESCE(SUM(CASE WHEN islem_tipi = 'gider' THEN kdv_tutari ELSE 0 END), 0) as gider_kdv
    FROM islemler WHERE islem_tarihi BETWEEN ? AND ? AND kullanici_id = ?");
$stmt->execute([$baslangic, $bitis, $kullanici_id]);
$ozet = $stmt->fetch();

// Kategori bazlı analiz
$stmt = $db->prepare("SELECT it.tur_adi, it.kategori, 
    SUM(i.toplam_tutar) as toplam,
    COUNT(*) as adet
    FROM islemler i
    LEFT JOIN islem_turleri it ON i.tur_id = it.id
    WHERE i.islem_tarihi BETWEEN ? AND ? AND i.kullanici_id = ?
    GROUP BY it.id, it.tur_adi, it.kategori
    ORDER BY toplam DESC");
$stmt->execute([$baslangic, $bitis, $kullanici_id]);
$kategoriler = $stmt->fetchAll();

// Aylık trend (Son 6 ay)
$grafik_data = [];
for ($i = 5; $i >= 0; $i--) {
    $tarih = date('Y-m-01', strtotime("-$i months"));
    $ay_sonu = date('Y-m-t', strtotime($tarih));
    
    $stmt = $db->prepare("SELECT 
        COALESCE(SUM(CASE WHEN islem_tipi = 'gelir' THEN toplam_tutar ELSE 0 END), 0) as gelir,
        COALESCE(SUM(CASE WHEN islem_tipi = 'gider' THEN toplam_tutar ELSE 0 END), 0) as gider
        FROM islemler WHERE islem_tarihi BETWEEN ? AND ? AND kullanici_id = ?");
    $stmt->execute([$tarih, $ay_sonu, $kullanici_id]);
    $veri = $stmt->fetch();
    
    // Türkçe ay ismi
    $ay_isimleri = ['Ocak', 'Subat', 'Mart', 'Nisan', 'Mayis', 'Haziran', 
                    'Temmuz', 'Agustos', 'Eylul', 'Ekim', 'Kasim', 'Aralik'];
    $ay_no = (int)date('m', strtotime($tarih)) - 1;
    
    $grafik_data[] = [
        'ay' => $ay_isimleri[$ay_no] . ' ' . date('Y', strtotime($tarih)),
        'gelir' => $veri['gelir'],
        'gider' => $veri['gider']
    ];
}

// Cari bazlı rapor
$stmt = $db->prepare("SELECT c.unvan, 
    COALESCE(SUM(CASE WHEN i.islem_tipi = 'gelir' THEN i.toplam_tutar ELSE 0 END), 0) as gelir,
    COALESCE(SUM(CASE WHEN i.islem_tipi = 'gider' THEN i.toplam_tutar ELSE 0 END), 0) as gider,
    COUNT(*) as islem_sayisi
    FROM islemler i
    LEFT JOIN cariler c ON i.cari_id = c.id
    WHERE i.cari_id IS NOT NULL AND i.islem_tarihi BETWEEN ? AND ? AND i.kullanici_id = ?
    GROUP BY c.id, c.unvan
    HAVING SUM(i.toplam_tutar) > 0
    ORDER BY SUM(i.toplam_tutar) DESC
    LIMIT 10");
$stmt->execute([$baslangic, $bitis, $kullanici_id]);
$cariler = $stmt->fetchAll();

// Banka hesap durumu
$banka_hesaplari_stmt = $db->prepare("SELECT * FROM banka_hesaplari WHERE durum = 1 AND kullanici_id = ? ORDER BY bakiye DESC");
$banka_hesaplari_stmt->execute([$kullanici_id]);
$banka_hesaplari = $banka_hesaplari_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Raporlar - Online Muhasebe</title>
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>📈 Raporlar ve Analizler</h1>
        </div>
        
        <!-- Tarih Filtresi -->
        <div class="dashboard-card" style="margin-bottom: 20px;">
            <div class="card-body">
                <form method="GET" class="form-grid">
                    <div class="form-group">
                        <label>Başlangıç Tarihi</label>
                        <input type="date" name="baslangic" class="form-control" value="<?= $baslangic ?>">
                    </div>
                    <div class="form-group">
                        <label>Bitiş Tarihi</label>
                        <input type="date" name="bitis" class="form-control" value="<?= $bitis ?>">
                    </div>
                    <div class="form-group" style="display: flex; align-items: flex-end;">
                        <button type="submit" class="btn btn-primary">Raporla</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Özet Kartlar -->
        <div class="stats-grid">
            <div class="stat-card green">
                <div class="stat-icon">💰</div>
                <div class="stat-details">
                    <div class="stat-label">Toplam Gelir</div>
                    <div class="stat-value"><?= formatPara($ozet['toplam_gelir']) ?></div>
                    <small class="text-muted">KDV: <?= formatPara($ozet['gelir_kdv']) ?></small>
                </div>
            </div>
            
            <div class="stat-card red">
                <div class="stat-icon">💸</div>
                <div class="stat-details">
                    <div class="stat-label">Toplam Gider</div>
                    <div class="stat-value"><?= formatPara($ozet['toplam_gider']) ?></div>
                    <small class="text-muted">KDV: <?= formatPara($ozet['gider_kdv']) ?></small>
                </div>
            </div>
            
            <div class="stat-card blue">
                <div class="stat-icon">📊</div>
                <div class="stat-details">
                    <div class="stat-label">Net Kar/Zarar</div>
                    <div class="stat-value <?= ($ozet['toplam_gelir'] - $ozet['toplam_gider']) >= 0 ? 'text-success' : 'text-danger' ?>">
                        <?= formatPara($ozet['toplam_gelir'] - $ozet['toplam_gider']) ?>
                    </div>
                </div>
            </div>
            
            <div class="stat-card orange">
                <div class="stat-icon">💼</div>
                <div class="stat-details">
                    <div class="stat-label">KDV Farkı</div>
                    <div class="stat-value"><?= formatPara($ozet['gelir_kdv'] - $ozet['gider_kdv']) ?></div>
                    <small class="text-muted">İndirilecek-Hesaplanan</small>
                </div>
            </div>
        </div>
        
        <!-- Grafikler -->
        <div class="dashboard-grid" style="margin-top: 20px;">
            <div class="dashboard-card">
                <div class="card-header">
                    <h3>Aylık Gelir/Gider Trendi (Son 6 Ay)</h3>
                </div>
                <div class="card-body">
                    <canvas id="trendChart" style="height: 300px;"></canvas>
                </div>
            </div>
            
            <div class="dashboard-card">
                <div class="card-header">
                    <h3>Kategori Dağılımı</h3>
                </div>
                <div class="card-body">
                    <canvas id="kategoriChart" style="height: 300px;"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Kategori Detayları -->
        <?php if (!empty($kategoriler)): ?>
        <div class="dashboard-card" style="margin-top: 20px;">
            <div class="card-header">
                <h3>Kategori Bazlı Rapor</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Kategori</th>
                                <th>Tür</th>
                                <th>İşlem Sayısı</th>
                                <th>Toplam Tutar</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($kategoriler as $kat): ?>
                            <tr>
                                <td><?= guvenliCikti($kat['tur_adi']) ?></td>
                                <td>
                                    <span class="badge <?= $kat['kategori'] == 'gelir' ? 'badge-success' : 'badge-danger' ?>">
                                        <?= ucfirst($kat['kategori']) ?>
                                    </span>
                                </td>
                                <td><?= $kat['adet'] ?></td>
                                <td class="<?= $kat['kategori'] == 'gelir' ? 'text-success' : 'text-danger' ?>">
                                    <strong><?= formatPara($kat['toplam']) ?></strong>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div class="alert alert-info" style="margin-top: 20px;">
            Bu tarih aralığında işlem bulunamadı.
        </div>
        <?php endif; ?>
        
        <!-- Cari Bazlı Rapor -->
        <?php if (!empty($cariler)): ?>
        <div class="dashboard-card" style="margin-top: 20px;">
            <div class="card-header">
                <h3>En Çok İşlem Yapılan Cariler</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Cari</th>
                                <th>Gelir</th>
                                <th>Gider</th>
                                <th>İşlem Sayısı</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cariler as $cari): ?>
                            <tr>
                                <td><?= guvenliCikti($cari['unvan']) ?></td>
                                <td class="text-success"><?= formatPara($cari['gelir']) ?></td>
                                <td class="text-danger"><?= formatPara($cari['gider']) ?></td>
                                <td><?= $cari['islem_sayisi'] ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Banka Hesap Durumu -->
        <?php if (!empty($banka_hesaplari)): ?>
        <div class="dashboard-card" style="margin-top: 20px;">
            <div class="card-header">
                <h3>Banka Hesap Durumu</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Banka</th>
                                <th>Hesap No / IBAN</th>
                                <th>Bakiye</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($banka_hesaplari as $banka): ?>
                            <tr>
                                <td><?= guvenliCikti($banka['banka_adi']) ?></td>
                                <td><?= guvenliCikti($banka['iban'] ?: $banka['hesap_no']) ?></td>
                                <td class="<?= $banka['bakiye'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                    <strong><?= formatPara($banka['bakiye']) ?></strong>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <script>
        // Trend Grafiği
        const grafikData = <?= json_encode($grafik_data) ?>;
        
        const trendCtx = document.getElementById('trendChart').getContext('2d');
        new Chart(trendCtx, {
            type: 'bar',
            data: {
                labels: grafikData.map(d => d.ay),
                datasets: [{
                    label: 'Gelir',
                    data: grafikData.map(d => parseFloat(d.gelir)),
                    backgroundColor: 'rgba(75, 192, 192, 0.6)',
                    borderColor: 'rgba(75, 192, 192, 1)',
                    borderWidth: 1
                }, {
                    label: 'Gider',
                    data: grafikData.map(d => parseFloat(d.gider)),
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
                                return value.toLocaleString('tr-TR') + ' TL';
                            }
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.dataset.label + ': ' + 
                                       context.parsed.y.toLocaleString('tr-TR') + ' TL';
                            }
                        }
                    }
                }
            }
        });
        
        // Kategori Grafiği
        const kategoriData = <?= json_encode($kategoriler) ?>;
        
        if (kategoriData.length > 0) {
            const gelirKategoriler = kategoriData.filter(k => k.kategori === 'gelir');
            const giderKategoriler = kategoriData.filter(k => k.kategori === 'gider');
            
            const kategoriCtx = document.getElementById('kategoriChart').getContext('2d');
            new Chart(kategoriCtx, {
                type: 'doughnut',
                data: {
                    labels: [...gelirKategoriler.map(k => k.tur_adi + ' (Gelir)'), 
                             ...giderKategoriler.map(k => k.tur_adi + ' (Gider)')],
                    datasets: [{
                        data: [...gelirKategoriler.map(k => parseFloat(k.toplam)),
                               ...giderKategoriler.map(k => parseFloat(k.toplam))],
                        backgroundColor: [
                            '#4bc0c0', '#36a2eb', '#9966ff', '#ff9f40',
                            '#ff6384', '#c9cbcf', '#ffcd56', '#4bc0c0',
                            '#ff6384', '#36a2eb', '#9966ff', '#ffcd56'
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.label + ': ' + 
                                           context.parsed.toLocaleString('tr-TR') + ' TL';
                                }
                            }
                        },
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        }
    </script>
</body>
</html>