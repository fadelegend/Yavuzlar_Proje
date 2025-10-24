<?php
session_start();

require "dbconnect.php"; 
require "functions.php"; 

if (!$pdo instanceof PDO) {
    die("Veritabanı bağlantı hatası.");
}

$message_from_url = ''; 
$error = false;

if (isset($_GET['msg'])) {
    $message_from_url = urldecode($_GET['msg']);
    $error = (strpos($message_from_url, 'Hata') !== false);
}

$iller = [
    "Adana", "Adıyaman", "Afyonkarahisar", "Ağrı", "Amasya", "Ankara", "Antalya", "Artvin", "Aydın", "Balıkesir", 
    "Bilecik", "Bingöl", "Bitlis", "Bolu", "Burdur", "Bursa", "Çanakkale", "Çankırı", "Çorum", "Denizli", 
    "Diyarbakır", "Edirne", "Elazığ", "Erzincan", "Erzurum", "Eskişehir", "Gaziantep", "Giresun", "Gümüşhane", 
    "Hakkari", "Hatay", "Isparta", "Mersin", "İstanbul", "İzmir", "Kars", "Kastamonu", "Kayseri", "Kırklareli", 
    "Kırşehir", "Kocaeli", "Konya", "Kütahya", "Malatya", "Manisa", "Kahramanmaraş", "Mardin", "Muğla", "Muş", 
    "Nevşehir", "Niğde", "Ordu", "Rize", "Sakarya", "Samsun", "Siirt", "Sinop", "Sivas", "Tekirdağ", "Tokat", 
    "Trabzon", "Tunceli", "Şanlıurfa", "Uşak", "Van", "Yozgat", "Zonguldak", "Aksaray", "Bayburt", "Karaman", 
    "Kırıkkale", "Batman", "Şırnak", "Bartın", "Ardahan", "Iğdır", "Yalova", "Karabük", "Kilis", "Osmaniye", "Düzce"
];
sort($iller);

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'company' || empty($_SESSION['company_id'])) {
    header("Location: login.php");
    exit; 
}

$current_user_role = $_SESSION['role'];
$current_user_company_id = $_SESSION['company_id'];
$internal_message = ''; 
$company_name = ''; 

try {
    $sql_company_name = "SELECT name FROM Bus_Company WHERE id = :company_id";
    $stmt_company_name = $pdo->prepare($sql_company_name);
    if ($stmt_company_name) {
        $stmt_company_name->execute([':company_id' => $current_user_company_id]);
        $company_result = $stmt_company_name->fetch(PDO::FETCH_ASSOC);
        if ($company_result) {
            $company_name = $company_result['name'];
        }
    }
} catch (PDOException $e) {
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST['action'] ?? '';
    $redirect_tab = ''; 

    if ($action === 'add_trip' || $action === 'update_trip') {
        if (empty($_POST['departure_city']) || empty($_POST['destination_city']) || empty($_POST['departure_time']) || empty($_POST['arrival_time']) || !isset($_POST['price']) || !isset($_POST['capacity'])) {
            $internal_message = "Hata: Lütfen tüm sefer alanlarını (şehirler, kalkış/varış zamanı, fiyat, kapasite) doldurun.";
        } else {
            $departure_ts = strtotime($_POST['departure_time']);
            $arrival_ts = strtotime($_POST['arrival_time']);

            if (!$departure_ts || !$arrival_ts || $arrival_ts <= $departure_ts) { 
                 $internal_message = "Hata: Geçersiz zaman formatı veya varış zamanı, kalkış zamanından önce veya aynı olamaz.";
            } else {
                $dep_city_clean = ucwords(mb_strtolower(trim($_POST['departure_city']), 'UTF-8'));
                $dest_city_clean = ucwords(mb_strtolower(trim($_POST['destination_city']), 'UTF-8'));
                if ($dep_city_clean === $dest_city_clean) {
                     $internal_message = "Hata: Kalkış ve varış yerleri aynı olamaz.";
                } else {
                    $trip_data = [
                        'departure_city'  => $dep_city_clean,
                        'destination_city' => $dest_city_clean,
                        'departure_time' => $_POST['departure_time'],
                        'arrival_time'   => $_POST['arrival_time'], 
                        'price' => (float)$_POST['price'], 
                        'capacity' => (int)$_POST['capacity']  
                    ];
                    $trip_id = ($action === 'update_trip') ? $_POST['trip_id'] : null;
                    $internal_message = manage_trip($pdo, $trip_data, $current_user_role, $current_user_company_id, $trip_id);
                }
            }
        }
        $redirect_tab = '&tab=trip-management'; 

    } elseif ($action === 'delete_trip') {
        $trip_id_to_delete = $_POST['trip_id'] ?? null;
        $internal_message = delete_trip($pdo, $trip_id_to_delete, $current_user_role, $current_user_company_id);
        $redirect_tab = '&tab=trip-management';
    
    } elseif ($action === 'create_company_coupon') { 
        $internal_message = create_company_coupon( $pdo, $current_user_company_id, $_POST['coupon_code'] ?? '', (int)($_POST['coupon_discount'] ?? 0), (int)($_POST['coupon_limit'] ?? 0), $_POST['coupon_expire'] ?? '');
        $redirect_tab = '&tab=coupon-management'; 
    } elseif ($action === 'update_coupon') { 
        $coupon_id = $_POST['coupon_id'] ?? null;
        $coupon_data = [
            'code' => $_POST['coupon_code'] ?? '',
            'discount_percent' => (int)($_POST['coupon_discount'] ?? 0),
            'usage_limit' => (int)($_POST['coupon_limit'] ?? 0),
            'expire_date' => $_POST['coupon_expire'] ?? ''
        ];
        $internal_message = update_company_coupon($pdo, $coupon_id, $current_user_company_id, $coupon_data);
        $redirect_tab = '&tab=coupon-management';
    } elseif ($action === 'delete_coupon') { 
        $coupon_id_to_delete = $_POST['coupon_id'] ?? null;
        $internal_message = delete_company_coupon($pdo, $coupon_id_to_delete, $current_user_company_id);
        $redirect_tab = '&tab=coupon-management';
    }
    
    header("Location: sefer.php?msg=" . urlencode($internal_message) . $redirect_tab);
    exit;
}

$trip_to_edit = null;
if (isset($_GET['edit_id'])) {
    $edit_id = $_GET['edit_id'];
    $sql_edit = "SELECT * FROM Trips WHERE id = :id AND company_id = :company_id";
    $stmt_edit = $pdo->prepare($sql_edit);
    if ($stmt_edit) {
        $stmt_edit->execute([':id' => $edit_id, ':company_id' => $current_user_company_id]);
        $trip_to_edit = $stmt_edit->fetch(PDO::FETCH_ASSOC);
    }
}

$coupon_to_edit = null; 
if (isset($_GET['edit_coupon_id'])) {
    $edit_coupon_id = $_GET['edit_coupon_id'];
    $sql_edit_coupon = "SELECT * FROM Coupons WHERE id = :id AND company_id = :company_id";
    $stmt_edit_coupon = $pdo->prepare($sql_edit_coupon);
    if ($stmt_edit_coupon) {
        $stmt_edit_coupon->execute([':id' => $edit_coupon_id, ':company_id' => $current_user_company_id]);
        $coupon_to_edit = $stmt_edit_coupon->fetch(PDO::FETCH_ASSOC);
    }
}

$trips = [];
$sql_list = "SELECT * FROM Trips WHERE company_id = :company_id ORDER BY departure_time DESC";
$stmt_list = $pdo->prepare($sql_list);
if ($stmt_list) {
    $stmt_list->execute([':company_id' => $current_user_company_id]);
    $trips = $stmt_list->fetchAll(PDO::FETCH_ASSOC);
}

$company_coupons = [];
$sql_coupons = "SELECT * FROM Coupons WHERE company_id = :company_id ORDER BY created_at DESC";
$stmt_coupons = $pdo->prepare($sql_coupons);
if ($stmt_coupons) {
    $stmt_coupons->execute([':company_id' => $current_user_company_id]);
    $company_coupons = $stmt_coupons->fetchAll(PDO::FETCH_ASSOC);
}

$pdo = null;
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Firma Yönetim Paneli</title>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="main.css">
</head>
<body class="page-sefer-panel">

    <div class="container">
        <div class="panel-header">
             <h1>Firma Yönetim Paneli</h1>
             <div>
                <span>
                    Hoş geldiniz, **<?php echo htmlspecialchars($_SESSION['full_name']); ?>** <?php if (!empty($company_name)): ?>
                        (<?php echo htmlspecialchars($company_name); ?> Yetkilisi) 
                    <?php endif; ?>
                </span> | 
                <a href="anasayfa.php">Ana Sayfa</a> | 
                <a href="logout.php">Çıkış Yap</a>
            </div>
        </div>

        <div class="tabs">
            <button class="active-tab" onclick="openTab(event, 'trip-management')">Sefer Yönetimi</button>
            <button onclick="openTab(event, 'coupon-management')">Kupon Yönetimi</button>
        </div>

        <div id="trip-management" class="tab-content" style="display: block;">
             <div class="panel-section">
                <div class="form-half">
                    <?php if ($trip_to_edit): ?>
                        <h2>Seferi Düzenle</h2>
                        <form action="sefer.php" method="POST">
                            <input type="hidden" name="action" value="update_trip">
                            <input type="hidden" name="trip_id" value="<?php echo htmlspecialchars($trip_to_edit['id']); ?>">
                            
                            <label for="dep_city_edit">Kalkış Yeri:</label>
                            <select id="dep_city_edit" name="departure_city" required>
                                <?php foreach ($iller as $il): ?>
                                    <option value="<?php echo $il; ?>" <?php echo ($trip_to_edit['departure_city'] === $il) ? 'selected' : ''; ?>><?php echo $il; ?></option>
                                <?php endforeach; ?>
                            </select>
                            
                            <label for="arr_city_edit">Varış Yeri:</label>
                            <select id="arr_city_edit" name="destination_city" required>
                                <?php foreach ($iller as $il): ?>
                                    <option value="<?php echo $il; ?>" <?php echo ($trip_to_edit['destination_city'] === $il) ? 'selected' : ''; ?>><?php echo $il; ?></option>
                                <?php endforeach; ?>
                            </select>
                            
                            <label for="dep_time_edit">Kalkış Zamanı:</label>
                            <input type="datetime-local" id="dep_time_edit" name="departure_time" value="<?php echo date('Y-m-d\TH:i', strtotime($trip_to_edit['departure_time'])); ?>" required>
                            
                            <label for="arr_time_edit">Tahmini Varış Zamanı:</label>
                            <input type="datetime-local" id="arr_time_edit" name="arrival_time" value="<?php echo !empty($trip_to_edit['arrival_time']) ? date('Y-m-d\TH:i', strtotime($trip_to_edit['arrival_time'])) : ''; ?>" required>
                            
                            <label for="price_edit">Fiyat (TL):</label>
                            <input type="number" id="price_edit" name="price" step="0.01" value="<?php echo htmlspecialchars($trip_to_edit['price']); ?>" required>
                            
                            <label for="capacity_edit">Kapasite:</label>
                            <input type="number" id="capacity_edit" name="capacity" value="<?php echo htmlspecialchars($trip_to_edit['capacity']); ?>" required>
                            
                            <button type="submit">Değişiklikleri Kaydet</button>
                            <a href="sefer.php?tab=trip-management" class="cancel-link">İptal</a>
                        </form>
                    <?php else: ?>
                        <h2>Yeni Sefer Ekle</h2>
                        <form action="sefer.php" method="POST">
                            <input type="hidden" name="action" value="add_trip">
                            
                            <label for="dep_city_add">Kalkış Yeri</label>
                            <select id="dep_city_add" name="departure_city" required>
                                <option value="" disabled selected>Kalkış Şehri Seçiniz</option>
                                <?php foreach ($iller as $il): ?><option value="<?php echo $il; ?>"><?php echo $il; ?></option><?php endforeach; ?>
                            </select>
                            
                            <label for="arr_city_add">Varış Yeri</label>
                            <select id="arr_city_add" name="destination_city" required>
                                <option value="" disabled selected>Varış Şehri Seçiniz</option>
                                <?php foreach ($iller as $il): ?><option value="<?php echo $il; ?>"><?php echo $il; ?></option><?php endforeach; ?>
                            </select>
                            
                            <label for="dep_time_add">Kalkış Zamanı:</label>
                            <input type="datetime-local" id="dep_time_add" name="departure_time" required>
                            
                            <label for="arr_time_add">Tahmini Varış Zamanı:</label>
                            <input type="datetime-local" id="arr_time_add" name="arrival_time" required>
                            
                            <label for="price_add">Fiyat (TL):</label>
                            <input type="number" id="price_add" name="price" step="0.01" required>
                            
                            <label for="capacity_add">Kapasite</label>
                            <input type="number" id="capacity_add" name="capacity" required>
                            
                            <button type="submit">Yeni Sefer Ekle</button>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="table-half">
                    <h2>Mevcut Seferler</h2>
                    <?php if (empty($trips)): ?>
                        <p>Henüz firmanıza ait bir sefer bulunmamaktadır.</p>
                    <?php else: ?>
                        <table>
                            <thead><tr><th>Kalkış</th><th>Varış</th><th>Kalkış Zamanı</th><th>Varış Zamanı</th><th>Fiyat</th><th>Kapasite</th><th>İşlemler</th></tr></thead>
                            <tbody>
                                <?php foreach ($trips as $trip): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($trip['departure_city']); ?></td>
                                    <td><?php echo htmlspecialchars($trip['destination_city']); ?></td>
                                    <td><?php echo date('d.m H:i', strtotime($trip['departure_time'])); ?></td> 
                                    <td><?php echo date('d.m H:i', strtotime($trip['arrival_time'])); ?></td> 
                                    <td><?php echo htmlspecialchars(number_format($trip['price'], 2)); ?></td>
                                    <td><?php echo htmlspecialchars($trip['capacity']); ?></td>
                                    <td>
                                        <a href="sefer.php?edit_id=<?php echo htmlspecialchars($trip['id']); ?>&tab=trip-management" class="edit-link">Düzenle</a>
                                        <form action="sefer.php" method="POST" class="actions-form" onsubmit="return confirm('Bu seferi silmek istediğinizden emin misiniz?');">
                                            <input type="hidden" name="action" value="delete_trip">
                                            <input type="hidden" name="trip_id" value="<?php echo htmlspecialchars($trip['id']); ?>">
                                            <button type="submit" class="delete">Sil</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div id="coupon-management" class="tab-content">
             <div class="panel-section">
                <div class="form-half">
                    <?php if ($coupon_to_edit): ?>
                        <h2>Kuponu Düzenle</h2>
                        <form action="sefer.php" method="POST">
                           <input type="hidden" name="action" value="update_coupon">
                           <input type="hidden" name="coupon_id" value="<?php echo htmlspecialchars($coupon_to_edit['id']); ?>">
                           <label for="coupon_code_edit">Kupon Kodu:</label>
                           <input type="text" id="coupon_code_edit" name="coupon_code" value="<?php echo htmlspecialchars($coupon_to_edit['code']); ?>" required>
                           <label for="coupon_discount_edit">İndirim Oranı (%):</label>
                           <input type="number" id="coupon_discount_edit" name="coupon_discount" step="1" min="1" max="100" value="<?php echo htmlspecialchars($coupon_to_edit['discount'] * 100); ?>" required>
                           <label for="coupon_limit_edit">Kullanım Limiti:</label>
                           <input type="number" id="coupon_limit_edit" name="coupon_limit" min="1" value="<?php echo htmlspecialchars($coupon_to_edit['usage_limit']); ?>" required>
                           <label for="coupon_expire_edit">Son Kullanma Tarihi:</label>
                           <input type="date" id="coupon_expire_edit" name="coupon_expire" value="<?php echo date('Y-m-d', strtotime($coupon_to_edit['expire_date'])); ?>" required>
                           <button type="submit">Kuponu Güncelle</button>
                           <a href="sefer.php?tab=coupon-management" class="cancel-link">İptal</a>
                        </form>
                    <?php else: ?>
                        <h2>Yeni Firma Kuponu Oluştur</h2>
                        <form action="sefer.php" method="POST">
                           <input type="hidden" name="action" value="create_company_coupon">
                           <label for="coupon_code_add">Kupon Kodu:</label>
                           <input type="text" id="coupon_code_add" name="coupon_code" required>
                           <label for="coupon_discount_add">İndirim Oranı (%):</label>
                           <input type="number" id="coupon_discount_add" name="coupon_discount" step="1" min="1" max="100" required>
                           <label for="coupon_limit_add">Kullanım Limiti:</label>
                           <input type="number" id="coupon_limit_add" name="coupon_limit" min="1" required>
                           <label for="coupon_expire_add">Son Kullanma Tarihi:</label>
                           <input type="date" id="coupon_expire_add" name="coupon_expire" required>
                           <button type="submit">Firma Kuponu Oluştur</button>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="table-half">
                    <h2>Firmanıza Ait Kuponlar</h2>
                    <?php if (empty($company_coupons)): ?>
                        <p>Henüz firmanıza özel bir kupon oluşturulmamış.</p>
                    <?php else: ?>
                        <table>
                            <thead><tr><th>Kod</th><th>Oran</th><th>Limit</th><th>Son Kullanma</th><th>İşlemler</th></tr></thead>
                            <tbody>
                                <?php foreach ($company_coupons as $coup): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($coup['code']); ?></td>
                                        <td><?php echo number_format(htmlspecialchars($coup['discount']) * 100, 0); ?>%</td>
                                        <td><?php echo htmlspecialchars($coup['usage_limit']); ?></td>
                                        <td><?php echo date('d.m.Y', strtotime($coup['expire_date'])); ?></td>
                                        <td>
                                            <a href="sefer.php?edit_coupon_id=<?php echo htmlspecialchars($coup['id']); ?>&tab=coupon-management" class="edit-link">Düzenle</a>
                                            <form action="sefer.php" method="POST" class="actions-form" onsubmit="return confirm('Bu kuponu silmek istediğinizden emin misiniz?');">
                                                <input type="hidden" name="action" value="delete_coupon">
                                                <input type="hidden" name="coupon_id" value="<?php echo htmlspecialchars($coup['id']); ?>">
                                                <button type="submit" class="delete">Sil</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const message = "<?php echo addslashes($message_from_url); ?>";
            if (message.trim() !== '') {
                 const isError = message.includes('Hata:');
                 const isSuccess = message.includes('Başarılı:') || message.includes('başarıyla');
                 let iconType = isSuccess ? 'success' : (isError ? 'error' : 'info');
                 let titleText = isSuccess ? 'İşlem Başarılı' : (isError ? 'Hata Oluştu!' : 'Bilgilendirme');
                 Swal.fire({ icon: iconType, title: titleText, text: message.replace(/<[^>]*>?/gm, ''), confirmButtonText: 'Tamam'});
            }

            const tabs = ['trip-management', 'coupon-management'];
            const urlParams = new URLSearchParams(window.location.search);
            let activeTab = urlParams.get('tab') || 'trip-management'; 
            if (urlParams.has('edit_coupon_id')) { activeTab = 'coupon-management'; }
            if (urlParams.has('edit_id')) { activeTab = 'trip-management'; }

            function openTab(evt, tabName) {
                 let i, tabcontent, tablinks;
                 tabcontent = document.getElementsByClassName("tab-content");
                 for (i = 0; i < tabcontent.length; i++) { tabcontent[i].style.display = "none"; }
                 tablinks = document.querySelectorAll(".tabs button");
                 tablinks.forEach(btn => btn.classList.remove("active-tab"));
                 
                 let targetTab = document.getElementById(tabName);
                 if (targetTab) targetTab.style.display = "block";
                 
                 let targetButton = evt ? evt.currentTarget : document.querySelector(`.tabs button[onclick*="'${tabName}'"]`);
                 if(targetButton) targetButton.classList.add("active-tab");
            }

            document.querySelectorAll('.tabs button').forEach(button => {
                 button.addEventListener('click', function(event) {
                     const tabId = this.getAttribute('onclick').match(/'([^']+)'/)[1];
                     openTab(event, tabId);
                     
                     const url = new URL(window.location);
                     url.searchParams.set('tab', tabId);
                     if (tabId !== 'coupon-management' && url.searchParams.has('edit_coupon_id')) url.searchParams.delete('edit_coupon_id');
                     if (tabId !== 'trip-management' && url.searchParams.has('edit_id')) url.searchParams.delete('edit_id');
                     window.history.pushState({}, '', url); 
                 });
            });

            openTab(null, activeTab);
        });
    </script>
</body>
</html>