<?php
// Vendor details are private: customers must not see who the vendors are.
header('Location: index.php');
exit;

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customers.php';
require_lead_or_gate($pdo);

$vendors = $pdo->query(
    "SELECT v.*, COUNT(vp.id) AS product_count
     FROM vendors v
     LEFT JOIN vendor_products vp ON vp.vendor_id = v.id AND vp.status = 'active'
     WHERE v.status = 'approved'
     GROUP BY v.id
     ORDER BY v.business_name"
)->fetchAll();

// What each vendor sells (category names)
$cats_by_vendor = [];
foreach ($pdo->query(
    "SELECT DISTINCT vp.vendor_id, c.name FROM vendor_products vp
     JOIN categories c ON c.id = vp.category_id WHERE vp.status = 'active' ORDER BY c.name"
)->fetchAll() as $r) {
    $cats_by_vendor[$r['vendor_id']][] = $r['name'];
}

// Average rating per vendor
$rating_by_vendor = [];
foreach ($pdo->query(
    "SELECT vp.vendor_id, AVG(r.rating) AS avg_rating, COUNT(*) AS cnt
     FROM reviews r JOIN vendor_products vp ON vp.id = r.product_id GROUP BY vp.vendor_id"
)->fetchAll() as $r) {
    $rating_by_vendor[$r['vendor_id']] = $r;
}

$all_cat_names = [];
foreach ($cats_by_vendor as $list) { foreach ($list as $n) { $all_cat_names[$n] = true; } }
ksort($all_cat_names);

$page_title = 'Our Vendors - Mahee Event Solutions';
require_once __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/motion_assets.php';
?>
<style>
    .vd-hero { margin-top: 22px; border-radius: 20px; padding: 34px 30px; color: #f6ecd2;
               background: radial-gradient(circle at 85% 20%, rgba(233,185,78,.28), transparent 45%), var(--midnight); }
    .vd-hero h1 { color: #fff; font-size: clamp(1.7rem, 3.4vw, 2.4rem); margin-bottom: 6px; }
    .vd-hero p { color: #d8ccaa; margin: 0; max-width: 560px; }
    .vd-tools { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin: 22px 0 8px; }
    .vd-search { flex: 1 1 260px; border-radius: 999px; border: 1.5px solid var(--panel-border); padding: 11px 20px; background: #fff; }
    .vd-search:focus { outline: 0; border-color: var(--gold); box-shadow: 0 0 0 .2rem rgba(233,185,78,.25); }
    .vd-pill { border: 1.5px solid var(--panel-border); background: #fff; border-radius: 999px; padding: 8px 16px; font-weight: 600; font-size: .88rem; cursor: pointer; transition: all .18s; }
    .vd-pill:hover, .vd-pill.on { background: var(--gold-grad); border-color: var(--gold); }
    .vd-card { display: block; height: 100%; background: #fff; border: 1px solid var(--panel-border); border-radius: 18px; overflow: hidden; text-decoration: none; color: inherit;
               transition: transform .25s ease, box-shadow .25s ease; }
    .vd-card:hover { transform: translateY(-6px); box-shadow: 0 18px 36px rgba(22,18,12,.16); color: inherit; }
    .vd-cover { position: relative; height: 170px; background: var(--midnight); overflow: hidden; }
    .vd-cover .bg { position: absolute; inset: -20px; width: calc(100% + 40px); height: calc(100% + 40px); object-fit: cover; filter: blur(18px) brightness(.55); }
    .vd-cover .fg { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain; padding: 10px; transition: transform .4s ease; }
    .vd-card:hover .vd-cover .fg { transform: scale(1.05); }
    .vd-cover .ph { position: absolute; inset: 0; display: grid; place-items: center; font-size: 3rem; }
    .vd-avatar { position: absolute; left: 18px; bottom: -22px; width: 48px; height: 48px; border-radius: 14px; background: var(--gold-grad); color: #16120C;
                 display: grid; place-items: center; font-weight: 800; font-size: 1.25rem; border: 3px solid #fff; box-shadow: 0 6px 14px rgba(0,0,0,.2); z-index: 2; }
    .vd-body { padding: 32px 18px 18px; }
    .vd-body h5 { margin: 0 0 4px; }
    .vd-rate { font-size: .88rem; } .vd-rate .s { color: var(--gold); }
    .vd-tags { display: flex; flex-wrap: wrap; gap: 6px; margin: 10px 0; }
    .vd-tag { font-size: .74rem; padding: 3px 10px; border-radius: 999px; background: var(--paper-alt); color: var(--gold-deep); font-weight: 700; }
    .vd-foot { display: flex; justify-content: space-between; align-items: center; font-size: .85rem; color: var(--muted); border-top: 1px dashed var(--panel-border); padding-top: 10px; margin-top: 10px; }
    .vd-foot .go { color: var(--gold-deep); font-weight: 700; }
    .vd-none { display: none; text-align: center; padding: 40px; color: var(--muted); }
</style>

<section class="vd-hero reveal">
    <div class="eyebrow" style="color:var(--gold);">Meet Our Network</div>
    <h1>Our Trusted Vendors</h1>
    <p>Every business here is reviewed and approved by our team. Open a profile to see their work, products and reviews.</p>
</section>

<?php if (!$vendors): ?>
    <div class="card card-body text-center py-5 text-muted mt-4">No vendors listed yet. Please check back soon.</div>
<?php else: ?>
    <div class="vd-tools">
        <input type="search" id="vdSearch" class="vd-search" placeholder="🔍  Search vendors by name...">
        <button type="button" class="vd-pill on" data-cat="">All</button>
        <?php foreach (array_keys($all_cat_names) as $cn): ?>
            <button type="button" class="vd-pill" data-cat="<?= e(strtolower($cn)) ?>"><?= e($cn) ?></button>
        <?php endforeach; ?>
    </div>

    <div class="row g-4 pb-4 mt-0" id="vdGrid">
        <?php foreach ($vendors as $i => $v):
            $vc = $cats_by_vendor[$v['id']] ?? [];
            $rt = $rating_by_vendor[$v['id']] ?? null;
            $cover = $v['business_card_url'] ? '/mahee-event-portal/' . $v['business_card_url'] : null;
        ?>
            <div class="col-lg-4 col-sm-6 vd-item reveal d<?= ($i % 3) + 1 ?>"
                 data-name="<?= e(strtolower($v['business_name'])) ?>"
                 data-cats="|<?= e(strtolower(implode('|', $vc))) ?>|">
                <a href="vendor_profile.php?id=<?= (int)$v['id'] ?>" class="vd-card">
                    <div class="vd-cover">
                        <?php if ($cover): ?>
                            <img class="bg" src="<?= e($cover) ?>" alt="" aria-hidden="true" loading="lazy">
                            <img class="fg" src="<?= e($cover) ?>" alt="<?= e($v['business_name']) ?> business card" loading="lazy">
                        <?php else: ?>
                            <div class="ph">🏬</div>
                        <?php endif; ?>
                        <div class="vd-avatar"><?= e(mb_strtoupper(mb_substr($v['business_name'], 0, 1))) ?></div>
                    </div>
                    <div class="vd-body">
                        <h5><?= e($v['business_name']) ?></h5>
                        <div class="vd-rate">
                            <?php if ($rt): ?>
                                <span class="s">★</span> <b><?= number_format($rt['avg_rating'], 1) ?></b>
                                <span class="text-muted">(<?= (int)$rt['cnt'] ?>)</span>
                            <?php else: ?>
                                <span class="text-muted">New on Mahee</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($vc): ?>
                            <div class="vd-tags"><?php foreach ($vc as $cn): ?><span class="vd-tag"><?= e($cn) ?></span><?php endforeach; ?></div>
                        <?php endif; ?>
                        <?php if ($v['bio']): ?>
                            <p class="small text-muted mb-0"><?= e(mb_strimwidth($v['bio'], 0, 90, '...')) ?></p>
                        <?php endif; ?>
                        <div class="vd-foot">
                            <span><?= (int)$v['product_count'] ?> <?= $v['product_count'] == 1 ? 'product' : 'products' ?></span>
                            <span class="go">View profile &rarr;</span>
                        </div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="vd-none" id="vdNone">No vendors match your search.</div>

    <script>
    (function () {
        var q = '', cat = '';
        var items = document.querySelectorAll('.vd-item');
        function apply() {
            var shown = 0;
            items.forEach(function (it) {
                var ok = it.dataset.name.indexOf(q) !== -1 && (!cat || it.dataset.cats.indexOf('|' + cat + '|') !== -1);
                it.style.display = ok ? '' : 'none';
                if (ok) shown++;
            });
            document.getElementById('vdNone').style.display = shown ? 'none' : 'block';
        }
        document.getElementById('vdSearch').addEventListener('input', function () { q = this.value.trim().toLowerCase(); apply(); });
        document.querySelectorAll('.vd-pill').forEach(function (b) {
            b.addEventListener('click', function () {
                document.querySelectorAll('.vd-pill').forEach(function (x) { x.classList.remove('on'); });
                b.classList.add('on'); cat = b.dataset.cat; apply();
            });
        });
    })();
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
