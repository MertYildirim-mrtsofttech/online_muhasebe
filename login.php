<?php
require_once 'config.php';

// Eğer zaten giriş yapmışsa anasayfaya yönlendir
if (isset($_SESSION['kullanici_id'])) {
    header('Location: index.php');
    exit;
}

$hata = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email'] ?? '');
    $sifre = $_POST['sifre'] ?? '';
    
    if (!empty($email) && !empty($sifre)) {
        $stmt = $db->prepare("SELECT * FROM kullanicilar WHERE email = ? AND durum = 1");
        $stmt->execute([$email]);
        $kullanici = $stmt->fetch();
        
        if ($kullanici && password_verify($sifre, $kullanici['sifre'])) {
            $_SESSION['kullanici_id'] = $kullanici['id'];
            $_SESSION['ad_soyad'] = $kullanici['ad_soyad'];
            $_SESSION['email'] = $kullanici['email'];
            
            // Son giriş zamanını güncelle
            $stmt = $db->prepare("UPDATE kullanicilar SET son_giris = NOW() WHERE id = ?");
            $stmt->execute([$kullanici['id']]);
            
            header('Location: index.php');
            exit;
        } else {
            $hata = 'E-posta veya şifre hatalı!';
        }
    } else {
        $hata = 'Lütfen tüm alanları doldurun!';
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giriş Yap - Online Muhasebe</title>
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
        }
        
        .login-container {
            background: white;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.2);
            width: 100%;
            max-width: 400px;
        }
        
        .login-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .login-header h1 {
            color: #333;
            margin-bottom: 10px;
        }
        
        .login-header p {
            color: #666;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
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
        
        .btn-login {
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
        
        .btn-login:hover {
            transform: translateY(-2px);
        }
        
        .alert {
            padding: 12px;
            margin-bottom: 20px;
            border-radius: 8px;
            background: #fee;
            color: #c33;
            border: 1px solid #fcc;
        }
        
        .register-link {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e0e0e0;
            color: #666;
            font-size: 14px;
        }
        
        .register-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
        }
        
        .register-link a:hover {
            text-decoration: underline;
        }
        
        .demo-info {
            margin-top: 20px;
            padding: 15px;
            background: #f5f5f5;
            border-radius: 8px;
            font-size: 13px;
            color: #666;
        }
        
        .demo-info strong {
            color: #333;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-header">
            <h1>Online Muhasebe</h1>
            <p>Hesabınıza giriş yapın</p>
        </div>
        
        <?php if ($hata): ?>
            <div class="alert"><?= guvenliCikti($hata) ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="form-group">
                <label>E-posta</label>
                <input type="email" name="email" required>
            </div>
            
            <div class="form-group">
                <label>Şifre</label>
                <input type="password" name="sifre" required>
            </div>
            
            <button type="submit" class="btn-login">Giriş Yap</button>
        </form>
        
        <div class="register-link">
            Hesabınız yok mu? <a href="register.php">Hemen Kayıt Olun</a>
        </div>
        <br>
        <center><p style="font-size:15px;color:black;">© MRT Soft&Tech.Tüm Hakları Saklıdır.</p></center>
    </div>
</body>
</html>