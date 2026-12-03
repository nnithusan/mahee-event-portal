<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/customers.php';
require_lead_or_gate($pdo);
require_once __DIR__ . '/../includes/decor_models.php';

const CUSTOM_MAX_PHOTOS = 5;
const CUSTOM_MAX_NOTES  = 3000;

if (!decor_models_ready($pdo)) { redirect('decor.php'); }

// Only for a final place: Banquet Hall / Home Party / Outdoor
$v_id  = (int)($_GET['v'] ?? $_POST['v'] ?? 0);
$venue = null;
foreach (decor_venue_leaves($pdo) as $lv) { if ((int)$lv['id'] === $v_id) { $venue = $lv; } }
if (!$venue) { redirect('decor.php'); }

$current  = decor_design_get();
$editing  = $current && $current['type'] === 'custom' && (int)$current['venue_id'] === $v_id;   // update own custom design
$replaces = $current && !$editing;
$kept     = $editing ? array_values((array)$current['photos']) : [];

$errors = [];
$notes  = $editing ? (string)$current['notes'] : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    // The server dropped the whole form because the photos were too big together
    $errors[] = 'Your photos are too large to send together. Please choose fewer or smaller photos.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $notes  = trim((string)($_POST['notes'] ?? ''));
    $remove = array_map('strval', (array)($_POST['remove'] ?? []));
    $keep   = array_values(array_filter($kept, function ($u) use ($remove) { return !in_array($u, $remove, true); }));

    if (mb_strlen($notes) < 15) { $errors[] = 'Please describe your design in a few words (at least 15 characters).'; }
    if (mb_strlen($notes) > CUSTOM_MAX_NOTES) { $errors[] = 'Your description is too long (' . CUSTOM_MAX_NOTES . ' characters max).'; }

    $new = [];
    if (!$errors && !empty($_FILES['photos']['name'][0])) {
        $room = CUSTOM_MAX_PHOTOS - count($keep);
        if ($room <= 0) {
            $errors[] = 'You can add up to ' . CUSTOM_MAX_PHOTOS . ' photos. Remove one to add another.';
        } else {
            $lead = current_lead();
            list($new, $up_errors) = decor_save_uploads($_FILES['photos'], (int)($lead['id'] ?? 0), 'design', $room);
            $errors = array_merge($errors, $up_errors);
            if ($up_errors) { foreach ($new as $u) { decor_delete_file($u); } $new = []; }
        }
    }

    if (!$errors) {
        if ($editing) {
            foreach ($kept as $u) { if (!in_array($u, $keep, true)) { decor_delete_file($u); } }
        } else {
            decor_design_clear();   // replaces any earlier choice (and its unsent photos)
        }
        $_SESSION['design'] = [
            'type' => 'custom', 'venue_id' => $v_id, 'venue_name' => $venue['name'],
            'model_id' => null, 'model_name' => null,
            'notes' => $notes, 'photos' => array_merge($keep, $new),
        ];
        set_flash('success', 'Thank you! Your own design idea is saved. Now add any extra services you need, or send your request.');
        redirect('decor.php?v=' . $v_id);
    }
    $kept = $keep;   // show the form again with what is left
}

$page_title = 'Customize my own design - Mahee Event Solutions';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/choice_cards.php';
echo choice_card_styles();
?>
<style>
    .cz-wrap { max-width: 760px; }
    .cz-card { background:#fff; border:1px solid var(--panel-border); border-radius:20px; padding:28px; box-shadow:0 12px 34px rgba(22,18,12,.06); }
    .cz-card .form-control { border-radius:12px; border:1.5px solid var(--panel-border); background:#fffdf8; }
    .cz-card .form-control:focus { border-color:var(--gold); box-shadow:0 0 0 .2rem rgba(233,185,78,.25); }
    .cz-ic { width:60px; height:60px; border-radius:18px; background:var(--gold-grad); display:grid; place-items:center; font-size:1.7rem; margin-bottom:12px; }
    .cz-drop { display:block; border:2px dashed var(--gold); border-radius:16px; background:#fffaf0; padding:22px; text-align:center; cursor:pointer; transition:background .2s; }
    .cz-drop:hover { background:#fff3d9; }
    .cz-thumbs { display:flex; flex-wrap:wrap; gap:10px; }
    .cz-thumb { width:110px; position:relative; }
    .cz-thumb img { width:110px; height:90px; object-fit:cover; border-radius:10px; border:1px solid var(--panel-border); display:block; }
    .cz-thumb label { font-size:.78rem; color:#b02a37; margin-top:4px; display:flex; gap:4px; align-items:center; cursor:pointer; }
    .cz-tips { font-size:.86rem; color:var(--muted); background:var(--paper-alt); border-radius:12px; padding:12px 14px; }
</style>

<div class="ch-crumbs">
    <a href="decor.php">Decor</a><span>&rsaquo;</span>
    <?php if ($venue['parent_name']): ?><span><?= e($venue['parent_name']) ?></span><span>&rsaquo;</span><?php endif; ?>
    <a href="decor.php?v=<?= (int)$v_id ?>&amp;designs=1"><?= e($venue['name']) ?> designs</a><span>&rsaquo;</span>
    <span style="color:var(--heading);font-weight:700;">Customize my own design</span>
</div>

<div class="cz-wrap mx-auto mt-3 pb-5">
    <div class="cz-card">
        <div class="cz-ic">✏️</div>
        <h2 class="mb-1">Describe your dream décor</h2>
        <p class="text-muted">For your <b><?= e($venue['name']) ?></b> event. Tell us your idea and share photos you like. Our team will design it for you and contact you with the details and price.</p>

        <?php if ($replaces): ?>
            <div class="alert alert-warning small py-2">This will replace your current choice:
                <b><?= e($current['type'] === 'custom' ? 'your own design for ' . $current['venue_name'] : $current['model_name']) ?></b>.</div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="alert alert-danger"><?php foreach ($errors as $er) echo '<div>' . e($er) . '</div>'; ?></div>
        <?php endif; ?>

        <form method="POST" action="design_custom.php?v=<?= (int)$v_id ?>" enctype="multipart/form-data" novalidate id="czForm">
            <input type="hidden" name="v" value="<?= (int)$v_id ?>">

            <div class="mb-3">
                <label class="form-label fw-semibold" for="notes">Your design idea <span class="text-danger">*</span></label>
                <textarea name="notes" id="notes" class="form-control" rows="7" maxlength="<?= CUSTOM_MAX_NOTES ?>" required
                    placeholder="e.g. Pastel pink and gold theme for my daughter's 1st birthday. Flower wall backdrop with her name in lights, balloon arch, white sofa, cake table with candles..."><?= e($notes) ?></textarea>
                <div class="form-text">Colours, theme, occasion, size of the area, must-have items. The more you tell us, the better.</div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Reference photos <span class="text-muted small fw-normal">(optional, up to <?= CUSTOM_MAX_PHOTOS ?>)</span></label>

                <?php if ($kept): ?>
                    <div class="cz-thumbs mb-2">
                        <?php foreach ($kept as $u): ?>
                            <div class="cz-thumb">
                                <img src="/mahee-event-portal/<?= e($u) ?>" alt="Your photo">
                                <label><input type="checkbox" name="remove[]" value="<?= e($u) ?>"> Remove</label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (count($kept) < CUSTOM_MAX_PHOTOS): ?>
                    <label class="cz-drop" for="photosInput">
                        <div class="fs-2">📷</div>
                        <div class="fw-semibold">Add photos of designs you like</div>
                        <div class="text-muted small">From Instagram, Pinterest or your phone. JPG, PNG or WEBP, up to 5MB each.</div>
                    </label>
                    <input type="file" name="photos[]" id="photosInput" accept="image/jpeg,image/png,image/webp" multiple class="d-none">
                    <div class="cz-thumbs mt-2" id="czPreview"></div>
                <?php endif; ?>
            </div>

            <div class="cz-tips mb-4">💡 You only describe the idea here. Next you can add extra services (photo booth, catering, DJ and more) and then send your request. No payment now.</div>

            <button type="submit" class="btn btn-brand btn-lg w-100" id="czSubmit">Save my design &amp; continue &rarr;</button>
            <a href="decor.php?v=<?= (int)$v_id ?>&amp;designs=1" class="btn btn-outline-dark w-100 mt-2">&larr; Back to ready-made designs</a>
        </form>
    </div>
</div>

<script>
(function () {
    var input = document.getElementById('photosInput'), box = document.getElementById('czPreview');
    var room = <?= max(0, CUSTOM_MAX_PHOTOS - count($kept)) ?>;

    // Shrink big phone photos in the browser (max 1600px, JPEG) so uploads are fast and fit server limits
    function shrink(file) {
        return new Promise(function (resolve) {
            if (!/^image\/(jpeg|png|webp)$/.test(file.type) || !window.createImageBitmap || !window.DataTransfer) { resolve(file); return; }
            createImageBitmap(file).then(function (bmp) {
                var max = 1600, sc = Math.min(1, max / Math.max(bmp.width, bmp.height));
                if (sc === 1 && file.size < 1.5 * 1024 * 1024) { resolve(file); return; }
                var c = document.createElement('canvas'); c.width = Math.round(bmp.width * sc); c.height = Math.round(bmp.height * sc);
                c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
                c.toBlob(function (b) {
                    resolve(b ? new File([b], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file);
                }, 'image/jpeg', 0.85);
            }).catch(function () { resolve(file); });
        });
    }

    var busy = false;
    if (input) input.addEventListener('change', function () {
        if (busy) return;
        var all = Array.from(input.files), tooMany = all.length > room, picked = all.slice(0, room);
        showPreview(tooMany);
        if (window.DataTransfer && picked.length) {
            busy = true;
            var btn = document.getElementById('czSubmit'); btn.disabled = true;
            Promise.all(picked.map(shrink)).then(function (out) {
                var dt = new DataTransfer(); out.forEach(function (f) { dt.items.add(f); });
                input.files = dt.files;   // only the allowed number, already shrunk
                busy = false; btn.disabled = false; showPreview(tooMany);
            });
        }
    });
    function showPreview(tooMany) {
        box.innerHTML = '';
        var files = Array.from(input.files);
        files.slice(0, room).forEach(function (f) {
            if (!f.type.startsWith('image/')) return;
            var d = document.createElement('div'); d.className = 'cz-thumb';
            var img = document.createElement('img'); img.src = URL.createObjectURL(f); img.alt = '';
            d.appendChild(img); box.appendChild(d);
        });
        if (tooMany) {
            var n = document.createElement('div'); n.className = 'small text-danger w-100';
            n.textContent = 'Only ' + room + ' more photo(s) can be added; the rest were skipped.'; box.appendChild(n);
        }
    }
    // Uploading photos can take a moment on mobile data
    document.getElementById('czForm').addEventListener('submit', function () {
        var b = document.getElementById('czSubmit'); b.disabled = true; b.textContent = 'Saving...';
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
