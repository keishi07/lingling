<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../html/login.html');
    exit;
}

$userId = $_SESSION['user_id'];

// Fetch profile image path (from user_profiles.profile_image_path)
try {
    $pstmt = $pdo->prepare("SELECT profile_image_path FROM user_profiles WHERE user_id = :uid LIMIT 1");
    $pstmt->bindParam(':uid', $userId, PDO::PARAM_INT);
    $pstmt->execute();
    $pRow = $pstmt->fetch(PDO::FETCH_ASSOC);
    $profileImagePath = $pRow['profile_image_path'] ?? null;
} catch (PDOException $e) {
    $profileImagePath = null;
}
// Get Bucket List stats
try {
    // Total bucket list items
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM bucket_items WHERE user_id = :uid");
    $stmt->bindParam(':uid', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $bucketTotal = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Completed bucket list items
    $stmt = $pdo->prepare("SELECT COUNT(*) as completed FROM bucket_items WHERE user_id = :uid AND is_completed = 1");
    $stmt->bindParam(':uid', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $bucketCompleted = $stmt->fetch(PDO::FETCH_ASSOC)['completed'];
} catch (PDOException $e) {
    $bucketTotal = 0;
    $bucketCompleted = 0;
}

// Get Expenses total
try {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM expenses WHERE user_id = :uid");
    $stmt->bindParam(':uid', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $expensesTotal = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (PDOException $e) {
    $expensesTotal = 0;
}

// Get Savings total
try {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount_saved), 0) as total FROM savings WHERE user_id = :uid");
    $stmt->bindParam(':uid', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $savingsTotal = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (PDOException $e) {
    $savingsTotal = 0;
}

// Get recent notes
try {
    $stmt = $pdo->prepare("SELECT title, note_text, updated_at FROM notes WHERE user_id = :uid ORDER BY updated_at DESC LIMIT 5");
    $stmt->bindParam(':uid', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $recentNotes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $recentNotes = [];
}
?>
<!doctype html>
<html>

<head>
    <meta charset="utf-8">
    <title>Lingling - Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link rel="stylesheet" href="../css/sidebar.css">
    <link rel="stylesheet" href="../css/dashboard.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link href='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css' rel='stylesheet' />
    <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js'></script>
</head>

<body>
    <div class="layout">
        <!-- Sidebar -->
        <?php include '../html/sidebar.html'; ?>

        <!-- Main Content -->
        <div class="content">
            <!-- Greeting Card -->
            <div class="greeting-card">
                <h2>Hi <?php echo htmlspecialchars($_SESSION['username']); ?>!</h2>
                <p>Hope today hugs you gently and brings you tiny moments of joy.</p>
                <div class="avatar-circle">
                    <?php if (!empty($profileImagePath)): ?>
                        <img src="../resources/<?php echo htmlspecialchars($profileImagePath); ?>" alt="Avatar">
                    <?php endif; ?>
                </div>
            </div>

            <!-- Content Row: 3 Columns -->
            <div class="dashboard-row">
                <!-- Left Column: 2x2 Stats Grid -->
                <div class="dashboard-grid">

                    <!-- 1. Bucket List -->
                    <div class="stat-column">
                        <h4 class="stat-title-outside">Bucket List</h4>
                        <div class="stat-card">
                            <div class="stat-icon"><i class="bi bi-basket"></i></div>
                            <!-- Added 'stat-number-lg' class for bigger font -->
                            <div class="stat-number stat-number-lg"><?php echo $bucketTotal; ?></div>
                            <div class="stat-info-group">
                                <div class="stat-label-bold">Total Items</div>
                                <div class="stat-label-light">in the bucket list</div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Completed -->
                    <div class="stat-column">
                        <!-- Hidden title to maintain grid alignment -->
                        <h4 class="stat-title-outside" style="visibility: hidden;">Completed</h4>
                        <div class="stat-card">
                            <div class="stat-icon"><i class="bi bi-check-circle"></i></div>
                            <!-- Added 'stat-number-lg' class for bigger font -->
                            <div class="stat-number stat-number-lg"><?php echo $bucketCompleted; ?></div>
                            <div class="stat-info-group">
                                <div class="stat-label-bold">Completed</div>
                                <div class="stat-label-light">Items</div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Expenses -->
                    <div class="stat-column">
                        <h4 class="stat-title-outside">Expenses</h4>
                        <div class="stat-card">
                            <div class="stat-icon"><i class="bi bi-wallet2"></i></div>
                            <div class="stat-number"><span class="currency-symbol">₱</span><?php echo number_format($expensesTotal); ?></div>
                            <div class="stat-info-group">
                                <div class="stat-label-bold">Monthly Spending</div>
                                <div class="stat-label-light">Your expenses</div>
                            </div>
                        </div>
                    </div>

                    <!-- 4. Savings -->
                    <div class="stat-column">
                        <h4 class="stat-title-outside">Savings</h4>
                        <div class="stat-card">
                            <div class="stat-icon"><i class="bi bi-piggy-bank"></i></div>
                            <div class="stat-number"><span class="currency-symbol">₱</span><?php echo number_format($savingsTotal); ?></div>
                            <div class="stat-info-group">
                                <div class="stat-label-bold">Monthly Savings</div>
                                <div class="stat-label-light">Your saved amount</div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Middle Column: Notes -->
                <div class="notes-section">
                    <h3 class="section-title">Notes</h3>
                    <div class="dashboard-notes-list">
                        <?php if (empty($recentNotes)): ?>
                            <div class="dashboard-notes-empty">No notes yet.</div>
                        <?php else: ?>
                            <ul>
                                <?php foreach ($recentNotes as $note): ?>
                                    <li>
                                        <div class="dashboard-notes-title"><?php echo htmlspecialchars($note['title']); ?></div>
                                        <div class="dashboard-notes-snippet"><?php echo htmlspecialchars(mb_strimwidth($note['note_text'], 0, 48, '...')); ?></div>
                                        <div class="dashboard-notes-date"><?php echo date('M d, Y', strtotime($note['updated_at'])); ?></div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Right Column: Calendar + Quote -->
                <div class="right-column">
                    <div class="calendar-section">
                        <div id="calendar"></div>
                    </div>

                    <div class="quote-section">
                        <h3 class="section-title">Daily Quote</h3>
                        <p class="quote-text">Take things one day at a time. You're doing great.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var calendarEl = document.getElementById('calendar');
            var calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'dayGridMonth',
                headerToolbar: {
                    left: 'prev',
                    center: 'title',
                    right: 'next'
                },
                titleFormat: {
                    month: 'long',
                    year: 'numeric'
                },
                height: 'auto',
                contentHeight: 'auto'
            });
            calendar.render();

            document.querySelectorAll('.fc-button-primary').forEach(btn => {
                btn.addEventListener('mousedown', (e) => e.preventDefault());
                btn.addEventListener('focus', (e) => e.target.blur());
            });
        });
    </script>
</body>

</html>