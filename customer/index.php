<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/site_images.php';

// ---------- Properties: counts per top-level item ----------
$item_rows = $pdo->query("SELECT id, name, parent_id, icon, in_decor FROM item_types ORDER BY sort_order, id")->fetchAll();
$tops = []; $group_of = [];
foreach ($item_rows as $r) { if (!$r['parent_id']) { $tops[(int)$r['id']] = $r; $group_of[(int)$r['id']] = (int)$r['id']; } }
foreach ($item_rows as $r) { if ($r['parent_id']) { $group_of[(int)$r['id']] = (int)$r['parent_id']; } }
$group_counts = []; $props_total = 0;
foreach ($pdo->query(
    "SELECT vp.item_type_id, COUNT(*) AS c FROM vendor_products vp
     JOIN vendors v ON v.id = vp.vendor_id AND v.status = 'approved'
     WHERE vp.status = 'active' GROUP BY vp.item_type_id"
)->fetchAll() as $r) {
    $g = $r['item_type_id'] !== null ? ($group_of[(int)$r['item_type_id']] ?? 0) : 0;
    $group_counts[$g] = ($group_counts[$g] ?? 0) + (int)$r['c'];
    $props_total += (int)$r['c'];
}

$vendor_count = (int)$pdo->query("SELECT COUNT(*) FROM vendors WHERE status = 'approved'")->fetchColumn();
$decor_total  = (int)$pdo->query(
    "SELECT COUNT(DISTINCT vp.id) FROM product_venues pv
     JOIN vendor_products vp ON vp.id = pv.product_id AND vp.status = 'active'
     JOIN vendors v ON v.id = vp.vendor_id AND v.status = 'approved'"
)->fetchColumn();

$testimonials = $pdo->query(
    "SELECT * FROM site_feedback WHERE status = 'approved' ORDER BY created_at DESC LIMIT 3"
)->fetchAll();

// Hero slides: décor-type pictures lead to Décor, the rest to Properties
$hero_keys = ['outdoor-decor', 'catering-1', 'indoor-party-rental', 'transport-party',
              'outdoor-party-rental', 'home-party-rental', 'chairs-for-party', 'telephone-booth'];
$hero_slides = [];
foreach ($hero_keys as $k) { if ($img = site_image($k)) { $hero_slides[] = $img; } }
$decor_groups = ['decor', 'catering', 'photobooth', 'media', 'entertainment'];
$all_images = array_values(site_images());

$page_title = 'Mahee Event Solutions - Event Décor, Catering & Rentals in the GTA';
require_once __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/motion_assets.php';

$c_decor = site_image('outdoor-decor');
$c_props = site_image('chairs-for-party');
?>
<style>
    .big-choice { position:relative; display:block; min-height:clamp(300px,34vw,400px); border-radius:24px; overflow:hidden; background:var(--midnight);
                  color:#fff; text-decoration:none; transition:transform .3s ease, box-shadow .3s ease; }
    .big-choice:hover { transform:translateY(-8px); box-shadow:0 24px 48px rgba(7,9,15,.35); color:#fff; }
    .big-choice .pbox { position:absolute; inset:0; } .big-choice .fg { transition:transform .6s ease; } .big-choice:hover .fg { transform:scale(1.05); }
    .big-choice .shade { position:absolute; inset:0; background:linear-gradient(to top, rgba(7,9,15,.95) 10%, rgba(7,9,15,.25) 70%); }
    .big-choice .txt { position:absolute; left:28px; right:28px; bottom:24px; }
    .big-choice .tag { display:inline-block; font-size:.74rem; letter-spacing:.14em; text-transform:uppercase; color:#16120C; background:var(--gold-grad); padding:4px 12px; border-radius:99px; font-weight:800; }
    .big-choice h2 { color:#f0c15a; font-size:clamp(1.9rem,3.6vw,2.7rem); margin:10px 0 6px; }
    .big-choice p { margin:0 0 12px; color:#e8dec2; max-width:460px; }
    .big-choice .cta { display:inline-block; padding:10px 22px; border-radius:99px; background:var(--gold-grad); color:#16120C; font-weight:800; }
    .big-choice .meta { font-size:.85rem; color:#c9bd9d; margin-left:12px; }
    .sec-gap { padding-top:56px; }
</style>

<!-- ============ Hero ============ -->
<div class="slideshow hero-show mt-3" data-interval="5200">
    <?php foreach ($hero_slides as $i => $img): ?>
        <a class="slide<?= $i === 0 ? ' active' : '' ?>"
           href="<?= in_array($img['group'], $decor_groups, true) ? 'decor.php' : 'properties.php' ?>"
           aria-label="<?= e($img['title']) ?>">
            <?= render_pbox($img, 'full', $i > 0) ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="hero-bar reveal">
    <div class="hero-brand">
        <img class="hero-logo" src="/mahee-event-portal/assets/images/brand/logo.png"
             alt="Mahee Event Solution logo" width="118" height="118">
        <div>
            <h1>Everything your function needs, beautifully arranged</h1>
            <p>Décor, catering, chairs, party transport and more &mdash; from vetted local vendors across
               the Greater Toronto Area. Choose what you need and we bring your request to them directly.</p>
        </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="#choose" class="btn btn-brand btn-lg px-4">Start Planning</a>
        <a href="/mahee-event-portal/customer/how-it-works.php" class="btn btn-outline-dark btn-lg px-4">How It Works</a>
    </div>
</div>

<!-- ============ 1. Choose: Décor or Properties ============ -->
<div id="choose" class="sec-gap pb-3 reveal">
    <div class="eyebrow">Start Here</div>
    <h2 class="mb-2">What are you looking for?</h2>
    <p style="color:var(--muted); max-width:560px;">Pick one. We'll guide you step by step.</p>
</div>
<div class="row g-4 pb-2">
    <div class="col-lg-6 reveal d1">
        <a class="big-choice" href="decor.php">
            <?php if ($c_decor) echo render_pbox($c_decor, 'sm', false); ?>
            <div class="shade"></div>
            <div class="txt">
                <span class="tag">Complete setups</span>
                <h2>Décor</h2>
                <p>Indoor or outdoor event décor with photo booths, live stations, catering, chairs and more.</p>
                <span class="cta">Explore Décor &rarr;</span>
                <span class="meta"><?= $decor_total ?> options</span>
            </div>
        </a>
    </div>
    <div class="col-lg-6 reveal d2">
        <a class="big-choice" href="properties.php">
            <?php if ($c_props) echo render_pbox($c_props, 'sm', false); ?>
            <div class="shade"></div>
            <div class="txt">
                <span class="tag">Rent by the item</span>
                <h2>Properties</h2>
                <p>Chairs, tents, booths and more from every vendor in one place. Delivered or ready for pickup.</p>
                <span class="cta">Browse Properties &rarr;</span>
                <span class="meta"><?= $props_total ?> items &middot; <?= $vendor_count ?> vendors</span>
            </div>
        </a>
    </div>
</div>

<!-- ============ Scrolling picture strip ============ -->
<div class="sec-gap pb-3 reveal">
    <div class="eyebrow">Gallery</div>
    <h2 class="mb-2">Events in pictures</h2>
</div>
<div class="marquee mb-5 reveal">
    <div class="marquee-track">
        <?php for ($copy = 0; $copy < 2; $copy++): ?>
            <?php foreach ($all_images as $img): ?>
                <a class="mq-item"
                   style="aspect-ratio: <?= (float)$img['ratio'] ?>;"
                   href="<?= in_array($img['group'], $decor_groups, true) ? 'decor.php' : 'properties.php' ?>"
                   <?= $copy === 1 ? 'aria-hidden="true" tabindex="-1"' : '' ?>>
                    <img src="<?= e(site_img_url($img['file'], true)) ?>"
                         alt="<?= $copy === 1 ? '' : e($img['title']) ?>"
                         loading="lazy">
                </a>
            <?php endforeach; ?>
        <?php endfor; ?>
    </div>
</div>

<!-- ============ How it works (photo background) ============ -->
<section class="bg-band reveal mb-5" style="--bgimg: url('<?= e(site_img_url('indoor-home-decor.jpg', true)) ?>');">
    <div class="eyebrow" style="color: var(--gold);">How It Works</div>
    <h2 class="mb-4">Simple steps to a beautiful event</h2>
    <div class="row g-4">
        <div class="col-md-3"><div class="how-step"><div class="how-num">1</div>
            <div><h6>Choose</h6><p>Pick Décor for your place, or browse Properties by item.</p></div></div></div>
        <div class="col-md-3"><div class="how-step"><div class="how-num">2</div>
            <div><h6>Send your request</h6><p>Add items, then share your event date and delivery or pickup details.</p></div></div></div>
        <div class="col-md-3"><div class="how-step"><div class="how-num">3</div>
            <div><h6>Vendors confirm</h6><p>We connect your request with the right vendors.</p></div></div></div>
        <div class="col-md-3"><div class="how-step"><div class="how-num">4</div>
            <div><h6>Enjoy your event</h6><p>Relax &mdash; then tell us how it went.</p></div></div></div>
    </div>
    <a href="/mahee-event-portal/customer/how-it-works.php" class="btn btn-outline-light mt-4">Learn more &rarr;</a>
</section>

<!-- ============ Testimonials ============ -->
<?php if ($testimonials): ?>
<div class="d-flex justify-content-between align-items-end pb-3 reveal">
    <div>
        <div class="eyebrow">What Our Clients Say</div>
        <h2 class="mb-0">Real events. Happy clients.</h2>
    </div>
    <a href="/mahee-event-portal/customer/feedback.php" class="btn btn-outline-dark btn-sm">Share feedback &rarr;</a>
</div>
<div class="row g-3 pb-5">
    <?php foreach ($testimonials as $n => $t): ?>
        <div class="col-md-4">
            <div class="card h-100 p-4 reveal d<?= $n + 1 ?>">
                <p class="small mb-3">"<?= e(mb_strimwidth($t['message'], 0, 140, '...')) ?>"</p>
                <div class="mb-1">
                    <?php for ($s = 1; $s <= 5; $s++): ?>
                        <span style="color: <?= $s <= $t['rating'] ? 'var(--gold)' : '#ddd' ?>;">★</span>
                    <?php endfor; ?>
                </div>
                <div class="small fw-semibold">&mdash; <?= e($t['name']) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ============ Vendor recruitment (photo background) ============ -->
<section class="bg-band reveal mb-5 text-center" style="--bgimg: url('<?= e(site_img_url('catering-1.jpg', true)) ?>');">
    <h2 class="mb-2">Own an event services business in the GTA?</h2>
    <p class="muted-w mx-auto mb-4" style="max-width: 520px;">
        List your décor, catering, chairs or transport and reach households planning functions
        across the region &mdash; no listing fees to get started.
    </p>
    <a href="/mahee-event-portal/vendor/register.php" class="btn btn-brand btn-lg px-4">Register as a Vendor</a>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
