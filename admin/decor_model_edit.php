<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/decor_models.php';

require_admin_login();

if (!decor_models_ready($pdo)) {
    set_flash('warning', 'Please run step9_decor_models.sql in phpMyAdmin first.');
    redirect('decor_models.php');
}

$id    = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$model = $id > 0 ? decor_model_find($pdo, $id) : null;
if ($id > 0 && !$model) {
    set_flash('danger', 'Décor model not found.');
    redirect('decor_models.php');
}
$is_new  = !$model;
$leaves  = decor_venue_leaves($pdo);
$valid_venue_ids = array_map('intval', array_column($leaves, 'id'));
$photos  = $model ? decor_model_photos($pdo, $id) : [];
$admin_id = (int)$_SESSION['admin_id'];
$errors  = [];

// ---------- Photo actions (edit only) ----------
if ($model && $_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['delete_photo', 'make_cover'], true)) {
    $pid = (int)($_POST['photo_id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM decor_model_photos WHERE id = ? AND model_id = ?");
    $st->execute([$pid, $id]);
    $photo = $st->fetch();
    if ($photo && $_POST['action'] === 'delete_photo') {
        $pdo->prepare("DELETE FROM decor_model_photos WHERE id = ?")->execute([$pid]);
        decor_delete_file($photo['image_url']);
        set_flash('success', 'Photo removed.');
    } elseif ($photo) {
        // Swap: this photo becomes the cover, the old cover goes back into the extra photos
        $pdo->prepare("UPDATE decor_models SET cover_image = ? WHERE id = ?")->execute([$photo['image_url'], $id]);
        if ($model['cover_image']) {
            $pdo->prepare("UPDATE decor_model_photos SET image_url = ? WHERE id = ?")->execute([$model['cover_image'], $pid]);
        } else {
            $pdo->prepare("DELETE FROM decor_model_photos WHERE id = ?")->execute([$pid]);
        }
        set_flash('success', 'Cover photo changed.');
    }
    redirect('decor_model_edit.php?id=' . $id . '#photos');
}

// ---------- Form values ----------
$old = [
    'name'           => $model['name'] ?? '',
    'description'    => $model['description'] ?? '',
    'starting_price' => isset($model['starting_price']) ? (string)(float)$model['starting_price'] : '',
    'status'         => $model['status'] ?? 'active',
    'sort_order'     => (string)($model['sort_order'] ?? '0'),
];
$old_venues = $model ? decor_model_venue_ids($pdo, $id) : [];

// ---------- Save ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $name        = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price       = trim(str_replace(['$', ','], '', $_POST['starting_price'] ?? ''));
    $status      = ($_POST['status'] ?? 'active') === 'hidden' ? 'hidden' : 'active';
    $sort_order  = trim($_POST['sort_order'] ?? '0');
    $old_venues  = array_values(array_intersect(array_map('intval', (array)($_POST['venue_ids'] ?? [])), $valid_venue_ids));
    $old = ['name' => $name, 'description' => $description, 'starting_price' => $price, 'status' => $status, 'sort_order' => $sort_order];

    if ($name === '') { $errors[] = 'Please give the model a name.'; }
    if (mb_strlen($name) > 150) { $errors[] = 'The name is too long (150 characters max).'; }
    if (!$old_venues) { $errors[] = 'Tick at least one place where customers can see this model.'; }
    if ($price !== '' && (!is_numeric($price) || (float)$price < 0)) { $errors[] = 'Starting price must be a number (or leave it empty for "Price on request").'; }
    if ($sort_order !== '' && !preg_match('/^-?\d{1,5}$/', $sort_order)) { $errors[] = 'Display order must be a whole number.'; }
    $has_new_cover = !empty($_FILES['cover']['name']);
    if ($is_new && !$has_new_cover) { $errors[] = 'Please add a cover photo. Customers choose models by their pictures.'; }

    // Save files only when the text fields are fine
    $new_cover = null; $new_photos = [];
    if (!$errors) {
        if ($has_new_cover) {
            $r = save_uploaded_image($_FILES['cover'], $admin_id, 'decor');
            if ($r['error']) { $errors[] = 'Cover photo: ' . $r['error']; } else { $new_cover = $r['url']; }
        }
        $room = DECOR_MAX_PHOTOS - count($photos);
        if (!empty($_FILES['photos']['name'][0])) {
            if ($room <= 0) {
                $errors[] = 'This model already has ' . DECOR_MAX_PHOTOS . ' extra photos. Remove some first.';
            } else {
                list($new_photos, $up_errors) = decor_save_uploads($_FILES['photos'], $admin_id, 'decor', $room);
                $errors = array_merge($errors, $up_errors);
            }
        }
        if ($errors) {   // do not leave half-saved files behind
            decor_delete_file($new_cover);
            foreach ($new_photos as $u) { decor_delete_file($u); }
            $new_cover = null; $new_photos = [];
        }
    }

    if (!$errors) {
        $price_sql = $price !== '' ? $price : null;
        $sort_sql  = $sort_order !== '' ? (int)$sort_order : 0;
        if ($is_new) {
            $pdo->prepare(
                "INSERT INTO decor_models (name, description, starting_price, cover_image, status, sort_order) VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([$name, $description ?: null, $price_sql, $new_cover, $status, $sort_sql]);
            $id = (int)$pdo->lastInsertId();
        } else {
            $pdo->prepare(
                "UPDATE decor_models SET name = ?, description = ?, starting_price = ?, cover_image = ?, status = ?, sort_order = ? WHERE id = ?"
            )->execute([$name, $description ?: null, $price_sql, $new_cover ?: $model['cover_image'], $status, $sort_sql, $id]);
            if ($new_cover && $model['cover_image']) { decor_delete_file($model['cover_image']); }
        }
        decor_model_save_venues($pdo, $id, $old_venues);
        if ($new_photos) {
            $next = (int)$pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM decor_model_photos WHERE model_id = " . (int)$id)->fetchColumn();
            $ins = $pdo->prepare("INSERT INTO decor_model_photos (model_id, image_url, sort_order) VALUES (?, ?, ?)");
            foreach ($new_photos as $u) { $ins->execute([$id, $u, ++$next]); }
        }
        set_flash('success', '"' . $name . '" ' . ($is_new ? 'added.' : 'saved.') . ($status === 'hidden' ? ' It is hidden from customers.' : ''));
        redirect('decor_models.php');
    }
}

$page_title = $is_new ? 'Add Décor Model' : 'Edit Décor Model';
require_once __DIR__ . '/../includes/admin_header.php';
?>
<style>
    .dm-form .form-control, .dm-form .form-select { border-radius:10px; }
    .drop { border:2px dashed var(--panel-border); border-radius:14px; background:#fffdf8; padding:18px; text-align:center; cursor:pointer; transition:border-color .2s; }
    .drop:hover { border-color:var(--gold); }
    .thumbs { display:flex; flex-wrap:wrap; gap:10px; }
    .thumb { width:120px; }
    .thumb img { width:120px; height:90px; object-fit:cover; border-radius:10px; border:1px solid var(--panel-border); display:block; }
    .thumb form { display:inline; }
    .cover-now { max-width:100%; max-height:220px; border-radius:12px; border:1px solid var(--panel-border); }
</style>

<div class="mb-3">
    <a href="decor_models.php" class="small text-decoration-none">&larr; All décor models</a>
    <h3 class="mt-1 mb-0"><?= $is_new ? 'Add Décor Model' : 'Edit: ' . e($model['name']) ?></h3>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <form method="POST" enctype="multipart/form-data" class="card dm-form" novalidate>
            <div class="card-body p-4">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int)$id ?>">

                <div class="mb-3">
                    <label class="form-label fw-semibold">Model name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" maxlength="150" value="<?= e($old['name']) ?>" placeholder="e.g. Golden Floral Stage" required>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold d-block">Show this model for <span class="text-danger">*</span></label>
                    <div class="row g-2">
                        <?php foreach ($leaves as $v): ?>
                            <div class="col-sm-4">
                                <input type="checkbox" class="btn-check" name="venue_ids[]" id="vn<?= (int)$v['id'] ?>" value="<?= (int)$v['id'] ?>" autocomplete="off"
                                    <?= in_array((int)$v['id'], $old_venues, true) ? 'checked' : '' ?>>
                                <label class="btn btn-outline-secondary w-100 py-2" for="vn<?= (int)$v['id'] ?>">
                                    <?= e($v['name']) ?>
                                    <?php if ($v['parent_name']): ?><div class="small opacity-75"><?= e($v['parent_name']) ?></div><?php endif; ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-text">Customers see this model after choosing one of the ticked places.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Description</label>
                    <textarea name="description" class="form-control" rows="5" placeholder="What is included: backdrop, flowers, lights, table setup, colours..."><?= e($old['description']) ?></textarea>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label fw-semibold">Starting price</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="text" name="starting_price" class="form-control" value="<?= e($old['starting_price']) ?>" placeholder="Leave empty = Price on request">
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-semibold">Display order</label>
                        <input type="number" name="sort_order" class="form-control" value="<?= e($old['sort_order']) ?>">
                        <div class="form-text">Smaller numbers show first.</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold d-block">Visibility</label>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="status" id="stA" value="active" <?= $old['status'] !== 'hidden' ? 'checked' : '' ?>>
                        <label class="btn btn-outline-success" for="stA">✅ Visible to customers</label>
                        <input type="radio" class="btn-check" name="status" id="stH" value="hidden" <?= $old['status'] === 'hidden' ? 'checked' : '' ?>>
                        <label class="btn btn-outline-secondary" for="stH">⏸ Hidden</label>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Cover photo <?= $is_new ? '<span class="text-danger">*</span>' : '<span class="text-muted small fw-normal">(choose only to replace)</span>' ?></label>
                    <?php if (!$is_new && $model['cover_image']): ?>
                        <div class="mb-2"><img class="cover-now" src="/mahee-event-portal/<?= e($model['cover_image']) ?>" alt="Current cover"></div>
                    <?php endif; ?>
                    <label class="drop d-block" for="coverInput">
                        <div class="fs-3">📷</div><div class="fw-semibold small">Choose cover photo</div>
                        <div class="text-muted small">JPG, PNG or WEBP, up to 5MB</div>
                    </label>
                    <input type="file" name="cover" id="coverInput" accept="image/jpeg,image/png,image/webp" class="d-none">
                    <div class="thumbs mt-2" id="coverPreview"></div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold">More photos <span class="text-muted small fw-normal">(optional, up to <?= DECOR_MAX_PHOTOS ?>)</span></label>
                    <label class="drop d-block" for="photosInput">
                        <div class="fs-3">🖼️</div><div class="fw-semibold small">Add more photos of this design</div>
                        <div class="text-muted small">You can choose several at once</div>
                    </label>
                    <input type="file" name="photos[]" id="photosInput" accept="image/jpeg,image/png,image/webp" multiple class="d-none">
                    <div class="thumbs mt-2" id="photosPreview"></div>
                </div>

                <button type="submit" class="btn btn-brand w-100"><?= $is_new ? 'Add Décor Model' : 'Save Changes' ?></button>
            </div>
        </form>
    </div>

    <div class="col-lg-5" id="photos">
        <?php if (!$is_new): ?>
            <div class="card">
                <div class="card-body p-4">
                    <h6 class="mb-1">Extra photos (<?= count($photos) ?>/<?= DECOR_MAX_PHOTOS ?>)</h6>
                    <div class="small text-muted mb-3">Customers see these on the model's page.</div>
                    <?php if (!$photos): ?>
                        <div class="text-muted small">No extra photos yet. Add them with "More photos".</div>
                    <?php else: ?>
                        <div class="thumbs">
                            <?php foreach ($photos as $ph): ?>
                                <div class="thumb">
                                    <a href="/mahee-event-portal/<?= e($ph['image_url']) ?>" target="_blank"><img src="/mahee-event-portal/<?= e($ph['image_url']) ?>" alt="" loading="lazy"></a>
                                    <div class="d-flex gap-1 mt-1">
                                        <form method="POST">
                                            <input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>">
                                            <input type="hidden" name="action" value="make_cover">
                                            <button class="btn btn-sm btn-outline-dark py-0 px-2" title="Use as cover">★ Cover</button>
                                        </form>
                                        <form method="POST" onsubmit="return confirm('Remove this photo?');">
                                            <input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>">
                                            <input type="hidden" name="action" value="delete_photo">
                                            <button class="btn btn-sm btn-outline-danger py-0 px-2" title="Remove">✕</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="card"><div class="card-body p-4 small text-muted">
                <div class="fw-semibold text-dark mb-1">Tips</div>
                <ul class="ps-3 mb-0">
                    <li>Use a clear, bright cover photo. It is the first thing customers see.</li>
                    <li>Add a few more photos from different angles.</li>
                    <li>Tick every place this design suits.</li>
                    <li>Use <b>Hidden</b> to prepare a model before showing it.</li>
                </ul>
            </div></div>
        <?php endif; ?>
    </div>
</div>

<script>
// Small previews of the chosen photos (nothing is uploaded until you save)
function previewFiles(input, box, max) {
    input.addEventListener('change', function () {
        box.innerHTML = '';
        Array.from(input.files).slice(0, max).forEach(function (f) {
            if (!f.type.startsWith('image/')) return;
            var d = document.createElement('div'); d.className = 'thumb';
            var img = document.createElement('img'); img.src = URL.createObjectURL(f); img.alt = '';
            d.appendChild(img); box.appendChild(d);
        });
        if (input.files.length > max) {
            var n = document.createElement('div'); n.className = 'small text-danger w-100';
            n.textContent = 'Only ' + max + ' photo(s) will be added.'; box.appendChild(n);
        }
    });
}
previewFiles(document.getElementById('coverInput'), document.getElementById('coverPreview'), 1);
previewFiles(document.getElementById('photosInput'), document.getElementById('photosPreview'), <?= max(0, DECOR_MAX_PHOTOS - count($photos)) ?>);
</script>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
