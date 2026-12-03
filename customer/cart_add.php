<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customers.php';

// Data comes from the "Add to request" form (POST), or from the saved
// copy of it after the visitor has given their name + phone (resume=1).
$data = $_POST;
if (($_GET['resume'] ?? '') === '1' && !empty($_SESSION['pending_add']) && is_array($_SESSION['pending_add'])) {
    $data = $_SESSION['pending_add'];
}
unset($_SESSION['pending_add']);

$product_id  = (int)($data['product_id'] ?? 0);
$category_id = (int)($data['category_id'] ?? 0);
$div_id      = (int)($data['div'] ?? 0);
$return_raw  = (string)($data['return'] ?? '');

// First item? Ask for name + phone once, then come straight back here.
if ($product_id > 0 && !current_lead()) {
    $_SESSION['pending_add'] = [
        'product_id' => $product_id, 'category_id' => $category_id,
        'div' => $div_id, 'return' => $return_raw,
    ];
    redirect('start.php');
}

if ($product_id > 0) {
    // Confirm this product actually exists and is available, before adding
    $stmt = $pdo->prepare(
        "SELECT vp.id FROM vendor_products vp
         JOIN vendors v ON v.id = vp.vendor_id
         WHERE vp.id = ? AND vp.status = 'active' AND v.status = 'approved'"
    );
    $stmt->execute([$product_id]);

    if ($stmt->fetch()) {
        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }
        $_SESSION['cart'][$product_id] = ($_SESSION['cart'][$product_id] ?? 0) + 1;

        // Remember how it was added: Decor items only need an event date,
        // Properties (rental) items also need pickup / return details.
        $from_decor = (bool)preg_match('/^decor\.php/', $return_raw);
        if (!isset($_SESSION['cart_src']) || !is_array($_SESSION['cart_src'])) { $_SESSION['cart_src'] = []; }
        $already_rental = ($_SESSION['cart_src'][$product_id] ?? '') === 'properties';
        // Services (Photography & Videography, DJ & MC) are never rentals:
        // they only need an event date, even when added from Properties.
        $is_service = false;
        try {
            $sv = $pdo->prepare("SELECT it.is_service FROM vendor_products vp
                                 JOIN item_types it ON it.id = vp.item_type_id WHERE vp.id = ?");
            $sv->execute([$product_id]);
            $is_service = (int)$sv->fetchColumn() === 1;
        } catch (Throwable $e) { /* is_service column not added yet - treat as normal item */ }
        $_SESSION['cart_src'][$product_id] = ($is_service || ($from_decor && !$already_rental)) ? 'decor' : 'properties';

        // Keep the customer's record up to date with what they are interested in
        $lead = current_lead();
        if ($lead) customer_touch_interest($pdo, $lead['id']);

        $welcome = $_SESSION['flash']['message'] ?? '';
        $n = cart_count();
        set_flash('success',
            ($welcome !== '' ? $welcome . ' ' : '') . 'Added to your request (' . $n . ' item' . ($n === 1 ? '' : 's') . ').',
            '/mahee-event-portal/customer/request.php', 'View my request →');
    } else {
        set_flash('danger', 'This item is no longer available.');
    }
}

// Return to the page the item was added from (whitelisted pattern only)
if (preg_match('/^(vendor_profile|decor|properties)\.php(\?[A-Za-z0-9_=&%+.-]*)?$/', $return_raw)) {
    redirect($return_raw);
}

redirect($category_id > 0
    ? "category.php?id=$category_id" . ($div_id > 0 ? "&div=$div_id" : '')
    : 'index.php');
