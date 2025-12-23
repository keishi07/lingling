<?php
session_start();
require 'db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$search = $_GET['search'] ?? '';

// Pagination settings
$itemsPerPage = 9;
$currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

// Get total count for pagination
try {
    if ($search) {
        $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM notes WHERE user_id = :user_id AND (title LIKE :search_title OR note_text LIKE :search_text)");
        $searchTerm = "%{$search}%";
        $countStmt->bindParam(':search_title', $searchTerm, PDO::PARAM_STR);
        $countStmt->bindParam(':search_text', $searchTerm, PDO::PARAM_STR);
    } else {
        $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM notes WHERE user_id = :user_id");
    }
    $countStmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $countStmt->execute();
    $totalItems = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPages = max(1, ceil($totalItems / $itemsPerPage));
    $currentPage = min($currentPage, $totalPages);
    $offset = ($currentPage - 1) * $itemsPerPage;
} catch (PDOException $e) {
    $totalItems = 0;
    $totalPages = 1;
    $offset = 0;
}

// Fetch notes with pagination
try {
    if ($search) {
        $stmt = $pdo->prepare("SELECT * FROM notes WHERE user_id = :user_id AND (title LIKE :search_title OR note_text LIKE :search_text) ORDER BY updated_at DESC LIMIT :limit OFFSET :offset");
        $searchTerm = "%{$search}%";
        $stmt->bindParam(':search_title', $searchTerm, PDO::PARAM_STR);
        $stmt->bindParam(':search_text', $searchTerm, PDO::PARAM_STR);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM notes WHERE user_id = :user_id ORDER BY updated_at DESC LIMIT :limit OFFSET :offset");
    }
    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $itemsPerPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $notes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Failed to fetch notes: " . $e->getMessage();
    $notes = [];
}

// Handle Add/Update Note
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $noteId = $_POST['note_id'] ?? null;
        $title = $_POST['title'] ?? '';
        $noteText = $_POST['note_text'] ?? '';

        if (empty($title) || empty($noteText)) {
            $error = "Title and note text are required.";
        } else {
            try {
                if ($noteId) {
                    // Update existing note
                    $stmt = $pdo->prepare("UPDATE notes SET title = :title, note_text = :note_text WHERE id = :id AND user_id = :user_id");
                    $stmt->bindParam(':title', $title, PDO::PARAM_STR);
                    $stmt->bindParam(':note_text', $noteText, PDO::PARAM_STR);
                    $stmt->bindParam(':id', $noteId, PDO::PARAM_INT);
                    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
                    $stmt->execute();
                    $success = "Note updated successfully!";
                } else {
                    // Create new note
                    $stmt = $pdo->prepare("INSERT INTO notes (user_id, title, note_text) VALUES (:user_id, :title, :note_text)");
                    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
                    $stmt->bindParam(':title', $title, PDO::PARAM_STR);
                    $stmt->bindParam(':note_text', $noteText, PDO::PARAM_STR);
                    $stmt->execute();
                    $success = "Note created successfully!";
                }

                // Redirect to refresh with pagination
                header('Location: notes.php?page=' . $currentPage);
                exit();
            } catch (PDOException $e) {
                $error = "Failed to save note: " . $e->getMessage();
            }
        }
    } elseif ($action === 'delete') {
        $noteId = $_POST['note_id'] ?? null;

        if ($noteId) {
            try {
                $stmt = $pdo->prepare("DELETE FROM notes WHERE id = :id AND user_id = :user_id");
                $stmt->bindParam(':id', $noteId, PDO::PARAM_INT);
                $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
                $stmt->execute();
                $success = "Note deleted successfully!";

                // Redirect to refresh with pagination
                header('Location: notes.php?page=' . $currentPage);
                exit();
            } catch (PDOException $e) {
                $error = "Failed to delete note: " . $e->getMessage();
            }
        }
    }
}

// Get user profile picture (assuming it exists in your users table)
try {
    $stmt = $pdo->prepare("SELECT up.profile_image_path, u.username FROM user_profiles up LEFT JOIN users u ON u.id = up.user_id WHERE up.user_id = :user_id LIMIT 1");
    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $uRow = $stmt->fetch(PDO::FETCH_ASSOC);
    $profileImagePath = $uRow['profile_image_path'] ?? null;
    $profileUsername = $uRow['username'] ?? ($_SESSION['username'] ?? '');
} catch (PDOException $e) {
    $profileImagePath = null;
    $profileUsername = $_SESSION['username'] ?? '';
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notes - Lingling</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Quicksand:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/sidebar.css">
    <link rel="stylesheet" href="../css/notes.css">
</head>

<body>
    <div class="layout">
        <?php include '../html/sidebar.html'; ?>

        <main class="content">
            <header class="page-header">
                <div class="title-block">
                    <h1>Notes</h1>
                    <p class="subtitle">Write freely and gently.</p>
                </div>

                <form class="search-filter" method="GET" action="notes.php">
                    <div class="search-bar">
                        <i class="bi bi-search"></i>
                        <input type="text" name="search" placeholder="Search" value="<?php echo htmlspecialchars($search); ?>">
                        <?php if ($search): ?>
                            <a href="notes.php" class="clear-btn">
                                <i class="bi bi-x-circle"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                    <button class="btn primary" type="button" id="toggle-add"><i class="bi bi-plus"></i> New Note</button>
                    <div class="avatar-pill">
                        <?php if (!empty($profileImagePath)): ?>
                            <img src="../resources/<?php echo htmlspecialchars($profileImagePath); ?>" alt="Avatar" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;display:block;">
                        <?php else: ?>
                            <span style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;color:#fff;font-weight:700;">
                                <?php echo htmlspecialchars(mb_substr($profileUsername ?? '', 0, 1)); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </form>
            </header>

            <!-- Divider Line -->
            <div class="divider-line"></div>

            <!-- Notes Container -->
            <section class="notes-container">
                <!-- Notes Grid -->
                <div class="notes-grid">
                    <?php if (empty($notes)): ?>
                        <div class="empty-state">
                            <p>No notes yet. Create your first note!</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($notes as $note): ?>
                            <div class="note-card" data-note-id="<?php echo $note['id']; ?>" onclick="editNote(<?php echo htmlspecialchars(json_encode($note)); ?>)">
                                <h3><?php echo htmlspecialchars($note['title']); ?></h3>
                                <p><?php echo htmlspecialchars(substr($note['note_text'], 0, 100)); ?><?php echo strlen($note['note_text']) > 100 ? '...' : ''; ?></p>
                                <span class="note-date"><?php echo date('M d, Y', strtotime($note['updated_at'])); ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Pagination -->
            <div class="footer">
                <div style="display: flex; align-items: center; gap: 15px;">
                    <?php if ($currentPage > 1): ?>
                        <a href="?page=<?php echo $currentPage - 1; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>" style="padding: 6px 12px; border: 1px solid #B4A5C7; border-radius: 6px; background: transparent; color: #4F4369; text-decoration: none; font-size: 13px; font-weight: 500;">← Previous</a>
                    <?php endif; ?>

                    <span style="font-size: 13px; color: #4F4369; font-weight: 500;">Page <?php echo $currentPage; ?> of <?php echo $totalPages; ?></span>

                    <?php if ($currentPage < $totalPages): ?>
                        <a href="?page=<?php echo $currentPage + 1; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>" style="padding: 6px 12px; border: 1px solid #B4A5C7; border-radius: 6px; background: transparent; color: #4F4369; text-decoration: none; font-size: 13px; font-weight: 500;">Next →</a>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- Add/Edit Note Modal -->
    <div class="modal fade" id="noteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Note</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="notes.php" id="noteForm">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="note_id" id="note_id" value="">

                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="title" class="form-label">Title</label>
                            <input type="text" class="form-control" id="title" name="title" required>
                        </div>
                        <div class="mb-3">
                            <label for="note_text" class="form-label">Note</label>
                            <textarea class="form-control" id="note_text" name="note_text" rows="5" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-danger" id="deleteBtn" style="display: none;">Delete</button>
                        <button type="submit" class="btn primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const noteModal = new bootstrap.Modal(document.getElementById('noteModal'));
        const toggleAddBtn = document.getElementById('toggle-add');
        const noteForm = document.getElementById('noteForm');
        const deleteBtn = document.getElementById('deleteBtn');
        let currentNoteId = null;

        // Open modal for new note
        toggleAddBtn.addEventListener('click', () => {
            currentNoteId = null;
            document.querySelector('.modal-title').textContent = 'Add Note';
            noteForm.reset();
            document.getElementById('note_id').value = '';
            deleteBtn.style.display = 'none';
            noteModal.show();
        });

        // Edit note
        function editNote(note) {
            currentNoteId = note.id;
            document.querySelector('.modal-title').textContent = 'Edit Note';
            document.getElementById('note_id').value = note.id;
            document.getElementById('title').value = note.title;
            document.getElementById('note_text').value = note.note_text;
            deleteBtn.style.display = 'block';
            noteModal.show();
        }

        // Delete note
        deleteBtn.addEventListener('click', () => {
            if (confirm('Are you sure you want to delete this note?')) {
                noteForm.action = 'notes.php';
                document.querySelector('input[name="action"]').value = 'delete';
                noteForm.submit();
            }
        });

        // Form submission for save
        noteForm.addEventListener('submit', (e) => {
            if (deleteBtn.style.display === 'block') {
                e.preventDefault();
                document.querySelector('input[name="action"]').value = 'save';
                noteForm.submit();
            }
        });
    </script>
</body>

</html>