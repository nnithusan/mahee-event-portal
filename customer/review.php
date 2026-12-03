<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');

if ($token === '') {
    redirect('index.php');
}

$stmt = $pdo->prepare("SELECT * FROM quote_requests WHERE review_token = ?");
$stmt->execute([$token]);
$request = $stmt->fetch();

if (!$request) {
    $page_title = 'Review Link Invalid';
    require_once __DIR__ . '/../includes/header.php';
    ?>
    <div class="text-center py-5">
        <h4>This review link isn't valid</h4>
        <p class="text-muted">Please check the link from your email, or contact us if you need help.</p>
        <a href="index.php" class="btn btn-brand mt-2">Go to Homepage</a>
    </div>
    <?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// Items from this request, with vendor name and whether already reviewed
$stmt = $pdo->prepare(
    "SELECT qi.product_id, vp.name AS product_name, v.business_name AS vendor_name,
            r.id AS review_id, r.rating, r.comment
     FROM quote_items qi
     JOIN vendor_products vp ON vp.id = qi.product_id
     JOIN vendors v ON v.id = vp.vendor_id
     LEFT JOIN reviews r ON r.product_id = qi.product_id AND r.request_id = ?
     WHERE qi.request_id = ?"
);
$stmt->execute([$request['id'], $request['id']]);
$items = $stmt->fetchAll();

$errors = [];
$submitted_any = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($items as $item) {
        $pid = $item['product_id'];
        $rating = $_POST['rating'][$pid] ?? null;
        $comment = trim($_POST['comment'][$pid] ?? '');

        // Skip items that were already reviewed, or left blank this time
        if ($item['review_id'] || !$rating) {
            continue;
        }

        $rating = (int)$rating;
        if ($rating < 1 || $rating > 5) {
            continue;
        }

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO reviews (product_id, request_id, customer_name, rating, comment)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([$pid, $request['id'], $request['customer_name'], $rating, $comment ?: null]);
            $submitted_any = true;
        } catch (PDOException $e) {
            // Unique constraint (already reviewed) - ignore quietly
        }
    }

    if ($submitted_any) {
        set_flash('success', 'Thank you for your feedback!');
        redirect('review.php?token=' . urlencode($token));
    } else {
        $errors[] = 'Please give at least a star rating for one item.';
    }
}

$page_title = 'Leave a Review';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .star-rating { display: inline-flex; flex-direction: row-reverse; gap: 2px; }
    .star-rating input { display: none; }
    .star-rating label {
        font-size: 1.8rem;
        color: #ddd;
        cursor: pointer;
        transition: color .15s;
    }
    .star-rating input:checked ~ label,
    .star-rating label:hover,
    .star-rating label:hover ~ label { color: var(--gold); }
</style>

<div class="mt-4 mb-4">
    <h4 class="mb-1">How was your event?</h4>
    <p class="text-muted">Hi <?= e($request['customer_name']) ?> — let us know how each item worked out for your event on <?= date('d M Y', strtotime($request['event_date'])) ?>.</p>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!$items): ?>
    <div class="card"><div class="card-body text-center py-5 text-muted">No items found for this request.</div></div>
<?php else: ?>
    <form method="POST">
        <input type="hidden" name="token" value="<?= e($token) ?>">

        <?php foreach ($items as $item): ?>
            <div class="card mb-3">
                <div class="card-body p-4">
                    <h6 class="mb-1"><?= e($item['product_name']) ?></h6>

                    <?php if ($item['review_id']): ?>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <span style="color: <?= $i <= $item['rating'] ? 'var(--gold)' : '#ddd' ?>; font-size:1.3rem;">★</span>
                            <?php endfor; ?>
                            <span class="text-muted small">You already reviewed this</span>
                        </div>
                        <?php if ($item['comment']): ?>
                            <p class="small text-muted mb-0 fst-italic">"<?= e($item['comment']) ?>"</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="star-rating mb-2">
                            <?php for ($i = 5; $i >= 1; $i--): ?>
                                <input type="radio" name="rating[<?= (int)$item['product_id'] ?>]" value="<?= $i ?>" id="r-<?= $item['product_id'] ?>-<?= $i ?>">
                                <label for="r-<?= $item['product_id'] ?>-<?= $i ?>">★</label>
                            <?php endfor; ?>
                        </div>
                        <textarea name="comment[<?= (int)$item['product_id'] ?>]" class="form-control" rows="2"
                                  placeholder="Optional comment..."></textarea>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <button type="submit" class="btn btn-brand">Submit Review</button>
    </form>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
