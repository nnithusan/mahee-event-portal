<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_vendor_logged_in()) {
    redirect('dashboard.php');
}

$errors = [];
$old    = ['business_name' => '', 'owner_name' => '', 'email' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $business_name = trim($_POST['business_name'] ?? '');
    $owner_name    = trim($_POST['owner_name'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $phone         = trim($_POST['phone'] ?? '');
    $password      = $_POST['password'] ?? '';
    $confirm       = $_POST['confirm_password'] ?? '';

    $old = compact('business_name', 'owner_name', 'email', 'phone');

    if ($business_name === '') {
        $errors[] = 'Business name is required.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email address is required.';
    }
    if ($phone === '') {
        $errors[] = 'Phone number is required.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare("SELECT id FROM vendors WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors[] = 'This email is already registered. Try logging in instead.';
        }
    }

    if (!$errors) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare(
            "INSERT INTO vendors (business_name, owner_name, email, phone, password, status)
             VALUES (?, ?, ?, ?, ?, 'pending')"
        );
        $stmt->execute([$business_name, $owner_name, $email, $phone, $hashed]);

        set_flash('success', 'Registration successful! Your account is pending admin approval. You will be able to log in once approved.');
        redirect('login.php');
    }
}

$page_title = 'Vendor Registration';
$auth_role  = 'Vendor Registration';
require_once __DIR__ . '/../includes/auth_header.php';
?>

<div class="card">
    <div class="card-body p-4">
        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <div class="mb-3">
                <label class="form-label">Business Name <span class="text-danger">*</span></label>
                <input type="text" name="business_name" class="form-control"
                       value="<?= e($old['business_name']) ?>" required>
            </div>

            <div class="mb-3">
                <label class="form-label">Owner Name</label>
                <input type="text" name="owner_name" class="form-control"
                       value="<?= e($old['owner_name']) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Email <span class="text-danger">*</span></label>
                <input type="email" name="email" class="form-control"
                       value="<?= e($old['email']) ?>" required>
            </div>

            <div class="mb-3">
                <label class="form-label">Phone <span class="text-danger">*</span></label>
                <input type="text" name="phone" class="form-control"
                       value="<?= e($old['phone']) ?>" required>
            </div>

            <div class="mb-3">
                <label class="form-label">Password <span class="text-danger">*</span></label>
                <input type="password" name="password" class="form-control" required>
                <div class="form-text">At least 6 characters.</div>
            </div>

            <div class="mb-4">
                <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                <input type="password" name="confirm_password" class="form-control" required>
            </div>

            <button type="submit" class="btn btn-brand w-100">Register</button>
        </form>

        <p class="text-center mt-3 mb-0 small">
            Already have an account? <a href="login.php">Login here</a>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/auth_footer.php'; ?>
