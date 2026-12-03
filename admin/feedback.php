<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/analytics.php';
require_once __DIR__ . '/../includes/admin_ui.php';

require_admin_login();

// --- Handle approve / reject / delete ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($id > 0 && in_array($action, ['approve', 'reject', 'delete'], true)) {
        if ($action === 'delete') {
            $pdo->prepare("DELETE FROM site_feedback WHERE id = ?")->execute([$id]);
            set_flash('success', 'Feedback deleted.');
        } else {
            $status = $action === 'approve' ? 'approved' : 'rejected';
            $pdo->prepare("UPDATE site_feedback SET status = ? WHERE id = ?")->execute([$status, $id]);
            set_flash('success', "Feedback {$status}.");
        }
    }

    redirect('feedback.php' . (isset($_GET['status']) ? '?status=' . urlencode($_GET['status']) : ''));
}

$filter = $_GET['status'] ?? 'pending';
$valid_filters = ['pending', 'approved', 'rejected', 'all'];
if (!in_array($filter, $valid_filters, true)) {
    $filter = 'pending';
}

if ($filter === 'all') {
    $items = $pdo->query("SELECT * FROM site_feedback ORDER BY created_at DESC")->fetchAll();
} else {
    $stmt = $pdo->prepare("SELECT * FROM site_feedback WHERE status = ? ORDER BY created_at DESC");
    $stmt->execute([$filter]);
    $items = $stmt->fetchAll();
}

$topic_labels = ['general' => 'Overall', 'service' => 'Service', 'website' => 'Website', 'vendor' => 'Vendor'];

// CSV download of the site feedback currently on screen
if (($_GET['csv'] ?? '') === '1') {
    $rows = [];
    foreach ($items as $it) {
        $rows[] = [$it['created_at'], $it['name'], $it['email'], $topic_labels[$it['topic']] ?? 'General', (int)$it['rating'], $it['status'], $it['message']];
    }
    csv_download('mahee-site-feedback-' . $filter . '-' . date('Y-m-d') . '.csv',
                 ['Date', 'Name', 'Email', 'Topic', 'Rating (1-5)', 'Status', 'Message'], $rows);
}
$sf = sum_feedback($pdo);

$page_title = 'Site Feedback';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h4 class="mb-0">Site Feedback</h4>
    <span class="d-flex gap-2 flex-wrap">
        <?= admin_csv_button('feedback.php?status=' . urlencode($filter) . '&csv=1', 'Download CSV (' . count($items) . ')') ?>
        <?= admin_csv_button('reports.php?type=feedback&range=all&csv=1', 'All feedback + product reviews') ?>
    </span>
    <div class="btn-group btn-group-sm">
        <?php foreach ($valid_filters as $f): ?>
            <a href="feedback.php?status=<?= e($f) ?>"
               class="btn btn-<?= $filter === $f ? 'dark' : 'outline-dark' ?>">
                <?= ucfirst($f) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php
admin_stat_tiles([
    ['Website feedback', $sf['site_n'],   $sf['approved'] . ' approved', '', 'feedback.php?status=all'],
    ['Pending',          $sf['pending'],  $sf['pending'] ? 'Needs approval' : 'All clear', $sf['pending'] ? 'warn' : 'good', 'feedback.php?status=pending'],
    ['Website rating',   $sf['site_avg'] !== null ? e($sf['site_avg']) . ' <small>/ 5</small>' : '–', 'Average', ''],
    ['Product reviews',  $sf['prod_n'],   'After completed events', 'info', 'reports.php?type=feedback&range=all'],
    ['Product rating',   $sf['prod_avg'] !== null ? e($sf['prod_avg']) . ' <small>/ 5</small>' : '–', 'Average', ''],
    ['Low ratings (1-2★)', $sf['low'],    'Look into these', $sf['low'] ? 'bad' : 'good'],
]);
$dmax = max(1, ...array_values($sf['dist']));
?>
<div class="sum-bars">
    <div class="fw-bold small mb-1">Rating spread <span class="text-muted fw-normal">(website feedback + product reviews)</span></div>
    <?php for ($i = 5; $i >= 1; $i--): ?>
        <div class="row-b"><span class="nm"><?= $i ?> ★</span><span class="bar"><i style="width:<?= round($sf['dist'][$i] * 100 / $dmax) ?>%"></i></span><span class="n"><?= (int)$sf['dist'][$i] ?></span></div>
    <?php endfor; ?>
    <div class="small text-muted mt-2">By topic:
        <?php foreach ($topic_labels as $k => $lab): ?><?= e($lab) ?> <b><?= (int)($sf['topics'][$k] ?? 0) ?></b> &nbsp; <?php endforeach; ?>
    </div>
</div>

<?php if (!$items): ?>
    <div class="card"><div class="card-body text-center py-5 text-muted">No feedback here.</div></div>
<?php else: ?>
    <?php foreach ($items as $item): ?>
        <div class="card mb-3">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <div class="fw-semibold"><?= e($item['name']) ?>
                            <span class="badge bg-light text-muted border ms-1"><?= $topic_labels[$item['topic']] ?? 'General' ?></span>
                        </div>
                        <?php if ($item['email']): ?><div class="small text-muted"><?= e($item['email']) ?></div><?php endif; ?>
                        <div class="mt-1 mb-2">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <span style="color: <?= $i <= $item['rating'] ? 'var(--brand-gold)' : '#ddd' ?>;">★</span>
                            <?php endfor; ?>
                        </div>
                        <p class="mb-0"><?= nl2br(e($item['message'])) ?></p>
                        <div class="small text-muted mt-2"><?= date('d M Y, h:i A', strtotime($item['created_at'])) ?></div>
                    </div>
                    <div class="d-flex flex-column gap-1" style="min-width:110px;">
                        <span class="badge bg-<?= ['pending'=>'warning','approved'=>'success','rejected'=>'danger'][$item['status']] ?> mb-1">
                            <?= ucfirst($item['status']) ?>
                        </span>
                        <?php if ($item['status'] !== 'approved'): ?>
                            <form method="POST"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                <input type="hidden" name="action" value="approve">
                                <button class="btn btn-sm btn-success w-100">Approve</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($item['status'] !== 'rejected'): ?>
                            <form method="POST"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                <input type="hidden" name="action" value="reject">
                                <button class="btn btn-sm btn-outline-danger w-100">Reject</button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" onsubmit="return confirm('Delete permanently?');">
                            <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                            <input type="hidden" name="action" value="delete">
                            <button class="btn btn-sm btn-outline-secondary w-100">Delete</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
