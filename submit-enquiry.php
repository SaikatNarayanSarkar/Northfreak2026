<?php
require_once __DIR__ . '/includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(SITE_URL . '/packages.php');
}
if (!csrf_check($_POST['csrf'] ?? '')) {
    die('Invalid form token.');
}

$package_id  = !empty($_POST['package_id']) ? (int)$_POST['package_id'] : null;
$name        = trim($_POST['name'] ?? '');
$email       = trim($_POST['email'] ?? '');
$phone       = trim($_POST['phone'] ?? '');
$check_in    = !empty($_POST['check_in'])  ? $_POST['check_in']  : null;
$check_out   = !empty($_POST['check_out']) ? $_POST['check_out'] : null;
$guests      = max(1, (int)($_POST['guests'] ?? 1));
$rooms_needed = max(1, (int)($_POST['rooms_needed'] ?? 1));
$plan        = $_POST['plan'] ?? null;
$message     = trim($_POST['message'] ?? '');

if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$phone) {
    die('Please provide a valid name, email and phone.');
}
if ($check_in && $check_out && strtotime($check_out) <= strtotime($check_in)) {
    die('Check-out date must be after check-in date.');
}
if ($plan !== null && !in_array($plan, ['stay','meals','stay_meals'], true)) {
    $plan = null;
}

$stmt = $pdo->prepare("INSERT INTO enquiries
    (package_id, name, email, phone, check_in, check_out, guests, rooms_needed, plan, message, status)
    VALUES (?,?,?,?,?,?,?,?,?,?, 'pending')");
$stmt->execute([$package_id, $name, $email, $phone, $check_in, $check_out, $guests, $rooms_needed, $plan, $message]);

// Redirect back to package page with success flag
if ($package_id) {
    $slug = $pdo->prepare("SELECT slug FROM packages WHERE id=?");
    $slug->execute([$package_id]);
    $s = $slug->fetchColumn();
    if ($s) {
        redirect(SITE_URL . '/package-detail.php?slug=' . urlencode($s) . '&sent=1');
    }
}
redirect(SITE_URL . '/packages.php?sent=1');
