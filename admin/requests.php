<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/analytics.php';
require_once __DIR__ . '/../includes/admin_ui.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/rental.php';
require_once __DIR__ . '/../includes/decor_models.php';

require_admin_login();

// --- Handle status update ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $request_id = (int)($_POST['request_id'] ?? 0);
    $new_status = $_POST['new_status'] ?? '';

    $valid_statuses = ['new', 'reviewed', 'confirmed', 'completed', 'cancelled'];

    if ($request_id > 0 && in_array($new_status, $valid_statuses, true)) {

        $stmt = $pdo->prepare("SELECT * FROM quote_requests WHERE id = ?");
        $stmt->execute([$request_id]);
        $request = $stmt->fetch();

        if ($request) {
            // When marking completed, generate a review token (once) so the
            // customer gets a no-login link to leave feedback on what they used
            $review_token = $request['review_token'];
            if ($new_status === 'completed' && !$review_token) {
                $review_token = bin2hex(random_bytes(20));
                $pdo->prepare("UPDATE quote_requests SET status = ?, review_token = ? WHERE id = ?")
                    ->execute([$new_status, $review_token, $request_id]);
            } else {
                $pdo->prepare("UPDATE quote_requests SET status = ? WHERE id = ?")
                    ->execute([$new_status, $request_id]);
            }

            // Only email the client for statuses that actually need to tell
            // them something new (confirmed / cancelled / completed)
            if (in_array($new_status, ['confirmed', 'cancelled', 'completed'], true)) {

                if ($new_status === 'completed') {
                    $review_link = 'https://' . $_SERVER['HTTP_HOST'] . '/mahee-event-portal/customer/review.php?token=' . $review_token;
                    $body = "
                        <h3>Hi " . htmlspecialchars($request['customer_name']) . ",</h3>
                        <p>We hope your event went wonderfully! Your request has been marked <b>completed</b>.</p>
                        <p>We'd love to hear how it went - it helps other customers and our vendors too.</p>
                        <p><a href='" . $review_link . "' style='background:#A23A5C;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;display:inline-block;'>Leave a Review</a></p>
                    ";
                    $subject = 'How did your event go? - Mahee Event Solutions';
                } else {
                    $status_messages = [
                        'confirmed' => 'Great news - your event request has been <b>confirmed</b>! Our team will be in touch with final details.',
                        'cancelled' => 'Your event request has been <b>cancelled</b>. If this is unexpected, please contact us and we\'ll be happy to help.',
                    ];
                    $body = "
                        <h3>Hi " . htmlspecialchars($request['customer_name']) . ",</h3>
                        <p>" . $status_messages[$new_status] . "</p>
                        <p><b>Event date:</b> " . htmlspecialchars($request['event_date']) . "<br>
                           <b>Location:</b> " . htmlspecialchars($request['event_location']) . "</p>
                        " . decor_design_email_html(decor_request_designs($pdo, [$request_id])[$request_id] ?? null, false) . "
                        " . request_rental_html($pdo, $request) . "
                    ";
                    $subject = 'Update on Your Event Request - Mahee Event Solutions';
                }

                send_tracked_email($pdo, $request['email'], $subject, $body, 'status_update', $request_id);
            }

            set_flash('success', "Request #{$request_id} updated to " . ucfirst($new_status) . ".");
        }
    }

    redirect('requests.php' . (isset($_GET['status']) ? '?status=' . urlencode($_GET['status']) : ''));
}

// --- Filter ---
$filter = $_GET['status'] ?? 'all';
$valid_filters = ['all', 'new', 'reviewed', 'confirmed', 'completed', 'cancelled'];
if (!in_array($filter, $valid_filters, true)) {
    $filter = 'all';
}

if ($filter === 'all') {
    $requests = $pdo->query("SELECT * FROM quote_requests ORDER BY created_at DESC")->fetchAll();
} else {
    $stmt = $pdo->prepare("SELECT * FROM quote_requests WHERE status = ? ORDER BY created_at DESC");
    $stmt->execute([$filter]);
    $requests = $stmt->fetchAll();
}

// CSV download of the requests currently on screen
if (($_GET['csv'] ?? '') === '1') {
    $d = report_data($pdo, 'requests', an_period_all());
    $rows = array_values(array_filter($d['rows'], function ($r) use ($filter) { return $filter === 'all' || strtolower($r[11]) === $filter; }));
    csv_download('mahee-requests-' . $filter . '-' . date('Y-m-d') . '.csv', $d['headers'], $rows);
}
$sr = sum_requests($pdo);

// Pull item summaries for each request in one go
$items_by_request = [];
if ($requests) {
    $ids = array_column($requests, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT qi.request_id, qi.quantity, vp.name
         FROM quote_items qi
         JOIN vendor_products vp ON vp.id = qi.product_id
         WHERE qi.request_id IN ($in)"
    );
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $row) {
        $items_by_request[$row['request_id']][] = $row['name'] . ' x' . $row['quantity'];
    }
}

// Décor design (model / customer's own) per request
$designs_by_request = $requests ? decor_request_designs($pdo, array_column($requests, 'id')) : [];

function req_status_badge($status) {
    $map = [
        'new'       => 'primary',
        'reviewed'  => 'info',
        'confirmed' => 'success',
        'completed' => 'secondary',
        'cancelled' => 'danger',
    ];
    return $map[$status] ?? 'secondary';
}

$page_title = 'Quote Requests';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h4 class="mb-0">Quote Requests</h4>
    <?= admin_csv_button('requests.php?status=' . urlencode($filter) . '&csv=1', 'Download CSV (' . count($requests) . ')') ?>
    <div class="btn-group btn-group-sm flex-wrap">
        <?php foreach ($valid_filters as $f): ?>
            <a href="requests.php?status=<?= e($f) ?>"
               class="btn btn-<?= $filter === $f ? 'dark' : 'outline-dark' ?>">
                <?= ucfirst($f) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php
admin_stat_tiles([
    ['Total requests', $sr['total'],     $sr['month'] . ' this month', '', 'requests.php?status=all'],
    ['New',            $sr['new'],       $sr['stale'] ? $sr['stale'] . ' waiting over 24h' : 'To review', $sr['new'] ? 'warn' : 'good', 'requests.php?status=new'],
    ['Reviewed',       $sr['reviewed'],  'In progress', 'info', 'requests.php?status=reviewed'],
    ['Confirmed',      $sr['confirmed'], $sr['upcoming'] . ' event(s) in 7 days', 'good', 'requests.php?status=confirmed'],
    ['Completed',      $sr['completed'], 'Events done', 'mute', 'requests.php?status=completed'],
    ['Cancelled',      $sr['cancelled'], 'Lost', $sr['cancelled'] ? 'bad' : 'mute', 'requests.php?status=cancelled'],
]);
admin_facts([
    ['Win rate', $sr['win_pct'] . '%'],
    ['Avg items per request', $sr['avg_items']],
    ['Requests with Properties (rental)', $sr['rental_pct'] . '%'],
]);
?>
<style>
    .rq-design { background:#fffaf0; border:1px solid var(--panel-border); border-radius:10px; padding:8px 10px; }
    .rq-dimg { width:64px; height:48px; object-fit:cover; border-radius:6px; border:1px solid var(--panel-border); }
    .rq-design summary { cursor:pointer; }
</style>
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Customer</th>
                        <th>Event</th>
                        <th>Décor design &amp; items</th>
                        <th>Status</th>
                        <th class="text-end">Update</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$requests): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No requests found.</td></tr>
                <?php else: ?>
                    <?php foreach ($requests as $r): ?>
                        <tr>
                            <td class="text-muted">#<?= (int)$r['id'] ?></td>
                            <td>
                                <div class="fw-semibold"><?php if (!empty($r['customer_id'])): ?><a href="customer_view.php?id=<?= (int)$r['customer_id'] ?>" class="text-decoration-none"><?= e($r['customer_name']) ?></a><?php else: ?><?= e($r['customer_name']) ?><?php endif; ?></div>
                                <div class="small text-muted"><?= e($r['email']) ?><br><?= e($r['phone']) ?></div>
                            </td>
                            <td class="small">
                                <?= date('d M Y', strtotime($r['event_date'])) ?><br>
                                <span class="text-muted"><?= e($r['event_location']) ?></span>
                                <?php if (!empty($r['pickup_at'])): ?>
                                    <div class="mt-1" style="background:#fff7de;border-radius:8px;padding:6px 8px;">
                                        📦 <b>Pickup:</b> <?= e(rental_fmt_dt($r['pickup_at'])) ?><br>
                                        📦 <b>Return:</b> <?= e(rental_fmt_dt($r['return_at'])) ?><br>
                                        <?php if ($r['delivery_type'] === 'delivery'): ?>
                                            🚚 <b>Deliver to:</b> <?= e($r['delivery_address']) ?>
                                        <?php else: ?>
                                            🏬 <b>Customer collects from:</b>
                                            <?php foreach (rental_pickup_points(request_rental_items($pdo, (int)$r['id'])) as $pt): ?>
                                                <div>&bull; <?= e($pt['vendor']) ?>: <?= $pt['address'] !== '' ? e($pt['address']) : '<i>address not set</i>' ?></div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="small" style="min-width:240px;">
                                <?php if ($dz = ($designs_by_request[(int)$r['id']] ?? null)): ?>
                                    <div class="rq-design">
                                        <?php if ($dz['type'] === 'model'): ?>
                                            <div class="d-flex gap-2 align-items-center">
                                                <?php if ($dz['cover']): ?><a href="/mahee-event-portal/<?= e($dz['cover']) ?>" target="_blank"><img src="/mahee-event-portal/<?= e($dz['cover']) ?>" alt="" class="rq-dimg"></a><?php endif; ?>
                                                <div>
                                                    <div class="fw-semibold">🎨 <?= e($dz['model_name']) ?></div>
                                                    <div class="text-muted"><?= e($dz['venue_name']) ?> · Ready-made model
                                                        <?php if ($dz['model_id']): ?> · <a href="decor_model_edit.php?id=<?= (int)$dz['model_id'] ?>">view</a><?php else: ?> · <i>model deleted</i><?php endif; ?></div>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="fw-semibold">✏️ Customer's own design <span class="text-muted fw-normal">· <?= e($dz['venue_name']) ?></span></div>
                                            <details class="mt-1" <?= mb_strlen((string)$dz['notes']) <= 140 ? 'open' : '' ?>>
                                                <summary class="text-muted"><?= e(mb_strimwidth((string)$dz['notes'], 0, 70, '...')) ?></summary>
                                                <div style="white-space:pre-line;" class="mt-1"><?= e($dz['notes']) ?></div>
                                            </details>
                                            <?php if ($dz['photos']): ?>
                                                <div class="d-flex flex-wrap gap-1 mt-1">
                                                    <?php foreach ($dz['photos'] as $ph): ?>
                                                        <a href="/mahee-event-portal/<?= e($ph) ?>" target="_blank" title="Open full size"><img src="/mahee-event-portal/<?= e($ph) ?>" alt="" class="rq-dimg"></a>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($items_by_request[$r['id']])): ?>
                                    <?= $dz ? '<div class="text-muted mt-1">Extras:</div>' : '' ?><?= e(implode(', ', $items_by_request[$r['id']])) ?>
                                <?php elseif (!$dz): ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-<?= req_status_badge($r['status']) ?>">
                                    <?= ucfirst(e($r['status'])) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <form method="POST" class="d-flex gap-1 justify-content-end">
                                    <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                                    <select name="new_status" class="form-select form-select-sm" style="width:auto;">
                                        <?php foreach (['new','reviewed','confirmed','completed','cancelled'] as $s): ?>
                                            <option value="<?= $s ?>" <?= $r['status'] === $s ? 'selected' : '' ?>>
                                                <?= ucfirst($s) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="btn btn-sm btn-brand">Save</button>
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

<p class="text-muted small mt-3">
    📧 Changing status to <b>Confirmed</b> or <b>Cancelled</b> automatically emails the customer.
</p>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
