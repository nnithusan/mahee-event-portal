<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_vendor_logged_in()) {
    redirect('dashboard.php');
}

$errors = [];
$email  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $errors[] = 'Please enter both email and password.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare("SELECT * FROM vendors WHERE email = ?");
        $stmt->execute([$email]);
        $vendor = $stmt->fetch();

        if (!$vendor || !password_verify($password, $vendor['password'])) {
            $errors[] = 'Invalid email or password.';
        } elseif ($vendor['status'] === 'pending') {
            $errors[] = 'Your account is still awaiting admin approval.';
        } elseif ($vendor['status'] === 'rejected') {
            $errors[] = 'Your account application was not approved. Please contact us for details.';
        } else {
            session_regenerate_id(true);
            // Clear any admin session in this browser - a vendor login should
            // never leave a lingering admin session active alongside it.
            unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
            $_SESSION['vendor_id']   = $vendor['id'];
            $_SESSION['vendor_name'] = $vendor['business_name'];
            redirect('dashboard.php');
        }
    }
}

$page_title = 'Vendor Login';
$auth_role  = 'Vendor Login';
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
                <label class="form-label">Email</label>
                <input type="email" name="email" class="form-control"
                       value="<?= e($email) ?>" required autofocus>
            </div>

            <div class="mb-4">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" required>
            </div>

            <button type="submit" class="btn btn-brand w-100">Login</button>
        </form>

        <p class="text-center mt-3 mb-0 small">
            New vendor? <a href="register.php">Register here</a>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/auth_footer.php'; ?>
