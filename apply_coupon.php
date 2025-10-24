<?php
session_start();

require 'dbconnect.php'; 

ob_clean(); 
header('Content-Type: application/json');

$response = [
    'success' => true, 
    'final_price' => (float)($_POST['base_price'] ?? 0), 
    'discount_applied' => false, 
    'message' => '' 
];

if (!$pdo instanceof PDO) {
    $response['success'] = false;
    $response['message'] = 'Veritabanı bağlantı hatası.';
    echo json_encode($response); exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    $response['success'] = false;
    $response['message'] = 'Geçersiz istek metodu.';
    echo json_encode($response); exit;
}

$coupon_code = strtoupper(trim($_POST['coupon_code'] ?? ''));
$base_price = (float)($_POST['base_price'] ?? 0);
$trip_id = $_POST['trip_id'] ?? null; 
$user_id = $_SESSION['user_id'] ?? null;

if (empty($user_id) || $base_price <= 0 || empty($trip_id)) {
    $response['success'] = false;
    $response['message'] = 'Eksik veya geçersiz bilgi gönderildi.';
    echo json_encode($response); exit;
}

if (empty($coupon_code)) {
    echo json_encode($response); exit; 
}

try {
    $sql_trip_company = "SELECT company_id FROM Trips WHERE id = :trip_id";
    $stmt_trip = $pdo->prepare($sql_trip_company);
    
    if (!$stmt_trip) {
         $response['message'] = 'Sefer sorgusu hazırlanırken hata oluştu.';
         echo json_encode($response); exit;
    }

    $stmt_trip->execute([':trip_id' => $trip_id]);
    $trip_info = $stmt_trip->fetch(PDO::FETCH_ASSOC);

    if (!$trip_info) {
         $response['message'] = 'Sefer bilgisi bulunamadı.';
         echo json_encode($response); exit;
    }
    $trip_company_id = $trip_info['company_id'];

    $sql_coupon = "
        SELECT discount 
        FROM Coupons 
        WHERE 
            UPPER(code) = :code AND 
            (company_id IS NULL OR company_id = :trip_company_id) AND 
            usage_limit > 0 AND
            DATE(expire_date) >= DATE('now', 'localtime')
        LIMIT 1 
    ";
    $stmt_coupon = $pdo->prepare($sql_coupon);

    if (!$stmt_coupon) {
         $response['message'] = 'Kupon sorgusu hazırlanırken hata oluştu.';
         echo json_encode($response); exit;
    }

    $stmt_coupon->execute([
        ':code' => $coupon_code, 
        ':trip_company_id' => $trip_company_id 
    ]);
    $coupon = $stmt_coupon->fetch(PDO::FETCH_ASSOC);

    if ($coupon) {
        $discount_rate = (float)$coupon['discount'];
        $final_price = max(0, $base_price * (1 - $discount_rate));
        $discount_percent = round($discount_rate * 100);
        
        $response['final_price'] = round($final_price, 2); 
        $response['discount_applied'] = true;
        $response['message'] = "Kupon uygulandı! (%{$discount_percent} indirim)"; 
    } else {
        $response['final_price'] = $base_price; 
        $response['discount_applied'] = false;
        $response['message'] = 'Girilen kupon kodu geçersiz veya bu sefer için uygulanamıyor.'; 
    }

} catch (PDOException $e) {
    $response['final_price'] = $base_price;
    $response['discount_applied'] = false;
    $response['message'] = 'Kupon kontrolü sırasında bir sorun oluştu.';
}

echo json_encode($response);
$pdo = null; 
exit; 
?>