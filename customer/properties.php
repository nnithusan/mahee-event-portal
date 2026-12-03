<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customers.php';
require_lead_or_gate($pdo);
require_once __DIR__ . '/../includes/product_card.php';

const PROPS_PER_PAGE = 12;

// ---------- Filters (all optional) ----------
$q         = trim((string)($_GET['q'] ?? ''));
$q         = mb_substr($q, 0, 60);
$item_key  = (string)($_GET['item'] ?? '');            // top-level item id, or "other"
$sort      = (string)($_GET['sort'] ?? 'new');
$page      = max(1, (int)($_GET['page'] ?? 1));
if (!in_array($sort, ['new', 'price_asc', 'price_desc', 'name'], true)) { $sort = 'new'; }

// ---------- Item types: top-level groups (Chairs for Party covers its children) ----------
$item_rows = $pdo->query("SELECT id, name, parent_id, icon FROM item_types ORDER BY sort_order, id")->fetchAll();
$tops = []; $group_of = [];                              // item id -> top-level id
foreach ($item_rows as $r) { if (!$r['parent_id']) { $tops[(int)$r['id']] = $r; $group_of[(int)$r['id']] = (int)$r['id']; } }
foreach ($item_rows as $r) { if ($r['parent_id']) { $group_of[(int)$r['id']] = (int)$r['parent_id']; } }

// ---------- Base conditions (search) ----------
$where  = ["vp.status = 'active'", "v.status = 'approved'"];
$params = [];
if ($q !== '') {
    $where[] = "(vp.name LIKE ? OR vp.description LIKE ?)";
    $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
    array_push($params, $like, $like);
}
$base_where = implode(' AND ', $where);

// Counts per group (respecting search + vendor, but not the item filter)
$stmt = $pdo->prepare(
    "SELECT vp.item_type_id, COUNT(*) AS c
     FROM vendor_products vp JOIN vendors v ON v.id = vp.vendor_id
     WHERE $base_where GROUP BY vp.item_type_id"
);
$stmt->execute($params);
$group_counts = []; $total_all = 0;
foreach ($stmt->fetchAll() as $r) {
    $g = $r['item_type_id'] !== null ? ($group_of[(int)$r['item_type_id']] ?? 0) : 0;   // 0 = "other"
    $group_counts[$g] = ($group_counts[$g] ?? 0) + (int)$r['c'];
    $total_all += (int)$r['c'];
}

// ---------- Apply the item filter ----------
$item_sql = ''; $item_params = [];
if ($item_key === 'other') {
    $item_sql = " AND vp.item_type_id IS NULL";
} elseif (ctype_digit($item_key) && isset($tops[(int)$item_key])) {
    $ids = array_keys(array_filter($group_of, function ($g) use ($item_key) { return $g === (int)$item_key; }));
    $item_sql = " AND vp.item_type_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")";
    $item_params = $ids;
} else {
    $item_key = '';
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM vendor_products vp JOIN vendors v ON v.id = vp.vendor_id WHERE $base_where$item_sql");
$stmt->execute(array_merge($params, $item_params));
$total = (int)$stmt->fetchColumn();
$pages = max(1, (int)ceil($total / PROPS_PER_PAGE));
$page  = min($page, $pages);
$offset = ($page - 1) * PROPS_PER_PAGE;

$order = [
    'new'        => 'vp.created_at DESC, vp.id DESC',
    'price_asc'  => '(vp.price IS NULL), vp.price ASC, vp.id DESC',
    'price_desc' => '(vp.price IS NULL), vp.price DESC, vp.id DESC',
    'name'       => 'vp.name ASC',
][$sort];

$stmt = $pdo->prepare(
    "SELECT vp.*, v.business_name AS vendor_name, v.pickup_address
     FROM vendor_products vp JOIN vendors v ON v.id = vp.vendor_id
     WHERE $base_where$item_sql
     ORDER BY $order
     LIMIT " . PROPS_PER_PAGE . " OFFSET " . (int)$offset
);
$stmt->execute(array_merge($params, $item_params));
$products = $stmt->fetchAll();
list($ratings, $gallery) = load_product_extras($pdo, $products);

// ---------- URL helpers ----------
$state = ['q' => $q, 'item' => $item_key, 'sort' => $sort === 'new' ? '' : $sort];
$url = function (array $over = []) use ($state) {
    $s = array_filter(array_merge($state, $over), function ($v) { return $v !== '' && $v !== 0 && $v !== null; });
    return 'properties.php' . ($s ? '?' . http_build_query($s) : '');
};
$return_to = $url(['page' => $page > 1 ? $page : '']);

$page_title = 'Properties - Mahee Event Solutions';
require_once __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/motion_assets.php';
echo product_card_styles();
?>
<style>
    .pr-hero { margin-top:22px; border-radius:20px; padding:30px; color:#f6ecd2;
               background:radial-gradient(circle at 88% 15%, rgba(233,185,78,.3), transparent 45%), var(--midnight); }
    .pr-hero h1 { color:#fff; font-size:clamp(1.6rem,3.2vw,2.3rem); margin-bottom:6px; }
    .pr-hero p { color:#d8ccaa; margin:0; max-width:620px; }
    .pr-bar { display:flex; flex-wrap:wrap; gap:10px; margin:22px 0 12px; }
    .pr-bar .form-control, .pr-bar .form-select { border-radius:999px; border:1.5px solid var(--panel-border); padding:10px 18px; background-color:#fff; }
    .pr-bar .form-control:focus, .pr-bar .form-select:focus { border-color:var(--gold); box-shadow:0 0 0 .2rem rgba(233,185,78,.25); }
    .pr-chips { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:6px; }
    .pr-chip { display:inline-flex; gap:6px; align-items:center; padding:7px 15px; border-radius:999px; border:1.5px solid var(--panel-border); background:#fff;
               color:var(--heading); font-weight:600; font-size:.87rem; text-decoration:none; transition:all .18s; }
    .pr-chip:hover { border-color:var(--gold); color:var(--heading); }
    .pr-chip.on { background:var(--gold-grad); border-color:var(--gold); }
    .pr-chip small { opacity:.65; font-weight:600; }
    .pr-pick { font-size:.78rem; color:var(--muted); margin-top:4px; }
    .pr-pages { display:flex; gap:6px; justify-content:center; flex-wrap:wrap; margin:10px 0 40px; }
    .pr-pages a, .pr-pages span { min-width:38px; text-align:center; padding:8px 12px; border-radius:10px; border:1.5px solid var(--panel-border); background:#fff; text-decoration:none; color:var(--heading); font-weight:600; }
    .pr-pages .cur { background:var(--midnight); color:var(--gold); border-color:var(--midnight); }
</style>

<section class="pr-hero reveal">
    <div class="eyebrow" style="color:var(--gold);">Everything in one place</div>
    <h1>Properties</h1>
    <p>Browse every item our vendors offer: chairs, tents, booths, stations, vehicles and more. Search, filter by item, and add what you like to your request.</p>
</section>

<form method="GET" action="properties.php" class="pr-bar" id="prForm">
    <input type="hidden" name="item" value="<?= e($item_key) ?>">
    <input type="search" name="q" class="form-control flex-grow-1" style="flex-basis:240px;" value="<?= e($q) ?>" placeholder="🔍  Search items...">
    <select name="sort" class="form-select" style="width:auto;" onchange="this.form.submit()">
        <option value="new" <?= $sort === 'new' ? 'selected' : '' ?>>Newest first</option>
        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: low to high</option>
        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: high to low</option>
        <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Name A–Z</option>
    </select>
    <button class="btn btn-brand px-4" type="submit">Search</button>
</form>

<div class="pr-chips">
    <a class="pr-chip<?= $item_key === '' ? ' on' : '' ?>" href="<?= e($url(['item' => '', 'page' => ''])) ?>">All <small><?= $total_all ?></small></a>
    <?php foreach ($tops as $tid => $t): $c = $group_counts[$tid] ?? 0; ?>
        <a class="pr-chip<?= $item_key === (string)$tid ? ' on' : '' ?>" href="<?= e($url(['item' => $tid, 'page' => ''])) ?>">
            <?= e(trim(($t['icon'] ?? '') . ' ' . $t['name'])) ?> <small><?= $c ?></small>
        </a>
    <?php endforeach; ?>
    <?php if (!empty($group_counts[0])): ?>
        <a class="pr-chip<?= $item_key === 'other' ? ' on' : '' ?>" href="<?= e($url(['item' => 'other', 'page' => ''])) ?>">✨ Other <small><?= $group_counts[0] ?></small></a>
    <?php endif; ?>
</div>

<p class="text-muted mt-3 mb-3">
    <?= $total ?> <?= $total === 1 ? 'item' : 'items' ?>
    <?php if ($q !== '' || $item_key !== ''): ?>
        &middot; <a href="properties.php" style="color:var(--gold-deep);font-weight:600;">Clear filters</a>
    <?php endif; ?>
</p>

<?php if (!$products): ?>
    <div class="card card-body text-center py-5 text-muted mb-5">
        <div class="fs-1">🔎</div>
        <?= ($q !== '' || $item_key !== '') ? 'Nothing matches your search. Try a different word or clear the filters.' : 'No items listed yet. Please check back soon.' ?>
    </div>
<?php else: ?>
    <div class="row g-4 pb-4">
        <?php foreach ($products as $p):
            $badge = (!empty($p['pickup_address']) && $p['delivery_available'] !== 'yes')
                ? '<div class="pr-pick">📍 Pickup: ' . e($p['pickup_address']) . '</div>' : '';
            render_product_card($p, $ratings[$p['id']] ?? null, $gallery[$p['id']] ?? [], $return_to, $badge);
        endforeach; ?>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="pr-pages" aria-label="Pages">
            <?php if ($page > 1): ?><a href="<?= e($url(['page' => $page - 1])) ?>">&laquo;</a><?php endif; ?>
            <?php for ($i = 1; $i <= $pages; $i++): ?>
                <?php if ($i === $page): ?><span class="cur"><?= $i ?></span>
                <?php else: ?><a href="<?= e($url(['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
            <?php endfor; ?>
            <?php if ($page < $pages): ?><a href="<?= e($url(['page' => $page + 1])) ?>">&raquo;</a><?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
