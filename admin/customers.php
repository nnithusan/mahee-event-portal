<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customers.php';
require_once __DIR__ . '/../includes/analytics.php';
require_once __DIR__ . '/../includes/admin_ui.php';

require_admin_login();
customers_backfill($pdo);   // links older requests to customer records (one-time work)

$filter = $_GET['f'] ?? 'all';
if (!in_array($filter, ['all', 'leads', 'ordered', 'returning'], true)) $filter = 'all';
$q      = trim($_GET['q'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 25;

$base = "SELECT c.*,
            (SELECT COUNT(*) FROM quote_requests r WHERE r.customer_id = c.id) AS orders,
            (SELECT COUNT(*) FROM quote_requests r WHERE r.customer_id = c.id AND r.status IN ('confirmed','completed')) AS won,
            (SELECT MAX(r.created_at) FROM quote_requests r WHERE r.customer_id = c.id) AS last_order
        FROM customers c";
$where = []; $params = [];
if ($q !== '') {
    $where[] = "(c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
$wsql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$having = ['all' => '', 'leads' => ' HAVING orders = 0', 'ordered' => ' HAVING orders >= 1', 'returning' => ' HAVING orders >= 2'][$filter];

// CSV export of the current filter
if (($_GET['export'] ?? '') === '1' || ($_GET['csv'] ?? '') === '1') {
    $stmt = $pdo->prepare("SELECT * FROM ($base$wsql) t" . str_replace('HAVING', 'WHERE', $having) . " ORDER BY last_seen_at DESC");
    $stmt->execute($params);
    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [$r['name'], $r['phone'], $r['email'], $r['orders'] == 0 ? 'Lead (not ordered)' : ($r['orders'] > 1 ? 'Returning' : 'Ordered'),
                   $r['orders'], $r['won'], $r['last_items'], $r['created_at'], $r['last_seen_at']];
    }
    csv_download('customers-' . $filter . '-' . date('Y-m-d') . '.csv',
        ['Name', 'Phone', 'Email', 'Status', 'Requests', 'Confirmed/Completed', 'Interested in', 'First seen', 'Last activity'], $rows);
}

// Tab counts
$counts = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(o = 0) AS leads, SUM(o >= 1) AS ordered, SUM(o >= 2) AS repeat_buyers
     FROM (SELECT (SELECT COUNT(*) FROM quote_requests r WHERE r.customer_id = c.id) AS o FROM customers c) t"
)->fetch();

$total_rows = $pdo->prepare("SELECT COUNT(*) FROM ($base$wsql$having) t");
$total_rows->execute($params);
$total_rows = (int)$total_rows->fetchColumn();
$pages = max(1, (int)ceil($total_rows / $per));
$page  = min($page, $pages);
$offset = ($page - 1) * $per;

$stmt = $pdo->prepare("$base$wsql$having ORDER BY c.last_seen_at DESC, c.id DESC LIMIT $per OFFSET $offset");
$stmt->execute($params);
$customers = $stmt->fetchAll();

function cust_badge(array $c): string {
    if ((int)$c['orders'] === 0) return '<span class="badge bg-warning text-dark">Lead · not ordered</span>';
    if ((int)$c['orders'] >= 2)  return '<span class="badge bg-success">Returning · ' . (int)$c['orders'] . ' requests</span>';
    return '<span class="badge bg-primary">Ordered</span>';
}
function tab_url(string $f, string $q): string { return 'customers.php?f=' . $f . ($q !== '' ? '&q=' . urlencode($q) : ''); }

$sc = sum_customers($pdo);
$page_title = 'Customers';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h4 class="mb-0">Customers</h4>
    <a href="customers.php?<?= http_build_query(['f' => $filter, 'q' => $q, 'export' => 1]) ?>" class="btn btn-sm btn-outline-dark">⬇ Download CSV</a>
</div>

<?php
admin_stat_tiles([
    ['Total customers', $sc['total'],   'Gave name + phone', '', 'customers.php?f=all'],
    ['Leads',           $sc['leads'],   'Not ordered yet', $sc['leads'] ? 'warn' : 'good', 'customers.php?f=leads'],
    ['Ordered',         $sc['ordered'], $sc['conv_rate'] . '% of all customers', 'info', 'customers.php?f=ordered'],
    ['Returning',       $sc['repeat_buyers'], $sc['repeat_rate'] . '% of buyers', 'good', 'customers.php?f=returning'],
    ['New this week',   $sc['new_week'], 'Last 7 days', ''],
]);
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div class="btn-group btn-group-sm flex-wrap">
        <a href="<?= e(tab_url('all', $q)) ?>"       class="btn btn-<?= $filter === 'all' ? 'dark' : 'outline-dark' ?>">All (<?= (int)$counts['total'] ?>)</a>
        <a href="<?= e(tab_url('leads', $q)) ?>"     class="btn btn-<?= $filter === 'leads' ? 'dark' : 'outline-dark' ?>">Leads – not ordered (<?= (int)$counts['leads'] ?>)</a>
        <a href="<?= e(tab_url('ordered', $q)) ?>"   class="btn btn-<?= $filter === 'ordered' ? 'dark' : 'outline-dark' ?>">Ordered (<?= (int)$counts['ordered'] ?>)</a>
        <a href="<?= e(tab_url('returning', $q)) ?>" class="btn btn-<?= $filter === 'returning' ? 'dark' : 'outline-dark' ?>">Returning (<?= (int)$counts['repeat_buyers'] ?>)</a>
    </div>
    <form method="get" class="d-flex gap-2">
        <input type="hidden" name="f" value="<?= e($filter) ?>">
        <input type="text" name="q" value="<?= e($q) ?>" class="form-control form-control-sm" placeholder="Search name / phone / email">
        <button class="btn btn-sm btn-dark">Search</button>
    </form>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Customer</th><th>Contact</th><th>Status</th><th>Interested in</th><th>Last activity</th><th></th></tr>
                </thead>
                <tbody>
                <?php if (!$customers): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No customers found.</td></tr>
                <?php else: foreach ($customers as $c):
                    $digits = preg_replace('/\D+/', '', $c['phone']); ?>
                    <tr>
                        <td class="fw-semibold"><a href="customer_view.php?id=<?= (int)$c['id'] ?>" class="text-decoration-none"><?= e($c['name']) ?></a></td>
                        <td>
                            <a href="tel:<?= e($c['phone']) ?>" class="text-decoration-none">📞 <?= e($c['phone']) ?></a>
                            <a href="https://wa.me/<?= e($digits) ?>" target="_blank" rel="noopener" class="small ms-1">WhatsApp</a>
                            <?php if ($c['email']): ?><div class="small text-muted"><?= e($c['email']) ?></div><?php endif; ?>
                        </td>
                        <td><?= cust_badge($c) ?><?php if ($c['won']): ?><div class="small text-muted"><?= (int)$c['won'] ?> confirmed/completed</div><?php endif; ?></td>
                        <td class="small text-muted" style="max-width:260px;"><?= $c['last_items'] ? e(mb_strimwidth($c['last_items'], 0, 90, '…')) : '—' ?></td>
                        <td class="small text-muted"><?= e(date('M j, Y g:i A', strtotime($c['last_seen_at']))) ?></td>
                        <td class="text-end"><a href="customer_view.php?id=<?= (int)$c['id'] ?>" class="btn btn-sm btn-outline-dark">View</a></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($pages > 1): ?>
    <nav class="mt-3"><ul class="pagination pagination-sm justify-content-center">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                <a class="page-link" href="customers.php?<?= http_build_query(['f' => $filter, 'q' => $q, 'page' => $i]) ?>"><?= $i ?></a>
            </li>
        <?php endfor; ?>
    </ul></nav>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
