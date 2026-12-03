<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/rental.php';
require_once __DIR__ . '/../includes/customers.php';
require_once __DIR__ . '/../includes/decor_models.php';

$config = require __DIR__ . '/../config/mail_config.php';

// --- Décor design chosen on the Décor pages (ready-made model or the customer's own) ---
$designs_on = decor_models_ready($pdo);
$design = $designs_on ? decor_design_get() : null;
$design_model = null;
if ($design && $design['type'] === 'model') {
    $design_model = decor_model_find($pdo, (int)$design['model_id']);
    if (!$design_model || $design_model['status'] !== 'active') {   // removed or hidden meanwhile
        decor_design_clear(); $design = null;
        set_flash('warning', 'The décor design you chose is no longer available. Please choose another one.');
    }
}

// --- Remove the design from this request ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'remove_design') {
    decor_design_clear();
    redirect('request.php');
}

// --- Handle remove-from-cart ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'remove') {
    $pid = (int)($_POST['product_id'] ?? 0);
    unset($_SESSION['cart'][$pid], $_SESSION['cart_src'][$pid]);
    redirect('request.php');
}

// --- Handle quantity change ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'qty') {
    $pid   = (int)($_POST['product_id'] ?? 0);
    $delta = (int)($_POST['delta'] ?? 0);
    if (isset($_SESSION['cart'][$pid])) {
        $_SESSION['cart'][$pid] = max(1, min(99, (int)$_SESSION['cart'][$pid] + $delta));
    }
    redirect('request.php');
}

// --- Load cart items with live product/vendor data ---
$cart_items = [];
if (!empty($_SESSION['cart'])) {
    $ids  = array_keys($_SESSION['cart']);
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT vp.*, v.business_name AS vendor_name, v.pickup_address
         FROM vendor_products vp
         JOIN vendors v ON v.id = vp.vendor_id
         WHERE vp.id IN ($in)"
    );
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $row) {
        $row['quantity']  = $_SESSION['cart'][$row['id']];
        // Decor items need only an event date; everything else is a rental (Properties)
        $row['is_rental'] = (($_SESSION['cart_src'][$row['id']] ?? 'properties') !== 'decor');
        $cart_items[] = $row;
    }
}
$needs_rental = (bool)array_filter($cart_items, function ($i) { return $i['is_rental']; });
$rental_items = array_values(array_filter($cart_items, function ($i) { return $i['is_rental']; }));
$pickup_points = [];
foreach ($rental_items as $ri) {
    $pickup_points[$ri['vendor_id']] = ['vendor' => $ri['vendor_name'], 'address' => trim((string)($ri['pickup_address'] ?? ''))];
}
$pickup_only_items = array_values(array_filter($rental_items, function ($i) { return $i['delivery_available'] !== 'yes'; }));

$errors = [];
$old = ['customer_name' => '', 'email' => '', 'phone' => '', 'event_date' => '',
        'event_location' => '', 'delivery_type' => 'delivery', 'notes' => '',
        'delivery_address' => '', 'pickup_at' => '', 'return_at' => ''];

// Already gave name + phone when adding the first item? Pre-fill them.
if ($lead = current_lead()) {
    $old['customer_name'] = $lead['name'];
    $old['phone']         = $lead['phone'];
    $q = $pdo->prepare("SELECT email FROM customers WHERE id = ?");
    $q->execute([$lead['id']]);
    $old['email'] = (string)$q->fetchColumn();
}

// --- Handle final submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_request') {

    if (!$cart_items && !$design) {
        $errors[] = 'Your request is empty. Please choose a décor design or add at least one item.';
    }

    $customer_name  = trim($_POST['customer_name'] ?? '');
    $email          = trim($_POST['email'] ?? '');
    $phone          = trim($_POST['phone'] ?? '');
    $event_date     = trim($_POST['event_date'] ?? '');
    $event_location = trim($_POST['event_location'] ?? '');
    $delivery_type  = $_POST['delivery_type'] ?? 'delivery';
    $notes          = trim($_POST['notes'] ?? '');
    $delivery_address = trim($_POST['delivery_address'] ?? '');
    $pickup_in      = trim($_POST['pickup_at'] ?? '');
    $return_in      = trim($_POST['return_at'] ?? '');

    $old = compact('customer_name', 'email', 'phone', 'event_date', 'event_location', 'delivery_type', 'notes', 'delivery_address');
    $old['pickup_at'] = $pickup_in;
    $old['return_at'] = $return_in;

    if ($customer_name === '') $errors[] = 'Your name is required.';
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email is required.';
    if (!valid_phone($phone)) $errors[] = 'A valid phone number is required.';
    if ($event_date === '') $errors[] = 'Event date is required.';
    if ($event_location === '') $errors[] = 'Event location is required.';
    $pickup_sql = null; $return_sql = null;
    if ($needs_rental) {
        if (!in_array($delivery_type, ['delivery', 'pickup'], true)) $errors[] = 'Please choose delivery or pickup.';
        $pu = DateTime::createFromFormat('Y-m-d\TH:i', $pickup_in);
        $rt = DateTime::createFromFormat('Y-m-d\TH:i', $return_in);
        if (!$pu) { $errors[] = 'Please choose the pickup date and time.'; }
        if (!$rt) { $errors[] = 'Please choose the return date and time.'; }
        if ($pu && $rt) {
            if ($rt <= $pu) { $errors[] = 'The return time must be after the pickup time.'; }
            if ($pu < new DateTime('-5 minutes')) { $errors[] = 'The pickup time cannot be in the past.'; }
            $pickup_sql = $pu->format('Y-m-d H:i:00');
            $return_sql = $rt->format('Y-m-d H:i:00');
        }
        if ($delivery_type === 'delivery' && $delivery_address === '') { $errors[] = 'Please enter the delivery address.'; }
        if ($delivery_type !== 'delivery') { $delivery_address = ''; }
    } else {
        $delivery_type = 'delivery';   // Decor is set up at the event location
        $delivery_address = '';
    }

    if (!$errors) {
        // --- Link / create the customer record (matched by phone number) ---
        $customer_id = customer_upsert($pdo, $customer_name, $phone, $email);

        // --- Save the request ---
        $stmt = $pdo->prepare(
            "INSERT INTO quote_requests
                (customer_id, customer_name, email, phone, event_date, event_location, delivery_type, delivery_address, pickup_at, return_at, notes, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'new')"
        );
        $stmt->execute([$customer_id, $customer_name, $email, $phone, $event_date, $event_location, $delivery_type,
                        $delivery_address ?: null, $pickup_sql, $return_sql, $notes ?: null]);
        $request_id = $pdo->lastInsertId();

        $item_stmt = $pdo->prepare(
            "INSERT INTO quote_items (request_id, product_id, quantity, is_rental) VALUES (?, ?, ?, ?)"
        );
        foreach ($cart_items as $item) {
            $item_stmt->execute([$request_id, $item['id'], $item['quantity'], $item['is_rental'] ? 1 : 0]);
        }

        // Décor design (model or the customer's own idea + photos)
        $design_html_client = $design_html_admin = '';
        if ($design) {
            decor_design_save_to_request($pdo, (int)$request_id, $design);
            $saved = decor_request_designs($pdo, [(int)$request_id]);
            $design_html_client = decor_design_email_html($saved[(int)$request_id] ?? null, false);
            $design_html_admin  = decor_design_email_html($saved[(int)$request_id] ?? null, true);
        }

        // Rental details block (pickup/return, delivery address or vendor pickup addresses)
        $req_row = ['id' => $request_id, 'delivery_type' => $delivery_type, 'delivery_address' => $delivery_address,
                    'pickup_at' => $pickup_sql, 'return_at' => $return_sql];
        $rental_html       = $needs_rental ? request_rental_html($pdo, $req_row) : '';
        $rental_html_admin = $needs_rental ? request_rental_html($pdo, $req_row, true) : '';

        // --- Build a simple items list for the emails ---
        // Customer copy has no vendor names; admin copy keeps them
        $items_html = '<ul>';
        $items_html_client = '<ul>';
        foreach ($cart_items as $item) {
            $items_html .= '<li>' . htmlspecialchars($item['name']) . ' x' . (int)$item['quantity']
                         . ' (' . htmlspecialchars($item['vendor_name']) . ')</li>';
            $items_html_client .= '<li>' . htmlspecialchars($item['name']) . ' x' . (int)$item['quantity'] . '</li>';
        }
        $items_html .= '</ul>';
        $items_html_client .= '</ul>';

        // --- Email 1: Client confirmation ---
        $client_body = "
            <h3>Thank you, " . htmlspecialchars($customer_name) . "!</h3>
            <p>We've received your request for your event on <b>" . htmlspecialchars($event_date) . "</b>.</p>
            <p><b>Event location:</b> " . htmlspecialchars($event_location) . "</p>
            $design_html_client
            " . ($cart_items ? "<p><b>Requested items:</b></p>$items_html_client" : '') . "
            $rental_html
            <p>Our team will review your request and get back to you shortly.</p>
        ";
        send_tracked_email($pdo, $email, 'Your Event Request Received - Mahee Event Solutions',
                            $client_body, 'client_confirmation', $request_id);

        // --- Email 2: Admin notification ---
        $admin_body = "
            <h3>New Quote Request</h3>
            <p><b>Customer:</b> " . htmlspecialchars($customer_name) . "<br>
               <b>Email:</b> " . htmlspecialchars($email) . "<br>
               <b>Phone:</b> " . htmlspecialchars($phone) . "<br>
               <b>Event date:</b> " . htmlspecialchars($event_date) . "<br>
               <b>Location:</b> " . htmlspecialchars($event_location) . "<br>
               <b>Delivery type:</b> " . htmlspecialchars($delivery_type) . "</p>
            $design_html_admin
            <p><b>Items:</b></p>
            " . ($cart_items ? $items_html : '<p>No extra items.</p>') . "
            $rental_html_admin
            <p><b>Notes:</b> " . htmlspecialchars($notes) . "</p>
        ";
        send_tracked_email($pdo, $config['admin_email'], 'New Quote Request Received',
                            $admin_body, 'admin_notification', $request_id);

        // Clear the cart and show confirmation
        unset($_SESSION['cart'], $_SESSION['cart_src']);
        if ($design) { unset($_SESSION['design']); }   // photos now belong to the request - keep the files
        $_SESSION['last_request_id'] = $request_id;
        redirect('request_success.php');
    }
}

$page_title = 'My Request - Mahee Event Solutions';
$total_qty = array_sum(array_column($cart_items, 'quantity'));
require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .rq-steps { display:flex; gap:10px; flex-wrap:wrap; margin:22px 0 8px; }
    .rq-step { display:flex; align-items:center; gap:10px; padding:8px 16px; border-radius:999px; background:#fff; border:1.5px solid var(--panel-border); font-size:.9rem; font-weight:600; color:var(--muted); }
    .rq-step .n { width:26px; height:26px; border-radius:50%; display:grid; place-items:center; background:var(--paper-alt); font-size:.8rem; }
    .rq-step.done { color:var(--heading); } .rq-step.done .n { background:var(--gold-grad); color:#16120C; }
    .rq-step.now { border-color:var(--gold); color:var(--heading); box-shadow:0 4px 14px rgba(217,164,65,.25); }
    .rq-step.now .n { background:var(--midnight); color:var(--gold); }
    .rq-panel { background:#fff; border:1px solid var(--panel-border); border-radius:18px; padding:26px; box-shadow:0 8px 24px rgba(22,18,12,.06); }
    .rq-panel h5 { display:flex; align-items:center; gap:10px; margin-bottom:18px; }
    .rq-panel h5 .ic { width:34px; height:34px; border-radius:10px; background:var(--gold-grad); display:grid; place-items:center; font-size:1.05rem; }
    .rq-panel .form-control, .rq-panel .form-select { border-radius:12px; padding:11px 14px; border:1.5px solid var(--panel-border); background:#fffdf8; }
    .rq-panel .form-control:focus { border-color:var(--gold); box-shadow:0 0 0 .2rem rgba(233,185,78,.25); }
    .rq-opt input { position:absolute; opacity:0; }
    .rq-opt label { display:block; padding:14px 16px; border:1.5px solid var(--panel-border); border-radius:14px; cursor:pointer; background:#fffdf8; transition:all .18s; height:100%; }
    .rq-opt label:hover { border-color:var(--gold); transform:translateY(-2px); }
    .rq-opt input:checked + label { border-color:var(--gold); background:#fff7de; box-shadow:0 6px 16px rgba(217,164,65,.22); }
    .rq-opt .t { font-weight:700; } .rq-opt .d { font-size:.82rem; color:var(--muted); }
    .rq-item { display:flex; gap:12px; align-items:center; padding:12px 0; border-bottom:1px dashed var(--panel-border); }
    .rq-item:last-child { border-bottom:0; }
    .rq-thumb { width:58px; height:58px; border-radius:12px; flex:0 0 58px; object-fit:cover; background:var(--paper-alt); display:grid; place-items:center; font-size:1.4rem; }
    .rq-item .nm { font-weight:700; line-height:1.2; } .rq-item .vd { font-size:.8rem; color:var(--muted); }
    .qty { display:inline-flex; align-items:center; border:1.5px solid var(--panel-border); border-radius:999px; overflow:hidden; }
    .qty button { border:0; background:#fffdf8; width:28px; height:28px; font-weight:700; line-height:1; }
    .qty button:hover { background:var(--gold); }
    .qty span { min-width:26px; text-align:center; font-weight:700; font-size:.9rem; }
    .rq-x { border:0; background:none; color:#b3402f; font-size:.8rem; padding:0; }
    .rq-x:hover { text-decoration:underline; }
    .rq-sum { position:sticky; top:90px; background:var(--midnight); color:#f6ecd2; border-radius:18px; padding:24px; box-shadow:0 14px 34px rgba(7,9,15,.28); }
    .rq-sum h5 { color:var(--gold); }
    .rq-sum .rq-item { border-color:rgba(255,255,255,.14); } .rq-sum .nm { color:#fff; } .rq-sum .vd { color:#c9bd9d; }
    .rq-sum .qty { border-color:rgba(255,255,255,.25); } .rq-sum .qty button { background:transparent; color:#fff; } .rq-sum .qty button:hover { background:var(--gold); color:#16120C; } .rq-sum .qty span { color:#fff; }
    .rq-sum .rq-x { color:#ff9c8a; }
    .rq-sum .tot { display:flex; justify-content:space-between; padding-top:14px; margin-top:6px; border-top:1px solid rgba(255,255,255,.2); font-weight:700; }
    .rq-note { font-size:.8rem; color:#c9bd9d; margin-top:12px; }
    .rq-rental { border:1.5px dashed var(--gold); background:#fffaf0; border-radius:16px; padding:18px; }
    .rq-warn { background:#fff4d6; border:1px solid #ecd48a; border-radius:10px; padding:8px 12px; font-size:.82rem; }
    .rq-pick { background:#fff; border:1.5px solid var(--panel-border); border-radius:12px; padding:12px 14px; }
    .rq-empty { text-align:center; padding:56px 20px; }
    .rq-empty .big { font-size:3.2rem; }
</style>

<div class="rq-steps">
    <div class="rq-step done"><span class="n">1</span> Choose items</div>
    <div class="rq-step now"><span class="n">2</span> Your event details</div>
    <div class="rq-step"><span class="n">3</span> We contact you</div>
</div>

<div class="mt-3 mb-4">
    <h2 class="mb-1">My Request</h2>
    <p class="text-muted mb-0">Review your items, tell us about your event, and we'll bring your request to our vendors. No payment needed now.</p>
</div>

<?php if (!$cart_items && !$design): ?>
    <div class="rq-panel rq-empty">
        <div class="big">🛍️</div>
        <h4 class="mt-2">Your request is empty</h4>
        <p class="text-muted">Pick a service and add the items you like.</p>
        <a href="index.php#services" class="btn btn-brand px-4">Browse Services</a>
    </div>
<?php else: ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row g-4 pb-5">
        <!-- Event details form -->
        <div class="col-lg-7 order-2 order-lg-1">
            <form method="POST" novalidate class="rq-panel">
                <input type="hidden" name="action" value="submit_request">
                <h5><span class="ic">📅</span> Event Details</h5>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Your Name <span class="text-danger">*</span></label>
                        <input type="text" name="customer_name" class="form-control" value="<?= e($old['customer_name']) ?>" placeholder="Full name" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control" value="<?= e($old['email']) ?>" placeholder="you@example.com" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Phone <span class="text-danger">*</span></label>
                        <input type="text" name="phone" class="form-control" value="<?= e($old['phone']) ?>" placeholder="(416) 555-0123" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Event Date <span class="text-danger">*</span></label>
                        <input type="date" name="event_date" class="form-control" value="<?= e($old['event_date']) ?>" min="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Event Location <span class="text-danger">*</span></label>
                        <input type="text" name="event_location" class="form-control" value="<?= e($old['event_location']) ?>" placeholder="Venue name or address, city" required>
                    </div>
                    <?php if ($needs_rental): ?>
                    <div class="col-12">
                        <div class="rq-rental">
                            <div class="fw-bold mb-1">📦 Rental details</div>
                            <div class="small text-muted mb-3">Some items in your request are rentals. Tell us when you need them and when you will return them.</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Pickup date &amp; time <span class="text-danger">*</span></label>
                                    <input type="datetime-local" name="pickup_at" class="form-control" value="<?= e($old['pickup_at']) ?>" min="<?= date('Y-m-d\TH:i') ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Return date &amp; time <span class="text-danger">*</span></label>
                                    <input type="datetime-local" name="return_at" class="form-control" value="<?= e($old['return_at']) ?>" min="<?= date('Y-m-d\TH:i') ?>" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label d-block">How would you like to receive the rental items?</label>
                                    <div class="row g-2">
                                        <div class="col-sm-6 rq-opt position-relative">
                                            <input type="radio" name="delivery_type" id="dt1" value="delivery" <?= $old['delivery_type'] !== 'pickup' ? 'checked' : '' ?>>
                                            <label for="dt1"><div class="t">🚚 Delivery</div><div class="d">Vendor brings it to the address you give</div></label>
                                        </div>
                                        <div class="col-sm-6 rq-opt position-relative">
                                            <input type="radio" name="delivery_type" id="dt2" value="pickup" <?= $old['delivery_type'] === 'pickup' ? 'checked' : '' ?>>
                                            <label for="dt2"><div class="t">🏬 Pickup</div><div class="d">You collect it from the vendor</div></label>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12" id="deliveryBox">
                                    <label class="form-label">Delivery address <span class="text-danger">*</span></label>
                                    <input type="text" name="delivery_address" id="deliveryAddr" class="form-control" maxlength="255"
                                           value="<?= e($old['delivery_address']) ?>" placeholder="Street, city, postal code">
                                    <div class="form-check mt-2">
                                        <input class="form-check-input" type="checkbox" id="sameAsEvent">
                                        <label class="form-check-label small" for="sameAsEvent">Same as the event location</label>
                                    </div>
                                    <?php if ($pickup_only_items): ?>
                                        <div class="rq-warn mt-2">
                                            ⚠️ These items are <b>pickup only</b>, so you may need to collect them:
                                            <?= e(implode(', ', array_map(function ($i) { return $i['name']; }, $pickup_only_items))) ?>.
                                            Our team will confirm with you.
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="col-12 d-none" id="pickupBox">
                                    <div class="rq-pick">
                                        <div class="fw-semibold mb-1">📍 Collect your items from:</div>
                                        <?php foreach ($pickup_points as $pt): ?>
                                            <div class="small mb-1">
                                                <?= $pt['address'] !== '' ? e($pt['address']) : '<span class="text-muted">address will be confirmed by our team</span>' ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="col-12">
                        <label class="form-label">Notes (optional)</label>
                        <textarea name="notes" class="form-control" rows="3" placeholder="Guest count, theme, colours, special requests..."><?= e($old['notes']) ?></textarea>
                    </div>
                </div>

                <button type="submit" class="btn btn-brand btn-lg w-100 mt-4">Submit Request &rarr;</button>
                <div class="text-center small text-muted mt-2">🔒 We'll email you a confirmation straight away.</div>
            </form>
        </div>

        <!-- Items summary -->
        <div class="col-lg-5 order-1 order-lg-2">
            <div class="rq-sum">
                <?php if ($design):
                    $d_thumb = $design_model && $design_model['cover_image'] ? $design_model['cover_image'] : ($design['photos'][0] ?? null);
                ?>
                    <h5>🎨 Your Décor Design</h5>
                    <div class="rq-item">
                        <?php if ($d_thumb): ?><img src="/mahee-event-portal/<?= e($d_thumb) ?>" class="rq-thumb" alt=""><?php else: ?><div class="rq-thumb">✏️</div><?php endif; ?>
                        <div class="flex-grow-1">
                            <div class="nm"><?= e($design['type'] === 'custom' ? 'My own design' : $design['model_name']) ?></div>
                            <div class="vd"><?= e($design['venue_name']) ?>
                                <?php if ($design['type'] === 'custom'): ?> · <?= count((array)$design['photos']) ?> photo(s)<?php endif; ?></div>
                            <?php if ($design['type'] === 'custom'): ?>
                                <div class="vd mt-1" style="font-style:italic;">"<?= e(mb_strimwidth((string)$design['notes'], 0, 120, '...')) ?>"</div>
                            <?php endif; ?>
                            <form method="POST" class="d-flex gap-3 mt-1">
                                <a href="<?= $design['type'] === 'custom' ? 'design_custom.php?v=' . (int)$design['venue_id'] : 'decor.php?v=' . (int)$design['venue_id'] . '&amp;designs=1' ?>" class="small" style="color:var(--gold);">Change</a>
                                <button class="rq-x" name="action" value="remove_design" type="submit" onclick="return confirm('Remove this décor design from your request?');">Remove</button>
                            </form>
                        </div>
                    </div>
                    <div class="mb-3"></div>
                <?php endif; ?>
                <h5>🛒 <?= $design ? 'Extra Services' : 'Your Items' ?> <span class="opacity-75">(<?= (int)$total_qty ?>)</span></h5>
                <?php if (!$cart_items): ?>
                    <div class="vd" style="color:#c9bd9d;">No extra services added.
                        <?php if ($design): ?><a href="decor.php?v=<?= (int)$design['venue_id'] ?>" style="color:var(--gold);">+ Add photo booth, catering, DJ...</a><?php endif; ?></div>
                <?php endif; ?>
                <?php foreach ($cart_items as $item): ?>
                    <div class="rq-item">
                        <?php if (!empty($item['image_url'])): ?>
                            <img src="/mahee-event-portal/<?= e($item['image_url']) ?>" class="rq-thumb" alt="">
                        <?php else: ?>
                            <div class="rq-thumb">🎉</div>
                        <?php endif; ?>
                        <div class="flex-grow-1">
                            <div class="nm"><?= e($item['name']) ?></div>
                            <div class="vd">
                                <span style="margin-left:6px;padding:1px 8px;border-radius:99px;font-size:.7rem;font-weight:700;background:<?= $item['is_rental'] ? 'rgba(233,185,78,.25);color:#f0c15a' : 'rgba(255,255,255,.12);color:#d8ccaa' ?>;"><?= $item['is_rental'] ? 'Rental' : 'Decor' ?></span></div>
                            <form method="POST" class="d-flex align-items-center gap-3 mt-1">
                                <input type="hidden" name="product_id" value="<?= (int)$item['id'] ?>">
                                <span class="qty">
                                    <button name="action" value="qty" type="submit" onclick="this.form.delta.value=-1">&minus;</button>
                                    <span><?= (int)$item['quantity'] ?></span>
                                    <button name="action" value="qty" type="submit" onclick="this.form.delta.value=1">+</button>
                                </span>
                                <input type="hidden" name="delta" value="0">
                                <button class="rq-x" name="action" value="remove" type="submit">Remove</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div class="tot"><span>Total items</span><span><?= (int)$total_qty ?></span></div>
                <div class="rq-note">Prices are confirmed by the vendors after you submit. <a href="index.php#services" style="color:var(--gold);">+ Add more items</a></div>
            </div>
        </div>
    </div>

<?php endif; ?>

<?php if ($needs_rental): ?>
<script>
(function () {
    var dBox = document.getElementById('deliveryBox'), pBox = document.getElementById('pickupBox');
    var dAddr = document.getElementById('deliveryAddr');
    var same = document.getElementById('sameAsEvent');
    var loc = document.querySelector('input[name="event_location"]');
    function method() { var r = document.querySelector('input[name="delivery_type"]:checked'); return r ? r.value : 'delivery'; }
    function refresh() {
        var isDel = method() === 'delivery';
        dBox.classList.toggle('d-none', !isDel);
        pBox.classList.toggle('d-none', isDel);
    }
    function sync() { if (same.checked) { dAddr.value = loc.value; dAddr.readOnly = true; } else { dAddr.readOnly = false; } }
    document.querySelectorAll('input[name="delivery_type"]').forEach(function (r) { r.addEventListener('change', refresh); });
    same.addEventListener('change', sync);
    loc.addEventListener('input', sync);
    refresh();
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
