<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_vendor_login();

$vendor_id = $_SESSION['vendor_id'];

require_once __DIR__ . '/../includes/item_types.php';
$item_options = product_item_options($pdo);
$venue_leaves = product_venue_leaves($pdo);

$errors = [];
$old = ['name' => '', 'item_type_id' => '', 'price' => '', 'description' => '', 'delivery_available' => 'no'];
$old_venues = [];
$show_status = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name        = trim($_POST['name'] ?? '');
    $item_type_id = (int)($_POST['item_type_id'] ?? 0);
    $price       = trim($_POST['price'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $delivery_available = ($_POST['delivery_available'] ?? 'no') === 'yes' ? 'yes' : 'no';
    $old_venues  = array_map('intval', (array)($_POST['venue_ids'] ?? []));

    $old = compact('name', 'item_type_id', 'price', 'description', 'delivery_available');

    // --- Validation ---
    if ($name === '') {
        $errors[] = 'Product name is required.';
    }
    list($sel_errors, $item, $venue_ids) = validate_item_selection($pdo, $item_type_id, $old_venues);
    $errors = array_merge($errors, $sel_errors);
    if ($price !== '' && !is_numeric($price)) {
        $errors[] = 'Price must be a number.';
    }

    $image_url = null;

    // --- Main product photo (optional but validated if provided) ---
    if (!empty($_FILES['image']['name'])) {
        $result = save_uploaded_image($_FILES['image'], $vendor_id, 'product');
        if ($result['error']) {
            $errors[] = $result['error'];
        } else {
            $image_url = $result['url'];
        }
    }

    // --- Past-work gallery photos (optional, multiple) ---
    $gallery_urls = [];
    if (!empty($_FILES['gallery']['name'][0])) {
        $count = count($_FILES['gallery']['name']);
        for ($i = 0; $i < $count; $i++) {
            if ($_FILES['gallery']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue; // empty slot, skip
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
                $gallery_urls[] = $result['url'];
            }
        }
    }

    // --- Insert ---
    if (!$errors) {
        $category_id = legacy_category_id($pdo, $item['group']);
        $stmt = $pdo->prepare(
            "INSERT INTO vendor_products (vendor_id, category_id, item_type_id, name, description, price, image_url, delivery_available, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')"
        );
        $stmt->execute([
            $vendor_id,
            $category_id,
            $item_type_id,
            $name,
            $description ?: null,
            $price !== '' ? $price : null,
            $image_url,
            $delivery_available,
        ]);

        $product_id = (int)$pdo->lastInsertId();
        save_product_venues($pdo, $product_id, $venue_ids);

        if ($gallery_urls) {
            $gallery_stmt = $pdo->prepare(
                "INSERT INTO product_gallery (product_id, image_url) VALUES (?, ?)"
            );
            foreach ($gallery_urls as $url) {
                $gallery_stmt->execute([$product_id, $url]);
            }
        }

        set_flash('success', 'Product added successfully!');
        redirect('products.php');
    }
}

$page_title = 'Add Product';
require_once __DIR__ . '/../includes/vendor_header.php';
?>

<div class="row mt-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body p-4">
                <h4 class="mb-1">Add New Product</h4>
                <p class="text-muted small mb-4">Fill in the details below to list a new product.</p>

                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" novalidate>
                    <?php require __DIR__ . '/../includes/product_fields.php'; ?>

                    <!-- ===== Simple photo upload with preview ===== -->
                    <div class="mb-4">
                        <label class="form-label">Product Photo</label>

                        <div id="dropArea" class="border rounded-3 text-center p-4 upload-drop">
                            <div id="previewWrap" class="d-none mb-2">
                                <img id="previewImg" src="" class="img-fluid rounded" style="max-height:180px;">
                            </div>
                            <div id="uploadPrompt">
                                <div class="fs-1">📷</div>
                                <div class="fw-semibold">Add Photo</div>
                                <div class="text-muted small">Tap to choose or take a picture</div>
                            </div>
                        </div>

                        <input type="file" name="image" id="imageInput" accept="image/*" capture="environment" class="d-none">
                        <div id="fileError" class="text-danger small mt-2"></div>
                    </div>

                    <!-- ===== Past-work gallery (multiple photos) ===== -->
                    <div class="mb-4">
                        <label class="form-label">Past Work Photos <span class="text-muted small fw-normal">(optional)</span></label>
                        <div class="form-text mb-2">Show customers events where you've used this before. Add as many as you like.</div>

                        <div id="galleryDropArea" class="border rounded-3 text-center p-3 upload-drop">
                            <div class="fs-2">🖼️</div>
                            <div class="fw-semibold small">Add Past Work Photos</div>
                            <div class="text-muted small">Tap to choose one or more photos</div>
                        </div>
                        <input type="file" name="gallery[]" id="galleryInput" accept="image/*" multiple class="d-none">

                        <div id="galleryPreview" class="d-flex flex-wrap gap-2 mt-3"></div>
                        <div id="galleryError" class="text-danger small mt-2"></div>
                    </div>

                    <button type="submit" class="btn btn-brand w-100" id="submitBtn">Save Product</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
const galleryDropArea = document.getElementById('galleryDropArea');
const galleryInput    = document.getElementById('galleryInput');
const galleryPreview  = document.getElementById('galleryPreview');
const galleryError    = document.getElementById('galleryError');

galleryDropArea.addEventListener('click', () => galleryInput.click());

galleryInput.addEventListener('change', () => {
    galleryError.textContent = '';
    galleryPreview.innerHTML = '';

    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    const maxSize = 5 * 1024 * 1024;
    const files = Array.from(galleryInput.files);

    for (const file of files) {
        if (!allowedTypes.includes(file.type)) {
            galleryError.textContent = 'Please choose photos only (JPG, PNG or WEBP).';
            continue;
        }
        if (file.size > maxSize) {
            galleryError.textContent = 'One of the photos is too large. Please try smaller photos.';
            continue;
        }
        const reader = new FileReader();
        reader.onload = (e) => {
            const img = document.createElement('img');
            img.src = e.target.result;
            img.style.width = '72px';
            img.style.height = '72px';
            img.style.objectFit = 'cover';
            img.style.borderRadius = '8px';
            galleryPreview.appendChild(img);
        };
        reader.readAsDataURL(file);
    }
});
</script>

<script>
const dropArea    = document.getElementById('dropArea');
const imageInput  = document.getElementById('imageInput');
const previewWrap = document.getElementById('previewWrap');
const previewImg  = document.getElementById('previewImg');
const uploadPrompt = document.getElementById('uploadPrompt');
const fileError   = document.getElementById('fileError');

dropArea.addEventListener('click', () => imageInput.click());

imageInput.addEventListener('change', () => {
    fileError.textContent = '';
    const file = imageInput.files[0];
    if (!file) return;

    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    const maxSize = 5 * 1024 * 1024;

    if (!allowedTypes.includes(file.type)) {
        fileError.textContent = 'Please choose a photo (JPG, PNG or WEBP only).';
        imageInput.value = '';
        return;
    }
    if (file.size > maxSize) {
        fileError.textContent = 'Photo size is too large. Please try a smaller photo.';
        imageInput.value = '';
        return;
    }

    const reader = new FileReader();
    reader.onload = (e) => {
        previewImg.src = e.target.result;
        previewWrap.classList.remove('d-none');
        uploadPrompt.classList.add('d-none');
    };
    reader.readAsDataURL(file);
});
</script>

<?php require_once __DIR__ . '/../includes/vendor_footer.php'; ?>
