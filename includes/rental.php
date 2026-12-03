<?php
/**
 * Rental details (Properties bookings): pickup / return times, delivery address
 * or the vendors' pickup addresses. Used by request emails and the admin page.
 */

function rental_fmt_dt(?string $dt): string
{
    if (!$dt) { return ''; }
    $t = strtotime($dt);
    return $t ? date('D, d M Y \a\t g:i A', $t) : '';
}

/** Rental items of a request, with the vendor and pickup address. */
function request_rental_items(PDO $pdo, int $request_id): array
{
    $st = $pdo->prepare(
        "SELECT vp.name AS product_name, vp.delivery_available, qi.quantity,
                v.id AS vendor_id, v.business_name AS vendor_name, v.pickup_address
         FROM quote_items qi
         JOIN vendor_products vp ON vp.id = qi.product_id
         JOIN vendors v ON v.id = vp.vendor_id
         WHERE qi.request_id = ? AND qi.is_rental = 1
         ORDER BY v.business_name, vp.name"
    );
    $st->execute([$request_id]);
    return $st->fetchAll();
}

/** Unique "vendor -> pickup address" lines for a list of rental items. */
function rental_pickup_points(array $rental_items): array
{
    $points = [];
    foreach ($rental_items as $it) {
        $points[$it['vendor_id']] = [
            'vendor'  => $it['vendor_name'],
            'address' => trim((string)($it['pickup_address'] ?? '')),
        ];
    }
    return array_values($points);
}

/** Ready-to-send HTML block for emails. Empty string when the request has no rental items. */
function request_rental_html(PDO $pdo, array $request, bool $show_vendor = false): string
{
    $items = request_rental_items($pdo, (int)$request['id']);
    if (!$items && empty($request['pickup_at'])) { return ''; }

    $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $out  = '<p><b>Rental details</b><br>';
    $out .= '<b>Pickup / start:</b> ' . $h(rental_fmt_dt($request['pickup_at'] ?? null)) . '<br>';
    $out .= '<b>Return / end:</b> ' . $h(rental_fmt_dt($request['return_at'] ?? null)) . '<br>';

    if (($request['delivery_type'] ?? '') === 'delivery') {
        $out .= '<b>Delivery address:</b> ' . $h($request['delivery_address'] ?? '') . '</p>';
    } else {
        $out .= '<b>Collection:</b> you will pick the items up yourself.</p><ul>';
        foreach (rental_pickup_points($items) as $pt) {
            $out .= '<li>' . ($show_vendor ? '<b>' . $h($pt['vendor']) . ':</b> ' : '')
                  . ($pt['address'] !== '' ? $h($pt['address']) : 'address will be confirmed by our team') . '</li>';
        }
        $out .= '</ul>';
    }
    return $out;
}
