<?php
/**
 * Product card for customer browsing pages (Decor items, Properties).
 */

/** Ratings + past-work photos for a list of products. Returns [ratings_by_product, gallery_by_product] */
function load_product_extras(PDO $pdo, array $products): array
{
    $ratings = []; $gallery = [];
    if (!$products) { return [$ratings, $gallery]; }
    $ids = array_column($products, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));

    $st = $pdo->prepare("SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count FROM reviews WHERE product_id IN ($in) GROUP BY product_id");
    $st->execute($ids);
    foreach ($st->fetchAll() as $r) { $ratings[$r['product_id']] = $r; }

    $st = $pdo->prepare("SELECT product_id, image_url FROM product_gallery WHERE product_id IN ($in) ORDER BY id");
    $st->execute($ids);
    foreach ($st->fetchAll() as $r) { $gallery[$r['product_id']][] = $r['image_url']; }
    return [$ratings, $gallery];
}

/**
 * Echo one product card.
 * $return = page to come back to after "Add to Request" (e.g. "decor.php?v=3&item=1")
 */
function render_product_card(array $p, ?array $rating, array $gallery, string $return, string $extra_badge = ''): void
{
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $pic = !empty($p['image_url']) ? '/mahee-event-portal/' . $p['image_url'] : null;
    ?>
    <div class="col-lg-4 col-sm-6">
        <div class="pc-card">
            <div class="pc-pic">
                <?php if ($pic): ?>
                    <img class="bg" src="<?= $e($pic) ?>" alt="" aria-hidden="true" loading="lazy">
                    <img class="fg" src="<?= $e($pic) ?>" alt="<?= $e($p['name']) ?>" loading="lazy">
                <?php else: ?><div class="ph">🎉</div><?php endif; ?>
                <?php if (!empty($p['price'])): ?><span class="pc-price">$<?= number_format((float)$p['price'], 2) ?></span><?php endif; ?>
            </div>
            <div class="pc-body">
                <h6 class="mb-1"><?= $e($p['name']) ?></h6>
                <?php if ($rating): ?>
                    <div class="small mb-1"><span style="color:var(--gold);">★</span> <b><?= number_format((float)$rating['avg_rating'], 1) ?></b>
                        <span class="text-muted">(<?= (int)$rating['review_count'] ?>)</span></div>
                <?php endif; ?>
                <div class="mb-1">
                    <?php if ($p['delivery_available'] === 'yes'): ?>
                        <span class="badge bg-info text-dark">🚚 Delivery available</span>
                    <?php else: ?>
                        <span class="badge bg-light text-muted border">🏬 Pickup only</span>
                    <?php endif; ?>
                    <?= $extra_badge ?>
                </div>
                <?php if (!empty($p['description'])): ?>
                    <p class="small text-muted mb-2"><?= $e(mb_strimwidth($p['description'], 0, 90, '...')) ?></p>
                <?php endif; ?>
                <?php if ($gallery): ?>
                    <div class="small text-muted">✨ Past work</div>
                    <div class="pc-strip">
                        <?php foreach (array_slice($gallery, 0, 3) as $g): ?>
                            <img src="/mahee-event-portal/<?= $e($g) ?>" alt="Past work" loading="lazy">
                        <?php endforeach; ?>
                        <?php if (count($gallery) > 3): ?><div class="more">+<?= count($gallery) - 3 ?></div><?php endif; ?>
                    </div>
                <?php endif; ?>
                <form method="POST" action="cart_add.php" class="mt-auto pt-2">
                    <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                    <input type="hidden" name="return" value="<?= $e($return) ?>">
                    <button type="submit" class="btn btn-brand btn-sm w-100">+ Add to Request</button>
                </form>
            </div>
        </div>
    </div>
    <?php
}

function product_card_styles(): string
{
    return '<style>
    .pc-card { background:#fff; border:1px solid var(--panel-border); border-radius:18px; overflow:hidden; height:100%; display:flex; flex-direction:column; transition:transform .25s, box-shadow .25s; }
    .pc-card:hover { transform:translateY(-5px); box-shadow:0 16px 32px rgba(22,18,12,.15); }
    .pc-pic { position:relative; height:190px; background:var(--midnight); overflow:hidden; }
    .pc-pic .bg { position:absolute; inset:-20px; width:calc(100% + 40px); height:calc(100% + 40px); object-fit:cover; filter:blur(16px) brightness(.55); }
    .pc-pic .fg { position:absolute; inset:0; width:100%; height:100%; object-fit:contain; transition:transform .4s; }
    .pc-card:hover .pc-pic .fg { transform:scale(1.05); }
    .pc-pic .ph { position:absolute; inset:0; display:grid; place-items:center; font-size:2.6rem; color:#fff; }
    .pc-price { position:absolute; right:10px; top:10px; background:var(--gold-grad); color:#16120C; font-weight:800; padding:4px 12px; border-radius:999px; z-index:2; font-size:.9rem; }
    .pc-body { padding:16px; display:flex; flex-direction:column; flex:1; }
    .pc-strip { display:flex; gap:6px; margin:6px 0; }
    .pc-strip img { width:54px; height:44px; object-fit:cover; border-radius:8px; border:1px solid var(--panel-border); }
    .pc-strip .more { width:54px; height:44px; border-radius:8px; background:var(--paper-alt); display:grid; place-items:center; font-size:.78rem; font-weight:700; color:var(--gold-deep); }
    </style>';
}
