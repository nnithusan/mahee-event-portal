<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/analytics.php';

require_admin_login();
customers_backfill($pdo);

$types = report_types();
$type  = $_GET['type'] ?? 'customers';
if (!isset($types[$type])) $type = 'customers';

$p    = an_period($pdo);
$data = report_data($pdo, $type, $p);

if (($_GET['csv'] ?? '') === '1') {
    report_send_csv($type, $p, $data);
}

$total   = count($data['rows']);
$limit   = 300;
$shown   = array_slice($data['rows'], 0, $limit);
$page_title = 'Reports';
require_once __DIR__ . '/../includes/admin_header.php';
?>
<style>
    .rp-tabs { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:14px; }
    .rp-tabs a { padding:8px 16px; border-radius:12px; border:1.5px solid var(--panel-border); background:#fff; color:var(--heading); text-decoration:none; font-weight:700; font-size:.88rem; }
    .rp-tabs a:hover { border-color:var(--gold); }
    .rp-tabs a.on { background:var(--midnight); color:var(--gold); border-color:var(--midnight); }
    .rp-table th { white-space:nowrap; font-size:.74rem; text-transform:uppercase; letter-spacing:.04em; }
    .rp-table td { font-size:.86rem; max-width:320px; }
</style>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-2 mb-2">
    <div>
        <h4 class="mb-0">Reports</h4>
        <div class="small text-muted"><?= e($p['label']) ?> · <?= e(date('M j, Y', strtotime($p['from']))) ?> – <?= e(date('M j, Y', strtotime($p['to']))) ?></div>
    </div>
    <a class="btn btn-brand" href="reports.php?type=<?= e($type) ?>&amp;<?= e(an_qs($p)) ?>&amp;csv=1">⬇ Download CSV (<?= (int)$total ?> rows)</a>
</div>

<form method="get" class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <input type="hidden" name="type" value="<?= e($type) ?>">
    <select name="range" class="form-select form-select-sm" style="width:auto" id="rangeSel" onchange="document.getElementById('cust').style.display = this.value==='custom' ? 'flex' : 'none'; if(this.value!=='custom') this.form.submit();">
        <?php foreach ($p['labels'] as $k => $lab): ?>
            <option value="<?= e($k) ?>" <?= $p['range'] === (string)$k ? 'selected' : '' ?>><?= e($lab) ?></option>
        <?php endforeach; ?>
    </select>
    <span id="cust" class="align-items-center gap-2" style="display:<?= $p['range'] === 'custom' ? 'flex' : 'none' ?>">
        <input type="date" name="from" value="<?= e($p['from']) ?>" class="form-control form-control-sm" style="width:auto">
        <span class="small text-muted">to</span>
        <input type="date" name="to" value="<?= e($p['to']) ?>" class="form-control form-control-sm" style="width:auto">
        <button class="btn btn-sm btn-dark">Apply</button>
    </span>
</form>

<div class="rp-tabs">
    <?php foreach ($types as $k => $lab): ?>
        <a href="reports.php?type=<?= e($k) ?>&amp;<?= e(an_qs($p)) ?>" class="<?= $type === $k ? 'on' : '' ?>"><?= e($lab) ?></a>
    <?php endforeach; ?>
</div>

<p class="text-muted small"><?= e(report_note($type)) ?></p>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0 rp-table">
                <thead class="table-light"><tr>
                    <?php foreach ($data['headers'] as $h): ?><th><?= e($h) ?></th><?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php if (!$shown): ?>
                    <tr><td colspan="<?= count($data['headers']) ?>" class="text-center text-muted py-4">No data in this period.</td></tr>
                <?php else: foreach ($shown as $row): ?>
                    <tr><?php foreach ($row as $cell): ?><td><?= e((string)$cell) ?></td><?php endforeach; ?></tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php if ($total > $limit): ?>
    <p class="small text-muted mt-2">Showing the first <?= $limit ?> of <?= (int)$total ?> rows. The CSV download contains all rows.</p>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
