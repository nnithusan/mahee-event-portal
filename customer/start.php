<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customers.php';

$pending = $_SESSION['pending_add'] ?? null;
$wanted  = $_SESSION['gate_return'] ?? null;
if (current_lead()) {
    unset($_SESSION['gate_return']);
    redirect($pending ? 'cart_add.php?resume=1' : ($wanted ?: 'index.php'));
}
// Opened directly with nothing to continue to: use the browsing page as default
if (!$pending && !$wanted) {
    $_SESSION['gate_return'] = $wanted = 'decor.php';
}

// Show which item they are about to add
$item_name = '';
$pid = (int)($pending['product_id'] ?? 0);
if ($pid > 0) {
    $s = $pdo->prepare("SELECT name FROM vendor_products WHERE id = ?");
    $s->execute([$pid]);
    $item_name = (string)$s->fetchColumn();
}

$errors = [];
$name = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    if ($name === '') $errors[] = 'Please enter your name.';
    if (!valid_phone($phone)) $errors[] = 'Please enter a valid phone number (digits only is fine).';

    if (!$errors) {
        $cid = customer_upsert($pdo, $name, $phone);
        set_current_lead($cid, $name, $phone);

        // Greet returning customers
        $s = $pdo->prepare("SELECT COUNT(*) FROM quote_requests WHERE customer_id = ?");
        $s->execute([$cid]);
        if ((int)$s->fetchColumn() > 0) {
            set_flash('success', 'Welcome back, ' . $name . '!');
        }
        if ($pending) {
            redirect('cart_add.php?resume=1');
        }
        unset($_SESSION['gate_return']);
        redirect($wanted ?: 'index.php');
    }
}

$page_title = 'Before we add it - Mahee Event Solutions';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .gate-wrap { max-width: 520px; margin: 36px auto 60px; }
    .gate-card { background:#fff; border:1px solid var(--panel-border); border-radius:20px; padding:30px; box-shadow:0 12px 34px rgba(22,18,12,.08); }
    .gate-ic { width:60px; height:60px; border-radius:18px; background:var(--gold-grad); display:grid; place-items:center; font-size:1.7rem; margin-bottom:14px; }
    .gate-card .form-control { border-radius:12px; padding:12px 14px; border:1.5px solid var(--panel-border); background:#fffdf8; }
    .gate-card .form-control:focus { border-color:var(--gold); box-shadow:0 0 0 .2rem rgba(233,185,78,.25); }
    .gate-item { background:#fff7de; border:1px dashed var(--gold); border-radius:12px; padding:10px 14px; font-size:.92rem; margin-bottom:18px; }
</style>

<div class="gate-wrap">
    <div class="gate-card">
        <div class="gate-ic">👋</div>
        <h3 class="mb-1"><?= $item_name !== '' ? 'Just two quick details' : 'Welcome! Two quick details' ?></h3>
        <p class="text-muted">So our team can reach you about your event, and we can pick up where you left off next time. You only need to enter this once.</p>

        <?php if ($item_name !== ''): ?>
            <div class="gate-item">Adding to your request: <b><?= e($item_name) ?></b></div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="alert alert-danger"><?php foreach ($errors as $er) echo '<div>' . e($er) . '</div>'; ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
            <div class="mb-3">
                <label class="form-label fw-semibold">Your name</label>
                <input type="text" name="name" class="form-control" value="<?= e($name) ?>" placeholder="Full name" maxlength="150" required autofocus>
            </div>
            <div class="mb-4">
                <label class="form-label fw-semibold">Phone number</label>
                <input type="tel" name="phone" class="form-control" value="<?= e($phone) ?>" placeholder="(416) 555-0123" maxlength="30" required>
            </div>
            <button type="submit" class="btn btn-brand btn-lg w-100">Continue &rarr;</button>
        </form>
        <p class="small text-muted text-center mt-3 mb-0">We only use your details to contact you about your request.</p>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
