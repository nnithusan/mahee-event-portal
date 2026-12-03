<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_vendor_login();

$vendor_id = $_SESSION['vendor_id'];

// --- Handle delete ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $product_id = (int)($_POST['product_id'] ?? 0);

    // IMPORTANT: vendor_id check ensures a vendor can only delete their own product
    $stmt = $pdo->prepare("SELECT image_url FROM vendor_products WHERE id = ? AND vendor_id = ?");
    $stmt->execute([$product_id, $vendor_id]);
    $product = $stmt->fetch();

    if ($product) {
        $stmt = $pdo->prepare("DELETE FROM vendor_products WHERE id = ? AND vendor_id = ?");
        $stmt->execute([$product_id, $vendor_id]);

        // Remove the image file too, if it exists
        if ($product['image_url']) {
            $path = __DIR__ . '/../' . $product['image_url'];
            if (is_file($path)) {
                unlink($path);
            }
        }

        set_flash('success', 'Product deleted.');
    } else {
        set_flash('danger', 'Product not found.');
    }

    redirect('products.php');
}

$stmt = $pdo->prepare(
    "SELECT vp.*, it.name AS item_name, it.icon AS item_icon, pit.name AS item_parent
     FROM vendor_products vp
     LEFT JOIN item_types it  ON it.id  = vp.item_type_id
     LEFT JOIN item_types pit ON pit.id = it.parent_id
     WHERE vp.vendor_id = ?
     ORDER BY vp.created_at DESC"
);
$stmt->execute([$vendor_id]);
$products = $stmt->fetchAll();

// Which venues each product is offered for
$venues_by_product = [];
if ($products) {
    $vids = array_column($products, 'id');
    $vin  = implode(',', array_fill(0, count($vids), '?'));
    $vst  = $pdo->prepare("SELECT pv.product_id, v.name FROM product_venues pv JOIN venues v ON v.id = pv.venue_id WHERE pv.product_id IN ($vin) ORDER BY v.sort_order, v.id");
    $vst->execute($vids);
    foreach ($vst->fetchAll() as $r) { $venues_by_product[$r['product_id']][] = $r['name']; }
}

// Gallery photo count per product, so vendor can see how many they've added
$gallery_counts = [];
if ($products) {
    $ids = array_column($products, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT product_id, COUNT(*) AS cnt FROM product_gallery WHERE product_id IN ($in) GROUP BY product_id");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $row) {
        $gallery_counts[$row['product_id']] = $row['cnt'];
    }
}

$page_title = 'My Products';
require_once __DIR__ . '/../includes/vendor_header.php';
?>

<div class="d-flex justify-content-between align-items-center mt-4 mb-3">
    <h4 class="mb-0">My Products</h4>
    <a href="add_product.php" class="btn btn-brand btn-sm">+ Add Product</a>
</div>

<?php if (!$products): ?>
    <div class="card">
        <div class="card-body text-center py-5 text-muted">
            You haven't added any products yet.<br>
            <a href="add_product.php" class="btn btn-brand btn-sm mt-3">Add Your First Product</a>
        </div>
    </div>
<?php else: ?>
    <style>
        .vp-prod-card { transition: transform .18s ease, box-shadow .18s ease; }
        .vp-prod-card:hover { transform: translateY(-4px); box-shadow: 0 12px 26px rgba(28,20,15,.13); }
        .vp-prod-photo { height: 160px; overflow: hidden; }
        .vp-prod-photo img { width: 100%; height: 100%; object-fit: contain; background: var(--paper-alt); transition: transform .3s ease; }
        .vp-prod-card:hover .vp-prod-photo img { transform: scale(1.05); }
    </style>
    <div class="row g-3">
        <?php foreach ($products as $p): ?>
            <div class="col-md-4 col-sm-6">
                <div class="card h-100 vp-prod-card">
                    <div class="vp-prod-photo">
                    <?php if ($p['image_url']): ?>
                        <img src="/mahee-event-portal/<?= e($p['image_url']) ?>">
                    <?php else: ?>
                        <div class="d-flex align-items-center justify-content-center h-100" style="background: var(--paper-alt);">
                            <span class="text-muted small">No photo</span>
                        </div>
                    <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($p['item_name'])): ?>
                            <span class="badge bg-secondary mb-2"><?= e(($p['item_parent'] ? $p['item_parent'] . ' › ' : '') . $p['item_name']) ?></span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark mb-2">⚠ Choose an item</span>
                        <?php endif; ?>
                        <?php if ($p['delivery_available'] === 'yes'): ?>
                            <span class="badge bg-info text-dark mb-2">🚚 Delivers</span>
                        <?php else: ?>
                            <span class="badge bg-light text-muted border mb-2">🏬 Pickup only</span>
                        <?php endif; ?>
                        <h6 class="mb-1"><?= e($p['name']) ?></h6>
                        <?php if (!empty($venues_by_product[$p['id']])): ?>
                            <div class="small text-muted mb-1">📍 <?= e(implode(' · ', $venues_by_product[$p['id']])) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($gallery_counts[$p['id']])): ?>
                            <div class="small text-muted mb-1">🖼️ <?= (int)$gallery_counts[$p['id']] ?> past-work photo<?= $gallery_counts[$p['id']] == 1 ? '' : 's' ?></div>
                        <?php endif; ?>
                        <?php if ($p['price']): ?>
                            <div class="text-brand fw-semibold">$<?= number_format($p['price'], 2) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="card-footer bg-white border-top-0">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge bg-<?= $p['status'] === 'active' ? 'success' : 'secondary' ?>">
                                <?= ucfirst($p['status']) ?>
                            </span>
                            <form method="POST" onsubmit="return confirm('Delete this product?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                                <button class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="edit_product.php?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-brand flex-fill">✏️ Edit</a>
                            <a href="manage_gallery.php?product_id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-secondary flex-fill">🖼️ Photos</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/vendor_footer.php'; ?>
