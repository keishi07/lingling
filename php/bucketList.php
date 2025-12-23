<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: ../html/login.html');
    exit;
}

require_once '../php/db.php'; // expects $pdo (PDO) connection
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
    header("Location: bucketList.php{$query}");
    exit;
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = isset($_POST['id']) ? (int) $_POST['id'] : null;

    if ($action === 'add') {
        $title       = trim($_POST['title'] ?? '');
        $category_id = !empty($_POST['category_id']) ? (int) $_POST['category_id'] : null;
        $target_date = !empty($_POST['target_date']) ? $_POST['target_date'] : null;

        if ($title !== '') {
            $stmt = $pdo->prepare("
                INSERT INTO bucket_items (user_id, title, category_id, target_date, is_completed)
                VALUES (:uid, :title, :cat, :target_date, 0)
            ");
            $stmt->execute([
                ':uid' => $userId,
                ':title' => $title,
                ':cat' => $category_id,
                ':target_date' => $target_date,
            ]);
        }
        redirect_clean();
    }

    if ($action === 'toggle' && $id) {
        $stmt = $pdo->prepare("UPDATE bucket_items SET is_completed = NOT is_completed WHERE id = :id AND user_id = :uid");
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        redirect_clean();
    }

    if ($action === 'delete' && $id) {
        $stmt = $pdo->prepare("DELETE FROM bucket_items WHERE id = :id AND user_id = :uid");
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        redirect_clean();
    }

    if ($action === 'edit' && $id) {
        $title       = trim($_POST['title'] ?? '');
        $category_id = !empty($_POST['category_id']) ? (int) $_POST['category_id'] : null;
        $target_date = !empty($_POST['target_date']) ? $_POST['target_date'] : null;

        if ($title !== '') {
            $stmt = $pdo->prepare("
                UPDATE bucket_items
                SET title = :title, category_id = :cat, target_date = :target_date
                WHERE id = :id AND user_id = :uid
            ");
            $stmt->execute([
                ':title' => $title,
                ':cat' => $category_id,
                ':target_date' => $target_date,
                ':id' => $id,
                ':uid' => $userId,
            ]);
        }
        redirect_clean();
    }
}

// Fetch categories
$categories = [];
$catStmt = $pdo->query("SELECT id, name FROM bucket_categories ORDER BY name");
if ($catStmt) $categories = $catStmt->fetchAll(PDO::FETCH_ASSOC);

// Filters
$status     = $_GET['status'] ?? 'all';       // all | completed | unfinished
$categoryId = $_GET['category'] ?? '';
$search     = trim($_GET['q'] ?? '');

// Handle unified filter parameter
if (!empty($_GET['filters'])) {
    $filterValue = $_GET['filters'];
    if (strpos($filterValue, 'status=') === 0) {
        $status = substr($filterValue, 7);
    } elseif (strpos($filterValue, 'category=') === 0) {
        $categoryId = substr($filterValue, 9);
    }
}

$where = ["bi.user_id = :uid"];
$params = [':uid' => $userId];

if ($status === 'completed') {
    $where[] = "bi.is_completed = 1";
} elseif ($status === 'unfinished') {
    $where[] = "bi.is_completed = 0";
}

if ($categoryId !== '') {
    $where[] = "bi.category_id = :cat";
    $params[':cat'] = (int) $categoryId;
}

if ($search !== '') {
    $where[] = "bi.title LIKE :search";
    $params[':search'] = '%' . $search . '%';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Get total count for pagination
$countSql = "SELECT COUNT(*) as total FROM bucket_items bi LEFT JOIN bucket_categories bc ON bc.id = bi.category_id $whereSql";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalItems = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];

// Pagination settings
$itemsPerPage = 12;
$currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$totalPages = max(1, ceil($totalItems / $itemsPerPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $itemsPerPage;

// Get paginated items
$sql = "
    SELECT bi.id, bi.title, bi.category_id, bi.target_date, bi.is_completed,
           bc.name AS category_name
    FROM bucket_items bi
    LEFT JOIN bucket_categories bc ON bc.id = bi.category_id
    $whereSql
    ORDER BY (bi.target_date IS NULL), bi.target_date ASC, bi.created_at DESC
    LIMIT :limit OFFSET :offset
";
$stmt = $pdo->prepare($sql);
$stmt->bindValue(':limit', $itemsPerPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title>Lingling - Bucket List</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@500;600;700&family=Quicksand:wght@500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/sidebar.css">
    <link rel="stylesheet" href="../css/bucketList.css?v=<?php echo time(); ?>">
</head>

<body>
    <div class="layout">
        <?php include '../html/sidebar.html'; ?>

        <main class="content">
            <header class="page-header">
                <div class="title-block">
                    <h1>Bucket List</h1>
                    <p class="subtitle">Dream it. Write it. Do it.</p>
                </div>

                <form class="search-filter" method="get">
                    <div class="search-bar">
                        <i class="fa fa-search" aria-hidden="true"></i>
                        <input type="text" name="q" placeholder="Search" value="<?php echo htmlspecialchars($search); ?>">
                    </div>

                    <select class="select" name="filters" aria-label="Filter" onchange="updateFilters(this)">
                        <optgroup label="Status">
                            <option value="status=all" <?php if ($status === 'all' && $categoryId === '') echo 'selected'; ?>>All</option>
                            <option value="status=completed" <?php if ($status === 'completed') echo 'selected'; ?>>Completed</option>
                            <option value="status=unfinished" <?php if ($status === 'unfinished') echo 'selected'; ?>>Unfinished</option>
                        </optgroup>
                        <optgroup label="Category">
                            <option value="category=" <?php if ($categoryId === '') echo 'selected'; ?>>All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="category=<?php echo $cat['id']; ?>" <?php if ($categoryId !== '' && (int)$categoryId === (int)$cat['id']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                    <button class="btn primary" type="button" id="toggle-add"><i class="fa fa-plus"></i> New Bucket List</button>
                    <div class="avatar-pill" aria-hidden="true">
                        <?php if (!empty($profileImagePath)): ?>
                            <img src="../resources/<?php echo htmlspecialchars($profileImagePath); ?>" alt="Avatar" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;display:block;">
                        <?php else: ?>
                            <span style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;color:#fff;font-weight:700;"><?php echo htmlspecialchars(mb_substr($profileUsername ?? '', 0, 1)); ?></span>
                        <?php endif; ?>
                    </div>
                </form>
            </header>

            <!-- Bootstrap Modal for Add Form -->
            <div class="modal fade" id="addItemModal" tabindex="-1" aria-labelledby="addItemModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="addItemModalLabel">New Bucket List Item</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <form id="add-form" method="post">
                            <div class="modal-body">
                                <input type="hidden" name="action" value="add">
                                <div class="mb-3">
                                    <label for="add-title" class="form-label">Title</label>
                                    <input type="text" class="form-control" id="add-title" name="title" placeholder="Enter title" required>
                                </div>
                                <div class="mb-3">
                                    <label for="add-category" class="form-label">Category</label>
                                    <select class="form-select" id="add-category" name="category_id">
                                        <option value="">Select a category</option>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="add-target" class="form-label">Target Date</label>
                                    <input type="date" class="form-control" id="add-target" name="target_date">
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary"><i class="fa fa-plus"></i> Add Item</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <section class="card">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width: 80px;">Checkbox</th>
                            <th>Title</th>
                            <th style="width: 160px;">Category</th>
                            <th style="width: 140px;">Target Date</th>
                            <th style="width: 150px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($items) === 0): ?>
                            <tr>
                                <td colspan="5">
                                    <div class="empty">No items yet. Add your first bucket list!</div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($items as $item): ?>
                                <tr>
                                    <td>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="id" value="<?php echo $item['id']; ?>">
                                            <input type="checkbox" aria-label="Mark complete"
                                                <?php if ($item['is_completed']) echo 'checked'; ?>
                                                onclick="this.form.submit();">
                                        </form>
                                    </td>
                                    <td>
                                        <?php echo htmlspecialchars($item['title']); ?>
                                    </td>
                                    <td>
                                        <?php
                                        $catName = $item['category_name'] ?? '';
                                        $catClass = strtolower($catName);
                                        if ($catName) {
                                            echo '<span class="category-badge ' . htmlspecialchars($catClass) . '">' . htmlspecialchars($catName) . '</span>';
                                        } else {
                                            echo '—';
                                        }
                                        ?>
                                    </td>
                                    <td><?php
                                        if ($item['target_date']) {
                                            $date = new DateTime($item['target_date']);
                                            echo $date->format('F j, Y');
                                        } else {
                                            echo '—';
                                        }
                                        ?></td>
                                    <td>
                                        <div class="actions">
                                            <!-- Edit: opens inline form via JS -->
                                            <button class="btn" type="button"
                                                onclick="openEdit(<?php echo $item['id']; ?>,
                                          '<?php echo htmlspecialchars(addslashes($item['title'])); ?>',
                                          '<?php echo $item['category_id']; ?>',
                                          '<?php echo $item['target_date']; ?>')">
                                                <i class="bi bi-pencil"></i> Edit
                                            </button>

                                            <button class="btn" type="button" data-bs-toggle="modal" data-bs-target="#deleteModal" onclick="setDeleteId(<?php echo $item['id']; ?>)"><i class="bi bi-trash"></i> Delete</button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>

            <div class="footer">
                <div style="display: flex; align-items: center; gap: 15px;">
                    <?php if ($currentPage > 1): ?>
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $currentPage - 1])); ?>" style="padding: 6px 12px; border: 1px solid #B4A5C7; border-radius: 6px; background: transparent; color: #4F4369; text-decoration: none; font-size: 13px; font-weight: 500; transition: all 0.2s ease;">← Previous</a>
                    <?php endif; ?>

                    <span style="font-size: 13px; color: #4F4369; font-weight: 500;">Page <?php echo $currentPage; ?> of <?php echo $totalPages; ?></span>

                    <?php if ($currentPage < $totalPages): ?>
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $currentPage + 1])); ?>" style="padding: 6px 12px; border: 1px solid #B4A5C7; border-radius: 6px; background: transparent; color: #4F4369; text-decoration: none; font-size: 13px; font-weight: 500; transition: all 0.2s ease;">Next →</a>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- Simple inline edit modal -->
    <div id="edit-modal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.25); align-items:center; justify-content:center; z-index:1050;">
        <div style="background:var(--white); padding:24px; border-radius:16px; min-width:360px; box-shadow:0 10px 30px rgba(79, 67, 105, 0.15); border: 1px solid rgba(220, 206, 249, 0.3);">
            <h5 style="margin: 0 0 16px 0; font-size: 16px; font-weight: 600; color: #4F4369; font-family: 'Quicksand', sans-serif;">Edit Bucket Item</h5>
            <form method="post" style="display: flex; flex-direction: column; gap: 12px;">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="edit-id">
                <input type="text" name="title" id="edit-title" placeholder="Item Title" required style="border: 1px solid #E0D5F0; border-radius: 8px; padding: 10px 12px; font-family: 'Poppins', sans-serif; font-size: 14px; color: #4F4369; background: #FAFBFC;">
                <select name="category_id" id="edit-category" style="border: 1px solid #E0D5F0; border-radius: 8px; padding: 10px 12px; font-family: 'Poppins', sans-serif; font-size: 14px; color: #4F4369; background: #FAFBFC;">
                    <option value="">Select Category</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="target_date" id="edit-target" style="border: 1px solid #E0D5F0; border-radius: 8px; padding: 10px 12px; font-family: 'Poppins', sans-serif; font-size: 14px; color: #4F4369; background: #FAFBFC;">
                <div style="display:flex; gap:8px; margin-top:12px;">
                    <button class="btn primary" type="submit" style="padding: 9px 16px; font-weight: 500; font-size: 13px; border-radius: 8px; border: 1px solid #B4A5C7; background: #B4A5C7; color: #FFFFFF; cursor: pointer; flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 4px; white-space: nowrap;">✓ Save</button>
                    <button class="btn" type="button" onclick="closeEdit()" style="padding: 9px 16px; font-weight: 500; font-size: 13px; border-radius: 8px; border: 1px solid #E0D5F0; background: #FAFBFC; color: #4F4369; cursor: pointer; flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 4px; white-space: nowrap;">✕ Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bootstrap Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="background: #FFFFFF; border: 1px solid rgba(220, 206, 249, 0.3); border-radius: 16px; box-shadow: 0 10px 30px rgba(79, 67, 105, 0.15);">
                <div class="modal-header" style="border: none; padding: 24px; padding-bottom: 16px;">
                    <h5 class="modal-title" id="deleteModalLabel" style="font-size: 16px; font-weight: 600; color: #4F4369; font-family: 'Quicksand', sans-serif;">Delete Item</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="padding: 16px 24px 24px 24px; color: #4F4369; font-size: 14px; font-family: 'Poppins', sans-serif;">
                    Are you sure you want to delete this item?
                </div>
                <div class="modal-footer" style="border: none; padding: 16px 24px; gap: 8px;">
                    <button type="button" class="btn" data-bs-dismiss="modal" style="padding: 9px 16px; font-weight: 500; font-size: 13px; border-radius: 8px; border: 1px solid #E0D5F0; background: #FAFBFC; color: #4F4369; cursor: pointer; font-family: 'Poppins', sans-serif; transition: all 0.2s ease;">Cancel</button>
                    <form method="post" style="display: inline;">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" id="delete-id">
                        <button type="submit" style="padding: 9px 16px; font-weight: 500; font-size: 13px; border-radius: 8px; border: 1px solid #E57373; background: #E57373; color: #FFFFFF; cursor: pointer; font-family: 'Poppins', sans-serif; transition: all 0.2s ease;">Delete</button>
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
        document.addEventListener('DOMContentLoaded', function() {
            // Handle unified filter dropdown
            window.updateFilters = function(select) {
                const filterValue = select.value;
                const url = new URL(window.location);

                // Clear existing filter params
                url.searchParams.delete('status');
                url.searchParams.delete('category');
                url.searchParams.delete('filters');

                // Add new filter param
                if (filterValue) {
                    url.searchParams.set('filters', filterValue);
                }

                window.location = url.toString();
            }

            // Bootstrap Modal for Add Item
            try {
                const addItemModal = new bootstrap.Modal(document.getElementById('addItemModal'));
                const toggleAdd = document.getElementById('toggle-add');
                if (toggleAdd) {
                    toggleAdd.addEventListener('click', () => {
                        addItemModal.show();
                    });
                }
            } catch (e) {
                console.error('Modal initialization error:', e);
            }

            const addForm = document.getElementById('add-form');
            if (addForm) {
                addForm.addEventListener('submit', function(e) {
                    // Let the form submit normally
                });
            }

            const editModal = document.getElementById('edit-modal');
            const editForm = editModal ? editModal.querySelector('form') : null;

            window.openEdit = function(id, title, categoryId, targetDate) {
                document.getElementById('edit-id').value = id;
                document.getElementById('edit-title').value = title;
                document.getElementById('edit-category').value = categoryId || '';
                // Convert from "Month Day, Year" format to YYYY-MM-DD for the date input
                if (targetDate) {
                    const date = new Date(targetDate);
                    const year = date.getFullYear();
                    const month = String(date.getMonth() + 1).padStart(2, '0');
                    const day = String(date.getDate()).padStart(2, '0');
                    document.getElementById('edit-target').value = `${year}-${month}-${day}`;
                } else {
                    document.getElementById('edit-target').value = '';
                }
                editModal.style.display = 'flex';
            }

            window.closeEdit = function() {
                editModal.style.display = 'none';
            }

            // Convert date format before form submission
            if (editForm) {
                editForm.addEventListener('submit', function(e) {
                    const dateInput = document.getElementById('edit-target');
                    if (dateInput.value) {
                        // Keep the date in YYYY-MM-DD format for database
                        // Don't convert it - the date input already has the correct format
                        const date = new Date(dateInput.value);
                        if (!isNaN(date.getTime())) {
                            const year = date.getFullYear();
                            const month = String(date.getMonth() + 1).padStart(2, '0');
                            const day = String(date.getDate()).padStart(2, '0');
                            dateInput.value = `${year}-${month}-${day}`;
                        }
                    }
                });
            }

            if (editModal) {
                editModal.addEventListener('click', (e) => {
                    if (e.target === editModal) window.closeEdit();
                });
            }
        });
    </script>
</body>

</html>