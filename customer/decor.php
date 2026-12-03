<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customers.php';
require_lead_or_gate($pdo);
require_once __DIR__ . '/../includes/choice_cards.php';
require_once __DIR__ . '/../includes/product_card.php';
require_once __DIR__ . '/../includes/decor_models.php';
$designs_on = decor_models_ready($pdo);   // false until SQL step 9 is run -> old flow

// ---------- Structure ----------
$venues = [];  $venue_children = [];
foreach ($pdo->query("SELECT id, name, parent_id FROM venues ORDER BY sort_order, id")->fetchAll() as $r) {
    $venues[(int)$r['id']] = $r;
    $venue_children[(int)$r['parent_id']][] = (int)$r['id'];
}
$items = []; $item_children = [];
foreach ($pdo->query("SELECT id, name, parent_id, icon FROM item_types WHERE in_decor = 1 ORDER BY sort_order, id")->fetchAll() as $r) {
    $items[(int)$r['id']] = $r;
    $item_children[(int)$r['parent_id']][] = (int)$r['id'];
}

// Which venue ids does a venue stand for? (Indoor = Banquet Hall + Home Party)
$leaf_ids = function (int $vid) use ($venue_children) {
    return !empty($venue_children[$vid]) ? $venue_children[$vid] : [$vid];
};
// Which item ids does an item stand for? (Chairs for Party = its two children)
$leaf_items = function (int $iid) use ($item_children) {
    return !empty($item_children[$iid]) ? $item_children[$iid] : [$iid];
};

// ---------- Live availability: approved vendors, active products ----------
$avail = $pdo->query(
    "SELECT pv.venue_id, vp.item_type_id, vp.id AS product_id
     FROM product_venues pv
     JOIN vendor_products vp ON vp.id = pv.product_id AND vp.status = 'active'
     JOIN vendors v ON v.id = vp.vendor_id AND v.status = 'approved'
     WHERE vp.item_type_id IS NOT NULL"
)->fetchAll();
$count_for = function (array $venue_ids, ?array $item_ids = null) use ($avail) {
    $seen = [];
    foreach ($avail as $a) {
        if (in_array((int)$a['venue_id'], $venue_ids, true)
            && ($item_ids === null || in_array((int)$a['item_type_id'], $item_ids, true))) {
            $seen[$a['product_id']] = true;
        }
    }
    return count($seen);
};

// ---------- Where are we? ----------
$v_id    = (int)($_GET['v'] ?? 0);
$item_id = (int)($_GET['item'] ?? 0);
$venue = $venues[$v_id] ?? null;
if ($v_id && !$venue) { redirect('decor.php'); }
$item = $items[$item_id] ?? null;
if ($item_id && !$item) { redirect('decor.php' . ($v_id ? '?v=' . $v_id : '')); }

$venue_has_children = $venue && !empty($venue_children[$v_id]);
$item_has_children  = $item  && !empty($item_children[$item_id]);

// Décor design (model or custom) chosen for this place? Services open only after that.
$design = ($designs_on && $venue && !$venue_has_children) ? decor_design_for_venue($v_id) : null;
$want_designs = isset($_GET['designs']);
if ($designs_on && $venue && !$venue_has_children && $item && !$design) {
    redirect('decor.php?v=' . $v_id);   // pick a design first
}

if (!$venue)                               { $level = 'venues'; }
elseif ($venue_has_children)               { $level = 'subvenues'; }
elseif ($designs_on && (!$design || ($want_designs && !$item))) { $level = 'designs'; }
elseif (!$item)                            { $level = 'items'; }
elseif ($item_has_children)                { $level = 'subitems'; }
else                                       { $level = 'products'; }

// Data for the designs step
$models = []; $other_design = null; $model_counts = [];
if ($designs_on) {
    $model_counts = decor_model_counts($pdo);
    if ($level === 'designs') {
        $models = decor_models_for_venue($pdo, $v_id);
        $d_any = decor_design_get();
        if ($d_any && (int)$d_any['venue_id'] !== $v_id) { $other_design = $d_any; }
    }
}
$design_count_for = function (array $venue_ids) use ($model_counts) {
    $n = 0; foreach ($venue_ids as $id) { $n += $model_counts[$id] ?? 0; } return $n;
};

// Breadcrumbs
$crumbs = [['Decor', 'decor.php']];
if ($venue) {
    if ($venue['parent_id'] && isset($venues[(int)$venue['parent_id']])) {
        $par = $venues[(int)$venue['parent_id']];
        $crumbs[] = [$par['name'], 'decor.php?v=' . (int)$par['id']];
    }
    $crumbs[] = [$venue['name'], 'decor.php?v=' . $v_id];
}
if ($design && $level !== 'designs') {
    $crumbs[] = ['Design: ' . ($design['type'] === 'custom' ? 'My own design' : $design['model_name']), 'decor.php?v=' . $v_id . '&designs=1'];
}
if ($item) {
    if ($item['parent_id'] && isset($items[(int)$item['parent_id']])) {
        $ip = $items[(int)$item['parent_id']];
        $crumbs[] = [$ip['name'], 'decor.php?v=' . $v_id . '&item=' . (int)$ip['id']];
    }
    $crumbs[] = [$item['name'], 'decor.php?v=' . $v_id . '&item=' . $item_id];
}

// Products at the last level
$products = []; $ratings = []; $gallery = [];
if ($level === 'products') {
    $stmt = $pdo->prepare(
        "SELECT vp.*, v.business_name AS vendor_name
         FROM vendor_products vp
         JOIN vendors v ON v.id = vp.vendor_id AND v.status = 'approved'
         JOIN product_venues pv ON pv.product_id = vp.id AND pv.venue_id = ?
         WHERE vp.item_type_id = ? AND vp.status = 'active'
         ORDER BY vp.created_at DESC"
    );
    $stmt->execute([$v_id, $item_id]);
    $products = $stmt->fetchAll();
    list($ratings, $gallery) = load_product_extras($pdo, $products);
}

$titles = [
    'venues'    => ['Plan your décor', 'Where is your event? Pick one to begin.'],
    'subvenues' => [$venue['name'] ?? '', 'What kind of indoor event is it?'],
    'designs'   => [($venue['name'] ?? '') . ' décor designs', 'Step 1: pick a ready-made design you like' . (decor_custom_enabled() ? ', or describe your own.' : '.')],
    'items'     => [($venue['name'] ?? '') . ' extras', $design ? 'Step 2: add any extra services you need (optional). Every item comes from verified local vendors.' : 'Choose what you need. Every item comes from verified local vendors.'],
    'subitems'  => [$item['name'] ?? '', 'Who is it for?'],
    'products'  => [($item['name'] ?? '') . ' · ' . ($venue['name'] ?? ''), ''],
];
$page_title = $titles[$level][0] . ' - Mahee Event Solutions';
require_once __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/motion_assets.php';
echo choice_card_styles(), product_card_styles();
?>
<style>
    .dz-card { display:flex; flex-direction:column; height:100%; background:#fff; border:1.5px solid var(--panel-border); border-radius:18px; overflow:hidden; text-decoration:none; color:var(--heading); transition:transform .25s, box-shadow .25s, border-color .25s; }
    .dz-card:hover { transform:translateY(-5px); box-shadow:0 16px 32px rgba(22,18,12,.15); color:var(--heading); border-color:var(--gold); }
    .dz-card.picked { border-color:var(--gold); box-shadow:0 0 0 3px rgba(233,185,78,.35); }
    .dz-pic { position:relative; height:250px; background:var(--midnight); overflow:hidden; }
    .dz-pic .bg { position:absolute; inset:-20px; width:calc(100% + 40px); height:calc(100% + 40px); object-fit:cover; filter:blur(16px) brightness(.55); }
    .dz-pic .fg { position:absolute; inset:0; width:100%; height:100%; object-fit:contain; transition:transform .45s; }
    .dz-card:hover .dz-pic .fg { transform:scale(1.04); }
    .dz-pic .ph { position:absolute; inset:0; display:grid; place-items:center; font-size:3rem; }
    .dz-flag { position:absolute; left:12px; top:12px; background:var(--gold-grad); color:#16120C; font-weight:800; font-size:.8rem; padding:4px 12px; border-radius:99px; }
    .dz-flag.static { position:static; display:inline-block; margin-bottom:8px; }
    .dz-count { position:absolute; right:12px; bottom:12px; background:rgba(7,9,15,.7); color:#fff; font-size:.78rem; padding:3px 10px; border-radius:99px; }
    .dz-body { padding:16px 18px 18px; display:flex; flex-direction:column; flex:1; }
    .dz-name { font-family:var(--font-display,'Playfair Display'),serif; font-weight:700; font-size:1.35rem; line-height:1.25; }
    .dz-price { color:var(--gold-deep); font-weight:700; font-size:.92rem; margin:4px 0 6px; }
    .dz-desc { font-size:.88rem; color:var(--muted); }
    .dz-go { margin-top:auto; font-weight:700; color:var(--gold-deep); font-size:.92rem; }
    .dz-custom { background:linear-gradient(160deg,#fffaf0,#f6ead0); border-style:dashed; border-color:var(--gold); }
    .dz-custom-in { padding:28px 24px; display:flex; flex-direction:column; height:100%; justify-content:center; text-align:center; align-items:center; min-height:330px; }
    .dz-custom-in .big { width:72px; height:72px; border-radius:22px; background:var(--gold-grad); display:grid; place-items:center; font-size:2rem; margin-bottom:14px; }
    .dz-banner { display:flex; align-items:center; gap:16px; flex-wrap:wrap; background:#fff; border:1.5px solid var(--gold); border-radius:16px; padding:12px 16px; margin-bottom:22px; box-shadow:0 8px 22px rgba(217,164,65,.15); }
    .dz-banner img, .dz-banner .ic { width:84px; height:64px; object-fit:cover; border-radius:10px; flex:none; }
    .dz-banner .ic { background:var(--gold-grad); display:grid; place-items:center; font-size:1.8rem; }
</style>
<?php

$self = 'decor.php?v=' . $v_id . ($item_id ? '&item=' . $item_id : '');
?>
<div class="ch-crumbs">
    <?php foreach ($crumbs as $i => $c): ?>
        <?php if ($i) echo '<span>&rsaquo;</span>'; ?>
        <?php if ($i === count($crumbs) - 1): ?><span style="color:var(--heading);font-weight:700;"><?= e($c[0]) ?></span>
        <?php else: ?><a href="<?= e($c[1]) ?>"><?= e($c[0]) ?></a><?php endif; ?>
    <?php endforeach; ?>
</div>

<div class="mt-3 mb-4">
    <h2 class="mb-1"><?= e($titles[$level][0]) ?></h2>
    <?php if ($titles[$level][1]): ?><p class="text-muted mb-0"><?= e($titles[$level][1]) ?></p><?php endif; ?>
</div>

<?php if ($level === 'venues' || $level === 'subvenues'): ?>
    <?php
        $list = $level === 'venues' ? ($venue_children[0] ?? []) : ($venue_children[$v_id] ?? []);
    ?>
    <div class="row g-4 pb-5">
        <?php foreach ($list as $i => $vid): $vn = $venues[$vid]; ?>
            <div class="col-md-6 reveal d<?= ($i % 3) + 1 ?>">
                <?= $designs_on
                    ? render_choice_card('decor.php?v=' . $vid, $vn['name'], ($design_count_for($leaf_ids($vid)) ?: (decor_custom_enabled() ? null : 0)), choice_image_key($vn['name']), '🎉', 'design')
                    : render_choice_card('decor.php?v=' . $vid, $vn['name'], $count_for($leaf_ids($vid)), choice_image_key($vn['name']), '🎉') ?>
            </div>
        <?php endforeach; ?>
    </div>

<?php elseif ($level === 'designs'): ?>
    <?php if ($other_design): ?>
        <div class="alert alert-warning small">
            You already chose <b><?= e($other_design['type'] === 'custom' ? 'your own design' : $other_design['model_name']) ?></b>
            for <?= e($other_design['venue_name']) ?>. Choosing a design here will replace it (one décor design per request).
        </div>
    <?php endif; ?>
    <div class="row g-4 pb-4">
        <?php foreach ($models as $i => $m):
            $picked = $design && $design['type'] === 'model' && (int)$design['model_id'] === (int)$m['id'];
            $src = $m['cover_image'] ? '/mahee-event-portal/' . $m['cover_image'] : null;
            $n_ph = ($m['cover_image'] ? 1 : 0) + (int)$m['extra_photos'];
        ?>
            <div class="col-lg-4 col-sm-6 reveal d<?= ($i % 3) + 1 ?>">
                <a class="dz-card<?= $picked ? ' picked' : '' ?>" href="decor_model.php?id=<?= (int)$m['id'] ?>&amp;v=<?= (int)$v_id ?>">
                    <div class="dz-pic">
                        <?php if ($src): ?>
                            <img class="bg" src="<?= e($src) ?>" alt="" aria-hidden="true" loading="lazy">
                            <img class="fg" src="<?= e($src) ?>" alt="<?= e($m['name']) ?>" loading="lazy">
                        <?php else: ?><div class="ph">🎨</div><?php endif; ?>
                        <?php if ($picked): ?><span class="dz-flag">✓ Your choice</span><?php endif; ?>
                        <?php if ($n_ph > 1): ?><span class="dz-count">🖼️ <?= $n_ph ?></span><?php endif; ?>
                    </div>
                    <div class="dz-body">
                        <div class="dz-name"><?= e($m['name']) ?></div>
                        <div class="dz-price"><?= e(decor_price_label($m['starting_price'])) ?></div>
                        <?php if ($m['description']): ?><p class="dz-desc"><?= e(mb_strimwidth($m['description'], 0, 110, '...')) ?></p><?php endif; ?>
                        <span class="dz-go">View design &rarr;</span>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>

        <?php if (decor_custom_enabled()): ?>
            <div class="col-lg-4 col-sm-6 reveal">
                <a class="dz-card dz-custom<?= ($design && $design['type'] === 'custom') ? ' picked' : '' ?>" href="design_custom.php?v=<?= (int)$v_id ?>">
                    <div class="dz-custom-in">
                        <div class="big">✏️</div>
                        <div class="dz-name">Customize my own design</div>
                        <p class="dz-desc mb-2">Didn't find the one? Describe your idea and upload reference photos. Our team will design it for you.</p>
                        <?php if ($design && $design['type'] === 'custom'): ?><span class="dz-flag static">✓ Your choice</span><?php endif; ?>
                        <span class="dz-go">Describe my design &rarr;</span>
                    </div>
                </a>
            </div>
        <?php endif; ?>
    </div>
    <?php if (!$models && !decor_custom_enabled()): ?>
        <div class="card card-body text-center py-5 text-muted mb-5">New designs for <?= e($venue['name']) ?> are coming soon. Please check back.</div>
    <?php endif; ?>
    <?php if ($design): ?>
        <p class="pb-5"><a href="decor.php?v=<?= (int)$v_id ?>" class="btn btn-outline-dark">Keep my current design &rarr; extras</a></p>
    <?php endif; ?>

<?php elseif ($level === 'items' || $level === 'subitems'): ?>
    <?php $list = $level === 'items' ? ($item_children[0] ?? []) : ($item_children[$item_id] ?? []); ?>
    <?php if ($design && $level === 'items'): ?>
        <?php
        $dm = ($design['type'] === 'model') ? decor_model_find($pdo, (int)$design['model_id']) : null;
        $thumb = $dm && $dm['cover_image'] ? '/mahee-event-portal/' . $dm['cover_image']
               : (!empty($design['photos'][0]) ? '/mahee-event-portal/' . $design['photos'][0] : null);
        ?>
        <div class="dz-banner reveal">
            <?php if ($thumb): ?><img src="<?= e($thumb) ?>" alt=""><?php else: ?><div class="ic">✏️</div><?php endif; ?>
            <div class="flex-grow-1">
                <div class="small text-uppercase fw-bold" style="letter-spacing:.08em;color:var(--gold-deep);">✓ Your décor design · <?= e($design['venue_name']) ?></div>
                <div class="fw-bold fs-5"><?= e($design['type'] === 'custom' ? 'My own design' : $design['model_name']) ?></div>
                <a href="decor.php?v=<?= (int)$v_id ?>&amp;designs=1" class="small">Change design</a>
            </div>
            <a href="request.php" class="btn btn-brand">Skip extras &rarr; Send request</a>
        </div>
    <?php endif; ?>
    <div class="row g-4 pb-5">
        <?php foreach ($list as $i => $iid): $it = $items[$iid]; ?>
            <div class="col-lg-4 col-sm-6 reveal d<?= ($i % 3) + 1 ?>">
                <?= render_choice_card('decor.php?v=' . $v_id . '&item=' . $iid, $it['name'],
                                       $count_for([$v_id], $leaf_items($iid)), choice_image_key($it['name']), $it['icon']) ?>
            </div>
        <?php endforeach; ?>
    </div>

<?php else: /* products */ ?>
    <p class="text-muted"><?= count($products) ?> <?= count($products) === 1 ? 'option' : 'options' ?> from our vendors</p>
    <?php if (!$products): ?>
        <div class="card card-body text-center py-5 text-muted">
            No vendors offer this here yet. Please check back soon.<br>
            <a href="decor.php?v=<?= (int)$v_id ?>" class="btn btn-brand btn-sm mt-3 mx-auto">&larr; See other items</a>
        </div>
    <?php else: ?>
        <div class="row g-4 pb-5">
            <?php foreach ($products as $p):
                render_product_card($p, $ratings[$p['id']] ?? null, $gallery[$p['id']] ?? [], $self);
            endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
