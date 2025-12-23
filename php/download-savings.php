<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: ../html/login.html');
    exit;
}

require_once '../php/db.php';
$userId = (int) $_SESSION['user_id'];

// Get filter parameters
$categoryFilter = $_GET['category'] ?? '';
$dateFilter     = $_GET['date'] ?? '';
$search         = trim($_GET['q'] ?? '');

// Build WHERE clause
$where = ["user_id = :uid"];
$params = [':uid' => $userId];

if ($dateFilter !== '') {
    $where[] = "DATE(date) = :date";
    $params[':date'] = $dateFilter;
}

if ($search !== '') {
    $where[] = "description LIKE :search";
    $params[':search'] = "%$search%";
}

$whereClause = implode(' AND ', $where);

// Fetch all savings (no pagination for export)
$stmt = $pdo->prepare("
    SELECT amount_saved as amount, description, date, category_id
    FROM savings
    WHERE $whereClause
    ORDER BY date DESC
");
$stmt->execute($params);
$savingsList = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Generate CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="savings_' . date('Y-m-d') . '.csv"');

$output = fopen('php://output', 'w');

// Add BOM for UTF-8
fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

// Headers
fputcsv($output, ['Amount Saved', 'Description', 'Date', 'Category ID']);

// Data
foreach ($savingsList as $saving) {
    fputcsv($output, [
        $saving['amount'],
        $saving['description'],
        $saving['date'],
        $saving['category_id']
    ]);
}

fclose($output);
