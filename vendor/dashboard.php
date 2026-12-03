<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_vendor_login();

$vendor_id = $_SESSION['vendor_id'];
$product_count = $pdo->prepare("SELECT COUNT(*) FROM vendor_products WHERE vendor_id = ?");
$product_count->execute([$vendor_id]);
$product_count = $product_count->fetchColumn();

$page_title = 'Vendor Dashboard';
require_once __DIR__ . '/../includes/vendor_header.php';
?>

<div class="row mt-4">
    <div class="col-12">
        <h4>Welcome, <?= e($_SESSION['vendor_name']) ?></h4>
        <p class="text-muted">Manage your products here.</p>
    </div>
</div>

<div class="row g-3 mt-2">
    <div class="col-md-4">
        <div class="card stat-card h-100">
            <div class="card-body">
                <h6 class="text-muted mb-1">My Products</h6>
                <div class="fs-3 fw-bold"><?= (int)$product_count ?></div>
                <a href="products.php" class="small">View all</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card hover-lift h-100">
            <div class="card-body d-flex flex-column justify-content-center">
                <a href="add_product.php" class="btn btn-brand">+ Add New Product</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card hover-lift h-100">
            <div class="card-body d-flex flex-column justify-content-center">
                <a href="profile.php" class="btn btn-outline-secondary">🪪 Business Profile</a>
                <small class="text-muted mt-1">Upload your visiting card for customers to see</small>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/vendor_footer.php'; ?>
