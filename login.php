<?php
session_start();

if (isset($_SESSION['user_id'])) {
    header("Location: anasayfa.php");
    exit;
}

require 'dbconnect.php';

$error_message = '';

if (!$pdo instanceof PDO) {
    $error_message = "Sistemsel bir hata oluştu. Veritabanı bağlantısı kurulamadı.";
} elseif ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error_message = "Lütfen e-posta ve şifre alanlarını doldurun.";
    } else {
        try {
            $sql = "SELECT id, full_name, email, password, role, company_id FROM User WHERE email = :email";
            $stmt = $pdo->prepare($sql);
            
            if (!$stmt) {
                $error_message = "Sistemsel bir hata oluştu. Lütfen daha sonra tekrar deneyin.";
            } else {
                $stmt->bindParam(':email', $email, PDO::PARAM_STR);
                $stmt->execute();
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user && password_verify($password, $user['password'])) {
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];

                    if (!empty($user['company_id'])) {
                        $_SESSION['company_id'] = $user['company_id'];
                    }

                    header("Location: anasayfa.php");
                    exit; 

                } else {
                    $error_message = "Hatalı e-posta adresi veya şifre.";
                }
            }

        } catch (PDOException $e) {
            $error_message = "Sistemsel bir hata oluştu. Lütfen daha sonra tekrar deneyin.";
        }
    }
}
$pdo = null; 
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giriş Yap</title>
    <link rel="stylesheet" href="main.css">
</head>
<body class="page-login">
    <div class="login-container">
        <h2>Giriş Yap</h2>
        
        <?php if (!empty($error_message)): ?>
            <div class="error"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>

        <form action="login.php" method="POST">
            <div class="form-group">
                <label for="email">E-posta Adresi:</label>
                <input type="email" id="email" name="email" required>
            </div>
            <div class="form-group">
                <label for="password">Şifre:</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit">Giriş Yap</button>
        </form>

        <div class="register-link">
            Hesabınız yok mu? <a href="register.php">Kayıt Olun</a>
        </div>
    </div>
</body>
</html>