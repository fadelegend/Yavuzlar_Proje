<?php
session_start();

require 'dbconnect.php'; 
require 'functions.php';

if (!$pdo instanceof PDO) {
    die("Veritabanı bağlantı hatası.");
}

if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
if ($user_role === 'admin') { header('Location: anasayfa.php'); exit; }
$user_info = null;
$message_for_alert = '';
$alert_type = 'info';
if (isset($_GET['msg'])) { $message_for_alert = urldecode($_GET['msg']); $alert_type = (strpos($message_for_alert, 'Hata') !== false) ? 'error' : 'success'; } 
elseif (isset($_SESSION['alert_message'])) { $message_for_alert = $_SESSION['alert_message']; $alert_type = $_SESSION['alert_type'] ?? 'info'; unset($_SESSION['alert_message']); unset($_SESSION['alert_type']); }

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] === 'load_balance') {
    $amount = (float)($_POST['amount'] ?? 0);
    $result_message = '';
    $result_type = 'error';
    if ($amount <= 0) { $result_message = "Hata: Lütfen geçerli bir bakiye miktarı girin."; } 
    elseif ($amount > 10000) { $result_message = "Hata: Tek seferde 10.000 TL'den fazla yükleme yapılamaz."; } 
    else {
        try {
            $sql_update = "UPDATE User SET balance = balance + :amount WHERE id = :user_id";
            $stmt_update = $pdo->prepare($sql_update);
            if ($stmt_update) {
                $stmt_update->execute([':amount' => $amount, ':user_id' => $user_id]); 
                $result_message = "Başarılı: Hesabınıza " . number_format($amount, 2) . " TL yüklendi!";
                $result_type = 'success';
            } else {
                 $result_message = "Hata: Bakiye yükleme sorgusu hazırlanamadı.";
            }
        } catch (PDOException $e) {
            $result_message = "Hata: Bakiye yükleme işlemi başarısız oldu.";
        }
    }
    $_SESSION['alert_type'] = $result_type;
    $_SESSION['alert_message'] = $result_message;
    header("Location: hesabim.php");
    exit;
}

try {
    $sql = "SELECT U.full_name, U.email, U.role, U.balance, BC.name AS company_name FROM User U LEFT JOIN Bus_Company BC ON U.company_id = BC.id WHERE U.id = :user_id";
    $stmt = $pdo->prepare($sql);
    
    if ($stmt) {
        $stmt->execute([':user_id' => $user_id]);
        $user_info = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user_info) { session_destroy(); header('Location: login.php'); exit; }
        $tickets = get_user_tickets_history($pdo, $user_id);
    } else {
        throw new PDOException("Kullanıcı bilgisi sorgusu hazırlanamadı.");
    }
} catch (PDOException $e) { $critical_error = "Hesap bilgileri yüklenirken bir sorun oluştu."; }

$active_tickets = [];
$past_and_canceled_tickets = [];
$current_time = time();
if (isset($tickets) && is_array($tickets)) { 
    foreach ($tickets as $ticket) {
        $departure_timestamp = strtotime($ticket['departure_time']);
        if ($ticket['status'] === 'ACTIVE' && $departure_timestamp >= $current_time) {
            $active_tickets[] = $ticket;
        } else {
            $past_and_canceled_tickets[] = $ticket;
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
    <title>Hesabım - BiletGO</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="main.css">
</head>
<body class="page-hesabim">

    <div class="container my-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
             <h1 class="h2 text-primary mb-0">Hesabım</h1>
             <a href="anasayfa.php" class="btn btn-outline-primary"><i class="bi bi-house-door-fill me-1"></i>Ana Sayfa</a>
        </div>

        <?php if (isset($critical_error)): ?>
             <div class="alert alert-danger text-center shadow-sm"><?php echo $critical_error; ?></div>
        <?php elseif ($user_info): ?>
            <div class="row g-lg-4 g-md-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm mb-4 sticky-lg-top" style="top: 20px;">
                        <div class="card-header bg-primary text-white">
                            <h2 class="h5"><i class="bi bi-person-circle me-2"></i>Profil Bilgileri</h2>
                        </div>
                        <ul class="list-group list-group-flush p-2">
                            <li class="profile-list-item">
                                <i class="bi bi-person-vcard"></i>
                                <div>
                                    <p class="label">Ad Soyad</p>
                                    <p class="value mb-0"><?php echo htmlspecialchars($user_info['full_name']); ?></p>
                                </div>
                            </li>
                            <li class="profile-list-item">
                                <i class="bi bi-envelope-at"></i>
                                <div>
                                    <p class="label">E-Posta</p>
                                    <p class="value mb-0"><?php echo htmlspecialchars($user_info['email']); ?></p>
                                </div>
                            </li>
                            <?php if ($user_info['role'] === 'company' && !empty($user_info['company_name'])): ?>
                                <li class="profile-list-item">
                                    <i class="bi bi-building"></i>
                                    <div>
                                        <p class="label">Firma</p>
                                        <p class="value mb-0"><?php echo htmlspecialchars($user_info['company_name']); ?></p>
                                    </div>
                                </li>
                            <?php endif; ?>
                             <li class="profile-list-item">
                                <i class="bi bi-wallet2"></i>
                                <div>
                                    <p class="label">Bakiye</p>
                                    <p class="value balance mb-0"><?php echo htmlspecialchars(number_format($user_info['balance'], 2)); ?> TL</p>
                                </div>
                            </li>
                        </ul>
                         <div class="card-footer bg-light p-3">
                             <h3 class="h6 text-success mb-3"><i class="bi bi-currency-dollar me-2"></i>Bakiye Yükle</h3>
                            <form action="hesabim.php" method="POST">
                                <input type="hidden" name="action" value="load_balance">
                                <div class="input-group">
                                    <span class="input-group-text">₺</span>
                                    <input type="number" class="form-control" name="amount" min="1" max="10000" step="0.01" required placeholder="Tutar (Max: 10.000)">
                                    <button type="submit" class="btn btn-success"><i class="bi bi-plus-lg me-1"></i>Yükle</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white">
                             <h2 class="h5 text-success"><i class="bi bi-ticket-perforated-fill me-2"></i>Aktif Biletlerim</h2>
                        </div>
                        <div class="card-body p-0">
                            <?php if (empty($active_tickets)): ?>
                                <p class="text-center text-muted my-4">Aktif biletiniz bulunmamaktadır.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover table-sm align-middle mb-0">
                                        <thead><tr><th>Güzergah</th><th>Firma</th><th>Kalkış</th><th class="text-end">İşlemler</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($active_tickets as $ticket): ?>
                                            <tr>
                                                <td class="fw-medium ps-3"><?php echo htmlspecialchars($ticket['departure_city']); ?>&rarr;<?php echo htmlspecialchars($ticket['destination_city']); ?></td>
                                                <td><?php echo htmlspecialchars($ticket['company_name']); ?></td>
                                                <td><?php echo date('d.m.Y H:i', strtotime($ticket['departure_time'])); ?></td>
                                                <td class="text-end text-nowrap pe-3">
                                                    <a href="bilet_detay.php?id=<?php echo htmlspecialchars($ticket['ticket_id']); ?>" class="btn btn-sm btn-outline-info me-1" title="Detay Gör"><i class="bi bi-search"></i></a>
                                                    <a href="generate_pdf.php?ticket_id=<?php echo htmlspecialchars($ticket['ticket_id']); ?>" class="btn btn-sm btn-outline-primary me-1" target="_blank" title="PDF İndir"><i class="bi bi-file-earmark-pdf"></i></a>
                                                    <a href="bilet_iptal.php?id=<?php echo htmlspecialchars($ticket['ticket_id']); ?>" 
                                                       onclick="return confirm('Biletinizi iptal etmek istediğinizden emin misiniz? Ücret iade edilir.');"
                                                       class="btn btn-sm btn-outline-danger" title="İptal Et"><i class="bi bi-x-circle"></i></a>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white">
                            <h2 class="h5 text-secondary-emphasis"><i class="bi bi-clock-history me-2"></i>Geçmiş & İptal Edilen Biletler</h2>
                        </div>
                         <div class="card-body p-0">
                             <?php if (empty($past_and_canceled_tickets)): ?>
                                <p class="text-center text-muted my-4">Geçmiş veya iptal edilmiş biletiniz bulunmamaktadır.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover table-sm align-middle mb-0">
                                         <thead><tr><th>Güzergah</th><th>Firma</th><th>Kalkış</th><th>Durum</th><th class="text-end">İşlem</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($past_and_canceled_tickets as $ticket): 
                                                $departure_timestamp = strtotime($ticket['departure_time']);
                                                $is_past = $departure_timestamp < $current_time;
                                                
                                                if ($ticket['status'] === 'CANCELED') {
                                                    $display_status = 'İPTAL'; $badge_class = 'bg-danger';
                                                } elseif ($is_past) {
                                                    $display_status = 'GEÇMİŞ'; $badge_class = 'bg-secondary';
                                                } else {
                                                    $display_status = htmlspecialchars(strtoupper($ticket['status'])); $badge_class = 'bg-info';
                                                }
                                            ?>
                                            <tr>
                                                <td class="ps-3"><?php echo htmlspecialchars($ticket['departure_city']); ?>&rarr;<?php echo htmlspecialchars($ticket['destination_city']); ?></td>
                                                <td><?php echo htmlspecialchars($ticket['company_name']); ?></td>
                                                <td><?php echo date('d.m.Y H:i', strtotime($ticket['departure_time'])); ?></td>
                                                <td><span class="badge rounded-pill <?php echo $badge_class; ?> status-badge"><?php echo $display_status; ?></span></td>
                                                 <td class="text-end text-nowrap pe-3">
                                                    <a href="bilet_detay.php?id=<?php echo htmlspecialchars($ticket['ticket_id']); ?>" class="btn btn-sm btn-outline-info me-1" title="Detay Gör"><i class="bi bi-search"></i></a>
                                                    <a href="generate_pdf.php?ticket_id=<?php echo htmlspecialchars($ticket['ticket_id']); ?>" class="btn btn-sm btn-outline-primary" target="_blank" title="PDF İndir"><i class="bi bi-file-earmark-pdf"></i></a>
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

            <div class="text-center mt-5 border-top pt-4">
                 <?php if ($user_info['role'] === 'company'): ?>
                    <a href="sefer.php" class="btn btn-outline-info me-2"><i class="bi bi-bus-front-fill me-1"></i>Firma Paneli</a>
                <?php endif; ?>
                <a href="logout.php" class="btn btn-outline-danger"><i class="bi bi-box-arrow-right me-1"></i>Güvenli Çıkış Yap</a>
            </div>

        <?php else: ?>
            <div class="alert alert-danger text-center shadow-sm">Kullanıcı bilgileri yüklenemedi. Lütfen <a href="login.php" class="alert-link">tekrar giriş yapın</a>.</div>
        <?php endif; ?>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const alertMessage = <?php echo json_encode($message_for_alert); ?>; 
            const alertIcon = <?php echo json_encode($alert_type); ?>; 

            if (alertMessage && alertMessage.trim() !== '') {
                Swal.fire({
                    icon: alertIcon, 
                    title: alertIcon === 'success' ? 'İşlem Başarılı!' : 'Hata Oluştu!',
                    text: alertMessage.replace(/<[^>]*>?/gm, ''), 
                    confirmButtonText: 'Tamam',
                    customClass: {
                         confirmButton: 'btn btn-primary'
                    },
                    buttonsStyling: false
                });

                if (window.history.replaceState) {
                    const url = new URL(window.location);
                    url.searchParams.delete('msg');
                    window.history.replaceState({ path: url.href }, '', url.href);
                }
            }
        });
    </script>
</body>
</html>