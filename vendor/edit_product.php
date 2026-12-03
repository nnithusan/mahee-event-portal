<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/item_types.php';

require_vendor_login();

$vendor_id  = $_SESSION['vendor_id'];
$product_id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

// A vendor can only ever open their OWN product
$stmt = $pdo->prepare("SELECT * FROM vendor_products WHERE id = ? AND vendor_id = ?");
$stmt->execute([$product_id, $vendor_id]);
$product = $stmt->fetch();
if (!$product) {
    set_flash('danger', 'Product not found.');
    redirect('products.php');
}

$item_options = product_item_options($pdo);
$venue_leaves = product_venue_leaves($pdo);
$show_status  = true;
$errors = [];

$stmt = $pdo->prepare("SELECT venue_id FROM product_venues WHERE product_id = ?");
$stmt->execute([$product_id]);
$old_venues = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

$old = [
    'name' => $product['name'], 'item_type_id' => (string)($product['item_type_id'] ?? ''),
    'price' => $product['price'] !== null ? $product['price'] : '', 'description' => (string)$product['description'],
    'delivery_available' => $product['delivery_available'], 'status' => $product['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name         = trim($_POST['name'] ?? '');
    $item_type_id = (int)($_POST['item_type_id'] ?? 0);
    $price        = trim($_POST['price'] ?? '');
    $description  = trim($_POST['description'] ?? '');
    $delivery_available = ($_POST['delivery_available'] ?? 'no') === 'yes' ? 'yes' : 'no';
    $status       = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
    $old_venues   = array_map('intval', (array)($_POST['venue_ids'] ?? []));
    $old = compact('name', 'item_type_id', 'price', 'description', 'delivery_available', 'status');

    if ($name === '') { $errors[] = 'Product name is required.'; }
    list($sel_errors, $item, $venue_ids) = validate_item_selection($pdo, $item_type_id, $old_venues);
    $errors = array_merge($errors, $sel_errors);
    if ($price !== '' && !is_numeric($price)) { $errors[] = 'Price must be a number.'; }

    $image_url = $product['image_url'];
    $replaced_old_image = null;
    if (!empty($_FILES['image']['name'])) {
        $result = save_uploaded_image($_FILES['image'], $vendor_id, 'product');
        if ($result['error']) {
            $errors[] = $result['error'];
        } else {
            $replaced_old_image = $product['image_url'];
            $image_url = $result['url'];
        }
    }

    if (!$errors) {
        $category_id = legacy_category_id($pdo, $item['group']);
        $stmt = $pdo->prepare(
            "UPDATE vendor_products
             SET category_id = ?, item_type_id = ?, name = ?, description = ?, price = ?,
                 image_url = ?, delivery_available = ?, status = ?
             WHERE id = ? AND vendor_id = ?"
        );
        $stmt->execute([
            $category_id, $item_type_id, $name, $description ?: null,
            $price !== '' ? $price : null, $image_url, $delivery_available, $status,
            $product_id, $vendor_id,
        ]);
        save_product_venues($pdo, $product_id, $venue_ids);

        if ($replaced_old_image) {
            $path = __DIR__ . '/../' . $replaced_old_image;
            if (is_file($path)) { @unlink($path); }
        }
        set_flash('success', 'Product updated!');
        redirect('products.php');
    }
}

$page_title = 'Edit Product';
require_once __DIR__ . '/../includes/vendor_header.php';
?>

<div class="row mt-4">
    <div class="col-lg-7">
        <a href="products.php" class="small text-muted">&larr; My Products</a>
        <div class="card mt-2">
            <div class="card-body p-4">
                <h4 class="mb-1">Edit Product</h4>
                <p class="text-muted small mb-4">Update the details customers see.</p>

                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" novalidate>
                    <input type="hidden" name="id" value="<?= (int)$product_id ?>">

                    <?php require __DIR__ . '/../includes/product_fields.php'; ?>

                    <div class="mb-4">
                        <label class="form-label">Main Photo</label>
                        <?php if ($product['image_url']): ?>
                            <div class="mb-2">
                                <img id="curImg" src="/mahee-event-portal/<?= e($product['image_url']) ?>" class="img-fluid rounded border" style="max-height:160px;">
                            </div>
                        <?php endif; ?>
                        <input type="file" name="image" id="editImage" accept="image/*" class="form-control">
                        <div class="form-text">Choose a new photo only if you want to replace the current one.</div>
                        <div id="editImgError" class="text-danger small mt-1"></div>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-brand flex-grow-1">Save Changes</button>
                        <a href="manage_gallery.php?product_id=<?= (int)$product_id ?>" class="btn btn-outline-secondary">🖼️ Past Work Photos</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('editImage').addEventListener('change', function () {
    var f = this.files[0], err = document.getElementById('editImgError');
    err.textContent = '';
    if (!f) return;
    if (['image/jpeg', 'image/png', 'image/webp'].indexOf(f.type) === -1) { err.textContent = 'Please choose a JPG, PNG or WEBP photo.'; this.value = ''; return; }
    if (f.size > 5 * 1024 * 1024) { err.textContent = 'Photo is too large (max 5 MB).'; this.value = ''; }
});
</script>

<?php require_once __DIR__ . '/../includes/vendor_footer.php'; ?>
