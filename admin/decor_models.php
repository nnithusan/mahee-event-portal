<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_ui.php';
require_once __DIR__ . '/../includes/decor_models.php';

require_admin_login();

$ready = decor_models_ready($pdo);

// --- Actions: show / hide / delete ---
if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $model  = $id > 0 ? decor_model_find($pdo, $id) : null;

    if (!$model) {
        set_flash('danger', 'Décor model not found.');
    } elseif ($action === 'hide' || $action === 'show') {
        $pdo->prepare("UPDATE decor_models SET status = ? WHERE id = ?")
            ->execute([$action === 'hide' ? 'hidden' : 'active', $id]);
        set_flash('success', '"' . $model['name'] . '" is now ' . ($action === 'hide' ? 'hidden from customers.' : 'visible to customers.'));
    } elseif ($action === 'delete') {
        decor_model_delete($pdo, $id);
        set_flash('success', '"' . $model['name'] . '" was deleted. Old orders still show its name.');
    }
    redirect('decor_models.php' . (isset($_GET['status']) ? '?status=' . urlencode($_GET['status']) : ''));
}

$filter = $_GET['status'] ?? 'all';
if (!in_array($filter, ['all', 'active', 'hidden'], true)) { $filter = 'all'; }

$models = []; $places = []; $photo_counts = []; $order_counts = []; $tiles = [];
if ($ready) {
    $sql = "SELECT * FROM decor_models" . ($filter !== 'all' ? " WHERE status = ?" : '') . " ORDER BY sort_order, name";
    $st = $pdo->prepare($sql);
    $st->execute($filter !== 'all' ? [$filter] : []);
    $models = $st->fetchAll();

    foreach ($pdo->query(
        "SELECT mv.model_id, v.name FROM decor_model_venues mv JOIN venues v ON v.id = mv.venue_id ORDER BY v.parent_id IS NULL, v.sort_order, v.id"
    )->fetchAll() as $r) { $places[(int)$r['model_id']][] = $r['name']; }

    foreach ($pdo->query("SELECT model_id, COUNT(*) c FROM decor_model_photos GROUP BY model_id")->fetchAll() as $r) {
        $photo_counts[(int)$r['model_id']] = (int)$r['c'];
    }
    try {   // design columns come from SQL step 9
        foreach ($pdo->query("SELECT decor_model_id, COUNT(*) c FROM quote_requests WHERE decor_model_id IS NOT NULL GROUP BY decor_model_id")->fetchAll() as $r) {
            $order_counts[(int)$r['decor_model_id']] = (int)$r['c'];
        }
    } catch (Throwable $e) { /* ignore */ }

    $counts = $pdo->query("SELECT COUNT(*) total, SUM(status = 'active') active, SUM(status = 'hidden') hidden FROM decor_models")->fetch();
    $leaves = decor_venue_leaves($pdo);
    $per_place = [];
    foreach ($pdo->query(
        "SELECT mv.venue_id, COUNT(*) c FROM decor_model_venues mv JOIN decor_models m ON m.id = mv.model_id AND m.status = 'active' GROUP BY mv.venue_id"
    )->fetchAll() as $r) { $per_place[(int)$r['venue_id']] = (int)$r['c']; }

    $tiles = [
        ['Décor models', (int)$counts['total'], 'All designs', '', 'decor_models.php'],
        ['Visible', (int)$counts['active'], 'Customers can see', 'good', 'decor_models.php?status=active'],
        ['Hidden', (int)$counts['hidden'], 'Not shown to customers', 'mute', 'decor_models.php?status=hidden'],
    ];
    foreach ($leaves as $lv) {
        $n = $per_place[(int)$lv['id']] ?? 0;
        $tiles[] = [$lv['name'], $n, $n ? 'Visible models' : 'Customers only see "Customize"', $n ? 'info' : 'warn'];
    }
}

$page_title = 'Décor Models';
require_once __DIR__ . '/../includes/admin_header.php';
?>
<style>
    .dm-card { background:#fff; border:1px solid var(--panel-border); border-radius:16px; overflow:hidden; height:100%; display:flex; flex-direction:column; }
    .dm-card.is-hidden { opacity:.62; }
    .dm-pic { position:relative; height:180px; background:var(--midnight); overflow:hidden; }
    .dm-pic .bg { position:absolute; inset:-20px; width:calc(100% + 40px); height:calc(100% + 40px); object-fit:cover; filter:blur(14px) brightness(.55); }
    .dm-pic .fg { position:absolute; inset:0; width:100%; height:100%; object-fit:contain; }
    .dm-pic .ph { position:absolute; inset:0; display:grid; place-items:center; font-size:2.6rem; }
    .dm-pic .st { position:absolute; left:10px; top:10px; }
    .dm-body { padding:14px 16px; flex:1; display:flex; flex-direction:column; }
    .dm-tags span { display:inline-block; font-size:.74rem; background:var(--paper-alt); border-radius:99px; padding:2px 10px; margin:0 4px 4px 0; }
    .dm-actions { display:flex; gap:6px; flex-wrap:wrap; margin-top:auto; padding-top:10px; }
</style>

<div class="tab-head mb-3">
    <div>
        <h3 class="mb-1">Décor Models</h3>
        <div class="text-muted small">Ready-made décor designs. Customers choose one after picking Banquet Hall, Home Party or Outdoor. Only admins can add them.</div>
    </div>
    <?php if ($ready): ?><a href="decor_model_edit.php" class="btn btn-brand">+ Add Décor Model</a><?php endif; ?>
</div>

<?php if (!$ready): ?>
    <div class="alert alert-warning">
        <b>Database update needed.</b> Please run <code>step9_decor_models.sql</code> in phpMyAdmin (SQL tab), then reload this page.
    </div>
<?php else: ?>

    <?php admin_stat_tiles($tiles); ?>

    <div class="btn-group mb-3">
        <?php foreach (['all' => 'All', 'active' => 'Visible', 'hidden' => 'Hidden'] as $k => $lab): ?>
            <a href="decor_models.php<?= $k === 'all' ? '' : '?status=' . $k ?>" class="btn btn-sm <?= $filter === $k ? 'btn-dark' : 'btn-outline-dark' ?>"><?= $lab ?></a>
        <?php endforeach; ?>
    </div>

    <?php if (!$models): ?>
        <div class="card"><div class="card-body text-center py-5">
            <div class="fs-1">🎨</div>
            <div class="fw-semibold mt-2"><?= $filter === 'all' ? 'No décor models yet' : 'Nothing here' ?></div>
            <?php if ($filter === 'all'): ?>
                <p class="text-muted small mb-3">Add your first design with photos. Until then, customers only see the "Customize my own design" option.</p>
                <a href="decor_model_edit.php" class="btn btn-brand">+ Add Décor Model</a>
            <?php endif; ?>
        </div></div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($models as $m): $mid = (int)$m['id']; $hidden = $m['status'] === 'hidden'; ?>
                <div class="col-xl-3 col-lg-4 col-sm-6">
                    <div class="dm-card<?= $hidden ? ' is-hidden' : '' ?>">
                        <div class="dm-pic">
                            <?php if ($m['cover_image']): $src = '/mahee-event-portal/' . $m['cover_image']; ?>
                                <img class="bg" src="<?= e($src) ?>" alt="" aria-hidden="true" loading="lazy">
                                <img class="fg" src="<?= e($src) ?>" alt="<?= e($m['name']) ?>" loading="lazy">
                            <?php else: ?><div class="ph">🎨</div><?php endif; ?>
                            <span class="badge st <?= $hidden ? 'bg-secondary' : 'bg-success' ?>"><?= $hidden ? 'Hidden' : 'Visible' ?></span>
                        </div>
                        <div class="dm-body">
                            <div class="fw-bold"><?= e($m['name']) ?></div>
                            <div class="small mb-2" style="color:var(--gold-deep);font-weight:600;"><?= e(decor_price_label($m['starting_price'])) ?></div>
                            <div class="dm-tags">
                                <?php if (!empty($places[$mid])): foreach ($places[$mid] as $pn): ?><span><?= e($pn) ?></span><?php endforeach; else: ?>
                                    <span class="text-danger">No place ticked</span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-muted">
                                🖼️ <?= ($m['cover_image'] ? 1 : 0) + ($photo_counts[$mid] ?? 0) ?> photo(s)
                                &nbsp;·&nbsp; 🧾 <?= $order_counts[$mid] ?? 0 ?> order(s)
                                &nbsp;·&nbsp; Order #<?= (int)$m['sort_order'] ?>
                            </div>
                            <div class="dm-actions">
                                <a href="decor_model_edit.php?id=<?= $mid ?>" class="btn btn-sm btn-outline-dark">✏️ Edit</a>
                                <form method="POST">
                                    <input type="hidden" name="id" value="<?= $mid ?>">
                                    <input type="hidden" name="action" value="<?= $hidden ? 'show' : 'hide' ?>">
                                    <button class="btn btn-sm <?= $hidden ? 'btn-outline-success' : 'btn-outline-secondary' ?>"><?= $hidden ? '👁 Show' : '⏸ Hide' ?></button>
                                </form>
                                <form method="POST" onsubmit="return confirm('Delete this décor model and all its photos permanently? Tip: use Hide if you may need it again.');">
                                    <input type="hidden" name="id" value="<?= $mid ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <button class="btn btn-sm btn-outline-danger">🗑 Delete</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
