<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_vendor_login();

$vendor_id  = $_SESSION['vendor_id'];
$product_id = (int)($_GET['product_id'] ?? $_POST['product_id'] ?? 0);

// --- Ownership check: this product must belong to the logged-in vendor ---
$stmt = $pdo->prepare("SELECT * FROM vendor_products WHERE id = ? AND vendor_id = ?");
$stmt->execute([$product_id, $vendor_id]);
$product = $stmt->fetch();

if (!$product) {
    set_flash('danger', 'Product not found.');
    redirect('products.php');
}

$errors = [];

// --- Handle delete of one gallery photo ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_photo') {
    $photo_id = (int)($_POST['photo_id'] ?? 0);

    $stmt = $pdo->prepare("SELECT * FROM product_gallery WHERE id = ? AND product_id = ?");
    $stmt->execute([$photo_id, $product_id]);
    $photo = $stmt->fetch();

    if ($photo) {
        $pdo->prepare("DELETE FROM product_gallery WHERE id = ?")->execute([$photo_id]);

        $path = __DIR__ . '/../' . $photo['image_url'];
        if (is_file($path)) {
            unlink($path);
        }
        set_flash('success', 'Photo removed.');
    }
    redirect('manage_gallery.php?product_id=' . $product_id);
}

// --- Handle adding new photos ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_photos') {

    if (!empty($_FILES['gallery']['name'][0])) {
        $count = count($_FILES['gallery']['name']);
        $added = 0;

        for ($i = 0; $i < $count; $i++) {
            if ($_FILES['gallery']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $single_file = [
                'name'     => $_FILES['gallery']['name'][$i],
                'type'     => $_FILES['gallery']['type'][$i],
                'tmp_name' => $_FILES['gallery']['tmp_name'][$i],
                'error'    => $_FILES['gallery']['error'][$i],
                'size'     => $_FILES['gallery']['size'][$i],
            ];
            $result = save_uploaded_image($single_file, $vendor_id, 'gallery');
            if ($result['error']) {
                $errors[] = $result['error'];
            } else {
                $pdo->prepare("INSERT INTO product_gallery (product_id, image_url) VALUES (?, ?)")
                    ->execute([$product_id, $result['url']]);
                $added++;
            }
        }

        if ($added && !$errors) {
            set_flash('success', "$added photo(s) added.");
            redirect('manage_gallery.php?product_id=' . $product_id);
        }
    } else {
        $errors[] = 'Please choose at least one photo.';
    }
}

// --- Load current gallery ---
$stmt = $pdo->prepare("SELECT * FROM product_gallery WHERE product_id = ? ORDER BY id DESC");
$stmt->execute([$product_id]);
$gallery = $stmt->fetchAll();

$page_title = 'Manage Photos';
require_once __DIR__ . '/../includes/vendor_header.php';
?>

<div class="mt-4 mb-3">
    <a href="products.php" class="small text-muted">&larr; My Products</a>
    <h4 class="mt-2 mb-0">Manage Photos — <?= e($product['name']) ?></h4>
    <p class="text-muted small">Add or remove past-work photos for this product anytime.</p>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body p-4">
                <h6 class="mb-3">Current Photos (<?= count($gallery) ?>)</h6>

                <?php if (!$gallery): ?>
                    <p class="text-muted small">No past-work photos added yet.</p>
                <?php else: ?>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($gallery as $g): ?>
                            <div class="position-relative">
                                <img src="/mahee-event-portal/<?= e($g['image_url']) ?>"
                                     style="width:100px; height:100px; object-fit:cover; border-radius:8px;">
                                <form method="POST" class="position-absolute top-0 end-0 m-1"
                                      onsubmit="return confirm('Remove this photo?');">
                                    <input type="hidden" name="action" value="delete_photo">
                                    <input type="hidden" name="product_id" value="<?= (int)$product_id ?>">
                                    <input type="hidden" name="photo_id" value="<?= (int)$g['id'] ?>">
                                    <button class="btn btn-sm btn-danger py-0 px-1" style="line-height:1.4;">×</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-body p-4">
                <h6 class="mb-3">Add More Photos</h6>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="add_photos">
                    <input type="hidden" name="product_id" value="<?= (int)$product_id ?>">

                    <div id="addDropArea" class="border rounded-3 text-center p-4 mb-2 upload-drop">
                        <div class="fs-2">🖼️</div>
                        <div class="fw-semibold small">Choose Photos</div>
                        <div class="text-muted small">You can select more than one</div>
                    </div>
                    <input type="file" name="gallery[]" id="addGalleryInput" accept="image/*" multiple class="d-none">

                    <div id="addPreview" class="d-flex flex-wrap gap-2 mb-3"></div>

                    <button type="submit" class="btn btn-brand w-100">Upload</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
const addDropArea    = document.getElementById('addDropArea');
const addGalleryInput = document.getElementById('addGalleryInput');
const addPreview      = document.getElementById('addPreview');

addDropArea.addEventListener('click', () => addGalleryInput.click());

addGalleryInput.addEventListener('change', () => {
    addPreview.innerHTML = '';
    Array.from(addGalleryInput.files).forEach(file => {
        const reader = new FileReader();
        reader.onload = (e) => {
            const img = document.createElement('img');
            img.src = e.target.result;
            img.style.width = '64px';
            img.style.height = '64px';
            img.style.objectFit = 'cover';
            img.style.borderRadius = '8px';
            addPreview.appendChild(img);
        };
        reader.readAsDataURL(file);
    });
});
</script>

<?php require_once __DIR__ . '/../includes/vendor_footer.php'; ?>
