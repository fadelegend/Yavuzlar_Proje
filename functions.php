<?php

/**
 * Belirli bir kullanıcının biletlerini, sefer ve şirket bilgilerini çeker.
 */
function get_user_tickets_history($pdo, $user_id) {
    try {
        $sql = "
            SELECT 
                t.id AS ticket_id, 
                t.status, 
                t.total_price,
                tr.departure_city,   
                tr.destination_city, 
                tr.departure_time,
                bc.name AS company_name
            FROM 
                Tickets t
            JOIN 
                Trips tr ON t.trip_id = tr.id      
            JOIN
                Bus_Company bc ON tr.company_id = bc.id 
            WHERE 
                t.user_id = :user_id 
            ORDER BY 
                tr.departure_time DESC
        ";
        
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':user_id', $user_id, PDO::PARAM_STR);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        return [];
    }
}

function get_user($pdo, $dest_user) { 
    try {
        $sql = "
            SELECT 
                id, 
                full_name, 
                email,
                role, 
                balance
            FROM 
                User
            WHERE 
                role = :role;
        ";
        
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':role', $dest_user, PDO::PARAM_STR); 
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Yeni kullanıcı kaydını gerçekleştirir.
 */
function signup_user($pdo, $full_name, $email, $password, $role, $company_id = NULL) {
    
    $email = trim($email);
    $full_name = trim($full_name);
    
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    $user_id = uniqid('user_', true);
    $created_at = date('Y-m-d H:i:s');

    try {
        $sql_check = "SELECT id FROM User WHERE email = :email";
        $stmt_check = $pdo->prepare($sql_check);
        $stmt_check->bindParam(':email', $email, PDO::PARAM_STR);
        $stmt_check->execute();
        
        if ($stmt_check->rowCount() > 0) {
            return "Hata: Bu e-posta adresi zaten kayıtlıdır.";
        }
        
        $sql = "
            INSERT INTO User 
                (id, full_name, email, role, password, company_id, balance, created_at)
            VALUES 
                (:id, :full_name, :email, :role, :password, :company_id, 0.0, :created_at)
        ";
        
        $stmt = $pdo->prepare($sql);

        $stmt->bindParam(':id', $user_id, PDO::PARAM_STR);
        $stmt->bindParam(':full_name', $full_name, PDO::PARAM_STR);
        $stmt->bindParam(':email', $email, PDO::PARAM_STR);
        $stmt->bindParam(':role', $role, PDO::PARAM_STR);
        $stmt->bindParam(':password', $hashed_password, PDO::PARAM_STR); 
        $stmt->bindParam(':company_id', $company_id, PDO::PARAM_STR); 
        $stmt->bindParam(':created_at', $created_at, PDO::PARAM_STR);
        
        $stmt->execute();
        
        return "Başarılı: Kayıt işleminiz tamamlanmıştır. Giriş yapabilirsiniz.";

    } catch (PDOException $e) {
        return "Hata: Kayıt işlemi başarısız oldu. Sistemsel sorun: " . $e->getMessage();
    }
}

function get_trip_details($pdo, $trip_id) {
    $sql = "SELECT * FROM Trips WHERE id = :trip_id"; 
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':trip_id', $trip_id, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return "Hata: Sefer detayları alınırken bir sorun oluştu.";
    }
}

/**
 * Belirtilen bileti yetki ve zaman kurallarına göre iptal eder.
 * @param PDO $pdo PDO bağlantı objesi.
 * @param string $ticket_id İptal edilecek biletin ID'si.
 * @param string $current_user_id Oturumdaki kullanıcının ID'si.
 * @param string $current_user_role Oturumdaki kullanıcının rolü.
 * @param string|null $current_user_company_id Oturumdaki kullanıcının firma ID'si.
 * @return string Başarı veya hata mesajı.
 */
function cancel_ticket($pdo, $ticket_id, $current_user_id, $current_user_role, $current_user_company_id = NULL) {
    
    if (!in_array($current_user_role, ['user', 'company'])) {
        return "Hata: Bu işlemi yapma yetkiniz bulunmamaktadır.";
    }

    // 1. Bilet ve Sefer Bilgilerini Çekme
    $sql = "
        SELECT 
            t.user_id AS ticket_owner_id,
            t.total_price AS price,
            t.status,
            tr.departure_time,
            tr.company_id AS trip_company_id
        FROM 
            Tickets AS t
        JOIN 
            Trips AS tr ON t.trip_id = tr.id
        WHERE 
            t.id = :ticket_id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':ticket_id', $ticket_id);
    $stmt->execute();
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        return "Hata: İptal edilmek istenen bilet bulunamadı.";
    }

    if ($ticket['status'] === 'canceled') {
        return "Hata: Bu bilet zaten daha önce iptal edilmiş.";
    }

    // 2. Yetki Kontrolü: İşlemi yapanın bilet sahibi mi yoksa seferin firma yöneticisi mi olduğunu kontrol et
    $is_owner = ($current_user_role === 'user' && $ticket['ticket_owner_id'] === $current_user_id);
    $is_company_admin = ($current_user_role === 'company' && $ticket['trip_company_id'] === $current_user_company_id);

    if (!$is_owner && !$is_company_admin) {
        return "Hata: Başkasına ait bir bileti iptal edemezsiniz.";
    }

    // 3. Zaman Kontrolü: Kalkışa 1 saatten fazla süre olmalı
    $departure_timestamp = strtotime($ticket['departure_time']);
    $current_timestamp = time();
    $one_hour_in_seconds = 3600;

    if (($departure_timestamp - $current_timestamp) < $one_hour_in_seconds) {
        return "Hata: Sefere 1 saatten az bir süre kaldığı için bilet iptal edilemez.";
    }

    // 4. İptal ve Para İadesi İşlemi (Transaction)
    try {
        $pdo->beginTransaction();

        // Biletin durumunu 'canceled' olarak güncelle
        $sqlUpdateTicket = "UPDATE Tickets SET status = 'canceled' WHERE id = :ticket_id";
        $stmtUpdate = $pdo->prepare($sqlUpdateTicket);
        $stmtUpdate->bindParam(':ticket_id', $ticket_id);
        $stmtUpdate->execute();

        // Para iadesi için kullanıcının bakiyesini güncelle
        $sqlRefund = "UPDATE User SET balance = balance + :price WHERE id = :user_id";
        $stmtRefund = $pdo->prepare($sqlRefund);
        $stmtRefund->bindParam(':price', $ticket['price'], PDO::PARAM_STR);
        $stmtRefund->bindParam(':user_id', $ticket['ticket_owner_id']);
        $stmtRefund->execute();

        $pdo->commit();

        return "<span style='color:green;'>Bilet başarıyla iptal edildi. Bilet ücreti olan " . number_format($ticket['price'], 2) . " TL bakiyenize iade edildi.</span>";

    } catch (PDOException $e) {
        $pdo->rollBack();
        return "Hata: Bilet iptal işlemi sırasında beklenmedik bir sorun oluştu. Lütfen tekrar deneyin. (DB Hata Kodu: " . $e->getCode() . ")";
    }
}

/**
 * Yeni sefer ekler veya mevcut seferi günceller.
 */
function manage_trip($pdo, $data, $user_role, $company_id, $trip_id = null) {
    // Yetki kontrolü
    if ($user_role !== 'company' || empty($company_id)) {
        return "Hata: Sefer ekleme/düzenleme yetkiniz yok.";
    }
    // Gerekli alanların kontrolü (sefer.php'den gelen POST verisi)
    if (empty($data['departure_city']) || empty($data['destination_city']) || empty($data['departure_time']) || empty($data['arrival_time']) || !isset($data['price']) || !isset($data['capacity'])) {
         return "Hata: Fonksiyona eksik sefer verisi gönderildi (departure_city, destination_city, departure_time, arrival_time, price, capacity gerekli).";
    }

    $arrival_time = $data['arrival_time']; 

    // Güvenlik/Mantık Kontrolü: Varış zamanı kalkıştan sonra olmalı
    if (strtotime($arrival_time) <= strtotime($data['departure_time'])) {
        return "Hata: Varış zamanı, kalkış zamanından önce veya aynı olamaz (Fonksiyon Kontrolü).";
    }

    if ($trip_id) { 
        $sql = "
            UPDATE Trips SET
                departure_city = :dep_city,
                destination_city = :arr_city,
                departure_time = :dep_time,
                arrival_time = :arr_time, -- Veritabanı sütun adı doğru olmalı
                price = :price,
                capacity = :capacity
            WHERE id = :id AND company_id = :company_id
        ";
        $message = "Sefer başarıyla güncellendi.";
    } else { 
        $sql = "
            INSERT INTO Trips 
                (id, company_id, departure_city, destination_city, departure_time, arrival_time, price, capacity, created_date)
            VALUES 
                (:id, :company_id, :dep_city, :arr_city, :dep_time, :arr_time, :price, :capacity, date('now'))
        ";
        // ID sadece ekleme sırasında oluşturulur
        $data[':id'] = uniqid('trip_', true); 
        $message = "Yeni sefer başarıyla eklendi.";
    }
    
    // Parametreleri Hazırla
    $params = [
        ':company_id' => $company_id,
        ':dep_city' => trim($data['departure_city']),
        ':arr_city' => trim($data['destination_city']),
        ':dep_time' => $data['departure_time'],
        ':arr_time' => $arrival_time, // Formdan gelen arrival_time kullanılıyor
        ':price' => (float)$data['price'],
        ':capacity' => (int)$data['capacity']
    ];
    // ID parametresini ekle (güncelleme veya ekleme için)
    $params[':id'] = $trip_id ?? $data[':id']; 
    
    // Sorguyu Çalıştır
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $message;
    } catch (PDOException $e) {
        return "Hata: Sefer kaydı/güncellemesi başarısız. Veritabanı Hatası: " . $e->getMessage();
    }
}

/**
 * Seferi siler.
 */
function delete_trip($pdo, $trip_id, $user_role, $company_id) {
    if ($user_role !== 'company' || empty($company_id)) {
        return "Hata: Sefer silme yetkiniz yok.";
    }
    
    $sql = "DELETE FROM Trips WHERE id = :id AND company_id = :company_id";
    
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $trip_id, ':company_id' => $company_id]);
        
        if ($stmt->rowCount() > 0) {
            return "Sefer başarıyla silindi.";
        } else {
            return "Hata: Sefer bulunamadı veya silinemedi.";
        }
    } catch (PDOException $e) {
        if($e->getCode() == '23000'){
            return "Hata: Bu sefere kayıtlı biletler bulunduğu için sefer silinemez.";
        }
        return "Hata: Silme işlemi başarısız. " . $e->getMessage();
    }
}
/**
 * Belirli bir sefere ait rezerve edilmiş koltuk numaralarını çeker.
 */
function get_booked_seats($pdo, $trip_id) {
    try {
        $sql = "
            SELECT 
                bs.seat_number 
            FROM 
                Booked_Seats bs
            JOIN 
                Tickets t ON bs.ticket_id = t.id
            WHERE 
                t.trip_id = :trip_id AND t.status = 'ACTIVE'
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':trip_id', $trip_id, PDO::PARAM_STR);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_COLUMN, 0); 
        
    } catch (PDOException $e) {
        return []; 
    }
}

/**
 * Kullanıcının bilet satın alma işlemini gerçekleştirir.
 */
function buy_ticket($pdo, $user_id, $trip_id, $seat_number, $price_before_discount, $user_role, $coupon_code = null) {
    
    // Temel Kontroller
    if ($user_role !== 'user') { 
        return ['success' => false, 'message' => "Hata: Sadece normal kullanıcılar bilet alabilir."]; 
    }
    if (empty($user_id) || empty($trip_id) || empty($seat_number) || $seat_number <= 0) {
        return ['success' => false, 'message' => "Hata: Eksik veya geçersiz bilet bilgisi."];
    }

    try {
        $pdo->beginTransaction(); // İşlemi başlat

        // 1. Sefer Bilgilerini ve Firma ID'sini Al
        $sql_trip = "SELECT company_id, price, capacity, departure_time FROM Trips WHERE id = :trip_id";
        $stmt_trip = $pdo->prepare($sql_trip);
        $stmt_trip->execute([':trip_id' => $trip_id]);
        $trip = $stmt_trip->fetch(PDO::FETCH_ASSOC);

        if (!$trip) { throw new Exception("Sefer bulunamadı."); }
        
        $base_price = (float)$trip['price']; 
        $trip_company_id = $trip['company_id'];
        $capacity = (int)$trip['capacity'];
        
        if (strtotime($trip['departure_time']) < time()) {
             throw new Exception("Geçmiş bir sefere bilet alamazsınız.");
        }

        // 2. Koltuk Dolu mu Kontrol Et
        $sql_seat = "SELECT COUNT(*) FROM Booked_Seats BS JOIN Tickets T ON BS.ticket_id = T.id WHERE T.trip_id = :trip_id AND BS.seat_number = :seat_number AND T.status = 'ACTIVE'";
        $stmt_seat = $pdo->prepare($sql_seat);
        $stmt_seat->execute([':trip_id' => $trip_id, ':seat_number' => $seat_number]);
        if ($stmt_seat->fetchColumn() > 0) {
            throw new Exception("Seçtiğiniz koltuk ({$seat_number}) zaten dolu.");
        }
        if ($seat_number > $capacity) {
             throw new Exception("Geçersiz koltuk numarası.");
        }

        // 3. KUPON KONTROLÜ
        $final_price = $base_price;
        $coupon_id_to_update = null;
        $discount_applied = false;
        $coupon_message_suffix = ''; 
        
        if (!empty($coupon_code)) {
            $coupon_code = strtoupper(trim($coupon_code));
            $sql_coupon_check = "
                SELECT id, discount, usage_limit 
                FROM Coupons 
                WHERE 
                    UPPER(code) = :code AND -- DÜZELTME: UPPER() eklendi
                    (company_id IS NULL OR company_id = :trip_company_id) AND 
                    usage_limit > 0 AND
                    DATE(expire_date) >= DATE('now', 'localtime') 
                LIMIT 1 
            ";
            $stmt_coupon_check = $pdo->prepare($sql_coupon_check);
            $stmt_coupon_check->execute([':code' => $coupon_code, ':trip_company_id' => $trip_company_id ]);
            $coupon = $stmt_coupon_check->fetch(PDO::FETCH_ASSOC);

            if ($coupon) {
                $discount_rate = (float)$coupon['discount'];
                $final_price = max(0, $base_price * (1 - $discount_rate));
                $coupon_id_to_update = $coupon['id']; 
                $discount_applied = true;
            } else {
                 $final_price = $base_price; 
                 $coupon_message_suffix = " (Girilen kupon kodu uygulanamadı.)"; 
            }
        }
        $final_price = round($final_price, 2); 

        // 4. Kullanıcı Bakiyesini Kontrol Et
        $sql_balance = "SELECT balance FROM User WHERE id = :user_id";
        $stmt_balance = $pdo->prepare($sql_balance);
        $stmt_balance->execute([':user_id' => $user_id]);
        $user_balance = (float)$stmt_balance->fetchColumn();

        if ($user_balance < $final_price) {
            throw new Exception("Yetersiz bakiye. Gerekli: " . number_format($final_price, 2) . " TL, Mevcut: " . number_format($user_balance, 2) . " TL");
        }

        // 5. Bilet Oluştur
        $ticket_id = uniqid('ticket_', true);
        $sql_insert_ticket = "INSERT INTO Tickets (id, trip_id, user_id, status, total_price, created_at) VALUES (:id, :trip_id, :user_id, 'ACTIVE', :total_price, datetime('now', 'localtime'))";
        $stmt_insert_ticket = $pdo->prepare($sql_insert_ticket);
        $stmt_insert_ticket->execute([':id' => $ticket_id, ':trip_id' => $trip_id, ':user_id' => $user_id, ':total_price' => $final_price ]);

        // 6. Koltuk Kaydı Oluştur
        $booked_seat_id = uniqid('bs_', true);
        $sql_insert_seat = "INSERT INTO Booked_Seats (id, ticket_id, seat_number, created_at) VALUES (:id, :ticket_id, :seat_number, datetime('now', 'localtime'))";
        $stmt_insert_seat = $pdo->prepare($sql_insert_seat);
        $stmt_insert_seat->execute([':id' => $booked_seat_id, ':ticket_id' => $ticket_id, ':seat_number' => $seat_number]);

        // 7. Kullanıcı Bakiyesini Düşür
        $sql_update_balance = "UPDATE User SET balance = balance - :price WHERE id = :user_id";
        $stmt_update_balance = $pdo->prepare($sql_update_balance);
        $stmt_update_balance->execute([':price' => $final_price, ':user_id' => $user_id]);

        if ($coupon_id_to_update) {
            $sql_update_coupon = "UPDATE Coupons SET usage_limit = usage_limit - 1 WHERE id = :coupon_id";
            $stmt_update_coupon = $pdo->prepare($sql_update_coupon);
            $stmt_update_coupon->execute([':coupon_id' => $coupon_id_to_update]);
        }

        // Başarılıysa Transaction'ı onayla
        $pdo->commit();

        $success_message = "Bilet başarıyla satın alındı! Koltuk No: {$seat_number}." . $coupon_message_suffix;
        return ['success' => true, 'message' => $success_message];

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['success' => false, 'message' => "Hata: " . $e->getMessage()]; 
    }
}

/**
 * Yeni bir otobüs firması oluşturur.
 */
function create_bus_company($pdo, $company_name) {
    if (empty($company_name)) {
        return "Hata: Firma adı boş bırakılamaz.";
    }

    $company_id = uniqid('comp_', true);
    $created_at = date('Y-m-d H:i:s');
    
    $sql = "INSERT INTO Bus_Company (id, name, created_at) VALUES (:id, :name, :created_at)";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':id', $company_id);
        $stmt->bindParam(':name', $company_name);
        $stmt->bindParam(':created_at', $created_at);
        $stmt->execute();
        
        return "Firma başarıyla oluşturuldu. ID: " . $company_id;
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'UNIQUE constraint failed')) {
            return "Hata: Bu isimde bir firma zaten kayıtlı.";
        }
        return "Hata: Firma oluşturulurken bir sorun oluştu. " . $e->getMessage();
    }
}

/**
 * Bir kullanıcıyı belirli bir firmaya 'company' (Firma Admini) rolüyle atar.
 */
function assign_company_admin($pdo, $user_id, $company_id) {
    if (empty($user_id) || empty($company_id)) {
        return "Hata: Kullanıcı ID ve Firma ID boş olamaz.";
    }

    // 1. Kullanıcının varlığını ve rolünü kontrol et
    $check_sql = "SELECT role FROM User WHERE id = :user_id";
    $check_stmt = $pdo->prepare($check_sql);
    $check_stmt->execute([':user_id' => $user_id]);
    $user = $check_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        return "Hata: Belirtilen kullanıcı bulunamadı.";
    }

    // 2. Firma Admini olarak güncelleme (Rolü ve company_id'yi ayarla)
    $update_sql = "UPDATE User SET role = 'company', company_id = :company_id WHERE id = :user_id";
    
    try {
        $update_stmt = $pdo->prepare($update_sql);
        $update_stmt->bindParam(':company_id', $company_id);
        $update_stmt->bindParam(':user_id', $user_id);
        $update_stmt->execute();
        
        if ($update_stmt->rowCount() > 0) {
            return "Kullanıcı başarıyla 'Firma Admini' olarak atandı ve firmaya bağlandı.";
        } else {
            return "Hata: Kullanıcı zaten bu firmaya atanmış veya güncelleme başarısız oldu.";
        }
    } catch (PDOException $e) {
        return "Hata: Firma ataması sırasında sorun oluştu. " . $e->getMessage();
    }
}

/**
 * Tüm firmalarda geçerli genel bir kupon oluşturur.
 * (NOT: Yüzde olarak girilen indirim oranını ondalık sayıya çevirir.)
 */
function create_general_coupon($pdo, $code, $discount_percent, $usage_limit, $expire_date) {
    // Gerekli alanların kontrolü
    if (empty($code) || !is_numeric($discount_percent) || !is_numeric($usage_limit) || empty($expire_date)) {
        return "Hata: Tüm kupon alanları doldurulmalıdır.";
    }
    
    // DÜZELTME: Gelen tam sayı yüzdelik değerini kontrol et
    $discount_percent_int = (int)$discount_percent;
    if ($discount_percent_int <= 0 || $discount_percent_int > 100) {
        // DÜZELTME: Hata mesajı güncellendi
        return "Hata: İndirim oranı %1 ile %100 arasında bir tam sayı olmalıdır (örn: 15).";
    }

    // Yüzde olarak gelen değeri (örn: 15) ondalık formata (0.15) çevir
    $discount_decimal = $discount_percent_int / 100.0;
    
    $coupon_id = uniqid('coup_', true);
    $created_at = date('Y-m-d H:i:s');
    $company_id = NULL; // Genel kupon

    $sql = "
        INSERT INTO Coupons (id, code, discount, company_id, usage_limit, expire_date, created_at)
        VALUES (:id, :code, :discount, :company_id, :usage_limit, :expire_date, :created_at)
    ";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':id', $coupon_id);
        $stmt->bindParam(':code', $code);
        $stmt->bindParam(':discount', $discount_decimal); // Veritabanına ondalık değeri kaydet
        $stmt->bindParam(':company_id', $company_id);
        $stmt->bindParam(':usage_limit', $usage_limit);
        $stmt->bindParam(':expire_date', $expire_date);
        $stmt->bindParam(':created_at', $created_at);
        $stmt->execute();

        return "Genel kupon başarıyla oluşturuldu.";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'UNIQUE constraint failed')) {
            return "Hata: Bu kupon kodu zaten mevcut.";
        }
        return "Hata: Kupon oluşturulurken sorun oluştu. " . $e->getMessage();
    }
}

function create_company_coupon($pdo, $company_id, $code, $discount_percent, $usage_limit, $expire_date) {
    // Gerekli alanların kontrolü
    if (empty($company_id) || empty($code) || !is_numeric($discount_percent) || !is_numeric($usage_limit) || empty($expire_date)) {
        return "Hata: Firma ID ve tüm kupon alanları doldurulmalıdır.";
    }
    
    // Yüzde olarak gelen değeri (örn: 15) ondalık formata (0.15) çevir
    $discount_decimal = (float)$discount_percent / 100.0;

    // İndirim oranının geçerli bir aralıkta olup olmadığını kontrol et
    if ($discount_decimal <= 0 || $discount_decimal > 1) {
         return "Hata: İndirim oranı %1 ile %100 arasında olmalıdır.";
    }
    
    $coupon_id = uniqid('coup_', true);
    $created_at = date('Y-m-d H:i:s');
    $code = strtoupper(trim($code));
    $usage_limit = (int)$usage_limit;

    $sql = "
        INSERT INTO Coupons (id, code, discount, company_id, usage_limit, expire_date, created_at)
        VALUES (:id, :code, :discount, :company_id, :usage_limit, :expire_date, :created_at)
    ";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':id', $coupon_id);
        $stmt->bindParam(':code', $code);
        $stmt->bindParam(':discount', $discount_decimal); // Ondalık değeri kaydet
        $stmt->bindParam(':company_id', $company_id);
        $stmt->bindParam(':usage_limit', $usage_limit);
        $stmt->bindParam(':expire_date', $expire_date);
        $stmt->bindParam(':created_at', $created_at);
        $stmt->execute();

        return "Firmaya özel kupon başarıyla oluşturuldu.";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'UNIQUE constraint failed')) {
            return "Hata: Bu kupon kodu zaten mevcut.";
        }
        return "Hata: Kupon oluşturulurken sorun oluştu. " . $e->getMessage();
    }
}

/**
 * Belirli bir firmaya ait kuponu günceller.
 */
function update_company_coupon($pdo, $coupon_id, $company_id, $data) {
    // Yetki ve veri kontrolü
    if (empty($coupon_id) || empty($company_id) || empty($data['code']) || !isset($data['discount_percent']) || !isset($data['usage_limit']) || empty($data['expire_date'])) {
        return "Hata: Kupon ID'si ve tüm alanlar güncellenirken gereklidir.";
    }

    // Yüzdeyi ondalığa çevir
    $discount_decimal = (float)$data['discount_percent'] / 100.0;
    if ($discount_decimal <= 0 || $discount_decimal > 1) {
        return "Hata: İndirim oranı %1 ile %100 arasında olmalıdır.";
    }

    $code = strtoupper(trim($data['code']));
    $usage_limit = (int)$data['usage_limit'];
    $expire_date = $data['expire_date'];

    $sql = "
        UPDATE Coupons SET 
            code = :code, 
            discount = :discount, 
            usage_limit = :usage_limit, 
            expire_date = :expire_date 
        WHERE 
            id = :coupon_id AND company_id = :company_id 
    ";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':code', $code);
        $stmt->bindParam(':discount', $discount_decimal);
        $stmt->bindParam(':usage_limit', $usage_limit);
        $stmt->bindParam(':expire_date', $expire_date);
        $stmt->bindParam(':coupon_id', $coupon_id);
        $stmt->bindParam(':company_id', $company_id);
        
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            return "Kupon başarıyla güncellendi.";
        } else {
            return "Hata: Kupon bulunamadı, size ait değil veya değişiklik yapılmadı.";
        }
    } catch (PDOException $e) {
         if (strpos($e->getMessage(), 'UNIQUE constraint failed')) {
            return "Hata: Bu kupon kodu başka bir kupon tarafından kullanılıyor.";
        }
        return "Hata: Kupon güncellenirken sorun oluştu: " . $e->getMessage();
    }
}

/**
 * Belirli bir firmaya ait kuponu siler.
 */
function delete_company_coupon($pdo, $coupon_id, $company_id) {
    if (empty($coupon_id) || empty($company_id)) {
        return "Hata: Kupon ID'si ve Firma ID'si silme işlemi için gereklidir.";
    }

    // Önce kuponun bu firmaya ait olup olmadığını kontrol et (güvenlik)
    $checkSql = "SELECT id FROM Coupons WHERE id = :coupon_id AND company_id = :company_id";
    $checkStmt = $pdo->prepare($checkSql);
    $checkStmt->execute([':coupon_id' => $coupon_id, ':company_id' => $company_id]);
    if (!$checkStmt->fetch()) {
         return "Hata: Kupon bulunamadı veya bu firmaya ait değil.";
    }

    // Silme işlemi
    $sql = "DELETE FROM Coupons WHERE id = :coupon_id AND company_id = :company_id";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':coupon_id', $coupon_id);
        $stmt->bindParam(':company_id', $company_id);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            return "Kupon başarıyla silindi.";
        } else {
            // Bu durum normalde yukarıdaki kontrol nedeniyle oluşmamalı
            return "Hata: Kupon silinemedi.";
        }
    } catch (PDOException $e) {
        if ($e->getCode() == '23000' || strpos($e->getMessage(), 'FOREIGN KEY constraint failed')) {
            return "Hata: Bu kupon daha önce kullanıldığı için silinemez. (İlişkili kayıtlar var)";
        }
        return "Hata: Kupon silinirken bir sorun oluştu: " . $e->getMessage();
    }
}

/**
 * Mevcut bir otobüs firmasının adını günceller.
 */
function update_bus_company($pdo, $company_id, $new_name) {
    if (empty($company_id) || empty(trim($new_name))) {
        return "Hata: Firma ID'si ve yeni firma adı boş bırakılamaz.";
    }

    $new_name = trim($new_name);

    $sql = "UPDATE Bus_Company SET name = :name WHERE id = :id";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':name', $new_name);
        $stmt->bindParam(':id', $company_id);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            return "Firma adı başarıyla güncellendi.";
        } else {
            return "Hata: Firma bulunamadı veya isim zaten aynıydı.";
        }
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'UNIQUE constraint failed')) {
            return "Hata: Bu isimde başka bir firma zaten mevcut.";
        }
        return "Hata: Firma güncellenirken bir sorun oluştu: " . $e->getMessage();
    }
}

/**
 * Belirtilen ID'ye sahip otobüs firmasını siler.
 * DİKKAT: Bu işlem, ilişkili tüm seferleri ve firma kuponlarını da SİLER (CASCADE)!
 * İlişkili kullanıcıların company_id'si NULL olur (SET NULL).
 */
function delete_bus_company($pdo, $company_id) {
    if (empty($company_id)) {
        return "Hata: Silinecek firma ID'si belirtilmedi.";
    }

    $sql = "DELETE FROM Bus_Company WHERE id = :id";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':id', $company_id);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            return "Firma (ve ilişkili seferler/kuponlar) başarıyla silindi.";
        } else {
            return "Hata: Firma bulunamadı veya silinemedi.";
        }
    } catch (PDOException $e) {
        // Genellikle FOREIGN KEY constraint hatası burada yakalanmaz çünkü CASCADE ayarlı.
        // Ama başka bir DB hatası olursa diye...
        return "Hata: Firma silinirken bir sorun oluştu: " . $e->getMessage();
    }
}

/**
 * Genel bir kuponu günceller (company_id IS NULL).
 */
function update_general_coupon($pdo, $coupon_id, $data) {
    // Yetki kontrolü (Bu fonksiyon sadece admin tarafından çağrılmalı)
    // $user_role kontrolü admin_panel.php içinde yapıldığı için burada tekrar gerekmeyebilir,
    // ancak ekstra güvenlik katmanı olarak eklenebilir.

    if (empty($coupon_id) || empty($data['code']) || !isset($data['discount_percent']) || !isset($data['usage_limit']) || empty($data['expire_date'])) {
        return "Hata: Kupon ID'si ve tüm alanlar güncellenirken gereklidir.";
    }

    $discount_decimal = (float)$data['discount_percent'] / 100.0;
    if ($discount_decimal <= 0 || $discount_decimal > 1) {
        return "Hata: İndirim oranı %1 ile %100 arasında olmalıdır.";
    }

    $code = strtoupper(trim($data['code']));
    $usage_limit = (int)$data['usage_limit'];
    $expire_date = $data['expire_date'];

    $sql = "
        UPDATE Coupons SET 
            code = :code, 
            discount = :discount, 
            usage_limit = :usage_limit, 
            expire_date = :expire_date 
        WHERE 
            id = :coupon_id AND company_id IS NULL 
    "; // Sadece genel kuponları hedefler

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':code', $code);
        $stmt->bindParam(':discount', $discount_decimal);
        $stmt->bindParam(':usage_limit', $usage_limit);
        $stmt->bindParam(':expire_date', $expire_date);
        $stmt->bindParam(':coupon_id', $coupon_id);
        
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            return "Genel kupon başarıyla güncellendi.";
        } else {
            return "Hata: Genel kupon bulunamadı veya değişiklik yapılmadı.";
        }
    } catch (PDOException $e) {
         if (strpos($e->getMessage(), 'UNIQUE constraint failed')) {
            return "Hata: Bu kupon kodu başka bir kupon tarafından kullanılıyor.";
        }
        return "Hata: Genel kupon güncellenirken sorun oluştu: " . $e->getMessage();
    }
}

/**
 * Genel bir kuponu siler (company_id IS NULL).
 */
function delete_general_coupon($pdo, $coupon_id) {
    // Yetki kontrolü (Admin olmalı)

    if (empty($coupon_id)) {
        return "Hata: Silinecek kupon ID'si belirtilmedi.";
    }

    // Silme işlemi (Sadece company_id NULL olanları hedefler)
    $sql = "DELETE FROM Coupons WHERE id = :coupon_id AND company_id IS NULL";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':coupon_id', $coupon_id);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            return "Genel kupon başarıyla silindi.";
        } else {
            return "Hata: Genel kupon bulunamadı veya silinemedi.";
        }
    } catch (PDOException $e) {
        if ($e->getCode() == '23000' || strpos($e->getMessage(), 'FOREIGN KEY constraint failed')) {
            return "Hata: Bu kupon daha önce kullanıldığı için silinemez.";
        }
        return "Hata: Genel kupon silinirken bir sorun oluştu: " . $e->getMessage();
    }
}
