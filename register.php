<?php
require_once 'config.php';

// Eğer zaten giriş yapmışsa anasayfaya yönlendir
if (isset($_SESSION['kullanici_id'])) {
    header('Location: index.php');
    exit;
}

$hata = '';
$basari = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $ad_soyad = trim($_POST['ad_soyad'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $sifre = $_POST['sifre'] ?? '';
    $sifre_tekrar = $_POST['sifre_tekrar'] ?? '';
    
    // Validasyon
    if (empty($ad_soyad) || empty($email) || empty($sifre) || empty($sifre_tekrar)) {
        $hata = 'Lütfen tüm alanları doldurun!';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $hata = 'Geçerli bir e-posta adresi girin!';
    } elseif (strlen($sifre) < 6) {
        $hata = 'Şifre en az 6 karakter olmalıdır!';
    } elseif ($sifre !== $sifre_tekrar) {
        $hata = 'Şifreler eşleşmiyor!';
    } else {
        // Email kontrolü
        $stmt = $db->prepare("SELECT COUNT(*) FROM kullanicilar WHERE email = ?");
        $stmt->execute([$email]);
        
        if ($stmt->fetchColumn() > 0) {
            $hata = 'Bu e-posta adresi zaten kullanılıyor!';
        } else {
            try {
                $db->beginTransaction();
                
                // Kullanıcıyı oluştur
                $sifre_hash = password_hash($sifre, PASSWORD_DEFAULT);
                $stmt = $db->prepare("INSERT INTO kullanicilar (ad_soyad, email, sifre, rol, durum, kayit_tarihi) 
                                      VALUES (?, ?, ?, 'kullanici', 1, NOW())");
                $stmt->execute([$ad_soyad, $email, $sifre_hash]);
                
                $kullanici_id = $db->lastInsertId();
                
                // Varsayılan sistem ayarlarını oluştur
                $varsayilan_ayarlar = [
                    'firma_adi' => $ad_soyad,
                    'firma_vergi_no' => '',
                    'firma_vergi_dairesi' => '',
                    'firma_adres' => '',
                    'firma_telefon' => '',
                    'firma_email' => $email,
                    'para_birimi' => 'TRY',
                    'varsayilan_kdv' => '20'
                ];
                
                foreach ($varsayilan_ayarlar as $anahtar => $deger) {
                    $stmt = $db->prepare("INSERT INTO sistem_ayarlari (kullanici_id, anahtar, deger) 
                                          VALUES (?, ?, ?)");
                    $stmt->execute([$kullanici_id, $anahtar, $deger]);
                }
                
                // Varsayılan işlem türlerini oluştur
                $varsayilan_turler = [
                    ['Satış Geliri', 'gelir', 'Ürün ve hizmet satışlarından elde edilen gelir'],
                    ['Tahsilat', 'gelir', 'Müşterilerden alınan ödemeler'],
                    ['Diğer Gelirler', 'gelir', 'Diğer gelir kalemleri'],
                    ['Alış Gideri', 'gider', 'Ürün ve malzeme alım giderleri'],
                    ['Personel Gideri', 'gider', 'Maaş ve personel ödemeleri'],
                    ['Kira Gideri', 'gider', 'İşyeri kira ödemeleri'],
                    ['Fatura Ödemesi', 'gider', 'Elektrik, su, telefon vb. faturalar'],
                    ['Diğer Giderler', 'gider', 'Diğer gider kalemleri']
                ];
                
                foreach ($varsayilan_turler as $tur) {
                    $stmt = $db->prepare("INSERT INTO islem_turleri (kullanici_id, tur_adi, kategori, aciklama, durum) 
                                          VALUES (?, ?, ?, ?, 1)");
                    $stmt->execute([$kullanici_id, $tur[0], $tur[1], $tur[2]]);
                }
                
                $db->commit();
                $basari = 'Kayıt başarılı! Giriş yapabilirsiniz.';
                
                // 2 saniye sonra login sayfasına yönlendir
                header("refresh:2;url=login.php");
                
            } catch(Exception $e) {
                $db->rollBack();
                $hata = 'Kayıt sırasında bir hata oluştu: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kayıt Ol - Online Muhasebe</title>
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/5231/5231813.png">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        
        .register-container {
            background: white;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.2);
            width: 100%;
            max-width: 450px;
        }
        
        .register-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .register-header h1 {
            color: #333;
            margin-bottom: 10px;
            font-size: 28px;
        }
        
        .register-header p {
            color: #666;
            font-size: 14px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
            font-size: 14px;
        }
        
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .btn-register {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
        }
        
        .btn-register:hover {
            transform: translateY(-2px);
        }
        
        .btn-register:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }
        
        .alert {
            padding: 12px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-size: 14px;
        }
        
        .alert-danger {
            background: #fee;
            color: #c33;
            border: 1px solid #fcc;
        }
        
        .alert-success {
            background: #efe;
            color: #3c3;
            border: 1px solid #cfc;
        }
        
        .login-link {
            text-align: center;
            margin-top: 20px;
            color: #666;
            font-size: 14px;
        }
        
        .login-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
        }
        
        .login-link a:hover {
            text-decoration: underline;
        }
        
        .info-box {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #667eea;
        }
        
        .info-box ul {
            margin: 10px 0 0 20px;
            color: #666;
            font-size: 13px;
        }
        
        .info-box ul li {
            margin-bottom: 5px;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="register-header">
            <h1>Online Muhasebe</h1>
            <p>Hesap oluşturun ve başlayın</p>
        </div>
        
        <?php if ($hata): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($hata, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        
        <?php if ($basari): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($basari, ENT_QUOTES, 'UTF-8') ?>
                <br><small>Giriş sayfasına yönlendiriliyorsunuz...</small>
            </div>
        <?php endif; ?>
        
        <?php if (!$basari): ?>
        <div class="info-box">
            <strong>✨ Kayıt olduğunuzda:</strong>
            <ul>
                <li>Kişisel hesabınız oluşturulur</li>
                <li>Verileriniz tamamen izole ve güvende</li>
                <li>Tüm özelliklere tam erişim</li>
                <li>Sınırsız kullanım</li>
            </ul>
        </div>
        
        <form method="POST" action="register.php">
            <div class="form-group">
                <label>Ad Soyad *</label>
                <input type="text" name="ad_soyad" required 
                       value="<?= htmlspecialchars($_POST['ad_soyad'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            </div>
            
            <div class="form-group">
                <label>E-posta *</label>
                <input type="email" name="email" required 
                       value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            </div>
            
            <div class="form-group">
                <label>Şifre * (En az 6 karakter)</label>
                <input type="password" name="sifre" required>
            </div>
            
            <div class="form-group">
                <label>Şifre Tekrar *</label>
                <input type="password" name="sifre_tekrar" required>
            </div>
            
            <button type="submit" class="btn-register">Kayıt Ol</button>
        </form>
        
        <div class="login-link">
            Zaten hesabınız var mı? <a href="login.php">Giriş Yapın</a>
        </div>
        <br>
            <center><p style="font-size:15px;color:black;">© MRT Soft&Tech.Tüm Hakları Saklıdır.</p></center>
        <?php endif; ?>
    </div>
</body>
</html>