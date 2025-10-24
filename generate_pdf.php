<?php
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();

try {
    require 'vendor/autoload.php'; 
    require 'dbconnect.php'; 
    require 'functions.php'; 
} catch (Throwable $e) {
    if (ob_get_contents()) { ob_end_clean(); }
    die("Kritik Hata: Dompdf kütüphanesi yüklenemedi. Lütfen 'vendor/autoload.php' dosya yolunu kontrol edin. Detay: " . $e->getMessage());
}

use Dompdf\Dompdf;
use Dompdf\Options;

if (ob_get_contents()) { ob_end_clean(); }
if (ob_get_level() === 0) { ob_start(); } 

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (!$pdo instanceof PDO) {
    die("Veritabanı bağlantı hatası.");
}

$user_id = $_SESSION['user_id'];
$ticket_id = $_GET['ticket_id'] ?? null;
$ticket_info = null;

if (empty($ticket_id)) {
    die("Hata: Bilet ID'si belirtilmemiş.");
}

try {
    $sql = "
        SELECT 
            T.id, 
            T.total_price,
            T.status,
            U.full_name AS user_name,
            BS.seat_number,
            TR.departure_city,   
            TR.destination_city, 
            TR.departure_time,
            TR.arrival_time,
            BC.name AS company_name
        FROM 
            Tickets T
        JOIN 
            User U ON T.user_id = U.id
        JOIN 
            Trips TR ON T.trip_id = TR.id
        JOIN
            Bus_Company BC ON TR.company_id = BC.id
        LEFT JOIN
            Booked_Seats BS ON T.id = BS.ticket_id
        WHERE 
            T.id = :ticket_id AND T.user_id = :user_id
    ";
    
    $stmt = $pdo->prepare($sql);
    
    if (!$stmt) {
        die("Hata: Bilet sorgusu hazırlanırken bir sorun oluştu.");
    }
    
    $stmt->bindParam(':ticket_id', $ticket_id, PDO::PARAM_STR);
    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_STR); 
    $stmt->execute();
    
    $ticket_info = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket_info) {
        die("Hata: Bilet bulunamadı veya bu bileti indirme yetkiniz yok.");
    }
    
} catch (PDOException $e) {
    die("Veritabanı hatası: Bilet bilgileri çekilemedi. Detay: " . $e->getMessage());
}

$pdo = null;

try {
    $html = '
    <!DOCTYPE html>
    <html lang="tr">
    <head>
        <meta charset="UTF-8">
        <title>Bilet Detayı - ' . htmlspecialchars($ticket_info['id']) . '</title>
        <style>
            body { font-family: DejaVu Sans, sans-serif; margin: 0; padding: 20px; font-size: 12px; }
            .ticket-container { width: 100%; max-width: 600px; margin: 0 auto; border: 3px solid #007bff; padding: 20px; border-radius: 10px; }
            h1 { text-align: center; color: #007bff; border-bottom: 2px solid #ccc; padding-bottom: 10px; }
            .section { margin-top: 15px; border-bottom: 1px solid #eee; padding-bottom: 5px; }
            .section h2 { color: #333; font-size: 14px; margin-bottom: 5px; }
            .data-row { margin-bottom: 5px; display: table; width: 100%; }
            .data-label, .data-value { display: table-cell; padding: 3px 0; }
            .data-label { font-weight: bold; width: 40%; color: #555; }
            .price { font-size: 16px; font-weight: bold; color: #dc3545; }
            .status-' . strtolower($ticket_info['status']) . ' { font-weight: bold; color: ' . ($ticket_info['status'] === 'ACTIVE' ? '#28a745' : '#dc3545') . '; }
        </style>
    </head>
    <body>
        <div class="ticket-container">
            <h1>Otobüs Biletiniz</h1>
            
            <div class="section">
                <h2>Bilet Bilgileri</h2>
                <div class="data-row"><div class="data-label">Bilet ID:</div><div class="data-value">' . htmlspecialchars($ticket_info['id']) . '</div></div>
                <div class="data-row"><div class="data-label">Durum:</div><div class="data-value"><span class="status-' . strtolower($ticket_info['status']) . '">' . htmlspecialchars($ticket_info['status']) . '</span></div></div>
                <div class="data-row"><div class="data-label">Koltuk No:</div><div class="data-value">' . htmlspecialchars($ticket_info['seat_number']) . '</div></div>
            </div>

            <div class="section">
                <h2>Yolcu Bilgileri</h2>
                <div class="data-row"><div class="data-label">Ad Soyad:</div><div class="data-value">' . htmlspecialchars($ticket_info['user_name']) . '</div></div>
                
                <div class="data-row">
                    <div class="data-label">Fiyat:</div>
                    <div class="data-value price">' . number_format($ticket_info['total_price'], 2) . ' TL</div>
                </div>
                
            </div>

            <div class="section">
                <h2>Sefer Bilgileri</h2>
                <div class="data-row"><div class="data-label">Firma:</div><div class="data-value">' . htmlspecialchars($ticket_info['company_name']) . '</div></div>
                <div class="data-row"><div class="data-label">Güzergah:</div><div class="data-value">' . htmlspecialchars($ticket_info['departure_city']) . ' &rarr; ' . htmlspecialchars($ticket_info['destination_city']) . '</div></div>
                <div class="data-row"><div class="data-label">Kalkış Tarih/Saat:</div><div class="data-value">' . date('d.m.Y H:i', strtotime($ticket_info['departure_time'])) . '</div></div>
                <div class="data-row"><div class="data-label">Tahmini Varış:</div><div class="data-value">' . date('d.m.Y H:i', strtotime($ticket_info['arrival_time'])) . '</div></div>
            </div>
            
            <p style="text-align: center; margin-top: 20px; font-size: 10px;">İyi yolculuklar dileriz! Bu bilet seyahatinizde geçerlidir.</p>
        </div>
    </body>
    </html>
    ';

    $options = new Options();
    $options->set('defaultFont', 'DejaVu Sans'); 
    $options->set('isRemoteEnabled', TRUE); 
    $options->set('chroot', realpath('')); 
    
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $filename = "Bilet_" . substr($ticket_id, -6) . ".pdf";
    
    ob_clean(); 
    $dompdf->stream($filename, array("Attachment" => true)); 

} catch (Throwable $e) {
    ob_end_clean(); 
    die("PDF Oluşturma Başarısız: Sunucu tarafında beklenmedik bir hata oluştu. Lütfen Dompdf kurulumunu ve izinleri kontrol edin. Hata Detayı: " . $e->getMessage());
}
?>