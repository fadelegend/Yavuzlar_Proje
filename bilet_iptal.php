<?php
session_start();
require 'dbconnect.php'; 
require 'functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] === 'admin') {
    header('Location: login.php');
    exit;
}

$ticket_id = $_GET['id'] ?? null;
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
$company_id = $_SESSION['company_id'] ?? NULL;

$redirect_url = 'hesabim.php';

if (empty($ticket_id)) {
    header("Location: $redirect_url?msg=" . urlencode("<span style='color:red;'>Hata: İptal için bilet ID'si eksik.</span>"));
    exit;
}
$result_message = cancel_ticket($pdo, $ticket_id, $user_id, $user_role, $company_id);

header("Location: $redirect_url?msg=" . urlencode($result_message));
exit;
?>