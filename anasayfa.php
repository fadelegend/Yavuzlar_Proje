<?php
session_start();

require 'dbconnect.php';
require 'functions.php';

if (!$pdo instanceof PDO) {
    die("Veritabanı bağlantı hatası. Sistem yöneticinize başvurun.");
}

$sql = "
    SELECT 
        T.id, 
        T.departure_city,
        T.destination_city,
        T.departure_time, 
        T.arrival_time,
        T.price,
        BC.name AS company_name
    FROM 
        Trips T
    JOIN 
        Bus_Company BC ON T.company_id = BC.id
    WHERE 
        T.departure_time >= datetime('now', 'localtime') 
";

$conditions = [];
$params = [];

if (!empty($_GET['departure'])) {
    $conditions[] = "LOWER(T.departure_city) = :departure";
    $params[':departure'] = strtolower($_GET['departure']);
}
if (!empty($_GET['arrival'])) {
    $conditions[] = "LOWER(T.destination_city) = :arrival";
    $params[':arrival'] = strtolower($_GET['arrival']);
}
if (!empty($_GET['date'])) {
    $conditions[] = "DATE(T.departure_time) = :date";
    $params[':date'] = $_GET['date'];
}

if (!empty($conditions)) {
    $sql .= " AND " . implode(" AND ", $conditions);
}

$sql .= " ORDER BY T.departure_time ASC";

$stmt = $pdo->prepare($sql);
$trips = [];

if ($stmt) {
    $stmt->execute($params);
    $trips = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $trips = [];
}

$pdo = null;
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BiletGO - Güvenli Otobüs Bileti</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
    <link rel="stylesheet" href="main.css">
</head>
<body class="page-anasayfa">

    <nav class="navbar navbar-expand-lg navbar-light bg-white sticky-top">
        <div class="container">
            <a class="navbar-brand fw-bold text-primary" href="anasayfa.php">BiletGO</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-center">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <li class="nav-item me-3">
                            <span class="navbar-text">Merhaba, <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                        </li>
                        
                        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                            <li class="nav-item">
                                <a href="admin_panel.php" class="btn btn-outline-danger btn-sm me-2"><i class="bi bi-shield-lock me-1"></i>Admin Paneli</a>
                            </li>
                        <?php elseif (isset($_SESSION['role']) && $_SESSION['role'] === 'company'): ?>
                            <li class="nav-item">
                                <a href="sefer.php" class="btn btn-outline-info btn-sm me-2"><i class="bi bi-bus-front me-1"></i>Sefer Yönetimi</a>
                            </li>
                        <?php endif; ?>

                        <li class="nav-item">
                            <a class="nav-link" href="hesabim.php"><i class="bi bi-person-circle me-1"></i>Hesabım</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="logout.php"><i class="bi bi-box-arrow-right me-1"></i>Çıkış Yap</a>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link" href="login.php"><i class="bi bi-box-arrow-in-right me-1"></i>Giriş Yap</a>
                        </li>
                        <li class="nav-item">
                            <a class="btn btn-primary btn-sm" href="register.php"><i class="bi bi-person-plus-fill me-1"></i>Kayıt Ol</a> 
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container">
        <section class="search-section">
            <form class="search-card" method="GET" action="anasayfa.php">
                <h1 class="mb-4 fw-light h2 text-center">Güvenli ve Konforlu Seyahat Arayın</h1>
                <div class="row g-3 align-items-end">
                    
                    <div class="col-lg-4 col-md-12">
                        <label for="departure" class="form-label">Nereden?</label>
                        <select class="form-select form-select-lg searchable-select" id="departure" name="departure" data-placeholder="Kalkış ilini seçin...">
                            <option value=""></option>
                        </select>
                    </div>

                    <div class="col-lg-1 col-md-12 d-flex align-items-end justify-content-center pb-md-0 pb-2" style="min-height: 80px;">
                        <button type="button" id="swap-button" class="btn btn-swap" data-bs-toggle="tooltip" title="Değiştir">
                            <i class="bi bi-arrow-left-right"></i>
                        </button>
                    </div>

                    <div class="col-lg-4 col-md-12">
                        <label for="arrival" class="form-label">Nereye?</label>
                        <select class="form-select form-select-lg searchable-select" id="arrival" name="arrival" data-placeholder="Varış ilini seçin...">
                            <option value=""></option>
                        </select>
                    </div>

                    <div class="col-lg-3 col-md-12">
                        <label for="date" class="form-label">Tarih</label>
                        <input type="date" class="form-control form-control-lg" id="date" name="date" 
                               value="<?php echo htmlspecialchars($_GET['date'] ?? date('Y-m-d')); ?>">
                    </div>

                    <div class="col-lg-12 mt-4">
                        <button type="submit" class="btn btn-primary btn-lg w-100 py-3 fw-bold">Sefer Bul</button>
                    </div>

                </div>
            </form>
        </section>

        <section class="results-container mt-5 mb-5">
            <h2 class="mb-4 h4">
                <?php if (!empty($_GET['departure'])): ?>
                    <?php echo htmlspecialchars($_GET['departure']); ?> &rarr; <?php echo htmlspecialchars($_GET['arrival']); ?>
                    <span class="text-muted fw-light fs-5 ms-2">(<?php echo count($trips); ?> sefer bulundu)</span>
                <?php else: ?>
                    Tüm Uygun Seferler
                <?php endif; ?>
            </h2>
            
            <?php if (empty($trips)): ?>
                <div class="alert alert-warning text-center shadow-sm p-4" role="alert">
                    <i class="bi bi-exclamation-triangle-fill fs-3 me-2"></i>
                    <h4 class="alert-heading d-inline-block">Sefer Bulunamadı!</h4>
                    <p class="mb-0 mt-2">Aradığınız kriterlere uygun sefer bulunamadı. Lütfen filtrelerinizi değiştirip tekrar deneyin.</p>
                </div>
            <?php else: ?>
                <?php foreach ($trips as $trip): ?>
                    <div class="card shadow-sm mb-3 trip-card-new">
                        <div class="row g-0">
                            <div class="col-md-8">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap">
                                        <span class="company-name mb-2 mb-md-0">
                                            <i class="bi bi-bus-front-fill me-2"></i>
                                            <?php echo htmlspecialchars($trip['company_name']); ?>
                                        </span>
                                        <span class="text-muted small">
                                            <i class="bi bi-calendar-check me-1"></i>
                                            <?php echo date('d.m.Y', strtotime($trip['departure_time'])); ?>
                                        </span>
                                    </div>
                                    <div class="d-flex align-items-center details-main-row">
                                        <div class="time-block text-start">
                                            <div class="time-info"><?php echo date('H:i', strtotime($trip['departure_time'])); ?></div>
                                            <div class="city-info"><?php echo htmlspecialchars($trip['departure_city']); ?></div>
                                        </div>
                                        <i class="bi bi-arrow-right-short arrow-icon"></i>
                                        <div class="time-block text-start">
                                            <div class="time-info"><?php echo date('H:i', strtotime($trip['arrival_time'])); ?></div>
                                            <div class="city-info"><?php echo htmlspecialchars($trip['destination_city']); ?></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-4 price-section d-flex flex-column justify-content-center">
                                <div class="price"><?php echo htmlspecialchars(number_format($trip['price'], 2)); ?> TL</div>
                                <a href="sefer-detay.php?id=<?php echo htmlspecialchars($trip['id']); ?>" class="btn btn-primary w-100 fw-bold">Koltuk Seç</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        $(document).ready(function() {
            
            const iller = [
                "Adana", "Adıyaman", "Afyonkarahisar", "Ağrı", "Amasya", "Ankara", "Antalya", "Artvin", "Aydın", "Balıkesir", 
                "Bilecik", "Bingöl", "Bitlis", "Bolu", "Burdur", "Bursa", "Çanakkale", "Çankırı", "Çorum", "Denizli", 
                "Diyarbakır", "Edirne", "Elazığ", "Erzincan", "Erzurum", "Eskişehir", "Gaziantep", "Giresun", "Gümüşhane", 
                "Hakkari", "Hatay", "Isparta", "Mersin", "İstanbul", "İzmir", "Kars", "Kastamonu", "Kayseri", "Kırklareli", 
                "Kırşehir", "Kocaeli", "Konya", "Kütahya", "Malatya", "Manisa", "Kahramanmaraş", "Mardin", "Muğla", "Muş", 
                "Nevşehir", "Niğde", "Ordu", "Rize", "Sakarya", "Samsun", "Siirt", "Sinop", "Sivas", "Tekirdağ", "Tokat", 
                "Trabzon", "Tunceli", "Şanlıurfa", "Uşak", "Van", "Yozgat", "Zonguldak", "Aksaray", "Bayburt", "Karaman", 
                "Kırıkkale", "Batman", "Şırnak", "Bartın", "Ardahan", "Iğdır", "Yalova", "Karabük", "Kilis", "Osmaniye", "Düzce"
            ];
            
            const $departureSelect = $('#departure');
            const $arrivalSelect = $('#arrival');
            
            const currentDepartureLower = "<?php echo strtolower(htmlspecialchars($_GET['departure'] ?? '')); ?>";
            const currentArrivalLower = "<?php echo strtolower(htmlspecialchars($_GET['arrival'] ?? '')); ?>";

            function populateSelect(selectElement) {
                const sortedIller = iller.slice().sort();
                sortedIller.forEach(il => {
                    const option = new Option(il, il, false, false);
                    selectElement.append(option);
                });
            }

            populateSelect($departureSelect);
            populateSelect($arrivalSelect);

            $('.searchable-select').select2({
                theme: 'bootstrap-5',
                width: $(this).data('width') ? $(this).data('width') : $(this).hasClass('w-100') ? '100%' : 'style',
            });

            function findCorrectCase(lowerCaseValue) {
                if (!lowerCaseValue) return null;
                return iller.find(il => il.toLowerCase() === lowerCaseValue) || null;
            }

            const departureValue = findCorrectCase(currentDepartureLower);
            const arrivalValue = findCorrectCase(currentArrivalLower);

            if (departureValue) {
                $departureSelect.val(departureValue).trigger('change');
            }
            if (arrivalValue) {
                $arrivalSelect.val(arrivalValue).trigger('change');
            }

            $('#swap-button').on('click', function() {
                const depVal = $departureSelect.val();
                const arrVal = $arrivalSelect.val();
                
                $departureSelect.val(arrVal).trigger('change');
                $arrivalSelect.val(depVal).trigger('change');
            });

            const dateInput = document.getElementById('date');
            if (dateInput) {
                const today = new Date().toISOString().split('T')[0];
                dateInput.setAttribute('min', today);
            }
            
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
            var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl)
            })
        });
    </script>
</body>
</html>