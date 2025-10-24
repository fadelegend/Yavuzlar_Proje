<?php
session_start();

require 'dbconnect.php'; 
require 'functions.php'; 

if (!$pdo instanceof PDO) {
    die("Veritabanı bağlantı hatası.");
}

$trip_id = $_GET['id'] ?? null;
if (empty($trip_id)) { header('Location: anasayfa.php'); exit; }

$trip_details = null;
$booked_seats = [];
$message_for_alert = ''; 
$alert_type = 'info';    
$login_required_alert = false; 
$is_trip_valid = true;
$initial_message = ''; 

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['action'] ?? '') === 'buy_ticket') {
    $user_id = $_SESSION['user_id'] ?? null;
    $user_role = $_SESSION['role'] ?? 'guest';
    $seat_number = (int)($_POST['seat_number'] ?? 0);
    $coupon_code = trim($_POST['applied_coupon'] ?? '');

    if (!isset($_SESSION['user_id']) || $user_role !== 'user') {
        header('Location: sefer-detay.php?id=' . urlencode($trip_id) . '&login_required=1'); 
        exit;
    } elseif ($seat_number <= 0) {
        $_SESSION['alert_type'] = 'error';
        $_SESSION['alert_message'] = 'Lütfen geçerli bir koltuk seçin.';
        header('Location: sefer-detay.php?id=' . urlencode($trip_id)); 
        exit;
    } else {
        $result = buy_ticket( $pdo, $user_id, $trip_id, $seat_number, 0, $user_role, $coupon_code );
        $_SESSION['alert_type'] = $result['success'] ? 'success' : 'error';
        $_SESSION['alert_message'] = $result['message'];
        header('Location: hesabim.php');
        exit;
    }
}

try {
    $sql_trip = "SELECT T.*, BC.name AS company_name FROM Trips T JOIN Bus_Company BC ON T.company_id = BC.id WHERE T.id = :trip_id AND T.departure_time >= date('now')";
    $stmt = $pdo->prepare($sql_trip);
    
    if ($stmt) {
        $stmt->execute([':trip_id' => $trip_id]);
        $trip_details = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$trip_details) {
            $is_trip_valid = false;
            $initial_message = "Hata: Sefer bulunamadı, geçersiz veya geçmiş tarihli.";
        } else {
            $price = (float)$trip_details['price'];
            $capacity = (int)$trip_details['capacity'];
            $price_formatted = number_format($price, 2) . ' TL';
            $booked_seats = get_booked_seats($pdo, $trip_id); 
        }
    } else {
        $is_trip_valid = false;
        $initial_message = "Veritabanı sorgusu hazırlanamadı.";
    }
} catch (PDOException $e) {
    $is_trip_valid = false;
    $initial_message = "Veritabanı hatası.";
}

if (isset($_SESSION['alert_message'])) {
    $message_for_alert = $_SESSION['alert_message'];
    $alert_type = $_SESSION['alert_type'] ?? 'info';
    unset($_SESSION['alert_message']); 
    unset($_SESSION['alert_type']);   
} elseif (!empty($initial_message)) {
    $message_for_alert = $initial_message; 
    $alert_type = 'error';
}

if (isset($_GET['login_required']) && $_GET['login_required'] == '1') {
    $login_required_alert = true;
}

$pdo = null; 
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($trip_details['departure_city'] ?? 'Sefer'); ?> Detayı</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="main.css">
</head>
<body class="page-sefer-detay">

    <div class="container my-5">
        <div class="row justify-content-center">
            <div class="col-lg-10 col-xl-9">
                
                <?php if (!$is_trip_valid): ?>
                    <div class="alert alert-danger text-center shadow-sm" role="alert">
                        <i class="bi bi-exclamation-triangle-fill fs-3 me-2"></i>
                        <h4 class="alert-heading d-inline-block"><?php echo htmlspecialchars($initial_message ?: "Sefer bilgileri yüklenemedi."); ?></h4>
                        <div class="mt-3"><a href="anasayfa.php" class="btn btn-primary">Ana Sayfaya Dön</a></div>
                    </div>
                <?php else: ?>
                    <div class="row g-4">
                        <div class="col-lg-5">
                            <div class="card shadow-sm sticky-lg-top" style="top: 20px;">
                                <div class="card-header bg-primary text-white text-center">
                                    <h1 class="h4 mb-0 py-1">Sefer Bilgileri</h1>
                                </div>
                                <div class="card-body p-0">
                                    <ul class="list-group list-group-flush p-3">
                                        <li class="list-group-item d-flex align-items-center border-0 px-1"><i class="bi bi-building me-3"></i><div><small class="text-muted">Firma</small><p class="mb-0 fw-bold"><?php echo htmlspecialchars($trip_details['company_name']); ?></p></div></li>
                                        <li class="list-group-item d-flex align-items-center border-0 px-1 mt-2"><i class="bi bi-geo-alt-fill me-3"></i><div><small class="text-muted">Güzergah</small><p class="mb-0 fw-bold"><?php echo htmlspecialchars($trip_details['departure_city']); ?> &rarr; <?php echo htmlspecialchars($trip_details['destination_city']); ?></p></div></li>
                                        <li class="list-group-item d-flex align-items-center border-0 px-1 mt-2"><i class="bi bi-calendar-event me-3"></i><div><small class="text-muted">Kalkış</small><p class="mb-0 fw-bold"><?php echo date('d.m.Y H:i', strtotime($trip_details['departure_time'])); ?></p></div></li>
                                        <li class="list-group-item d-flex align-items-center border-0 px-1 mt-2"><i class="bi bi-calendar-check me-3"></i><div><small class="text-muted">Tahmini Varış</small><p class="mb-0 fw-bold"><?php echo date('d.m.Y H:i', strtotime($trip_details['arrival_time'])); ?></p></div></li>
                                        <li class="list-group-item d-flex align-items-center border-0 px-1 mt-2"><i class="bi bi-tag-fill me-3"></i><div><small class="text-muted">Standart Fiyat</small><p class="mb-0 fw-bold" id="basePriceSpan"><?php echo $price_formatted; ?></p></div></li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-7">
                            <div class="card shadow-sm mb-4">
                                <div class="card-header bg-light text-center">
                                    <h2 class="h5 mb-0 py-1 text-primary-emphasis">Koltuk Seçimi (<?php echo count($booked_seats); ?>/<?php echo $capacity; ?> Dolu)</h2>
                                </div>
                                <div class="card-body">
                                    <?php if ($capacity > 0): ?>
                                        <div class="bus-container">
                                            <div class="bus-front"><i class="bi bi-person-workspace driver-cab" title="Şoför"></i><span class="entry">KAPI</span></div>
                                            <div class="seat-grid">
                                                <?php for ($i = 1; $i <= $capacity; $i++): $is_booked = in_array($i, $booked_seats); $class = $is_booked ? 'booked' : 'available'; ?>
                                                    <div class="seat <?php echo $class; ?>" data-seat-number="<?php echo $i; ?>" onclick="<?php echo !$is_booked ? "selectSeat($i)" : ""; ?>" title="Koltuk No: <?php echo $i; ?><?php echo $is_booked ? ' (Dolu)' : ''; ?>"><?php echo $i; ?></div>
                                                    <?php if ($i % 4 == 2 && $i < $capacity): ?><div class="aisle"></div><?php endif; ?>
                                                <?php endfor; ?>
                                            </div>
                                        </div>
                                        <div class="legend">
                                            <div><span style="background-color: #fff; border: 1px solid #ced4da;"></span> Boş</div>
                                            <div><span style="background-color: #dc3545;"></span> Dolu</div>
                                            <div><span style="background-color: #0d6efd;"></span> Seçili</div>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-center text-muted">Bu sefer için koltuk planı bulunmamaktadır.</p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="card shadow-sm">
                                <div class="card-header bg-light text-center">
                                    <h2 class="h5 mb-0 py-1 text-primary-emphasis">Ödeme Bilgileri</h2>
                                </div>
                                <div class="card-body">
                                    <form action="sefer-detay.php?id=<?php echo htmlspecialchars($trip_id); ?>" method="POST" id="buyTicketForm">
                                        <input type="hidden" name="action" value="buy_ticket">
                                        <input type="hidden" name="trip_id" value="<?php echo htmlspecialchars($trip_id); ?>">
                                        <input type="hidden" name="seat_number" id="seat_number_input">
                                        <input type="hidden" name="applied_coupon" id="applied_coupon_input" value="">
                                
                                        <div class="mb-3">
                                            <label for="seat_number_display" class="form-label fw-medium">Seçilen Koltuk</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-person-badge-fill"></i></span>
                                                <input type="text" class="form-control" id="seat_number_display" placeholder="Lütfen otobüsten koltuk seçin" readonly required>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label for="coupon_code" class="form-label fw-medium">Kupon Kodu (Varsa)</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-ticket-detailed-fill"></i></span>
                                                <input type="text" class="form-control" id="coupon_code" name="coupon_code_display" placeholder="İndirim kodunu girin">
                                                <button class="btn btn-outline-primary" type="button" id="applyCouponButton">Uygula</button>
                                            </div>
                                            <div id="couponMessage" class="form-text mt-1"></div>
                                        </div>
                                        
                                        <div class="text-center my-4">
                                            <span class="fs-6 fw-medium text-muted d-block mb-1">Ödenecek Toplam Tutar</span>
                                            <span id="final_price_display"><?php echo $price_formatted; ?></span>
                                        </div>

                                        <button type="submit" id="buyButton" class="btn btn-success w-100 btn-lg fw-bold" disabled>
                                            <i class="bi bi-check-circle-fill me-2"></i>Güvenle Satın Al
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                
                <div class="text-center mt-4"><a href="anasayfa.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left-circle me-2"></i>Geri Dön</a></div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const basePrice = <?php echo $price ?? 0; ?>;
        const basePriceFormatted = '<?php echo $price_formatted ?? '0,00 TL'; ?>';
        const tripId = '<?php echo $trip_id ?? ''; ?>'; 
        const loginRequired = <?php echo json_encode($login_required_alert); ?>; 
        const messageForAlert = <?php echo json_encode($message_for_alert); ?>;
        const alertIconType = <?php echo json_encode($alert_type); ?>;

        const seatInput = document.getElementById('seat_number_input');
        const seatDisplay = document.getElementById('seat_number_display');
        const buyButton = document.getElementById('buyButton');
        const finalPriceDisplay = document.getElementById('final_price_display');
        const couponCodeInput = document.getElementById('coupon_code');
        const applyCouponButton = document.getElementById('applyCouponButton');
        const appliedCouponInput = document.getElementById('applied_coupon_input');
        const couponMessage = document.getElementById('couponMessage');
        const seats = document.querySelectorAll('.seat.available'); 

        function formatPrice(price) { return price.toFixed(2).replace('.', ',') + ' TL'; }

        function applyCoupon(code, showFeedback = true) { 
            if (!code) {
                 couponMessage.textContent = ''; appliedCouponInput.value = '';
                 finalPriceDisplay.textContent = formatPrice(basePrice); return;
            }
            applyCouponButton.disabled = true; couponMessage.textContent = 'Kontrol ediliyor...'; couponMessage.style.color = 'gray';
            fetch('apply_coupon.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: `coupon_code=${encodeURIComponent(code)}&base_price=${basePrice}&trip_id=${encodeURIComponent(tripId)}` })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    finalPriceDisplay.textContent = formatPrice(data.final_price);
                    if (showFeedback || !data.discount_applied) { 
                         couponMessage.textContent = data.message;
                         couponMessage.style.color = data.discount_applied ? 'green' : 'red';
                    } else { couponMessage.textContent = ''; }
                    appliedCouponInput.value = data.discount_applied ? code.toUpperCase() : ''; 
                } else {
                    couponMessage.textContent = data.message || 'Kupon kontrolü başarısız.'; couponMessage.style.color = 'red';
                    finalPriceDisplay.textContent = formatPrice(basePrice); appliedCouponInput.value = '';
                }
            })
            .catch(error => {
                console.error('AJAX Hatası:', error);
                couponMessage.textContent = 'Kupon kontrolü sırasında sunucu hatası.'; couponMessage.style.color = 'red';
                finalPriceDisplay.textContent = formatPrice(basePrice); appliedCouponInput.value = '';
            })
            .finally(() => { applyCouponButton.disabled = false; });
        }
        
        function selectSeat(seatNumber) {
            seats.forEach(seat => seat.classList.remove('selected')); 
            
            if (seatInput.value == seatNumber) { 
                seatInput.value = ''; seatDisplay.value = ''; buyButton.disabled = true;
                finalPriceDisplay.textContent = basePriceFormatted; 
                appliedCouponInput.value = ''; couponCodeInput.value = ''; couponMessage.textContent = '';
            } else { 
                const selectedSeatElement = document.querySelector(`.seat[data-seat-number="${seatNumber}"]`);
                if(selectedSeatElement && selectedSeatElement.classList.contains('available')) { 
                     selectedSeatElement.classList.add('selected');
                     seatInput.value = seatNumber; seatDisplay.value = `Koltuk No: ${seatNumber}`; buyButton.disabled = false;
                     const currentCoupon = couponCodeInput.value.trim();
                     applyCoupon(currentCoupon, false); 
                     if (!currentCoupon) { finalPriceDisplay.textContent = basePriceFormatted; }
                } else { 
                     seatInput.value = ''; seatDisplay.value = ''; buyButton.disabled = true;
                     finalPriceDisplay.textContent = basePriceFormatted;
                     appliedCouponInput.value = ''; couponCodeInput.value = ''; couponMessage.textContent = '';
                }
            }
        }
        
        applyCouponButton.addEventListener('click', () => {
            const code = couponCodeInput.value.trim();
             if (seatInput.value === '') { Swal.fire({ icon: 'warning', title: 'Uyarı', text: 'Lütfen önce bir koltuk seçin.' }); } 
             else if (code === '') { Swal.fire({ icon: 'info', title: 'Bilgi', text: 'Kupon kodu boş bırakıldı.' }); applyCoupon(''); } 
             else { applyCoupon(code, true); }
        });
        document.getElementById('buyTicketForm').addEventListener('submit', function(event) {
            if (!seatInput.value) { event.preventDefault(); Swal.fire({ icon: 'error', title: 'Hata', text: 'Lütfen bir koltuk seçin.' }); }
        });

        document.addEventListener('DOMContentLoaded', function() {
            if (loginRequired) {
                Swal.fire({
                    icon: 'warning', title: 'Giriş Gerekli',
                    text: 'Bilet almak için lütfen giriş yapınız. 5 saniye içinde giriş sayfasına yönlendirileceksiniz.',
                    timer: 5000, showConfirmButton: true, confirmButtonText: 'Şimdi Giriş Yap',
                    cancelButtonText: 'İptal', showCancelButton: true, timerProgressBar: true, allowOutsideClick: false,
                    customClass: { confirmButton: 'btn btn-primary me-2', cancelButton: 'btn btn-secondary' }, buttonsStyling: false
                }).then((result) => {
                    if (result.dismiss === Swal.DismissReason.timer || result.isConfirmed) {
                        window.location.href = 'login.php'; 
                    }
                    if (window.history.replaceState) {
                        const url = new URL(window.location); url.searchParams.delete('login_required');
                        window.history.replaceState({ path: url.href }, '', url.href);
                    }
                });
            } 
            else if (messageForAlert && messageForAlert.trim() !== '') {
                Swal.fire({
                    icon: alertIconType === 'error' ? 'error' : 'info', 
                    title: alertIconType === 'error' ? 'Hata!' : 'Bilgilendirme',
                    text: messageForAlert.replace(/<[^>]*>?/gm, ''), 
                    confirmButtonText: 'Tamam',
                    customClass: { confirmButton: 'btn btn-primary' }, buttonsStyling: false
                });
                if (window.history.replaceState) {
                    const url = new URL(window.location);
                    if (url.searchParams.has('msg')) {
                        url.searchParams.delete('msg');
                        window.history.replaceState({ path: url.href }, '', url.href);
                    }
                }
            }
        });
    </script>
</body>
</html>