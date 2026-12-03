<?php
// Vendor details are private: customers must not see who the vendors are.
header('Location: index.php');
exit;

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customers.php';
require_lead_or_gate($pdo);

$vendor_id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM vendors WHERE id = ? AND status = 'approved'");
$stmt->execute([$vendor_id]);
$vendor = $stmt->fetch();

if (!$vendor) {
    redirect('vendors.php');
}

// This vendor's products, grouped by category
$stmt = $pdo->prepare(
    "SELECT vp.*, c.name AS category_name
     FROM vendor_products vp
     JOIN categories c ON c.id = vp.category_id
     WHERE vp.vendor_id = ? AND vp.status = 'active'
     ORDER BY c.name, vp.created_at DESC"
);
$stmt->execute([$vendor_id]);
$products = $stmt->fetchAll();

// Past-work photos per product (first few shown as a strip)
$gallery_by_product = [];
if ($products) {
    $gids = array_column($products, 'id');
    $gin  = implode(',', array_fill(0, count($gids), '?'));
    $gst  = $pdo->prepare("SELECT product_id, image_url FROM product_gallery WHERE product_id IN ($gin) ORDER BY id");
    $gst->execute($gids);
    foreach ($gst->fetchAll() as $g) { $gallery_by_product[$g['product_id']][] = $g['image_url']; }
}

$by_category = [];
foreach ($products as $p) {
    $by_category[$p['category_name']][] = $p;
}

// Per-product ratings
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

// Overall vendor rating (across all their products)
$overall = null;
if ($products) {
    $stmt = $pdo->prepare(
        "SELECT AVG(r.rating) AS avg_rating, COUNT(*) AS review_count
         FROM reviews r JOIN vendor_products vp ON vp.id = r.product_id
         WHERE vp.vendor_id = ?"
    );
    $stmt->execute([$vendor_id]);
    $row = $stmt->fetch();
    if ($row && $row['review_count'] > 0) {
        $overall = $row;
    }
}

$page_title = $vendor['business_name'] . ' - Mahee Event Solutions';
require_once __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/motion_assets.php';
$self_url = 'vendor_profile.php?id=' . $vendor_id;
$cover = $vendor['business_card_url'] ? '/mahee-event-portal/' . $vendor['business_card_url'] : null;
?>
<style>
    .vp-hero { margin-top: 18px; border-radius: 22px; overflow: hidden; color: #f6ecd2; position: relative;
               background: radial-gradient(circle at 90% 10%, rgba(233,185,78,.3), transparent 45%), var(--midnight); padding: 30px; }
    .vp-hero .row { align-items: center; }
    .vp-card-img { border-radius: 14px; box-shadow: 0 12px 30px rgba(0,0,0,.45); max-width: 100%; transition: transform .3s; }
    .vp-card-img:hover { transform: scale(1.03) rotate(-1deg); }
    .vp-hero h1 { color: #fff; font-size: clamp(1.6rem, 3.2vw, 2.3rem); margin-bottom: 8px; }
    .vp-hero .rate { color: var(--gold); font-weight: 700; }
    .vp-hero .bio { color: #d8ccaa; max-width: 640px; }
    .vp-chip { display: inline-block; padding: 5px 14px; margin: 4px 6px 0 0; border-radius: 999px; border: 1px solid rgba(233,185,78,.5); color: var(--gold); font-size: .82rem; font-weight: 600; text-decoration: none; }
    .vp-chip:hover { background: var(--gold); color: #16120C; }
    .vp-sec { margin: 34px 0 14px; display: flex; align-items: center; gap: 12px; scroll-margin-top: 90px; }
    .vp-sec h4 { margin: 0; } .vp-sec .line { flex: 1; height: 2px; background: linear-gradient(90deg, var(--gold), transparent); }
    .vp-prod { background: #fff; border: 1px solid var(--panel-border); border-radius: 18px; overflow: hidden; height: 100%; display: flex; flex-direction: column;
               transition: transform .25s ease, box-shadow .25s ease; }
    .vp-prod:hover { transform: translateY(-5px); box-shadow: 0 16px 32px rgba(22,18,12,.15); }
    .vp-pic { position: relative; height: 190px; background: var(--midnight); overflow: hidden; }
    .vp-pic .bg { position: absolute; inset: -20px; width: calc(100% + 40px); height: calc(100% + 40px); object-fit: cover; filter: blur(16px) brightness(.55); }
    .vp-pic .fg { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain; transition: transform .4s; }
    .vp-prod:hover .vp-pic .fg { transform: scale(1.05); }
    .vp-pic .ph { position: absolute; inset: 0; display: grid; place-items: center; font-size: 2.6rem; color: #fff; }
    .vp-price { position: absolute; right: 10px; top: 10px; background: var(--gold-grad); color: #16120C; font-weight: 800; padding: 4px 12px; border-radius: 999px; z-index: 2; font-size: .9rem; }
    .vp-b { padding: 16px; display: flex; flex-direction: column; flex: 1; }
    .vp-strip { display: flex; gap: 6px; margin: 8px 0; }
    .vp-strip img { width: 54px; height: 44px; object-fit: cover; border-radius: 8px; border: 1px solid var(--panel-border); }
    .vp-strip .more { width: 54px; height: 44px; border-radius: 8px; background: var(--paper-alt); display: grid; place-items: center; font-size: .78rem; font-weight: 700; color: var(--gold-deep); }
</style>

<div class="mt-3"><a href="vendors.php" class="small text-muted">&larr; All Vendors</a></div>

<section class="vp-hero reveal">
    <div class="row g-4">
        <?php if ($cover): ?>
            <div class="col-md-4 col-lg-3 text-center">
                <img class="vp-card-img" src="<?= e($cover) ?>" alt="<?= e($vendor['business_name']) ?> business card">
            </div>
        <?php endif; ?>
        <div class="col-md">
            <div class="eyebrow" style="color:var(--gold);">Verified Vendor</div>
            <h1><?= e($vendor['business_name']) ?></h1>
            <div class="mb-2">
                <?php if ($overall): ?>
                    <span class="rate">★ <?= number_format($overall['avg_rating'], 1) ?></span>
                    <span style="color:#c9bd9d;">(<?= (int)$overall['review_count'] ?> review<?= $overall['review_count'] == 1 ? '' : 's' ?>)</span>
                    &nbsp;&middot;&nbsp;
                <?php endif; ?>
                <span style="color:#c9bd9d;"><?= count($products) ?> <?= count($products) == 1 ? 'product' : 'products' ?> available</span>
            </div>
            <?php if ($vendor['bio']): ?><p class="bio"><?= nl2br(e($vendor['bio'])) ?></p><?php endif; ?>
            <?php if ($by_category): ?>
                <div>
                    <?php foreach (array_keys($by_category) as $cn): ?>
                        <a class="vp-chip" href="#cat-<?= (int)crc32($cn) ?>"><?= e($cn) ?> (<?= count($by_category[$cn]) ?>)</a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if (!$products): ?>
    <div class="card card-body text-center py-5 text-muted mt-4">This vendor hasn't listed any products yet.</div>
<?php else: ?>
    <?php foreach ($by_category as $cat_name => $cat_products): ?>
        <div class="vp-sec" id="cat-<?= (int)crc32($cat_name) ?>">
            <h4><?= e($cat_name) ?></h4><div class="line"></div>
        </div>
        <div class="row g-4">
            <?php foreach ($cat_products as $pi => $p):
                $pic = $p['image_url'] ? '/mahee-event-portal/' . $p['image_url'] : null;
                $gal = $gallery_by_product[$p['id']] ?? [];
            ?>
                <div class="col-lg-4 col-sm-6 reveal d<?= ($pi % 3) + 1 ?>">
                    <div class="vp-prod">
                        <div class="vp-pic">
                            <?php if ($pic): ?>
                                <img class="bg" src="<?= e($pic) ?>" alt="" aria-hidden="true" loading="lazy">
                                <img class="fg" src="<?= e($pic) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
                            <?php else: ?><div class="ph">🎉</div><?php endif; ?>
                            <?php if ($p['price']): ?><span class="vp-price">$<?= number_format($p['price'], 2) ?></span><?php endif; ?>
                        </div>
                        <div class="vp-b">
                            <h6 class="mb-1"><?= e($p['name']) ?></h6>
                            <?php if (!empty($ratings_by_product[$p['id']])): $r = $ratings_by_product[$p['id']]; ?>
                                <div class="small mb-1"><span style="color:var(--gold);">★</span>
                                    <b><?= number_format($r['avg_rating'], 1) ?></b>
                                    <span class="text-muted">(<?= (int)$r['review_count'] ?>)</span></div>
                            <?php endif; ?>
                            <div class="mb-1">
                                <?php if ($p['delivery_available'] === 'yes'): ?>
                                    <span class="badge bg-info text-dark">🚚 Delivery available</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border">🏬 Pickup only</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($gal): ?>
                                <div class="small text-muted mt-1">✨ Past work</div>
                                <div class="vp-strip">
                                    <?php foreach (array_slice($gal, 0, 3) as $g): ?>
                                        <img src="/mahee-event-portal/<?= e($g) ?>" alt="Past work" loading="lazy">
                                    <?php endforeach; ?>
                                    <?php if (count($gal) > 3): ?><div class="more">+<?= count($gal) - 3 ?></div><?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <form method="POST" action="cart_add.php" class="mt-auto pt-2">
                                <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                                <input type="hidden" name="category_id" value="<?= (int)$p['category_id'] ?>">
                                <input type="hidden" name="return" value="<?= e($self_url) ?>">
                                <button type="submit" class="btn btn-brand btn-sm w-100">+ Add to Request</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<div class="pb-5"></div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
