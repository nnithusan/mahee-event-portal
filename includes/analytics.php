<?php
// ============================================
// Business analytics helpers (admin dashboard + reports)
// Everything is read-only SELECTs. Dates use quote_requests.created_at etc.
// ============================================

require_once __DIR__ . '/customers.php';

const AN_WON = "'confirmed','completed'";

/** Work out the selected period from ?range= / ?from= / ?to= */
function an_period(PDO $pdo): array {
    $range = $_GET['range'] ?? '30';
    $today = new DateTime('today');
    $labels = ['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months',
               'ytd' => 'This year', 'all' => 'All time', 'custom' => 'Custom range'];
    if (!isset($labels[$range])) $range = '30';

    $to = clone $today;
    $has_prev = true;
    if ($range === 'all') {
        $min = $pdo->query("SELECT LEAST(
                    COALESCE((SELECT MIN(created_at) FROM quote_requests), NOW()),
                    COALESCE((SELECT MIN(created_at) FROM customers), NOW()))")->fetchColumn();
        $from = new DateTime(substr((string)$min, 0, 10));
        $has_prev = false;
    } elseif ($range === 'ytd') {
        $from = new DateTime($today->format('Y') . '-01-01');
    } elseif ($range === 'custom') {
        $f = DateTime::createFromFormat('Y-m-d', $_GET['from'] ?? '');
        $t = DateTime::createFromFormat('Y-m-d', $_GET['to'] ?? '');
        if (!$f || !$t || $t < $f) { $range = '30'; $from = (clone $today)->modify('-29 days'); }
        else { $from = $f; $to = $t; }
    } else {
        $from = (clone $today)->modify('-' . ((int)$range - 1) . ' days');
    }
    $days = (int)$from->diff($to)->days + 1;

    $p = [
        'range' => $range, 'label' => $labels[$range], 'labels' => $labels,
        'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'),
        'to_next' => (clone $to)->modify('+1 day')->format('Y-m-d'),
        'days' => $days, 'has_prev' => $has_prev,
    ];
    if ($has_prev) {
        $pf = (clone $from)->modify('-' . $days . ' days');
        $p['prev_from'] = $pf->format('Y-m-d');
        $p['prev_to_next'] = $from->format('Y-m-d');
    }
    return $p;
}

function an_scalar(PDO $pdo, string $sql, array $params = []) {
    $s = $pdo->prepare($sql);
    $s->execute($params);
    return $s->fetchColumn();
}

function an_rows(PDO $pdo, string $sql, array $params = []): array {
    $s = $pdo->prepare($sql);
    $s->execute($params);
    return $s->fetchAll();
}

/** KPI numbers for [from, to_next) */
function an_kpis(PDO $pdo, string $from, string $to_next): array {
    $r = [$from, $to_next];
    $k = [];
    $k['leads']     = (int)an_scalar($pdo, "SELECT COUNT(*) FROM customers WHERE created_at >= ? AND created_at < ?", $r);
    $k['requests']  = (int)an_scalar($pdo, "SELECT COUNT(*) FROM quote_requests WHERE created_at >= ? AND created_at < ?", $r);
    $k['won']       = (int)an_scalar($pdo, "SELECT COUNT(*) FROM quote_requests WHERE created_at >= ? AND created_at < ? AND status IN (" . AN_WON . ")", $r);
    $k['completed'] = (int)an_scalar($pdo, "SELECT COUNT(*) FROM quote_requests WHERE created_at >= ? AND created_at < ? AND status = 'completed'", $r);
    $k['cancelled'] = (int)an_scalar($pdo, "SELECT COUNT(*) FROM quote_requests WHERE created_at >= ? AND created_at < ? AND status = 'cancelled'", $r);
    $k['items']     = (int)an_scalar($pdo, "SELECT COALESCE(SUM(qi.quantity),0) FROM quote_items qi JOIN quote_requests q ON q.id = qi.request_id WHERE q.created_at >= ? AND q.created_at < ?", $r);
    $k['conv']      = $k['requests'] > 0 ? round($k['won'] * 100 / $k['requests'], 1) : null;
    // new customers who went on to send a request
    $k['lead_to_req'] = $k['leads'] > 0
        ? round(100 * (int)an_scalar($pdo, "SELECT COUNT(*) FROM customers c WHERE c.created_at >= ? AND c.created_at < ?
              AND EXISTS (SELECT 1 FROM quote_requests q WHERE q.customer_id = c.id)", $r) / $k['leads'], 1)
        : null;
    $rt = an_rows($pdo, "SELECT COUNT(*) AS n, AVG(rating) AS a FROM reviews WHERE created_at >= ? AND created_at < ?", $r)[0];
    $k['reviews'] = (int)$rt['n'];
    $k['rating']  = $rt['n'] > 0 ? round((float)$rt['a'], 2) : null;
    return $k;
}

/** % change helper. Returns null when there is nothing to compare. */
function an_delta($now, $before): ?float {
    if ($now === null || $before === null) return null;
    if ((float)$before == 0.0) return ((float)$now == 0.0) ? 0.0 : null;
    return round(((float)$now - (float)$before) * 100 / (float)$before, 1);
}

/** Leads + requests per day (or per month for long periods), gaps filled with 0 */
function an_trend(PDO $pdo, array $p): array {
    $monthly = $p['days'] > 92;
    $fmt = $monthly ? '%Y-%m' : '%Y-%m-%d';
    $leads = an_rows($pdo, "SELECT DATE_FORMAT(created_at, '$fmt') AS b, COUNT(*) AS n FROM customers
                            WHERE created_at >= ? AND created_at < ? GROUP BY b", [$p['from'], $p['to_next']]);
    $reqs  = an_rows($pdo, "SELECT DATE_FORMAT(created_at, '$fmt') AS b, COUNT(*) AS n FROM quote_requests
                            WHERE created_at >= ? AND created_at < ? GROUP BY b", [$p['from'], $p['to_next']]);
    $won   = an_rows($pdo, "SELECT DATE_FORMAT(created_at, '$fmt') AS b, COUNT(*) AS n FROM quote_requests
                            WHERE created_at >= ? AND created_at < ? AND status IN (" . AN_WON . ") GROUP BY b", [$p['from'], $p['to_next']]);
    $L = array_column($leads, 'n', 'b'); $R = array_column($reqs, 'n', 'b'); $W = array_column($won, 'n', 'b');

    $labels = []; $ld = []; $rd = []; $wd = [];
    $cur = new DateTime($p['from']); $end = new DateTime($p['to']);
    if ($monthly) $cur = new DateTime($cur->format('Y-m-01'));
    while ($cur <= $end) {
        $key = $cur->format($monthly ? 'Y-m' : 'Y-m-d');
        $labels[] = $monthly ? $cur->format('M Y') : $cur->format('M j');
        $ld[] = (int)($L[$key] ?? 0); $rd[] = (int)($R[$key] ?? 0); $wd[] = (int)($W[$key] ?? 0);
        $cur->modify($monthly ? '+1 month' : '+1 day');
    }
    return ['labels' => $labels, 'leads' => $ld, 'requests' => $rd, 'won' => $wd, 'monthly' => $monthly];
}

function an_status_counts(PDO $pdo, array $p): array {
    $rows = an_rows($pdo, "SELECT status, COUNT(*) n FROM quote_requests WHERE created_at >= ? AND created_at < ? GROUP BY status",
                    [$p['from'], $p['to_next']]);
    $m = array_column($rows, 'n', 'status');
    $out = [];
    foreach (['new', 'reviewed', 'confirmed', 'completed', 'cancelled'] as $s) $out[$s] = (int)($m[$s] ?? 0);
    return $out;
}

/** Decor items vs Properties (rental) items requested in the period */
function an_split(PDO $pdo, array $p): array {
    $rows = an_rows($pdo, "SELECT qi.is_rental, COALESCE(SUM(qi.quantity),0) AS qty, COUNT(DISTINCT q.id) AS reqs
                           FROM quote_items qi JOIN quote_requests q ON q.id = qi.request_id
                           WHERE q.created_at >= ? AND q.created_at < ? GROUP BY qi.is_rental", [$p['from'], $p['to_next']]);
    $o = ['decor' => 0, 'properties' => 0];
    foreach ($rows as $r) { $o[$r['is_rental'] ? 'properties' : 'decor'] = (int)$r['qty']; }
    return $o;
}

function an_top_item_types(PDO $pdo, array $p, int $limit = 8): array {
    return an_rows($pdo, "SELECT COALESCE(MAX(it.name), 'Other') AS name, COUNT(DISTINCT q.id) AS requests, SUM(qi.quantity) AS qty
                          FROM quote_items qi
                          JOIN quote_requests q ON q.id = qi.request_id
                          JOIN vendor_products vp ON vp.id = qi.product_id
                          LEFT JOIN item_types it ON it.id = vp.item_type_id
                          WHERE q.created_at >= ? AND q.created_at < ?
                          GROUP BY COALESCE(vp.item_type_id, 0) ORDER BY requests DESC, qty DESC LIMIT $limit",
                    [$p['from'], $p['to_next']]);
}

function an_top_products(PDO $pdo, array $p, int $limit = 8): array {
    return an_rows($pdo, "SELECT vp.id, MAX(vp.name) AS name, MAX(v.business_name) AS vendor, MAX(it.name) AS item_type,
                                 COUNT(DISTINCT q.id) AS requests, SUM(qi.quantity) AS qty,
                                 COUNT(DISTINCT CASE WHEN q.status IN (" . AN_WON . ") THEN q.id END) AS won,
                                 (SELECT ROUND(AVG(r.rating),1) FROM reviews r WHERE r.product_id = vp.id) AS rating
                          FROM quote_items qi
                          JOIN quote_requests q ON q.id = qi.request_id
                          JOIN vendor_products vp ON vp.id = qi.product_id
                          JOIN vendors v ON v.id = vp.vendor_id
                          LEFT JOIN item_types it ON it.id = vp.item_type_id
                          WHERE q.created_at >= ? AND q.created_at < ?
                          GROUP BY vp.id ORDER BY requests DESC, qty DESC LIMIT $limit",
                    [$p['from'], $p['to_next']]);
}

function an_top_vendors(PDO $pdo, array $p, int $limit = 6): array {
    return an_rows($pdo, "SELECT v.id, MAX(v.business_name) AS name,
                                 COUNT(DISTINCT q.id) AS requests, COALESCE(SUM(qi.quantity),0) AS qty,
                                 COUNT(DISTINCT CASE WHEN q.status IN (" . AN_WON . ") THEN q.id END) AS won,
                                 (SELECT ROUND(AVG(r.rating),1) FROM reviews r JOIN vendor_products x ON x.id = r.product_id WHERE x.vendor_id = v.id) AS rating
                          FROM vendors v
                          JOIN vendor_products vp ON vp.vendor_id = v.id
                          JOIN quote_items qi ON qi.product_id = vp.id
                          JOIN quote_requests q ON q.id = qi.request_id
                          WHERE q.created_at >= ? AND q.created_at < ?
                          GROUP BY v.id ORDER BY requests DESC, qty DESC LIMIT $limit",
                    [$p['from'], $p['to_next']]);
}

function an_top_customers(PDO $pdo, array $p, int $limit = 6): array {
    return an_rows($pdo, "SELECT c.id, MAX(c.name) AS name, MAX(c.phone) AS phone,
                                 COUNT(DISTINCT q.id) AS requests,
                                 COUNT(DISTINCT CASE WHEN q.status IN (" . AN_WON . ") THEN q.id END) AS won,
                                 (SELECT COUNT(*) FROM quote_requests z WHERE z.customer_id = c.id) AS lifetime
                          FROM customers c JOIN quote_requests q ON q.customer_id = c.id
                          WHERE q.created_at >= ? AND q.created_at < ?
                          GROUP BY c.id ORDER BY requests DESC, won DESC LIMIT $limit",
                    [$p['from'], $p['to_next']]);
}

function an_recent_reviews(PDO $pdo, int $limit = 5): array {
    return an_rows($pdo, "SELECT r.rating, r.comment, r.customer_name, r.created_at, vp.name AS product, v.business_name AS vendor
                          FROM reviews r JOIN vendor_products vp ON vp.id = r.product_id JOIN vendors v ON v.id = vp.vendor_id
                          ORDER BY r.created_at DESC, r.id DESC LIMIT $limit");
}

/** Things the admin should act on today (all-time, not period based) */
function an_attention(PDO $pdo): array {
    return [
        'stale_requests' => (int)an_scalar($pdo, "SELECT COUNT(*) FROM quote_requests WHERE status = 'new' AND created_at < (NOW() - INTERVAL 1 DAY)"),
        'new_requests'   => (int)an_scalar($pdo, "SELECT COUNT(*) FROM quote_requests WHERE status = 'new'"),
        'pending_vendors'=> (int)an_scalar($pdo, "SELECT COUNT(*) FROM vendors WHERE status = 'pending'"),
        'pending_feedback'=> (int)an_scalar($pdo, "SELECT COUNT(*) FROM site_feedback WHERE status = 'pending'"),
        'open_leads'     => (int)an_scalar($pdo, "SELECT COUNT(*) FROM customers c WHERE NOT EXISTS (SELECT 1 FROM quote_requests q WHERE q.customer_id = c.id)
                                                  AND c.last_seen_at >= (NOW() - INTERVAL 7 DAY)"),
        'upcoming'       => (int)an_scalar($pdo, "SELECT COUNT(*) FROM quote_requests WHERE status = 'confirmed' AND event_date BETWEEN CURDATE() AND (CURDATE() + INTERVAL 7 DAY)"),
        'failed_emails'  => (int)an_scalar($pdo, "SELECT COUNT(*) FROM email_logs WHERE status = 'failed' AND sent_at >= (NOW() - INTERVAL 7 DAY)"),
    ];
}

function an_snapshot(PDO $pdo): array {
    return [
        'customers'       => (int)an_scalar($pdo, "SELECT COUNT(*) FROM customers"),
        'vendors'         => (int)an_scalar($pdo, "SELECT COUNT(*) FROM vendors WHERE status = 'approved'"),
        'products'        => (int)an_scalar($pdo, "SELECT COUNT(*) FROM vendor_products vp JOIN vendors v ON v.id = vp.vendor_id WHERE vp.status = 'active' AND v.status = 'approved'"),
        'repeat'          => (int)an_scalar($pdo, "SELECT COUNT(*) FROM (SELECT customer_id FROM quote_requests WHERE customer_id IS NOT NULL GROUP BY customer_id HAVING COUNT(*) >= 2) t"),
    ];
}

// -------------------------------------------------------------
// CSV reports
// -------------------------------------------------------------

function report_types(): array {
    return [
        'customers'  => 'Customer-wise',
        'products'   => 'Product-wise',
        'vendors'    => 'Vendor-wise',
        'item_types' => 'Category-wise',
        'requests'   => 'All requests',
        'feedback'   => 'Feedback & reviews',
    ];
}

/** One-line explanation shown above each report */
function report_note(string $type): string {
    return [
        'customers'  => 'Every customer active in the period (new, or sent a request), with their request counts in the period.',
        'products'   => 'Every product with how often it was requested in the period. Products with 0 were never requested.',
        'vendors'    => 'Every vendor with how many requests included their products in the period, plus rating.',
        'item_types' => 'Demand per category (Photo Booth, Catering, Tents ...) in the period.',
        'requests'   => 'Every request created in the period, with customer, event and items.',
        'feedback'   => 'Product reviews (after completed events) and website feedback submitted in the period.',
    ][$type] ?? '';
}

/** @return array{headers: string[], rows: array<int, array>} */
function report_data(PDO $pdo, string $type, array $p): array {
    $f = $p['from']; $t = $p['to_next'];

    switch ($type) {
    case 'customers':
        $rows = an_rows($pdo, "SELECT c.name, c.phone, c.email,
                    COUNT(DISTINCT q.id) AS req,
                    COUNT(DISTINCT CASE WHEN q.status IN (" . AN_WON . ") THEN q.id END) AS won,
                    COUNT(DISTINCT CASE WHEN q.status = 'cancelled' THEN q.id END) AS cancelled,
                    (SELECT COUNT(*) FROM quote_requests z WHERE z.customer_id = c.id) AS lifetime,
                    c.last_items, c.created_at, c.last_seen_at
                FROM customers c
                LEFT JOIN quote_requests q ON q.customer_id = c.id AND q.created_at >= ? AND q.created_at < ?
                WHERE q.id IS NOT NULL OR (c.last_seen_at >= ? AND c.last_seen_at < ?) OR (c.created_at >= ? AND c.created_at < ?)
                GROUP BY c.id ORDER BY req DESC, c.last_seen_at DESC", [$f, $t, $f, $t, $f, $t]);
        $out = [];
        foreach ($rows as $r) {
            $status = $r['lifetime'] == 0 ? 'Lead (not ordered)' : ($r['lifetime'] >= 2 ? 'Returning' : 'Ordered');
            $out[] = [$r['name'], $r['phone'], $r['email'], $status, (int)$r['req'], (int)$r['won'], (int)$r['cancelled'],
                      (int)$r['lifetime'], $r['last_items'], $r['created_at'], $r['last_seen_at']];
        }
        return ['headers' => ['Name', 'Phone', 'Email', 'Status', 'Requests (period)', 'Confirmed/Completed', 'Cancelled',
                              'Requests (lifetime)', 'Interested in', 'First seen', 'Last activity'], 'rows' => $out];

    case 'products':
        $rows = an_rows($pdo, "SELECT vp.name, v.business_name AS vendor, COALESCE(it.name, '-') AS item_type, vp.status,
                    COUNT(DISTINCT q.id) AS req,
                    COALESCE(SUM(CASE WHEN q.id IS NOT NULL THEN qi.quantity END), 0) AS qty,
                    COUNT(DISTINCT CASE WHEN q.status IN (" . AN_WON . ") THEN q.id END) AS won,
                    (SELECT ROUND(AVG(r.rating),2) FROM reviews r WHERE r.product_id = vp.id) AS rating,
                    (SELECT COUNT(*) FROM reviews r WHERE r.product_id = vp.id) AS reviews,
                    vp.price, vp.created_at
                FROM vendor_products vp
                JOIN vendors v ON v.id = vp.vendor_id
                LEFT JOIN item_types it ON it.id = vp.item_type_id
                LEFT JOIN quote_items qi ON qi.product_id = vp.id
                LEFT JOIN quote_requests q ON q.id = qi.request_id AND q.created_at >= ? AND q.created_at < ?
                GROUP BY vp.id ORDER BY req DESC, qty DESC, vp.name", [$f, $t]);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [$r['name'], $r['vendor'], $r['item_type'], $r['status'], (int)$r['req'], (int)$r['qty'], (int)$r['won'],
                      $r['rating'] ?? '', (int)$r['reviews'], $r['price'] ?? '', $r['created_at']];
        }
        return ['headers' => ['Product', 'Vendor', 'Category', 'Listing status', 'Requests (period)', 'Quantity requested',
                              'Confirmed/Completed', 'Avg rating', 'Reviews', 'Listed price', 'Added on'], 'rows' => $out];

    case 'vendors':
        $rows = an_rows($pdo, "SELECT v.business_name, v.owner_name, v.email, v.phone, v.status, v.created_at,
                    (SELECT COUNT(*) FROM vendor_products x WHERE x.vendor_id = v.id) AS products,
                    (SELECT COUNT(*) FROM vendor_products x WHERE x.vendor_id = v.id AND x.status = 'active') AS active_products,
                    COUNT(DISTINCT q.id) AS req,
                    COALESCE(SUM(CASE WHEN q.id IS NOT NULL THEN qi.quantity END), 0) AS qty,
                    COUNT(DISTINCT CASE WHEN q.status IN (" . AN_WON . ") THEN q.id END) AS won,
                    (SELECT ROUND(AVG(r.rating),2) FROM reviews r JOIN vendor_products x ON x.id = r.product_id WHERE x.vendor_id = v.id) AS rating,
                    (SELECT COUNT(*) FROM reviews r JOIN vendor_products x ON x.id = r.product_id WHERE x.vendor_id = v.id) AS reviews
                FROM vendors v
                LEFT JOIN vendor_products vp ON vp.vendor_id = v.id
                LEFT JOIN quote_items qi ON qi.product_id = vp.id
                LEFT JOIN quote_requests q ON q.id = qi.request_id AND q.created_at >= ? AND q.created_at < ?
                GROUP BY v.id ORDER BY req DESC, qty DESC, v.business_name", [$f, $t]);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [$r['business_name'], $r['owner_name'], $r['email'], $r['phone'], $r['status'], (int)$r['products'],
                      (int)$r['active_products'], (int)$r['req'], (int)$r['qty'], (int)$r['won'], $r['rating'] ?? '', (int)$r['reviews'], $r['created_at']];
        }
        return ['headers' => ['Vendor', 'Owner', 'Email', 'Phone', 'Account status', 'Products', 'Active products',
                              'Requests (period)', 'Quantity requested', 'Confirmed/Completed', 'Avg rating', 'Reviews', 'Joined'], 'rows' => $out];

    case 'item_types':
        $rows = an_rows($pdo, "SELECT it.name,
                    (SELECT COUNT(*) FROM vendor_products x WHERE x.item_type_id = it.id AND x.status = 'active') AS products,
                    (SELECT COUNT(DISTINCT x.vendor_id) FROM vendor_products x WHERE x.item_type_id = it.id AND x.status = 'active') AS vendors,
                    COUNT(DISTINCT q.id) AS req,
                    COALESCE(SUM(CASE WHEN q.id IS NOT NULL THEN qi.quantity END), 0) AS qty,
                    COUNT(DISTINCT CASE WHEN q.status IN (" . AN_WON . ") THEN q.id END) AS won
                FROM item_types it
                LEFT JOIN vendor_products vp ON vp.item_type_id = it.id
                LEFT JOIN quote_items qi ON qi.product_id = vp.id
                LEFT JOIN quote_requests q ON q.id = qi.request_id AND q.created_at >= ? AND q.created_at < ?
                GROUP BY it.id ORDER BY req DESC, qty DESC, it.name", [$f, $t]);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [$r['name'], (int)$r['products'], (int)$r['vendors'], (int)$r['req'], (int)$r['qty'], (int)$r['won'],
                      $r['req'] > 0 ? round($r['won'] * 100 / $r['req'], 1) . '%' : '-'];
        }
        return ['headers' => ['Category', 'Active products', 'Vendors offering', 'Requests (period)', 'Quantity requested',
                              'Confirmed/Completed', 'Win rate'], 'rows' => $out];

    case 'requests':
        $rows = an_rows($pdo, "SELECT q.id, q.created_at, q.customer_name, q.phone, q.email, q.event_date, q.event_location,
                    q.delivery_type, q.pickup_at, q.return_at, q.status,
                    (SELECT COALESCE(SUM(i.quantity),0) FROM quote_items i WHERE i.request_id = q.id) AS qty,
                    (SELECT MAX(i.is_rental) FROM quote_items i WHERE i.request_id = q.id) AS rental,
                    (SELECT GROUP_CONCAT(CONCAT(p.name, ' x', i.quantity, ' (', v.business_name, ')') ORDER BY i.id SEPARATOR '; ')
                       FROM quote_items i JOIN vendor_products p ON p.id = i.product_id JOIN vendors v ON v.id = p.vendor_id
                      WHERE i.request_id = q.id) AS items
                FROM quote_requests q WHERE q.created_at >= ? AND q.created_at < ? ORDER BY q.created_at DESC, q.id DESC", [$f, $t]);
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['#' . $r['id'], $r['created_at'], $r['customer_name'], $r['phone'], $r['email'], $r['event_date'], $r['event_location'],
                      $r['rental'] ? 'Properties (rental)' : 'Decor', $r['rental'] ? $r['delivery_type'] : '-', $r['pickup_at'], $r['return_at'],
                      ucfirst($r['status']), (int)$r['qty'], $r['items']];
        }
        return ['headers' => ['Request', 'Submitted', 'Customer', 'Phone', 'Email', 'Event date', 'Event location', 'Type',
                              'Delivery / pickup', 'Pickup at', 'Return at', 'Status', 'Total items', 'Items'], 'rows' => $out];

    case 'feedback':
        $rev = an_rows($pdo, "SELECT r.created_at, 'Product review' AS kind, r.customer_name, r.rating,
                    CONCAT(vp.name, ' (', v.business_name, ')') AS about, r.comment
                FROM reviews r JOIN vendor_products vp ON vp.id = r.product_id JOIN vendors v ON v.id = vp.vendor_id
                WHERE r.created_at >= ? AND r.created_at < ?", [$f, $t]);
        $site = an_rows($pdo, "SELECT created_at, CONCAT('Website feedback (', status, ')') AS kind, name AS customer_name, rating,
                    topic AS about, message AS comment FROM site_feedback WHERE created_at >= ? AND created_at < ?", [$f, $t]);
        $all = array_merge($rev, $site);
        usort($all, function ($a, $b) { return strcmp($b['created_at'], $a['created_at']); });
        $out = [];
        foreach ($all as $r) $out[] = [$r['created_at'], $r['kind'], $r['customer_name'], (int)$r['rating'], $r['about'], $r['comment']];
        return ['headers' => ['Date', 'Type', 'Name', 'Rating (1-5)', 'About', 'Comment'], 'rows' => $out];
    }
    return ['headers' => [], 'rows' => []];
}

/** Stop spreadsheet formulas in user-typed text (=, +, -, @) from running when the CSV is opened in Excel. */
function csv_safe($v) {
    if (is_string($v) && $v !== '' && strpos("=+-@\t\r", $v[0]) !== false && !is_numeric($v)) return "'" . $v;
    return $v;
}

function report_send_csv(string $type, array $p, array $data): void {
    require_once __DIR__ . '/admin_ui.php';
    csv_download('mahee-' . $type . '-report-' . $p['from'] . '-to-' . $p['to'] . '.csv', $data['headers'], $data['rows']);
}

/** A period that covers everything (used by the per-tab CSV downloads) */
function an_period_all(): array {
    return ['range' => 'all', 'label' => 'All time', 'from' => '2000-01-01', 'to' => date('Y-m-d'),
            'to_next' => date('Y-m-d', strtotime('+1 day')), 'days' => 1, 'has_prev' => false];
}

// -------------------------------------------------------------
// Per-tab summaries (all-time unless stated)
// -------------------------------------------------------------

function sum_vendors(PDO $pdo): array {
    $st = array_column(an_rows($pdo, "SELECT status, COUNT(*) n FROM vendors GROUP BY status"), 'n', 'status');
    $rating = an_scalar($pdo, "SELECT ROUND(AVG(rating),2) FROM reviews");
    $top = an_rows($pdo, "SELECT v.business_name AS name, COUNT(DISTINCT q.id) AS n
                          FROM vendors v JOIN vendor_products vp ON vp.vendor_id = v.id
                          JOIN quote_items qi ON qi.product_id = vp.id JOIN quote_requests q ON q.id = qi.request_id
                          WHERE q.created_at >= (NOW() - INTERVAL 30 DAY) GROUP BY v.id ORDER BY n DESC LIMIT 1");
    return [
        'total' => array_sum($st), 'approved' => (int)($st['approved'] ?? 0), 'pending' => (int)($st['pending'] ?? 0), 'rejected' => (int)($st['rejected'] ?? 0),
        'products' => (int)an_scalar($pdo, "SELECT COUNT(*) FROM vendor_products vp JOIN vendors v ON v.id = vp.vendor_id WHERE vp.status = 'active' AND v.status = 'approved'"),
        'active30' => (int)an_scalar($pdo, "SELECT COUNT(DISTINCT vp.vendor_id) FROM quote_items qi JOIN vendor_products vp ON vp.id = qi.product_id
                                             JOIN quote_requests q ON q.id = qi.request_id WHERE q.created_at >= (NOW() - INTERVAL 30 DAY)"),
        'no_products' => (int)an_scalar($pdo, "SELECT COUNT(*) FROM vendors v WHERE v.status = 'approved' AND NOT EXISTS (SELECT 1 FROM vendor_products x WHERE x.vendor_id = v.id)"),
        'rating' => $rating, 'top' => $top ? $top[0] : null,
    ];
}

function sum_requests(PDO $pdo): array {
    $st = array_column(an_rows($pdo, "SELECT status, COUNT(*) n FROM quote_requests GROUP BY status"), 'n', 'status');
    $total = array_sum($st);
    $items = (int)an_scalar($pdo, "SELECT COALESCE(SUM(quantity),0) FROM quote_items");
    $rental = (int)an_scalar($pdo, "SELECT COUNT(DISTINCT request_id) FROM quote_items WHERE is_rental = 1");
    $o = ['total' => $total];
    foreach (['new', 'reviewed', 'confirmed', 'completed', 'cancelled'] as $k) $o[$k] = (int)($st[$k] ?? 0);
    $o['month']    = (int)an_scalar($pdo, "SELECT COUNT(*) FROM quote_requests WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')");
    $o['upcoming'] = (int)an_scalar($pdo, "SELECT COUNT(*) FROM quote_requests WHERE status = 'confirmed' AND event_date BETWEEN CURDATE() AND (CURDATE() + INTERVAL 7 DAY)");
    $o['stale']    = (int)an_scalar($pdo, "SELECT COUNT(*) FROM quote_requests WHERE status = 'new' AND created_at < (NOW() - INTERVAL 1 DAY)");
    $o['avg_items'] = $total > 0 ? round($items / $total, 1) : 0;
    $o['rental_pct'] = $total > 0 ? round($rental * 100 / $total) : 0;
    $o['win_pct'] = $total > 0 ? round(($o['confirmed'] + $o['completed']) * 100 / $total, 1) : 0;
    return $o;
}

function sum_customers(PDO $pdo): array {
    $r = an_rows($pdo, "SELECT COUNT(*) AS total, SUM(o = 0) AS leads, SUM(o >= 1) AS ordered, SUM(o >= 2) AS repeat_buyers,
                               SUM(created_at >= (NOW() - INTERVAL 7 DAY)) AS new_week
                        FROM (SELECT c.created_at, (SELECT COUNT(*) FROM quote_requests q WHERE q.customer_id = c.id) AS o FROM customers c) t")[0];
    $o = array_map('intval', $r);
    $o['repeat_rate'] = $o['ordered'] > 0 ? round($o['repeat_buyers'] * 100 / $o['ordered']) : 0;
    $o['conv_rate']   = $o['total'] > 0 ? round($o['ordered'] * 100 / $o['total']) : 0;
    return $o;
}

function sum_feedback(PDO $pdo): array {
    $site = an_rows($pdo, "SELECT COUNT(*) AS n, ROUND(AVG(rating),2) AS a, SUM(status = 'pending') AS pending, SUM(status = 'approved') AS approved FROM site_feedback")[0];
    $prod = an_rows($pdo, "SELECT COUNT(*) AS n, ROUND(AVG(rating),2) AS a FROM reviews")[0];
    $dist = array_fill(1, 5, 0);
    foreach (an_rows($pdo, "SELECT rating, COUNT(*) n FROM (SELECT rating FROM site_feedback UNION ALL SELECT rating FROM reviews) t GROUP BY rating") as $r) {
        if (isset($dist[(int)$r['rating']])) $dist[(int)$r['rating']] = (int)$r['n'];
    }
    $topics = array_column(an_rows($pdo, "SELECT topic, COUNT(*) n FROM site_feedback GROUP BY topic"), 'n', 'topic');
    return ['site_n' => (int)$site['n'], 'site_avg' => $site['n'] ? $site['a'] : null, 'pending' => (int)$site['pending'], 'approved' => (int)$site['approved'],
            'prod_n' => (int)$prod['n'], 'prod_avg' => $prod['n'] ? $prod['a'] : null, 'dist' => $dist, 'low' => $dist[1] + $dist[2], 'topics' => $topics];
}

/** Query string that keeps the selected period */
function an_qs(array $p, array $extra = []): string {
    $q = ['range' => $p['range']];
    if ($p['range'] === 'custom') { $q['from'] = $p['from']; $q['to'] = $p['to']; }
    return http_build_query($q + $extra);
}
