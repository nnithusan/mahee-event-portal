<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$category_id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
$stmt->execute([$category_id]);
$category = $stmt->fetch();

if (!$category) {
    redirect('index.php');
}

require_once __DIR__ . '/../includes/site_images.php';

// Divisions inside this category (e.g. Catering -> Catering / Live Station)
$stmt = $pdo->prepare("SELECT id, name FROM subcategories WHERE category_id = ? ORDER BY sort_order, id");
$stmt->execute([$category_id]);
$divisions = $stmt->fetchAll();
$division_by_id = [];
foreach ($divisions as $d) { $division_by_id[(int)$d['id']] = $d; }
$first_division_id = $divisions ? (int)$divisions[0]['id'] : 0;

// Which division is open? (0 = none chosen yet -> show the division chooser)
$div_id = (int)($_GET['div'] ?? 0);
if (!isset($division_by_id[$div_id])) { $div_id = 0; }

// Images used for each division banner / card (keys from includes/site_images.php)
$division_images = [
    'catering'     => ['catering-1', 'catering-2', 'catering-3'],
    'live station' => ['live-station', 'juice-station-1', 'juice-station-2'],
];

// The core marketplace query: every vendor's product in this category,
// only from approved vendors, only active products.
$stmt = $pdo->prepare(
    "SELECT vp.*, v.business_name AS vendor_name
     FROM vendor_products vp
     JOIN vendors v ON v.id = vp.vendor_id
     WHERE vp.category_id = ?
       AND vp.status = 'active'
       AND v.status = 'approved'
     ORDER BY vp.created_at DESC"
);
$stmt->execute([$category_id]);
$products = $stmt->fetchAll();

// Products without a division belong to the first (main) division.
$division_counts = [];
foreach ($products as $i => $p) {
    $sid = (int)($p['subcategory_id'] ?? 0);
    if (!isset($division_by_id[$sid])) { $sid = $first_division_id; }
    $products[$i]['_div'] = $sid;
    $division_counts[$sid] = ($division_counts[$sid] ?? 0) + 1;
}

$show_chooser = $divisions && $div_id === 0;
if ($divisions && $div_id > 0) {
    $products = array_values(array_filter($products, function ($p) use ($div_id) { return $p['_div'] === $div_id; }));
}
if ($show_chooser) { $products = []; }

// Average rating + review count per product
$ratings_by_product = [];
if ($products) {
    $ids = array_column($products, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count
         FROM reviews WHERE product_id IN ($in) GROUP BY product_id"
    );
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $row) {
        $ratings_by_product[$row['product_id']] = $row;
    }
}

// Past-work gallery photos for all these products, grouped by product_id
$gallery_by_product = [];
if ($products) {
    $ids = array_column($products, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT product_id, image_url FROM product_gallery WHERE product_id IN ($in) ORDER BY id");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $row) {
        $gallery_by_product[$row['product_id']][] = $row['image_url'];
    }
}

$page_title = $category['name'] . ' - Mahee Event Solutions';
require_once __DIR__ . '/../includes/header.php';
?>

<?php
// ---- Banner: division images when a division is open, else the whole category set
$banner_imgs = [];
if ($div_id > 0) {
    $keys = $division_images[strtolower($division_by_id[$div_id]['name'])] ?? [];
    foreach ($keys as $k) { if ($im = site_image($k)) { $banner_imgs[] = $im; } }
} else {
    $banner_imgs = images_for_category($category['name']);
}
if ($banner_imgs) {
    require __DIR__ . '/../includes/motion_assets.php';
    echo '<section class="cat-banner reveal"><div class="slideshow" data-interval="4500">';
    foreach ($banner_imgs as $bi => $bimg) {
        echo '<div class="slide' . ($bi === 0 ? ' active' : '') . '">' . render_pbox($bimg, 'full', $bi > 0) . '</div>';
    }
    echo '</div></section>';
}
?>

<div class="mt-4 mb-3">
    <?php if ($div_id > 0): ?>
        <a href="category.php?id=<?= (int)$category_id ?>" class="small text-muted">&larr; <?= e($category['name']) ?> divisions</a>
        <h3 class="mt-2 mb-0"><?= e($category['name']) ?> &rsaquo; <?= e($division_by_id[$div_id]['name']) ?></h3>
        <p class="text-muted"><?= count($products) ?> <?= count($products) == 1 ? 'item' : 'items' ?> from our vendors</p>
        <div class="d-flex gap-2 flex-wrap">
            <?php foreach ($divisions as $d): ?>
                <a href="category.php?id=<?= (int)$category_id ?>&div=<?= (int)$d['id'] ?>"
                   class="btn btn-sm <?= (int)$d['id'] === $div_id ? 'btn-brand' : 'btn-outline-secondary' ?>">
                    <?= e($d['name']) ?> <span class="opacity-75">(<?= (int)($division_counts[(int)$d['id']] ?? 0) ?>)</span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <a href="index.php" class="small text-muted">&larr; All Categories</a>
        <h3 class="mt-2 mb-0"><?= e($category['name']) ?></h3>
        <?php if ($show_chooser): ?>
            <p class="text-muted">Choose a division to see what our vendors offer.</p>
        <?php else: ?>
            <p class="text-muted"><?= count($products) ?> <?= count($products) == 1 ? 'item' : 'items' ?> from our vendors</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($show_chooser): ?>
    <style>
        .div-card { position: relative; display: block; border-radius: 16px; overflow: hidden; height: clamp(220px, 28vw, 320px);
                    background: #07090f; text-decoration: none; transition: transform .28s ease, box-shadow .28s ease; }
        .div-card:hover { transform: translateY(-6px); box-shadow: 0 18px 36px rgba(7,9,15,.28); }
        .div-card .pbox { position: absolute; inset: 0; }
        .div-card .shade { position: absolute; inset: 0; background: linear-gradient(to top, rgba(7,9,15,.88) 8%, rgba(7,9,15,.1) 60%); }
        .div-card .cap { position: absolute; left: 20px; right: 20px; bottom: 16px; color: #fff; }
        .div-card .cap h4 { margin: 0; color: #f0c15a; }
        .div-card .cap span { font-size: .9rem; opacity: .9; }
    </style>
    <div class="row g-4 pb-4">
        <?php foreach ($divisions as $d):
            $dkeys = $division_images[strtolower($d['name'])] ?? [];
            $dimg  = $dkeys ? site_image($dkeys[0]) : null;
            $dcnt  = (int)($division_counts[(int)$d['id']] ?? 0);
        ?>
            <div class="col-md-6">
                <a class="div-card" href="category.php?id=<?= (int)$category_id ?>&div=<?= (int)$d['id'] ?>">
                    <?php if ($dimg) echo render_pbox($dimg, 'full', false); ?>
                    <div class="shade"></div>
                    <div class="cap">
                        <h4><?= e($d['name']) ?></h4>
                        <span><?= $dcnt ?> <?= $dcnt === 1 ? 'item' : 'items' ?> &middot; View &rarr;</span>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($show_chooser): ?>
<?php elseif (!$products): ?>
    <div class="card">
        <div class="card-body text-center py-5 text-muted">
            No products listed here yet. Please check back soon.
        </div>
    </div>
<?php else: ?>
    <div class="row g-3 pb-4">
        <?php foreach ($products as $p): ?>
            <div class="col-md-4 col-sm-6">
                <div class="card h-100">
                    <?php if ($p['image_url']): ?>
                        <img src="/mahee-event-portal/<?= e($p['image_url']) ?>"
                             class="card-img-top" style="height:180px; object-fit:contain; background:#f4f4f4;">
                    <?php else: ?>
                        <div class="d-flex align-items-center justify-content-center bg-light"
                             style="height:180px;">
                            <span class="text-muted small">No photo</span>
                        </div>
                    <?php endif; ?>
                    <div class="card-body">
                        <h6 class="mb-1"><?= e($p['name']) ?></h6>
                        <?php if (!empty($ratings_by_product[$p['id']])): ?>
                            <?php $r = $ratings_by_product[$p['id']]; ?>
                            <div class="small mb-1">
                                <span style="color: var(--gold);">★</span>
                                <span class="fw-semibold"><?= number_format($r['avg_rating'], 1) ?></span>
                                <span class="text-muted">(<?= (int)$r['review_count'] ?> review<?= $r['review_count'] == 1 ? '' : 's' ?>)</span>
                            </div>
                        <?php endif; ?>
                        <?php if ($p['delivery_available'] === 'yes'): ?>
                            <span class="badge bg-info text-dark mb-2">🚚 Delivery available</span>
                        <?php else: ?>
                            <span class="badge bg-light text-muted border mb-2">🏬 Pickup only</span>
                        <?php endif; ?>
                        <?php if ($p['description']): ?>
                            <p class="small text-muted mb-2">
                                <?= e(mb_strimwidth($p['description'], 0, 90, '...')) ?>
                            </p>
                        <?php endif; ?>
                        <?php if ($p['price']): ?>
                            <div class="fw-semibold mb-2" style="color: var(--brand-teal);">
                                $<?= number_format($p['price'], 2) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($gallery_by_product[$p['id']])): ?>
                            <div class="mb-2">
                                <div class="small text-muted mb-1">✨ Past work with this item</div>
                                <div id="gallery-<?= (int)$p['id'] ?>" class="carousel slide rounded overflow-hidden"
                                     data-bs-ride="carousel" data-bs-interval="2200">
                                    <div class="carousel-inner" style="height:110px;">
                                        <?php foreach ($gallery_by_product[$p['id']] as $gi => $img): ?>
                                            <div class="carousel-item <?= $gi === 0 ? 'active' : '' ?>" style="height:110px;">
                                                <img src="/mahee-event-portal/<?= e($img) ?>"
                                                     class="d-block w-100 h-100" style="object-fit:contain; background:#f4f4f4;">
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="cart_add.php">
                            <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                            <input type="hidden" name="category_id" value="<?= (int)$category_id ?>">
                            <input type="hidden" name="div" value="<?= (int)$div_id ?>">
                            <button type="submit" class="btn btn-brand btn-sm w-100">+ Add to Request</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script>
// Explicitly start auto-rotation for every past-work gallery carousel.
// Doing this in JS (instead of relying only on data-bs-ride) makes sure
// it starts reliably even when the page has several carousels at once.
document.querySelectorAll('[id^="gallery-"]').forEach(function (el) {
    new bootstrap.Carousel(el, {
        interval: 2200,
        ride: 'carousel',
        wrap: true,
        touch: true
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
