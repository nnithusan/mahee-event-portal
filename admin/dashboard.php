<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/analytics.php';

require_admin_login();
customers_backfill($pdo);

$p    = an_period($pdo);
$now  = an_kpis($pdo, $p['from'], $p['to_next']);
$prev = $p['has_prev'] ? an_kpis($pdo, $p['prev_from'], $p['prev_to_next']) : null;

$trend    = an_trend($pdo, $p);
$status   = an_status_counts($pdo, $p);
$split    = an_split($pdo, $p);
$types    = an_top_item_types($pdo, $p, 8);
$products = an_top_products($pdo, $p, 8);
$vendors  = an_top_vendors($pdo, $p, 6);
$custs    = an_top_customers($pdo, $p, 6);
$reviews  = an_recent_reviews($pdo, 4);
$attn     = an_attention($pdo);
$snap     = an_snapshot($pdo);

// KPI card definitions: [label, value, delta, suffix, link, hint]
function dash_delta($now, $prev, $key, $invert = false) {
    if (!$prev || $now[$key] === null) return '';
    $d = an_delta($now[$key], $prev[$key]);
    if ($d === null) return '<span class="kpi-delta flat">new</span>';
    if ($d == 0)     return '<span class="kpi-delta flat">no change</span>';
    $good = $invert ? ($d < 0) : ($d > 0);
    return '<span class="kpi-delta ' . ($good ? 'up' : 'down') . '">' . ($d > 0 ? '▲ ' : '▼ ') . abs($d) . '%</span>';
}
$kpis = [
    ['New customers',      $now['leads'],     dash_delta($now, $prev, 'leads'),     '',  'customers.php',                'New contacts'],
    ['Requests',           $now['requests'],  dash_delta($now, $prev, 'requests'),  '',  'reports.php?type=requests&' . an_qs($p), 'Submitted'],
    ['Confirmed / done',   $now['won'],       dash_delta($now, $prev, 'won'),       '',  'requests.php?status=confirmed','Requests won'],
    ['Win rate',           $now['conv'] === null ? '–' : $now['conv'], dash_delta($now, $prev, 'conv'), $now['conv'] === null ? '' : '%', 'reports.php?type=item_types&' . an_qs($p), 'Requests won %'],
    ['Lead → request',     $now['lead_to_req'] === null ? '–' : $now['lead_to_req'], dash_delta($now, $prev, 'lead_to_req'), $now['lead_to_req'] === null ? '' : '%', 'customers.php?f=leads', 'Contacts who ordered'],
    ['Avg rating',         $now['rating'] === null ? '–' : $now['rating'], dash_delta($now, $prev, 'rating'), $now['rating'] === null ? '' : ' / 5', 'reports.php?type=feedback&' . an_qs($p), $now['reviews'] . ' review' . ($now['reviews'] == 1 ? '' : 's')],
];

$st_colors = ['new' => '#3B6FD4', 'reviewed' => '#2FA5B8', 'confirmed' => '#2E9E6B', 'completed' => '#6B7280', 'cancelled' => '#C8442B'];
$funnel = [
    ['New customers', $now['leads'], '#D9A441'],
    ['Requests sent', $now['requests'], '#C98B2B'],
    ['Confirmed / done', $now['won'], '#2E9E6B'],
    ['Completed events', $now['completed'], '#1F6F4B'],
];
$fmax = max(1, ...array_column($funnel, 1));

$page_title = 'Dashboard';
require_once __DIR__ . '/../includes/admin_header.php';
?>
<style>
    .dash-head { display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:12px; margin:6px 0 18px; }
    .dash-head h4 { margin:0; }
    .dash-sub { color:var(--muted); font-size:.88rem; }
    .range-pills { display:flex; flex-wrap:wrap; gap:6px; }
    .range-pills a { padding:6px 14px; border-radius:999px; border:1.5px solid var(--panel-border); background:#fff; color:var(--heading); text-decoration:none; font-size:.84rem; font-weight:600; }
    .range-pills a:hover { border-color:var(--gold); }
    .range-pills a.on { background:var(--midnight); color:var(--gold); border-color:var(--midnight); }
    .kpi { background:#fff; border:1px solid var(--panel-border); border-radius:16px; padding:16px 18px; height:100%; box-shadow:0 4px 14px rgba(22,18,12,.05); position:relative; overflow:hidden; display:block; color:inherit; text-decoration:none; transition:transform .15s, box-shadow .15s; }
    .kpi:hover { transform:translateY(-2px); box-shadow:0 10px 24px rgba(22,18,12,.1); color:inherit; }
    .kpi::before { content:""; position:absolute; left:0; top:0; bottom:0; width:4px; background:var(--gold-grad, #D9A441); }
    .kpi .lb { font-size:.78rem; text-transform:uppercase; letter-spacing:.06em; color:var(--muted); font-weight:700; }
    .kpi .vl { font-size:2rem; font-weight:800; line-height:1.15; color:var(--heading); margin-top:4px; }
    .kpi .vl small { font-size:1rem; font-weight:700; color:var(--muted); }
    .kpi .ft { display:flex; justify-content:space-between; align-items:center; margin-top:6px; font-size:.78rem; color:var(--muted); gap:6px; }
    .kpi-delta { font-weight:700; padding:2px 8px; border-radius:999px; font-size:.74rem; white-space:nowrap; }
    .kpi-delta.up { background:#e3f5ec; color:#1b7a4f; } .kpi-delta.down { background:#fde8e4; color:#b13a25; } .kpi-delta.flat { background:#eee; color:#666; }
    .panel { background:#fff; border:1px solid var(--panel-border); border-radius:16px; padding:18px 20px; height:100%; box-shadow:0 4px 14px rgba(22,18,12,.05); }
    .panel h6 { font-weight:800; margin:0 0 2px; }
    .panel .hint { color:var(--muted); font-size:.8rem; margin-bottom:12px; }
    .panel .head { display:flex; justify-content:space-between; align-items:flex-start; gap:8px; }
    .panel .head a { font-size:.8rem; white-space:nowrap; }
    .chart-box { position:relative; height:280px; }
    .chart-box.sm { height:220px; }
    .fn-row { display:flex; align-items:center; gap:10px; margin-bottom:10px; font-size:.85rem; }
    .fn-row .nm { width:120px; flex:0 0 120px; color:var(--muted); font-weight:600; }
    .fn-row .bar { flex:1; background:#f3eee2; border-radius:8px; height:26px; overflow:hidden; }
    .fn-row .bar i { display:block; height:100%; border-radius:8px; min-width:2px; }
    .fn-row .n { width:40px; text-align:right; font-weight:800; }
    .att { display:flex; align-items:center; gap:10px; padding:9px 0; border-bottom:1px dashed var(--panel-border); text-decoration:none; color:var(--heading); font-size:.88rem; }
    .att:last-child { border-bottom:0; }
    .att .c { min-width:34px; height:30px; border-radius:9px; display:grid; place-items:center; font-weight:800; background:#f3eee2; }
    .att.hot .c { background:#fde8e4; color:#b13a25; } .att.warm .c { background:#fff1cf; color:#8a5f00; } .att.ok .c { background:#e3f5ec; color:#1b7a4f; }
    .att small { color:var(--muted); display:block; }
    .mini-table { width:100%; font-size:.86rem; }
    .mini-table th { font-size:.72rem; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); font-weight:700; padding:4px 6px; border-bottom:1px solid var(--panel-border); }
    .mini-table td { padding:7px 6px; border-bottom:1px dashed var(--panel-border); vertical-align:middle; }
    .mini-table tr:last-child td { border-bottom:0; }
    .mini-table .num { text-align:right; font-variant-numeric:tabular-nums; }
    .rk { display:inline-grid; place-items:center; width:22px; height:22px; border-radius:7px; background:#f3eee2; font-size:.74rem; font-weight:800; margin-right:8px; }
    .rk.r1 { background:var(--gold-grad, #D9A441); color:#16120C; }
    .stars { color:#D9A441; letter-spacing:1px; white-space:nowrap; }
    .empty-note { color:var(--muted); font-size:.88rem; padding:18px 0; text-align:center; }
    .dl-row { display:flex; flex-wrap:wrap; gap:8px; }
    .dl-row a { font-size:.82rem; }
    .snap { display:flex; flex-wrap:wrap; gap:18px; font-size:.85rem; color:var(--muted); }
    .snap b { color:var(--heading); font-size:1.05rem; }
    @media print { .range-pills, .custom-range, .dl-row { display:none; } }
</style>

<!-- Header + period selector -->
<div class="dash-head">
    <div>
        <h4>Welcome, <?= e($_SESSION['admin_name']) ?></h4>
        <div class="dash-sub">
            <?= e($p['label']) ?> · <?= e(date('M j, Y', strtotime($p['from']))) ?> – <?= e(date('M j, Y', strtotime($p['to']))) ?>
            <?php if ($p['has_prev']): ?> · compared with the previous <?= (int)$p['days'] ?> day<?= $p['days'] == 1 ? '' : 's' ?><?php endif; ?>
        </div>
    </div>
    <div class="range-pills">
        <?php foreach (['7', '30', '90', '365', 'ytd', 'all'] as $r): ?>
            <a href="dashboard.php?range=<?= $r ?>" class="<?= $p['range'] === (string)$r ? 'on' : '' ?>"><?= e($p['labels'][$r]) ?></a>
        <?php endforeach; ?>
    </div>
</div>
<form method="get" class="custom-range d-flex flex-wrap align-items-center gap-2 mb-3">
    <input type="hidden" name="range" value="custom">
    <span class="small text-muted">Custom:</span>
    <input type="date" name="from" value="<?= e($p['from']) ?>" class="form-control form-control-sm" style="width:auto">
    <span class="small text-muted">to</span>
    <input type="date" name="to" value="<?= e($p['to']) ?>" class="form-control form-control-sm" style="width:auto">
    <button class="btn btn-sm btn-dark">Apply</button>
    <a href="reports.php?<?= e(an_qs($p)) ?>" class="btn btn-sm btn-outline-dark ms-md-auto">📥 Reports &amp; CSV downloads</a>
</form>

<!-- KPI cards -->
<div class="row g-3">
    <?php foreach ($kpis as $k): ?>
        <div class="col-xl-2 col-md-4 col-6">
            <a class="kpi" href="<?= e($k[4]) ?>">
                <div class="lb"><?= e($k[0]) ?></div>
                <div class="vl"><?= e((string)$k[1]) ?><small><?= e($k[3]) ?></small></div>
                <div class="ft"><span><?= e($k[5]) ?></span><?= $k[2] ?></div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<!-- Trend + status -->
<div class="row g-3 mt-1">
    <div class="col-lg-8">
        <div class="panel">
            <div class="head"><div><h6>Customers &amp; requests over time</h6>
                <div class="hint">New customers captured, requests submitted and confirmed, per <?= $trend['monthly'] ? 'month' : 'day' ?></div></div></div>
            <div class="chart-box"><canvas id="trendChart"></canvas></div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="panel">
            <div class="head"><div><h6>Request status</h6><div class="hint">Where this period's requests stand</div></div>
                <a href="requests.php">Open</a></div>
            <?php if ($now['requests'] > 0): ?>
                <div class="chart-box sm"><canvas id="statusChart"></canvas></div>
            <?php else: ?>
                <div class="empty-note">No requests in this period.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Pipeline + needs attention + demand split -->
<div class="row g-3 mt-1">
    <div class="col-lg-4">
        <div class="panel">
            <h6>Sales pipeline</h6><div class="hint">From first contact to completed event</div>
            <?php foreach ($funnel as $f): ?>
                <div class="fn-row">
                    <div class="nm"><?= e($f[0]) ?></div>
                    <div class="bar"><i style="width:<?= round($f[1] * 100 / $fmax) ?>%; background:<?= $f[2] ?>"></i></div>
                    <div class="n"><?= (int)$f[1] ?></div>
                </div>
            <?php endforeach; ?>
            <div class="small text-muted mt-2">
                Cancelled: <b><?= (int)$now['cancelled'] ?></b> · Items requested: <b><?= (int)$now['items'] ?></b>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="panel">
            <h6>Needs your attention</h6><div class="hint">Live — not affected by the date range</div>
            <?php
            $rows = [
                ['stale_requests',  'Requests waiting over 24 hours',          'requests.php?status=new',        'hot'],
                ['new_requests',    'New requests to review',                  'requests.php?status=new',        'warm'],
                ['pending_vendors', 'Vendors awaiting approval',               'vendors.php?status=pending',     'warm'],
                ['open_leads',      'Leads from last 7 days — not ordered yet','customers.php?f=leads',          'warm'],
                ['upcoming',        'Confirmed events in the next 7 days',     'requests.php?status=confirmed',  'ok'],
                ['pending_feedback','Website feedback to approve',             'feedback.php?status=pending',    'warm'],
                ['failed_emails',   'Failed emails in the last 7 days',        'requests.php',                   'hot'],
            ];
            foreach ($rows as $r):
                $n = $attn[$r[0]]; $cls = $n > 0 ? $r[3] : 'ok';
                if ($r[0] === 'upcoming') $cls = $n > 0 ? 'ok' : '';
            ?>
                <a class="att <?= $cls ?>" href="<?= e($r[2]) ?>"><span class="c"><?= (int)$n ?></span><span><?= e($r[1]) ?></span></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="panel">
            <div class="head"><div><h6>What customers ask for</h6><div class="hint">Requests per category · Décor vs Properties</div></div>
                <a href="reports.php?type=item_types&amp;<?= e(an_qs($p)) ?>">Details</a></div>
            <?php if ($types): ?>
                <div class="chart-box sm"><canvas id="typeChart"></canvas></div>
                <div class="small text-muted mt-2">
                    Items requested: <b>Décor <?= (int)$split['decor'] ?></b> · <b>Properties <?= (int)$split['properties'] ?></b>
                </div>
            <?php else: ?>
                <div class="empty-note">No items requested in this period.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Products + vendors -->
<div class="row g-3 mt-1">
    <div class="col-lg-7">
        <div class="panel">
            <div class="head"><div><h6>Top products</h6><div class="hint">Most requested in this period</div></div>
                <a href="reports.php?type=products&amp;<?= e(an_qs($p)) ?>">Full report</a></div>
            <?php if (!$products): ?><div class="empty-note">No product requests yet.</div><?php else: ?>
            <div class="table-responsive"><table class="mini-table">
                <thead><tr><th>Product</th><th>Vendor</th><th class="num">Requests</th><th class="num">Qty</th><th class="num">Won</th><th class="num">Rating</th></tr></thead>
                <tbody>
                <?php foreach ($products as $i => $r): ?>
                    <tr>
                        <td><span class="rk <?= $i === 0 ? 'r1' : '' ?>"><?= $i + 1 ?></span><b><?= e($r['name']) ?></b>
                            <?php if ($r['item_type']): ?><div class="small text-muted" style="margin-left:30px"><?= e($r['item_type']) ?></div><?php endif; ?></td>
                        <td class="small"><?= e($r['vendor']) ?></td>
                        <td class="num"><b><?= (int)$r['requests'] ?></b></td>
                        <td class="num"><?= (int)$r['qty'] ?></td>
                        <td class="num"><?= (int)$r['won'] ?></td>
                        <td class="num"><?= $r['rating'] !== null ? '<span class="stars">★</span> ' . e($r['rating']) : '–' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="panel">
            <div class="head"><div><h6>Top vendors</h6><div class="hint">Whose products are requested most</div></div>
                <a href="reports.php?type=vendors&amp;<?= e(an_qs($p)) ?>">Full report</a></div>
            <?php if (!$vendors): ?><div class="empty-note">No vendor activity yet.</div><?php else: ?>
            <div class="table-responsive"><table class="mini-table">
                <thead><tr><th>Vendor</th><th class="num">Requests</th><th class="num">Won</th><th class="num">Rating</th></tr></thead>
                <tbody>
                <?php foreach ($vendors as $i => $r): ?>
                    <tr>
                        <td><span class="rk <?= $i === 0 ? 'r1' : '' ?>"><?= $i + 1 ?></span><b><?= e($r['name']) ?></b></td>
                        <td class="num"><b><?= (int)$r['requests'] ?></b></td>
                        <td class="num"><?= (int)$r['won'] ?></td>
                        <td class="num"><?= $r['rating'] !== null ? '<span class="stars">★</span> ' . e($r['rating']) : '–' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Customers + feedback -->
<div class="row g-3 mt-1">
    <div class="col-lg-6">
        <div class="panel">
            <div class="head"><div><h6>Top customers</h6><div class="hint">Most requests in this period</div></div>
                <a href="reports.php?type=customers&amp;<?= e(an_qs($p)) ?>">Full report</a></div>
            <?php if (!$custs): ?><div class="empty-note">No customer requests yet.</div><?php else: ?>
            <div class="table-responsive"><table class="mini-table">
                <thead><tr><th>Customer</th><th>Phone</th><th class="num">Requests</th><th class="num">Won</th><th class="num">Lifetime</th></tr></thead>
                <tbody>
                <?php foreach ($custs as $i => $r): ?>
                    <tr>
                        <td><span class="rk <?= $i === 0 ? 'r1' : '' ?>"><?= $i + 1 ?></span><a href="customer_view.php?id=<?= (int)$r['id'] ?>" class="text-decoration-none fw-bold"><?= e($r['name']) ?></a></td>
                        <td class="small"><?= e($r['phone']) ?></td>
                        <td class="num"><b><?= (int)$r['requests'] ?></b></td>
                        <td class="num"><?= (int)$r['won'] ?></td>
                        <td class="num"><?= (int)$r['lifetime'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="panel">
            <div class="head"><div><h6>Latest customer reviews</h6><div class="hint">After completed events</div></div>
                <a href="reports.php?type=feedback&amp;<?= e(an_qs($p)) ?>">All feedback</a></div>
            <?php if (!$reviews): ?><div class="empty-note">No reviews yet. They arrive after you mark a request Completed.</div><?php else: foreach ($reviews as $r): ?>
                <div class="py-2" style="border-bottom:1px dashed var(--panel-border)">
                    <div class="d-flex justify-content-between gap-2">
                        <b class="small"><?= e($r['product']) ?> <span class="text-muted fw-normal">· <?= e($r['vendor']) ?></span></b>
                        <span class="stars small"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></span>
                    </div>
                    <?php if ($r['comment']): ?><div class="small text-muted">“<?= e(mb_strimwidth($r['comment'], 0, 140, '…')) ?>” — <?= e($r['customer_name']) ?></div><?php endif; ?>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<!-- Snapshot + downloads -->
<div class="panel mt-3">
    <div class="d-flex justify-content-between flex-wrap gap-3 align-items-center">
        <div class="snap">
            <span><b><?= (int)$snap['customers'] ?></b> customers in total</span>
            <span><b><?= (int)$snap['repeat'] ?></b> returning customers</span>
            <span><b><?= (int)$snap['vendors'] ?></b> approved vendors</span>
            <span><b><?= (int)$snap['products'] ?></b> live products</span>
        </div>
        <div class="dl-row">
            <span class="small text-muted align-self-center">Download CSV:</span>
            <?php foreach (report_types() as $key => $lab): ?>
                <a class="btn btn-sm btn-outline-dark" href="reports.php?type=<?= e($key) ?>&amp;<?= e(an_qs($p)) ?>&amp;csv=1"><?= e($lab) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    if (typeof Chart === 'undefined') return;   // offline: tables still work
    Chart.defaults.font.family = 'inherit';
    Chart.defaults.color = '#6b6455';

    var trend = <?= json_encode($trend, JSON_UNESCAPED_UNICODE) ?>;
    new Chart(document.getElementById('trendChart'), {
        type: 'line',
        data: { labels: trend.labels, datasets: [
            { label: 'New customers', data: trend.leads,    borderColor: '#D9A441', backgroundColor: 'rgba(217,164,65,.18)', fill: true, tension: .3, pointRadius: trend.labels.length > 40 ? 0 : 3 },
            { label: 'Requests',      data: trend.requests, borderColor: '#0B0F1A', backgroundColor: 'rgba(11,15,26,.06)',   fill: false, tension: .3, pointRadius: trend.labels.length > 40 ? 0 : 3 },
            { label: 'Confirmed / done', data: trend.won,   borderColor: '#2E9E6B', borderDash: [5,4], fill: false, tension: .3, pointRadius: 0 }
        ]},
        options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
            plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(0,0,0,.06)' } }, x: { grid: { display: false }, ticks: { maxTicksLimit: 10 } } } }
    });

    var st = document.getElementById('statusChart');
    if (st) {
        var labels = <?= json_encode(array_map('ucfirst', array_keys($status))) ?>;
        new Chart(st, { type: 'doughnut',
            data: { labels: labels, datasets: [{ data: <?= json_encode(array_values($status)) ?>,
                backgroundColor: <?= json_encode(array_values($st_colors)) ?>, borderWidth: 2, borderColor: '#fff' }] },
            options: { responsive: true, maintainAspectRatio: false, cutout: '62%',
                plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } } } } });
    }

    var ty = document.getElementById('typeChart');
    if (ty) {
        new Chart(ty, { type: 'bar',
            data: { labels: <?= json_encode(array_column($types, 'name'), JSON_UNESCAPED_UNICODE) ?>,
                    datasets: [{ label: 'Requests', data: <?= json_encode(array_map('intval', array_column($types, 'requests'))) ?>,
                        backgroundColor: '#D9A441', borderRadius: 6 }] },
            options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
                scales: { x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(0,0,0,.06)' } }, y: { grid: { display: false } } } } });
    }
})();
</script>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
