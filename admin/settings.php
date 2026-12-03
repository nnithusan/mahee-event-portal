<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin_login();

$admin_id = $_SESSION['admin_id'];

$stmt = $pdo->prepare("SELECT * FROM admin_users WHERE id = ?");
$stmt->execute([$admin_id]);
$admin = $stmt->fetch();

$errors = [];
$old = ['name' => $admin['name'], 'email' => $admin['email']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name             = trim($_POST['name'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $current_password = $_POST['current_password'] ?? '';
    $new_password     = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $old = compact('name', 'email');

    // --- Validation ---
    if ($name === '') {
        $errors[] = 'Name is required.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email is required.';
    }

    // Current password is always required, to confirm it's really you
    if ($current_password === '' || !password_verify($current_password, $admin['password'])) {
        $errors[] = 'Current password is incorrect.';
    }

    // New password is optional - only validate if they're trying to change it
    $changing_password = ($new_password !== '' || $confirm_password !== '');
    if ($changing_password) {
        if (strlen($new_password) < 6) {
            $errors[] = 'New password must be at least 6 characters.';
        }
        if ($new_password !== $confirm_password) {
            $errors[] = 'New passwords do not match.';
        }
    }

    // Check email isn't already used by another admin
    if (!$errors) {
        $stmt = $pdo->prepare("SELECT id FROM admin_users WHERE email = ? AND id != ?");
        $stmt->execute([$email, $admin_id]);
        if ($stmt->fetch()) {
            $errors[] = 'This email is already in use by another admin account.';
        }
    }

    // --- Save ---
    if (!$errors) {
        if ($changing_password) {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE admin_users SET name = ?, email = ?, password = ? WHERE id = ?");
            $stmt->execute([$name, $email, $hashed, $admin_id]);
        } else {
            $stmt = $pdo->prepare("UPDATE admin_users SET name = ?, email = ? WHERE id = ?");
            $stmt->execute([$name, $email, $admin_id]);
        }

        $_SESSION['admin_name'] = $name;
        set_flash('success', 'Account settings updated successfully.');
        redirect('settings.php');
    }
}

$page_title = 'Account Settings';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="row mt-4">
    <div class="col-lg-6">
        <h4 class="mb-3">Account Settings</h4>

        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body p-4">
                <form method="POST" novalidate>
                    <div class="mb-3">
                        <label class="form-label">Name</label>
                        <input type="text" name="name" class="form-control" value="<?= e($old['name']) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" value="<?= e($old['email']) ?>" required>
                        <div class="form-text">You'll use this new email to log in next time.</div>
                    </div>

                    <hr class="my-4">

                    <h6 class="mb-3">Change Password <span class="text-muted small fw-normal">(optional)</span></h6>

                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <input type="password" name="new_password" class="form-control">
                        <div class="form-text">Leave blank to keep your current password.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control">
                    </div>

                    <hr class="my-4">

                    <div class="mb-4">
                        <label class="form-label">Current Password <span class="text-danger">*</span></label>
                        <input type="password" name="current_password" class="form-control" required>
                        <div class="form-text">Required to confirm any changes above.</div>
                    </div>

                    <button type="submit" class="btn btn-brand w-100">Save Changes</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
