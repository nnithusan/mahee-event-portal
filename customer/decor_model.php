<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customers.php';
require_lead_or_gate($pdo);
require_once __DIR__ . '/../includes/decor_models.php';

if (!decor_models_ready($pdo)) { redirect('decor.php'); }

$id   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$v_id = (int)($_GET['v'] ?? $_POST['v'] ?? 0);

$model = decor_model_find($pdo, $id);
// Only visible models, and only for a place the admin ticked
$places = $model ? decor_model_venue_ids($pdo, $id) : [];
if (!$model || $model['status'] !== 'active' || !in_array($v_id, $places, true)) {
    redirect($v_id > 0 ? 'decor.php?v=' . $v_id : 'decor.php');
}

$st = $pdo->prepare("SELECT v.id, v.name, p.id AS parent_id, p.name AS parent_name FROM venues v LEFT JOIN venues p ON p.id = v.parent_id WHERE v.id = ?");
$st->execute([$v_id]);
$venue = $st->fetch();

// ---------- Choose this design ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'choose') {
    decor_design_set_model($model, $v_id, $venue['name']);
    set_flash('success', 'Great choice! "' . $model['name'] . '" is your décor design. Now add any extra services you need, or send your request.');
    redirect('decor.php?v=' . $v_id);
}

$photos = [];
if ($model['cover_image']) { $photos[] = $model['cover_image']; }
foreach (decor_model_photos($pdo, $id) as $ph) { $photos[] = $ph['image_url']; }

$current = decor_design_get();
$is_current = $current && $current['type'] === 'model' && (int)$current['model_id'] === $id && (int)$current['venue_id'] === $v_id;
$replaces   = $current && !$is_current;

$page_title = $model['name'] . ' - Mahee Event Solutions';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/choice_cards.php';
echo choice_card_styles();
?>
<style>
    .gal-main { position:relative; height:clamp(320px, 52vw, 560px); background:var(--midnight); border-radius:20px; overflow:hidden; }
    .gal-main .bg { position:absolute; inset:-30px; width:calc(100% + 60px); height:calc(100% + 60px); object-fit:cover; filter:blur(22px) brightness(.5); }
    .gal-main .fg { position:absolute; inset:0; width:100%; height:100%; object-fit:contain; }
    .gal-nav { position:absolute; top:50%; transform:translateY(-50%); width:44px; height:44px; border-radius:50%; border:0; background:rgba(7,9,15,.6); color:#fff; font-size:1.4rem; line-height:1; }
    .gal-nav:hover { background:rgba(7,9,15,.85); }
    .gal-nav.prev { left:12px; } .gal-nav.next { right:12px; }
    .gal-num { position:absolute; right:14px; bottom:12px; background:rgba(7,9,15,.7); color:#fff; font-size:.8rem; padding:3px 10px; border-radius:99px; }
    .gal-thumbs { display:flex; gap:8px; overflow-x:auto; padding:10px 2px 4px; }
    .gal-thumbs button { flex:none; border:2px solid transparent; border-radius:10px; padding:0; background:none; opacity:.7; }
    .gal-thumbs button.on { border-color:var(--gold); opacity:1; }
    .gal-thumbs img { width:84px; height:64px; object-fit:cover; border-radius:8px; display:block; }
    .dm-panel { background:#fff; border:1px solid var(--panel-border); border-radius:20px; padding:26px; position:sticky; top:20px; }
    .dm-panel .price { font-size:1.3rem; font-weight:800; color:var(--gold-deep); }
    .dm-panel .desc { white-space:pre-line; color:var(--muted); }
    .dm-steps { font-size:.86rem; color:var(--muted); background:var(--paper-alt); border-radius:12px; padding:12px 14px; }
</style>

<div class="ch-crumbs">
    <a href="decor.php">Decor</a><span>&rsaquo;</span>
    <?php if ($venue['parent_id']): ?><a href="decor.php?v=<?= (int)$venue['parent_id'] ?>"><?= e($venue['parent_name']) ?></a><span>&rsaquo;</span><?php endif; ?>
    <a href="decor.php?v=<?= (int)$v_id ?>&amp;designs=1"><?= e($venue['name']) ?> designs</a><span>&rsaquo;</span>
    <span style="color:var(--heading);font-weight:700;"><?= e($model['name']) ?></span>
</div>

<div class="row g-4 mt-1 pb-5">
    <div class="col-lg-7">
        <?php if ($photos): ?>
            <div class="gal-main" id="galMain">
                <img class="bg" id="galBg" src="/mahee-event-portal/<?= e($photos[0]) ?>" alt="" aria-hidden="true">
                <img class="fg" id="galFg" src="/mahee-event-portal/<?= e($photos[0]) ?>" alt="<?= e($model['name']) ?>">
                <?php if (count($photos) > 1): ?>
                    <button type="button" class="gal-nav prev" aria-label="Previous photo">&lsaquo;</button>
                    <button type="button" class="gal-nav next" aria-label="Next photo">&rsaquo;</button>
                    <span class="gal-num" id="galNum">1 / <?= count($photos) ?></span>
                <?php endif; ?>
            </div>
            <?php if (count($photos) > 1): ?>
                <div class="gal-thumbs">
                    <?php foreach ($photos as $i => $ph): ?>
                        <button type="button" class="<?= $i === 0 ? 'on' : '' ?>" data-i="<?= $i ?>"><img src="/mahee-event-portal/<?= e($ph) ?>" alt="Photo <?= $i + 1 ?>" loading="lazy"></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="gal-main d-grid" style="place-items:center;font-size:4rem;">🎨</div>
        <?php endif; ?>
    </div>

    <div class="col-lg-5">
        <div class="dm-panel">
            <div class="small text-uppercase fw-bold" style="letter-spacing:.1em;color:var(--gold-deep);"><?= e($venue['name']) ?> décor</div>
            <h1 class="h2 mt-1 mb-1"><?= e($model['name']) ?></h1>
            <div class="price mb-3"><?= e(decor_price_label($model['starting_price'])) ?></div>
            <?php if ($model['description']): ?><p class="desc"><?= e($model['description']) ?></p><?php endif; ?>

            <?php if ($replaces): ?>
                <div class="alert alert-warning small py-2">This will replace your current choice:
                    <b><?= e($current['type'] === 'custom' ? 'your own design' : $current['model_name']) ?></b>.</div>
            <?php endif; ?>

            <?php if ($is_current): ?>
                <div class="alert alert-success py-2 mb-2">✓ This is your chosen design.</div>
                <a href="decor.php?v=<?= (int)$v_id ?>" class="btn btn-brand btn-lg w-100">Continue to extras &rarr;</a>
            <?php else: ?>
                <form method="POST">
                    <input type="hidden" name="action" value="choose">
                    <input type="hidden" name="id" value="<?= (int)$id ?>">
                    <input type="hidden" name="v" value="<?= (int)$v_id ?>">
                    <button type="submit" class="btn btn-brand btn-lg w-100">✓ Choose this design</button>
                </form>
            <?php endif; ?>
            <a href="decor.php?v=<?= (int)$v_id ?>&amp;designs=1" class="btn btn-outline-dark w-100 mt-2">&larr; See other designs</a>

            <div class="dm-steps mt-3">
                <b>What happens next?</b> After choosing, you can add extra services (photo booth, catering, DJ and more) and then send your request. Our team will contact you to confirm the details and price. No payment now.
            </div>
        </div>
    </div>
</div>

<?php if (count($photos) > 1): ?>
<script>
(function () {
    var photos = <?= json_encode(array_map(function ($p) { return '/mahee-event-portal/' . $p; }, $photos), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var i = 0, fg = document.getElementById('galFg'), bg = document.getElementById('galBg'), num = document.getElementById('galNum');
    var thumbs = document.querySelectorAll('.gal-thumbs button');
    function show(n) {
        i = (n + photos.length) % photos.length;
        fg.src = photos[i]; bg.src = photos[i]; num.textContent = (i + 1) + ' / ' + photos.length;
        thumbs.forEach(function (t, k) { t.classList.toggle('on', k === i); });
    }
    document.querySelector('.gal-nav.prev').addEventListener('click', function () { show(i - 1); });
    document.querySelector('.gal-nav.next').addEventListener('click', function () { show(i + 1); });
    thumbs.forEach(function (t) { t.addEventListener('click', function () { show(+t.dataset.i); }); });
    document.addEventListener('keydown', function (e) { if (e.key === 'ArrowLeft') show(i - 1); if (e.key === 'ArrowRight') show(i + 1); });
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
