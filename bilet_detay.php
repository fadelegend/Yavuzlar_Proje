<?php
session_start();

require 'dbconnect.php'; 
require 'functions.php';

if (!$pdo instanceof PDO) {
    die("Veritabanı bağlantı hatası.");
}

if (!isset($_SESSION['user_id'])) { 
    header('Location: login.php'); 
    exit; 
}

$user_id = $_SESSION['user_id'];
$ticket_id = $_GET['id'] ?? null;

if (empty($ticket_id)) { 
    header('Location: hesabim.php'); 
    exit; 
}

$ticket = null;
$is_cancelable = false;
$display_status = 'BİLİNMİYOR';
$status_class = 'secondary';

try {
    $sql = "
        SELECT 
            T.id AS ticket_id, 
            BS.seat_number, 
            T.created_at AS purchase_time, 
            T.total_price, 
            T.status,
            TR.departure_city, TR.destination_city, TR.departure_time, TR.arrival_time,
            BC.name AS company_name
        FROM 
            Tickets T 
        JOIN 
            Trips TR ON T.trip_id = TR.id
        JOIN 
            Bus_Company BC ON TR.company_id = BC.id
        JOIN 
            Booked_Seats BS ON T.id = BS.ticket_id
        WHERE 
            T.id = :ticket_id AND T.user_id = :user_id
    ";
    
    $stmt = $pdo->prepare($sql);
    
    if (!$stmt) {
        throw new PDOException("Sorgu hazırlanırken bir hata oluştu.");
    }

    $stmt->execute([':ticket_id' => $ticket_id, ':user_id' => $user_id]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        $_SESSION['alert_type'] = 'error';
        $_SESSION['alert_message'] = 'Hata: Bilet bulunamadı veya bu bileti görüntüleme yetkiniz yok.';
        header('Location: hesabim.php');
        exit;
    }

    $departure_timestamp = strtotime($ticket['departure_time']);
    $current_time = time();

    if (strtoupper(trim($ticket['status'])) === 'CANCELED') {
        $display_status = 'İPTAL EDİLMİŞ';
        $status_class = 'danger';
        $is_cancelable = false;
    } elseif ($departure_timestamp < $current_time) {
        $display_status = 'GEÇMİŞ SEFER';
        $status_class = 'secondary';
        $is_cancelable = false;
    } else {
        $display_status = 'AKTİF';
        $status_class = 'success';
        $is_cancelable = true;
    }

} catch (PDOException $e) {
    $_SESSION['alert_type'] = 'error';
    $_SESSION['alert_message'] = 'Veritabanı hatası oluştu.';
    
    header('Location: hesabim.php');
    exit;
}

$pdo = null;
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bilet Detayı - BiletGO</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="main.css">
</head>
<body class="page-bilet-detay">

    <div class="container my-5">
        <div class="row justify-content-center">
            <div class="col-lg-8 col-xl-7">
                
                <div class="d-flex justify-content-between align-items-center mb-4">
                     <h1 class="h3 text-primary-emphasis mb-0">Bilet Detayı</h1>
                     <a href="hesabim.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left-circle me-1"></i>Hesabıma Dön</a>
                </div>

                <div class="card shadow-sm">
                    <div class="card-header">
                        <span class="ticket-status-badge bg-<?php echo $status_class; ?>">
                            <?php echo $display_status; ?>
                        </span>
                    </div>

                    <div class="card-body p-4">
                        <h2 class="h5 mb-3 pb-2 text-primary">Sefer Bilgileri</h2>
                        <ul class="detail-list">
                            <li class="detail-list-item">
                                <i class="bi bi-geo-alt-fill"></i>
                                <div>
                                    <p class="label">Güzergah</p>
                                    <p class="value mb-0"><?php echo htmlspecialchars($ticket['departure_city']); ?> &rarr; <?php echo htmlspecialchars($ticket['destination_city']); ?></p>
                                </div>
                            </li>
                            <li class="detail-list-item">
                                <i class="bi bi-building"></i>
                                <div>
                                    <p class="label">Firma</p>
                                    <p class="value mb-0"><?php echo htmlspecialchars($ticket['company_name']); ?></p>
                                </div>
                            </li>
                            <li class="detail-list-item">
                                <i class="bi bi-calendar-event"></i>
                                <div>
                                    <p class="label">Kalkış Zamanı</p>
                                    <p class="value mb-0"><?php echo date('d.m.Y H:i', strtotime($ticket['departure_time'])); ?></p>
                                </div>
                            </li>
                            <li class="detail-list-item">
                                <i class="bi bi-calendar-check"></i>
                                <div>
                                    <p class="label">Tahmini Varış</p>
                                    <p class="value mb-0"><?php echo date('d.m.Y H:i', strtotime($ticket['arrival_time'])); ?></p>
                                </div>
                            </li>
                        </ul>

                        <h2 class="h5 mt-4 mb-3 pb-2 text-primary">Bilet & Yolcu Bilgileri</h2>
                        <ul class="detail-list">
                             <li class="detail-list-item">
                                <i class="bi bi-person-circle"></i>
                                <div>
                                    <p class="label">Yolcu Adı</p>
                                    <p class="value mb-0"><?php echo htmlspecialchars($_SESSION['full_name']); ?></p>
                                </div>
                            </li>
                            <li class="detail-list-item">
                                <i class="bi bi-person-badge"></i>
                                <div>
                                    <p class="label">Koltuk Numarası</p>
                                    <p class="value mb-0"><?php echo htmlspecialchars($ticket['seat_number']); ?></p>
                                </div>
                            </li>
                            <li class="detail-list-item">
                                <i class="bi bi-wallet2"></i>
                                <div>
                                    <p class="label">Ödenen Tutar</p>
                                    <p class="value mb-0"><?php echo htmlspecialchars(number_format($ticket['total_price'], 2)); ?> TL</p>
                                </div>
                            </li>
                             <li class="detail-list-item">
                                <i class="bi bi-clock-history"></i>
                                <div>
                                    <p class="label">Satın Alım Tarihi</p>
                                    <p class="value mb-0"><?php echo date('d.m.Y H:i', strtotime($ticket['purchase_time'])); ?></p>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <div class="card-footer d-flex justify-content-end gap-2">
                        <?php if ($is_cancelable): ?>
                            <a href="bilet_iptal.php?id=<?php echo htmlspecialchars($ticket['ticket_id']); ?>" 
                               onclick="return confirm('Biletinizi iptal etmek istediğinizden emin misiniz? Ücret iade edilir.');"
                               class="btn btn-outline-danger"><i class="bi bi-x-circle me-1"></i> Bileti İptal Et</a>
                        <?php endif; ?>
                        <a href="generate_pdf.php?ticket_id=<?php echo htmlspecialchars($ticket['ticket_id']); ?>" class="btn btn-primary" target="_blank">
                            <i class="bi bi-file-earmark-pdf-fill me-1"></i> PDF Olarak İndir
                        </a>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>