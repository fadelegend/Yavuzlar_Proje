<?php
$pdo = null;
$message = '';
require "dbconnect.php";
require "functions.php";
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (empty($_POST['full_name']) || empty($_POST['email']) || empty($_POST['password']) || empty($_POST['role'])) {
        $message = "<span style='color:red;'>Lütfen tüm zorunlu alanları doldurun.</span>";
    } else {
        $full_name = $_POST['full_name'];
        $email = $_POST['email'];
        $password = $_POST['password'];
        $role = $_POST['role'];
        
        $company_id_input = ($_POST['role'] === 'company' && !empty($_POST['company_id'])) 
                            ? $_POST['company_id'] 
                            : NULL;
        $result = signup_user($pdo, $full_name, $email, $password, $role, $company_id_input);
        
        // 4. Kullanıcıya Geri Bildirim
        if (strpos($result, 'Başarılı') !== false) {
            $message = "<span style='color:green;'>" . $result . "</span>";
        } else {
            $message = "<span style='color:red;'>" . $result . "</span>";
        }
    }
}

$pdo = null;

?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Kullanıcı Kayıt</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f4f4f9; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .container { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1); width: 400px; }
        h2 { text-align: center; color: #333; margin-bottom: 20px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; }
        input[type="text"], input[type="email"], input[type="password"], select { width: 100%; padding: 10px; margin-bottom: 15px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        button { background-color: #007bff; color: white; padding: 10px 15px; border: none; border-radius: 4px; cursor: pointer; width: 100%; font-size: 16px; }
        button:hover { background-color: #0056b3; }
        #company_id_group { margin-top: 10px; }
        .hidden { display: none; }
    </style>
</head>
<body>

    <div class="container">
        <h2>Kayıt Formu</h2>

        <?php echo $message; ?>

        <form method="POST" action="register.php">
            
            <label for="role">Kayıt Türü</label>
            <select name="role" id="role_select" required>
                <option value="user">Normal Kullanıcı</option>
                <option value="company">Firma Yöneticisi</option>
                </select>

            <label for="full_name">Tam Adınız</label>
            <input type="text" name="full_name" required>

            <label for="email">E-Posta Adresiniz</label>
            <input type="email" name="email" required>

            <label for="password">Şifreniz</label>
            <input type="password" name="password" required>

            <div id="company_id_group" class="hidden">
                <label for="company_id">Firma ID (Kayıtlı Firma için)</label>
                <input type="text" name="company_id" id="company_id_input">
            </div>

            <button type="submit">Kayıt Ol</button>
        </form>
    </div>

    <script>
        const roleSelect = document.getElementById('role_select');
        const companyIdGroup = document.getElementById('company_id_group');
        const companyIdInput = document.getElementById('company_id_input');

        function toggleCompanyIdField() {
            if (roleSelect.value === 'company') {
                companyIdGroup.classList.remove('hidden');
                companyIdInput.setAttribute('required', 'required');
            } else {
                companyIdGroup.classList.add('hidden');
                companyIdInput.removeAttribute('required');
                companyIdInput.value = '';
            }
        }

        roleSelect.addEventListener('change', toggleCompanyIdField);
        toggleCompanyIdField();
    </script>

</body>
</html>