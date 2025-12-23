<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../html/login.html');
    exit;
}

$userId = $_SESSION['user_id'];
$success = '';
$error = '';

// Fetch user data from users table
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :uid");
    $stmt->bindParam(':uid', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Failed to fetch user data.";
    $user = [];
}

// Fetch profile data from user_profiles table
try {
    $stmt = $pdo->prepare("SELECT * FROM user_profiles WHERE user_id = :uid");
    $stmt->bindParam(':uid', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $profile = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$profile) {
        $profile = []; // No profile yet
    }
} catch (PDOException $e) {
    $profile = [];
}

// Profile icons available
$profileIcons = [
    'tororo.png',
    'goat.png',
    'turtle.png',
    'bee.png',
    'bunny.png',
    'frog.png',
    'cow.png',
    'chicken.png'
];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $nickname = trim($_POST['nickname'] ?? '');
        $fullName = trim($_POST['full_name'] ?? '');
        $bio = trim($_POST['bio'] ?? '');
        $age = !empty($_POST['age']) ? (int)$_POST['age'] : null;
        $gender = trim($_POST['gender'] ?? 'prefer_not_to_say');
        $address = trim($_POST['address'] ?? '');
        $birthday = !empty($_POST['birthday']) ? $_POST['birthday'] : null;
        $profileIcon = trim($_POST['profile_icon'] ?? '');

        try {
            // Check if profile exists
            $checkStmt = $pdo->prepare("SELECT user_id FROM user_profiles WHERE user_id = :uid");
            $checkStmt->bindParam(':uid', $userId, PDO::PARAM_INT);
            $checkStmt->execute();
            $exists = $checkStmt->fetch();

            if ($exists) {
                // Update existing profile
                $stmt = $pdo->prepare("
                    UPDATE user_profiles SET 
                        nickname = :nickname,
                        full_name = :full_name,
                        bio = :bio,
                        age = :age,
                        gender = :gender,
                        address = :address,
                        birthday = :birthday,
                        profile_image_path = :profile_icon
                    WHERE user_id = :uid
                ");
            } else {
                // Insert new profile
                $stmt = $pdo->prepare("
                    INSERT INTO user_profiles (user_id, nickname, full_name, bio, age, gender, address, birthday, profile_image_path)
                    VALUES (:uid, :nickname, :full_name, :bio, :age, :gender, :address, :birthday, :profile_icon)
                ");
            }

            $stmt->execute([
                ':nickname' => $nickname ?: null,
                ':full_name' => $fullName ?: null,
                ':bio' => $bio ?: null,
                ':age' => $age,
                ':gender' => $gender ?: 'prefer_not_to_say',
                ':address' => $address ?: null,
                ':birthday' => $birthday,
                ':profile_icon' => $profileIcon ?: null,
                ':uid' => $userId
            ]);

            $success = "Profile updated successfully!";

            // Refresh profile data
            $stmt = $pdo->prepare("SELECT * FROM user_profiles WHERE user_id = :uid");
            $stmt->bindParam(':uid', $userId, PDO::PARAM_INT);
            $stmt->execute();
            $profile = $stmt->fetch(PDO::FETCH_ASSOC);

            // Update session username if nickname changed
            if ($nickname) {
                $_SESSION['username'] = $nickname;
            }
        } catch (PDOException $e) {
            $error = "Failed to update profile: " . $e->getMessage();
        }
    }
}

// Format member since date
$memberSince = isset($user['created_at']) ? date('M d, Y', strtotime($user['created_at'])) : 'N/A';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - Lingling</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Quicksand:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/sidebar.css">
    <link rel="stylesheet" href="../css/settings.css">
</head>

<body>
    <div class="layout">
        <?php include '../html/sidebar.html'; ?>

        <main class="content">
            <!-- Page Title -->
            <div class="page-title">
                <h1>Settings</h1>
            </div>

            <!-- Settings Card -->
            <div class="container">
                <div class="settings-card">
                    <!-- Edit Profile Button -->
                    <div class="edit-btn-wrapper">
                        <button type="button" class="btn edit-profile-btn" id="editProfileBtn">
                            <i class="bi bi-pencil"></i> Edit Profile
                        </button>
                    </div>

                    <!-- Profile Picture - Overlapping top left -->
                    <div class="profile-picture">
                        <?php if (!empty($profile['profile_image_path'])): ?>
                            <img src="../resources/<?php echo htmlspecialchars($profile['profile_image_path']); ?>" alt="Profile">
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="settings.php" id="profileForm">
                        <input type="hidden" name="action" value="update_profile">
                        <input type="hidden" name="profile_icon" id="selectedIcon" value="<?php echo htmlspecialchars($profile['profile_image_path'] ?? ''); ?>">

                        <div class="card-content">
                            <!-- Main Section -->
                            <div class="main-section">
                                <!-- Username Header -->
                                <div class="user-header">
                                    <h2 class="username"><?php echo htmlspecialchars($profile['full_name'] ?? $user['username'] ?? 'User'); ?></h2>
                                </div>

                                <!-- Personalization Form -->
                                <div class="personalization">
                                    <h3>Personalization</h3>

                                    <div class="form-row">
                                        <div class="form-group">
                                            <label>What should Lingling call you?</label>
                                            <input type="text" name="nickname" class="form-input"
                                                value="<?php echo htmlspecialchars($profile['nickname'] ?? ''); ?>" disabled>
                                        </div>
                                        <div class="form-group">
                                            <label>About Me</label>
                                            <input type="text" name="bio" class="form-input"
                                                value="<?php echo htmlspecialchars($profile['bio'] ?? ''); ?>" disabled>
                                        </div>
                                    </div>

                                    <div class="form-row">
                                        <div class="form-group fullname-group">
                                            <label>Full Name</label>
                                            <input type="text" name="full_name" class="form-input"
                                                value="<?php echo htmlspecialchars($profile['full_name'] ?? ''); ?>" disabled>
                                        </div>
                                        <div class="form-group address-group">
                                            <label>Address</label>
                                            <input type="text" name="address" class="form-input"
                                                value="<?php echo htmlspecialchars($profile['address'] ?? ''); ?>" disabled>
                                        </div>
                                    </div>

                                    <div class="form-row">
                                        <div class="form-group member-since-group">
                                            <label>Member Since</label>
                                            <div class="member-since"><?php echo $memberSince; ?></div>
                                        </div>
                                        <div class="form-group gender-group">
                                            <label>Gender</label>
                                            <select name="gender" class="form-input" disabled>
                                                <option value="prefer_not_to_say" <?php echo ($profile['gender'] ?? '') === 'prefer_not_to_say' ? 'selected' : ''; ?>>Prefer not to say</option>
                                                <option value="male" <?php echo ($profile['gender'] ?? '') === 'male' ? 'selected' : ''; ?>>Male</option>
                                                <option value="female" <?php echo ($profile['gender'] ?? '') === 'female' ? 'selected' : ''; ?>>Female</option>
                                                <option value="other" <?php echo ($profile['gender'] ?? '') === 'other' ? 'selected' : ''; ?>>Other</option>
                                            </select>
                                        </div>
                                        <div class="form-group small">
                                            <label>Age</label>
                                            <input type="number" name="age" class="form-input"
                                                value="<?php echo htmlspecialchars($profile['age'] ?? ''); ?>" disabled>
                                        </div>
                                        <div class="form-group">
                                            <label>Birthdate</label>
                                            <input type="date" name="birthday" class="form-input"
                                                value="<?php echo htmlspecialchars($profile['birthday'] ?? ''); ?>" disabled>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Right Section: Profile Icons -->
                            <div class="icons-section">
                                <h3>Profile Icon</h3>
                                <p>Choose a cute icon</p>
                                <div class="icon-grid">
                                    <?php
                                    $iconColors = [
                                        'tororo.png' => '#e8dff0',
                                        'goat.png' => '#f5f0e0',
                                        'turtle.png' => '#f5e6a3',
                                        'bee.png' => '#d4f0e0',
                                        'bunny.png' => '#f8e0e8',
                                        'frog.png' => '#d0f0d0',
                                        'cow.png' => '#f0e8f0',
                                        'chicken.png' => '#ffecd0'
                                    ];
                                    foreach ($profileIcons as $icon):
                                        $bgColor = $iconColors[$icon] ?? '#f0e8f8';
                                    ?>
                                        <div class="icon-option <?php echo ($profile['profile_image_path'] ?? '') === $icon ? 'selected' : ''; ?>"
                                            data-icon="<?php echo $icon; ?>"
                                            style="background-color: <?php echo $bgColor; ?>;">
                                            <img src="../resources/<?php echo $icon; ?>" alt="<?php echo pathinfo($icon, PATHINFO_FILENAME); ?>">
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Save Button (hidden by default) -->
                        <div class="save-btn-wrapper" style="display: none;">
                            <button type="submit" class="btn save-btn">
                                <i class="bi bi-check"></i> Save Changes
                            </button>
                            <button type="button" class="btn cancel-btn" id="cancelBtn">
                                <i class="bi bi-x"></i> Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($success): ?>
                <div class="alert alert-success" id="successAlert"><?php echo $success; ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const editBtn = document.getElementById('editProfileBtn');
        const cancelBtn = document.getElementById('cancelBtn');
        const saveBtnWrapper = document.querySelector('.save-btn-wrapper');
        const formInputs = document.querySelectorAll('.form-input');
        const iconOptions = document.querySelectorAll('.icon-option');
        const selectedIconInput = document.getElementById('selectedIcon');
        let isEditing = false;

        // Toggle edit mode
        editBtn.addEventListener('click', () => {
            isEditing = !isEditing;
            formInputs.forEach(input => input.disabled = !isEditing);
            saveBtnWrapper.style.display = isEditing ? 'flex' : 'none';
            editBtn.innerHTML = isEditing ? '<i class="bi bi-x"></i> Cancel' : '<i class="bi bi-pencil"></i> Edit Profile';

            if (isEditing) {
                iconOptions.forEach(opt => opt.classList.add('selectable'));
            } else {
                iconOptions.forEach(opt => opt.classList.remove('selectable'));
            }
        });

        // Cancel editing
        cancelBtn.addEventListener('click', () => {
            isEditing = false;
            formInputs.forEach(input => input.disabled = true);
            saveBtnWrapper.style.display = 'none';
            editBtn.innerHTML = '<i class="bi bi-pencil"></i> Edit Profile';
            iconOptions.forEach(opt => opt.classList.remove('selectable'));
            // Reset form
            document.getElementById('profileForm').reset();
        });

        // Icon selection
        iconOptions.forEach(option => {
            option.addEventListener('click', () => {
                if (!isEditing) return;

                iconOptions.forEach(opt => opt.classList.remove('selected'));
                option.classList.add('selected');
                selectedIconInput.value = option.dataset.icon;

                // Update profile picture preview
                const profilePic = document.querySelector('.profile-picture');
                profilePic.innerHTML = `<img src="../resources/${option.dataset.icon}" alt="Profile">`;
            });
        });

        // Auto-hide success alert after 1.5 seconds
        const successAlert = document.getElementById('successAlert');
        if (successAlert) {
            setTimeout(() => {
                successAlert.style.display = 'none';
            }, 1500);
        }
    </script>
</body>

</html>