<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/analytics.php';
require_once __DIR__ . '/../includes/admin_ui.php';

require_admin_login();

// --- Handle approve / reject / delete action ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $vendor_id = (int)($_POST['vendor_id'] ?? 0);
    $action    = $_POST['action'] ?? '';

    if ($action === 'delete' && $vendor_id > 0) {

        // Check if this vendor's products appear in any customer request history.
        // If so, we block the delete - removing them would corrupt past order records.
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM quote_items qi
             JOIN vendor_products vp ON vp.id = qi.product_id
             WHERE vp.vendor_id = ?"
        );
        $stmt->execute([$vendor_id]);
        $has_order_history = $stmt->fetchColumn() > 0;

        if ($has_order_history) {
            set_flash('danger', 'This vendor has past customer orders on record and can\'t be deleted. Reject them instead to hide their listings.');
        } else {
            // Gather every file this vendor owns, so we can clean them up after the DB delete
            $files_to_delete = [];

            $stmt = $pdo->prepare("SELECT business_card_url FROM vendors WHERE id = ?");
            $stmt->execute([$vendor_id]);
            $card = $stmt->fetchColumn();
            if ($card) $files_to_delete[] = $card;

            $stmt = $pdo->prepare("SELECT image_url FROM vendor_products WHERE vendor_id = ? AND image_url IS NOT NULL");
            $stmt->execute([$vendor_id]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $url) $files_to_delete[] = $url;

            $stmt = $pdo->prepare(
                "SELECT pg.image_url FROM product_gallery pg
                 JOIN vendor_products vp ON vp.id = pg.product_id
                 WHERE vp.vendor_id = ?"
            );
            $stmt->execute([$vendor_id]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $url) $files_to_delete[] = $url;

            // Deleting the vendor cascades to vendor_products, which cascades to
            // product_gallery and reviews (all set up with ON DELETE CASCADE)
            $pdo->prepare("DELETE FROM vendors WHERE id = ?")->execute([$vendor_id]);

            foreach ($files_to_delete as $url) {
                $path = __DIR__ . '/../' . $url;
                if (is_file($path)) {
                    unlink($path);
                }
            }

            set_flash('success', 'Vendor and all their listings have been permanently deleted.');
        }

        redirect('vendors.php' . (isset($_POST['return_filter']) && $_POST['return_filter'] !== ''
            ? '?status=' . urlencode($_POST['return_filter'])
            : ''));
    }

    // Only allow these two actions — anything else is ignored
    $allowed = ['approve' => 'approved', 'reject' => 'rejected'];

    if ($vendor_id > 0 && isset($allowed[$action])) {

        $new_status = $allowed[$action];

        $stmt = $pdo->prepare("UPDATE vendors SET status = ? WHERE id = ?");
        $stmt->execute([$new_status, $vendor_id]);

        set_flash('success', "Vendor has been {$new_status}.");
    } else {
        set_flash('danger', 'Invalid action.');
    }

    // Redirect back so a page refresh doesn't repeat the action
    redirect('vendors.php' . (isset($_POST['return_filter']) && $_POST['return_filter'] !== ''
        ? '?status=' . urlencode($_POST['return_filter'])
        : ''));
}

// --- Filter ---
$filter = $_GET['status'] ?? 'all';
$valid_filters = ['all', 'pending', 'approved', 'rejected'];
if (!in_array($filter, $valid_filters, true)) {
    $filter = 'all';
}

if ($filter === 'all') {
    $stmt = $pdo->query("SELECT * FROM vendors ORDER BY created_at DESC");
} else {
    $stmt = $pdo->prepare("SELECT * FROM vendors WHERE status = ? ORDER BY created_at DESC");
    $stmt->execute([$filter]);
}
$vendors = $stmt->fetchAll();

// CSV download of the vendors currently on screen (with their activity)
if (($_GET['csv'] ?? '') === '1') {
    $d = report_data($pdo, 'vendors', an_period_all());
    $rows = array_values(array_filter($d['rows'], function ($r) use ($filter) { return $filter === 'all' || $r[4] === $filter; }));
    csv_download('mahee-vendors-' . $filter . '-' . date('Y-m-d') . '.csv', $d['headers'], $rows);
}
$sv = sum_vendors($pdo);

// Badge colour per status
function status_badge($status) {
    $map = [
        'pending'  => 'warning',
        'approved' => 'success',
        'rejected' => 'danger',
    ];
    return $map[$status] ?? 'secondary';
}

$page_title = 'Manage Vendors';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="d-flex justify-content-between align-items-center mt-4 mb-3 flex-wrap gap-2">
    <h4 class="mb-0">Manage Vendors</h4>
    <?= admin_csv_button('vendors.php?status=' . urlencode($filter) . '&csv=1', 'Download CSV (' . count($vendors) . ')') ?>

    <div class="btn-group btn-group-sm">
        <?php foreach ($valid_filters as $f): ?>
            <a href="vendors.php?status=<?= e($f) ?>"
               class="btn btn-<?= $filter === $f ? 'dark' : 'outline-dark' ?>">
                <?= ucfirst($f) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php
admin_stat_tiles([
    ['Total vendors',     $sv['total'],    'All registrations', '', 'vendors.php?status=all'],
    ['Approved',          $sv['approved'], 'Visible to customers', 'good', 'vendors.php?status=approved'],
    ['Awaiting approval', $sv['pending'],  $sv['pending'] ? 'Needs your review' : 'All clear', $sv['pending'] ? 'warn' : 'good', 'vendors.php?status=pending'],
    ['Rejected',          $sv['rejected'], 'Hidden', 'mute', 'vendors.php?status=rejected'],
    ['Live products',     $sv['products'], 'From approved vendors', 'info'],
    ['Active (30 days)',  $sv['active30'], 'Vendors with requests', 'info'],
    ['Avg rating',        $sv['rating'] !== null ? e($sv['rating']) . ' <small>/ 5</small>' : '–', 'All product reviews', ''],
]);
admin_facts([
    ['Top vendor (30 days)', $sv['top'] ? $sv['top']['name'] . ' · ' . $sv['top']['n'] . ' requests' : '–'],
    ['Approved but no products yet', $sv['no_products']],
]);
?>
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Business</th>
                        <th>Owner</th>
                        <th>Contact</th>
                        <th>Registered</th>
                        <th>Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$vendors): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">
                            No vendors found.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($vendors as $v): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($v['business_name']) ?></td>
                            <td><?= e($v['owner_name']) ?: '<span class="text-muted">—</span>' ?></td>
                            <td class="small">
                                <?= e($v['email']) ?><br>
                                <span class="text-muted"><?= e($v['phone']) ?></span>
                            </td>
                            <td class="small text-muted">
                                <?= date('d M Y', strtotime($v['created_at'])) ?>
                            </td>
                            <td>
                                <span class="badge bg-<?= status_badge($v['status']) ?>">
                                    <?= ucfirst(e($v['status'])) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <?php if ($v['status'] !== 'approved'): ?>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="vendor_id" value="<?= (int)$v['id'] ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="return_filter" value="<?= e($filter === 'all' ? '' : $filter) ?>">
                                        <button class="btn btn-sm btn-success">Approve</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($v['status'] !== 'rejected'): ?>
                                    <form method="POST" class="d-inline"
                                          onsubmit="return confirm('Reject this vendor?');">
                                        <input type="hidden" name="vendor_id" value="<?= (int)$v['id'] ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="return_filter" value="<?= e($filter === 'all' ? '' : $filter) ?>">
                                        <button class="btn btn-sm btn-outline-danger">Reject</button>
                                    </form>
                                <?php endif; ?>

                                <form method="POST" class="d-inline"
                                      onsubmit="return confirm('Permanently delete &quot;<?= e(addslashes($v['business_name'])) ?>&quot; and all their products/photos? This cannot be undone.');">
                                    <input type="hidden" name="vendor_id" value="<?= (int)$v['id'] ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="return_filter" value="<?= e($filter === 'all' ? '' : $filter) ?>">
                                    <button class="btn btn-sm btn-danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
