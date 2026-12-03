<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$errors = [];
$old = ['name' => '', 'email' => '', 'topic' => 'general', 'rating' => '', 'message' => ''];
$submitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $topic   = $_POST['topic'] ?? 'general';
    $rating  = (int)($_POST['rating'] ?? 0);
    $message = trim($_POST['message'] ?? '');

    $old = compact('name', 'email', 'topic', 'rating', 'message');

    $valid_topics = ['general', 'service', 'website', 'vendor'];

    if ($name === '') $errors[] = 'Your name is required.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email, or leave it blank.';
    if (!in_array($topic, $valid_topics, true)) $topic = 'general';
    if ($rating < 1 || $rating > 5) $errors[] = 'Please choose a star rating.';
    if ($message === '') $errors[] = 'Please write your feedback.';

    if (!$errors) {
        $stmt = $pdo->prepare(
            "INSERT INTO site_feedback (name, email, topic, rating, message, status)
             VALUES (?, ?, ?, ?, ?, 'pending')"
        );
        $stmt->execute([$name, $email ?: null, $topic, $rating, $message]);

        $submitted = true;
        $old = ['name' => '', 'email' => '', 'topic' => 'general', 'rating' => '', 'message' => ''];
    }
}

$page_title = 'Share Your Feedback';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .star-rating { display: inline-flex; flex-direction: row-reverse; gap: 2px; }
    .star-rating input { display: none; }
    .star-rating label {
        font-size: 1.9rem;
        color: #ddd;
        cursor: pointer;
        transition: color .15s;
    }
    .star-rating input:checked ~ label,
    .star-rating label:hover,
    .star-rating label:hover ~ label { color: var(--gold); }
</style>

<div class="row mt-4">
    <div class="col-lg-7">
        <h4 class="mb-1">Share Your Feedback</h4>
        <p class="text-muted mb-4">
            Tell us about your experience with Mahee Events — our service, the site itself,
            or a vendor you worked with. Approved feedback may be featured on our homepage.
        </p>

        <?php if ($submitted): ?>
            <div class="card">
                <div class="card-body text-center py-5">
                    <div class="fs-1">🙏</div>
                    <h5 class="mt-2">Thank you for your feedback!</h5>
                    <p class="text-muted">Our team reviews all submissions before they're shared publicly.</p>
                </div>
            </div>
        <?php else: ?>

            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-body p-4">
                    <form method="POST" novalidate>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Your Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-control" value="<?= e($old['name']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email <span class="text-muted small fw-normal">(optional)</span></label>
                                <input type="email" name="email" class="form-control" value="<?= e($old['email']) ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">This feedback is about</label>
                            <select name="topic" class="form-select">
                                <option value="general" <?= $old['topic'] === 'general' ? 'selected' : '' ?>>Overall experience</option>
                                <option value="service" <?= $old['topic'] === 'service' ? 'selected' : '' ?>>Our service / support</option>
                                <option value="website" <?= $old['topic'] === 'website' ? 'selected' : '' ?>>The website</option>
                                <option value="vendor" <?= $old['topic'] === 'vendor' ? 'selected' : '' ?>>A specific vendor</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label d-block">Your Rating <span class="text-danger">*</span></label>
                            <div class="star-rating">
                                <?php for ($i = 5; $i >= 1; $i--): ?>
                                    <input type="radio" name="rating" value="<?= $i ?>" id="fr-<?= $i ?>"
                                           <?= (string)$old['rating'] === (string)$i ? 'checked' : '' ?>>
                                    <label for="fr-<?= $i ?>">★</label>
                                <?php endfor; ?>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Your Feedback <span class="text-danger">*</span></label>
                            <textarea name="message" class="form-control" rows="4" required><?= e($old['message']) ?></textarea>
                        </div>

                        <button type="submit" class="btn btn-brand w-100">Submit Feedback</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
