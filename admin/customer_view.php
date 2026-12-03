<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customers.php';
require_once __DIR__ . '/../includes/decor_models.php';

require_admin_login();
customers_ensure_schema($pdo);

$id = (int)($_GET['id'] ?? 0);

// Save private admin notes
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'notes') {
    $id = (int)($_POST['id'] ?? 0);
    $pdo->prepare("UPDATE customers SET admin_notes = ? WHERE id = ?")
        ->execute([trim($_POST['admin_notes'] ?? '') ?: null, $id]);
    set_flash('success', 'Notes saved.');
    redirect('customer_view.php?id=' . $id);
}

$stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$id]);
$c = $stmt->fetch();
if (!$c) {
    set_flash('danger', 'Customer not found.');
    redirect('customers.php');
}

$stmt = $pdo->prepare("SELECT * FROM quote_requests WHERE customer_id = ? ORDER BY created_at DESC, id DESC");
$stmt->execute([$id]);
$requests = $stmt->fetchAll();

// Items per request
$items_by_request = [];
if ($requests) {
    $ids = array_column($requests, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $s = $pdo->prepare(
        "SELECT qi.request_id, qi.quantity, vp.name, v.business_name
         FROM quote_items qi
         JOIN vendor_products vp ON vp.id = qi.product_id
         JOIN vendors v ON v.id = vp.vendor_id
         WHERE qi.request_id IN ($in) ORDER BY qi.id"
    );
    $s->execute($ids);
    foreach ($s->fetchAll() as $r) {
        $items_by_request[$r['request_id']][] = $r['name'] . ' ×' . $r['quantity'] . ' (' . $r['business_name'] . ')';
    }
}

$designs_by_request = $requests ? decor_request_designs($pdo, array_column($requests, 'id')) : [];

$stat = ['total' => count($requests), 'open' => 0, 'won' => 0, 'cancelled' => 0];
foreach ($requests as $r) {
    if (in_array($r['status'], ['new', 'reviewed'], true)) $stat['open']++;
    if (in_array($r['status'], ['confirmed', 'completed'], true)) $stat['won']++;
    if ($r['status'] === 'cancelled') $stat['cancelled']++;
}
$badge = ['new' => 'primary', 'reviewed' => 'info', 'confirmed' => 'success', 'completed' => 'secondary', 'cancelled' => 'danger'];
$digits = preg_replace('/\D+/', '', $c['phone']);

$page_title = 'Customer';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="mb-3"><a href="customers.php" class="small text-decoration-none">&larr; All customers</a></div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card"><div class="card-body">
            <h5 class="mb-1"><?= e($c['name']) ?></h5>
            <?php if ($stat['total'] === 0): ?>
                <span class="badge bg-warning text-dark">Lead · not ordered</span>
            <?php elseif ($stat['total'] >= 2): ?>
                <span class="badge bg-success">Returning customer</span>
            <?php else: ?>
                <span class="badge bg-primary">Ordered</span>
            <?php endif; ?>
            <hr>
            <div class="mb-1">📞 <a href="tel:<?= e($c['phone']) ?>" class="text-decoration-none"><?= e($c['phone']) ?></a>
                <a href="https://wa.me/<?= e($digits) ?>" target="_blank" rel="noopener" class="small ms-1">WhatsApp</a></div>
            <?php if ($c['email']): ?><div class="mb-1">✉️ <a href="mailto:<?= e($c['email']) ?>" class="text-decoration-none"><?= e($c['email']) ?></a></div><?php endif; ?>
            <div class="small text-muted mt-2">First seen: <?= e(date('M j, Y g:i A', strtotime($c['created_at']))) ?></div>
            <div class="small text-muted">Last activity: <?= e(date('M j, Y g:i A', strtotime($c['last_seen_at']))) ?></div>
            <?php if ($c['last_items']): ?>
                <hr><div class="small text-muted mb-1">Last interested in</div>
                <div class="small"><?= e($c['last_items']) ?></div>
            <?php endif; ?>
        </div></div>

        <div class="card mt-3"><div class="card-body">
            <h6>Private notes</h6>
            <form method="post">
                <input type="hidden" name="action" value="notes">
                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                <textarea name="admin_notes" class="form-control mb-2" rows="4" placeholder="e.g. Called on Monday, wants a quote for 150 guests"><?= e($c['admin_notes']) ?></textarea>
                <button class="btn btn-sm btn-dark">Save notes</button>
            </form>
        </div></div>
    </div>

    <div class="col-lg-8">
        <div class="row g-3 mb-3">
            <div class="col-6 col-md-3"><div class="card stat-card"><div class="card-body"><h6 class="text-muted mb-1">Requests</h6><div class="fs-4 fw-bold"><?= $stat['total'] ?></div></div></div></div>
            <div class="col-6 col-md-3"><div class="card stat-card"><div class="card-body"><h6 class="text-muted mb-1">Open</h6><div class="fs-4 fw-bold text-primary"><?= $stat['open'] ?></div></div></div></div>
            <div class="col-6 col-md-3"><div class="card stat-card"><div class="card-body"><h6 class="text-muted mb-1">Confirmed / Done</h6><div class="fs-4 fw-bold text-success"><?= $stat['won'] ?></div></div></div></div>
            <div class="col-6 col-md-3"><div class="card stat-card"><div class="card-body"><h6 class="text-muted mb-1">Cancelled</h6><div class="fs-4 fw-bold text-danger"><?= $stat['cancelled'] ?></div></div></div></div>
        </div>

        <div class="card"><div class="card-body p-0">
            <div class="p-3 pb-2"><h6 class="mb-0">Order history</h6></div>
            <?php if (!$requests): ?>
                <p class="text-muted p-3 pt-0 mb-0">No request submitted yet. This customer has only browsed and added items.</p>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th>#</th><th>Submitted</th><th>Event</th><th>Items</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($requests as $r): ?>
                        <tr>
                            <td><a href="requests.php?status=<?= e($r['status']) ?>" class="text-decoration-none">#<?= (int)$r['id'] ?></a></td>
                            <td class="small"><?= e(date('M j, Y', strtotime($r['created_at']))) ?></td>
                            <td class="small"><?= e($r['event_date']) ?><div class="text-muted"><?= e($r['event_location']) ?></div></td>
                            <td class="small">
                                <?php if ($dz = ($designs_by_request[(int)$r['id']] ?? null)): ?>
                                    <div class="fw-semibold"><?= $dz['type'] === 'model' ? '🎨 ' . e($dz['model_name']) : '✏️ Own design (' . count($dz['photos']) . ' photo' . (count($dz['photos']) === 1 ? '' : 's') . ')' ?>
                                        <span class="text-muted fw-normal">· <?= e($dz['venue_name']) ?></span></div>
                                <?php endif; ?>
                                <?= !empty($items_by_request[$r['id']]) ? e(implode('; ', $items_by_request[$r['id']])) : ($dz ? '' : '—') ?>
                            </td>
                            <td><span class="badge bg-<?= $badge[$r['status']] ?? 'secondary' ?>"><?= e(ucfirst($r['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div></div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
