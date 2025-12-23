<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: ../html/login.html');
    exit;
}

require_once '../php/db.php';
$userId = (int) $_SESSION['user_id'];

// Fetch profile image path and username for avatar fallback
try {
    $pstmt = $pdo->prepare("SELECT up.profile_image_path, u.username FROM user_profiles up LEFT JOIN users u ON u.id = up.user_id WHERE up.user_id = :uid LIMIT 1");
    $pstmt->execute([':uid' => $userId]);
    $pinfo = $pstmt->fetch(PDO::FETCH_ASSOC);
    $profileImagePath = $pinfo['profile_image_path'] ?? null;
    $profileUsername = $pinfo['username'] ?? ($_SESSION['username'] ?? '');
} catch (PDOException $e) {
    $profileImagePath = null;
    $profileUsername = $_SESSION['username'] ?? '';
}

function redirect_clean()
{
    $params = $_GET;
    $query = $params ? '?' . http_build_query($params) : '';
    header("Location: savings.php{$query}");
    exit;
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = isset($_POST['id']) ? (int) $_POST['id'] : null;

    if ($action === 'add') {
        $amount           = !empty($_POST['amount']) ? (float) $_POST['amount'] : null;
        $category_id      = !empty($_POST['category_id']) ? (int) $_POST['category_id'] : null;
        $description      = trim($_POST['description'] ?? '');
        $date             = !empty($_POST['date']) ? $_POST['date'] : null;

        if ($amount !== null) {
            $stmt = $pdo->prepare("
                INSERT INTO savings (user_id, amount_saved, category_id, description, date)
                VALUES (:uid, :amount, :category_id, :description, :date)
            ");
            $stmt->execute([
                ':uid' => $userId,
                ':amount' => $amount,
                ':category_id' => $category_id,
                ':description' => $description,
                ':date' => $date,
            ]);
        }
        redirect_clean();
    }

    if ($action === 'delete' && $id) {
        $stmt = $pdo->prepare("DELETE FROM savings WHERE id = :id AND user_id = :uid");
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        redirect_clean();
    }

    if ($action === 'edit' && $id) {
        $amount           = !empty($_POST['amount']) ? (float) $_POST['amount'] : null;
        $category_id      = !empty($_POST['category_id']) ? (int) $_POST['category_id'] : null;
        $description      = trim($_POST['description'] ?? '');
        $date             = !empty($_POST['date']) ? $_POST['date'] : null;

        if ($amount !== null) {
            $stmt = $pdo->prepare("
                UPDATE savings
                SET amount_saved = :amount, category_id = :category_id, description = :description, date = :date
                WHERE id = :id AND user_id = :uid
            ");
            $stmt->execute([
                ':amount' => $amount,
                ':category_id' => $category_id,
                ':description' => $description,
                ':date' => $date,
                ':id' => $id,
                ':uid' => $userId,
            ]);
        }
        redirect_clean();
    }
}

// Savings Categories
$savingsCategories = ['Emergency Fund', 'Investments', 'Others'];
$savingsCategoryMap = [4 => 'Emergency Fund', 5 => 'Investments', 6 => 'Others'];

// Filters
$categoryFilter = $_GET['category'] ?? '';
$search         = trim($_GET['q'] ?? '');
$currentPage    = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$itemsPerPage   = 10;

// Build WHERE clause
$where = ["user_id = :uid"];
$params = [':uid' => $userId];

if ($search !== '') {
    $searchValue = "%$search%";
    $where[] = "(description LIKE :search_desc OR CAST(amount_saved AS CHAR) LIKE :search_amount OR DATE_FORMAT(date, '%Y-%m-%d') LIKE :search_date)";
    $params[':search_desc'] = $searchValue;
    $params[':search_amount'] = $searchValue;
    $params[':search_date'] = $searchValue;
}

if ($categoryFilter !== '') {
    $where[] = "category_id = :category";
    $params[':category'] = (int)$categoryFilter;
}

$whereClause = implode(' AND ', $where);

// Get total count
$countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM savings WHERE $whereClause");
foreach ($params as $key => $value) {
    $countStmt->bindValue($key, $value);
}
$countStmt->execute();
$totalItems = (int) $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
$totalPages = ceil($totalItems / $itemsPerPage);

if ($currentPage < 1) $currentPage = 1;
if ($currentPage > $totalPages && $totalPages > 0) $currentPage = $totalPages;

$offset = ($currentPage - 1) * $itemsPerPage;

// Fetch savings
$stmt = $pdo->prepare("
    SELECT id, amount_saved as amount, description, date, category_id
    FROM savings
    WHERE $whereClause
    ORDER BY date DESC
    LIMIT :limit OFFSET :offset
");
$stmt->bindValue(':limit', $itemsPerPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$savingsList = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Format dates for display
foreach ($savingsList as &$item) {
    if ($item['date']) {
        $dateObj = new DateTime($item['date']);
        $item['formatted_date'] = $dateObj->format('F j, Y');
    }
}
unset($item);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finances - Savings</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/sidebar.css">
    <link rel="stylesheet" href="../css/finances.css">
</head>

<body>
    <div class="layout">
        <?php include '../html/sidebar.html'; ?>

        <div class="content">
            <!-- Page Header -->
            <div class="page-header">
                <div class="title-block">
                    <h1>Finances</h1>
                    <p class="subtitle">Small steps lead to big financial freedom.</p>
                </div>
                <div class="search-filter">
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" id="search-input" placeholder="Search description, amount, date...">
                        <button type="button" id="clear-search" class="clear-btn" style="display: none;" title="Clear search">
                            <i class="bi bi-x-circle-fill"></i>
                        </button>
                    </div>
                    <button class="btn primary" id="filter-btn"><i class="bi bi-funnel"></i> Filter</button>
                    <?php if ($categoryFilter): ?>
                        <a href="savings.php" class="btn primary" style="text-decoration: none;"><i class="bi bi-x-circle"></i> Clear Filters</a>
                    <?php endif; ?>
                    <button class="btn primary" id="download-btn"><i class="bi bi-download"></i> Download</button>
                </div>
                <div class="avatar-pill">
                    <?php if (!empty($profileImagePath)): ?>
                        <img src="../resources/<?php echo htmlspecialchars($profileImagePath); ?>" alt="Avatar" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;display:block;">
                    <?php else: ?>
                        <span style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;color:#fff;font-weight:700;">
                            <?php echo htmlspecialchars(mb_substr($profileUsername ?? '', 0, 1)); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tabs -->
            <div class="tabs-section">
                <div class="tabs">
                    <a href="expense.php" class="tab">
                        <i class="bi bi-receipt"></i>
                        <span>Expense</span>
                    </a>
                    <a href="savings.php" class="tab active">
                        <i class="bi bi-piggy-bank"></i>
                        <span>Savings</span>
                    </a>
                </div>
                <button class="btn primary" id="toggle-add">
                    <i class="bi bi-plus"></i> Add Savings
                </button>
            </div>

            <!-- Table Card -->
            <div class="card">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Amount Saved</th>
                            <th>Category</th>
                            <th>Description</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($savingsList)): ?>
                            <?php foreach ($savingsList as $item): ?>
                                <tr>
                                    <td>₽ <?php echo number_format($item['amount'], 2); ?></td>
                                    <td><span class="category-badge"><?php echo htmlspecialchars($savingsCategoryMap[$item['category_id']] ?? '-'); ?></span></td>
                                    <td><?php echo htmlspecialchars($item['description']); ?></td>
                                    <td><?php echo $item['formatted_date'] ?? ''; ?></td>
                                    <td>
                                        <div class="actions">
                                            <button class="btn" type="button" onclick="openEdit(<?php echo $item['id']; ?>, <?php echo htmlspecialchars(json_encode($item['amount']), ENT_QUOTES, 'UTF-8'); ?>, <?php echo $item['category_id']; ?>, '<?php echo htmlspecialchars($item['description']); ?>', '<?php echo $item['date'] ?? ''; ?>')">
                                                <i class="bi bi-pencil"></i> Edit
                                            </button>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo $item['id']; ?>">
                                                <button type="button" class="btn" onclick="setDeleteId(<?php echo $item['id']; ?>)" data-bs-toggle="modal" data-bs-target="#deleteModal">
                                                    <i class="bi bi-trash"></i> Delete
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; padding: 40px; color: #8b7ba5;">No savings found</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="footer">
                <span>Page <?php echo $currentPage; ?> of <?php echo max(1, $totalPages); ?></span>
                <?php if ($currentPage > 1): ?>
                    <a href="?page=<?php echo $currentPage - 1; ?><?php echo $search ? '&q=' . urlencode($search) : ''; ?><?php echo $categoryFilter ? '&category=' . urlencode($categoryFilter) : ''; ?>" class="btn-pag">← Previous</a>
                <?php endif; ?>
                <?php if ($currentPage < $totalPages): ?>
                    <a href="?page=<?php echo $currentPage + 1; ?><?php echo $search ? '&q=' . urlencode($search) : ''; ?><?php echo $categoryFilter ? '&category=' . urlencode($categoryFilter) : ''; ?>" class="btn-pag">Next →</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Add/Edit Savings Modal -->
    <div class="modal fade" id="addItemModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Savings</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="add-form">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Amount Saved</label>
                            <input type="number" class="form-control" name="amount" placeholder="0.00" step="0.01" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Category</label>
                            <select class="form-select" name="category_id">
                                <option value="">Select category</option>
                                <option value="4">Emergency Fund</option>
                                <option value="5">Investments</option>
                                <option value="6">Others</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <input type="text" class="form-control" name="description" placeholder="Enter description">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Date</label>
                            <input type="date" class="form-control" name="date" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Savings</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal fade" id="editItemModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Savings</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="edit-form">
                    <input type="hidden" name="action" value="edit">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Amount Saved</label>
                            <input type="number" class="form-control" name="amount" id="edit-amount" placeholder="0.00" step="0.01" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Category</label>
                            <select class="form-select" name="category_id" id="edit-category-id">
                                <option value="">Select category</option>
                                <option value="4">Emergency Fund</option>
                                <option value="5">Investments</option>
                                <option value="6">Others</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <input type="text" class="form-control" name="description" id="edit-description" placeholder="Enter description">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Date</label>
                            <input type="date" class="form-control" name="date" id="edit-date">
                        </div>
                        <input type="hidden" name="id" id="edit-id">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Filter Modal -->
    <div class="modal fade" id="filterModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Filter Savings</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="filter-form" method="GET">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Category</label>
                            <select class="form-select" name="category" id="filter-category">
                                <option value="">All Categories</option>
                                <option value="4">Emergency Fund</option>
                                <option value="5">Investments</option>
                                <option value="6">Others</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Apply Filter</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Delete Savings</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete this savings entry? This action cannot be undone.</p>
                </div>
                <div class="modal-footer">
                    <form method="POST" id="delete-form">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" id="delete-id">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn" style="background-color: #E57373; color: white; border: none;">Delete</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function setDeleteId(id) {
            document.getElementById('delete-id').value = id;
        }

        function openEdit(id, amount, categoryId, description, date) {
            document.getElementById('edit-id').value = id;
            document.getElementById('edit-amount').value = amount;
            document.getElementById('edit-category-id').value = categoryId;
            document.getElementById('edit-description').value = description;
            document.getElementById('edit-date').value = date;
            const editModal = new bootstrap.Modal(document.getElementById('editItemModal'));
            editModal.show();
        }

        document.addEventListener('DOMContentLoaded', function() {
            // Set default date to today in add form
            const addForm = document.getElementById('add-form');
            if (addForm) {
                const dateInput = addForm.querySelector('input[name="date"]');
                if (dateInput) {
                    const today = new Date().toISOString().split('T')[0];
                    dateInput.value = today;
                }
            }

            // Modal
            try {
                const addItemModal = new bootstrap.Modal(document.getElementById('addItemModal'));
                const toggleAdd = document.getElementById('toggle-add');
                if (toggleAdd) {
                    toggleAdd.addEventListener('click', () => {
                        addItemModal.show();
                    });
                }
            } catch (e) {
                console.error('Modal error:', e);
            }

            // Filter button
            const filterBtn = document.getElementById('filter-btn');
            if (filterBtn) {
                filterBtn.addEventListener('click', function() {
                    const filterModal = new bootstrap.Modal(document.getElementById('filterModal'));
                    filterModal.show();
                });
            }

            // Filter form submission
            const filterForm = document.getElementById('filter-form');
            if (filterForm) {
                filterForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const category = document.getElementById('filter-category').value;
                    const url = new URL(window.location);

                    if (category) url.searchParams.set('category', category);
                    else url.searchParams.delete('category');

                    url.searchParams.delete('page');
                    window.location = url.toString();
                });
            }

            // Search bar
            const searchInput = document.getElementById('search-input');
            const clearSearchBtn = document.getElementById('clear-search');

            if (searchInput) {
                // Show/hide clear button based on input value
                searchInput.addEventListener('input', function() {
                    if (this.value.trim()) {
                        clearSearchBtn.style.display = 'flex';
                    } else {
                        clearSearchBtn.style.display = 'none';
                    }
                });

                // Search on Enter key
                searchInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        const url = new URL(window.location);
                        url.searchParams.set('q', this.value);
                        url.searchParams.delete('page');
                        window.location = url.toString();
                    }
                });

                // Pre-populate and show clear button if there's already a search query
                const urlParams = new URLSearchParams(window.location.search);
                const currentSearch = urlParams.get('q');
                if (currentSearch) {
                    searchInput.value = currentSearch;
                    clearSearchBtn.style.display = 'flex';
                }
            }

            // Clear search button handler
            if (clearSearchBtn) {
                clearSearchBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    searchInput.value = '';
                    clearSearchBtn.style.display = 'none';
                    const url = new URL(window.location);
                    url.searchParams.delete('q');
                    url.searchParams.delete('page');
                    window.location = url.toString();
                });
            }

            // Download CSV
            const downloadBtn = document.getElementById('download-btn');
            if (downloadBtn) {
                downloadBtn.addEventListener('click', function() {
                    const url = new URL(window.location);
                    url.pathname = url.pathname.replace('savings.php', 'download-savings.php');
                    window.location = url.toString();
                });
            }
        });
    </script>
</body>

</html>