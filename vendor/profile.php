<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_vendor_login();

$vendor_id = $_SESSION['vendor_id'];

$stmt = $pdo->prepare("SELECT * FROM vendors WHERE id = ?");
$stmt->execute([$vendor_id]);
$vendor = $stmt->fetch();

$errors = [];
$old = ['bio' => $vendor['bio'], 'pickup_address' => $vendor['pickup_address'] ?? ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $bio = trim($_POST['bio'] ?? '');
    $pickup_address = trim($_POST['pickup_address'] ?? '');
    $old = compact('bio', 'pickup_address');

    $card_url = $vendor['business_card_url']; // keep existing unless a new one is uploaded

    if (!empty($_FILES['business_card']['name'])) {
        $result = save_uploaded_image($_FILES['business_card'], $vendor_id, 'card');
        if ($result['error']) {
            $errors[] = $result['error'];
        } else {
            // Remove the old card file, if any, once the new one is saved
            if ($vendor['business_card_url']) {
                $old_path = __DIR__ . '/../' . $vendor['business_card_url'];
                if (is_file($old_path)) {
                    unlink($old_path);
                }
            }
            $card_url = $result['url'];
        }
    }

    if (!$errors) {
        $stmt = $pdo->prepare("UPDATE vendors SET bio = ?, pickup_address = ?, business_card_url = ? WHERE id = ?");
        $stmt->execute([$bio ?: null, $pickup_address ?: null, $card_url, $vendor_id]);

        set_flash('success', 'Business profile updated!');
        redirect('profile.php');
    }
}

$page_title = 'Business Profile';
require_once __DIR__ . '/../includes/vendor_header.php';
?>

<div class="row mt-4">
    <div class="col-lg-7">
        <h4 class="mb-1">Business Profile</h4>
        <p class="text-muted small mb-3">This is what customers see on your public storefront page — it's how you get discovered.</p>

        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body p-4">
                <form method="POST" enctype="multipart/form-data">

                    <div class="mb-4">
                        <label class="form-label">Business / Visiting Card</label>

                        <?php if ($vendor['business_card_url']): ?>
                            <div class="mb-2">
                                <img src="/mahee-event-portal/<?= e($vendor['business_card_url']) ?>"
                                     style="max-width:280px; width:100%; border-radius:10px; border:1px solid #eee;">
                            </div>
                        <?php endif; ?>

                        <div id="cardDropArea" class="border rounded-3 text-center p-3 upload-drop">
                            <div class="fs-2">🪪</div>
                            <div class="fw-semibold small">
                                <?= $vendor['business_card_url'] ? 'Replace Card' : 'Upload Your Card' ?>
                            </div>
                            <div class="text-muted small">A clear photo of your visiting card or logo works great</div>
                        </div>
                        <input type="file" name="business_card" id="cardInput" accept="image/*" class="d-none">
                        <div id="cardPreviewWrap" class="mt-2"></div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Short Bio <span class="text-muted small fw-normal">(optional)</span></label>
                        <textarea name="bio" class="form-control" rows="4"
                                  placeholder="Tell customers a bit about your business..."><?= e($old['bio']) ?></textarea>
                        <div class="form-text">Shown on your storefront page, above your products.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Pickup Address <span class="text-muted small fw-normal">(recommended)</span></label>
                        <input type="text" name="pickup_address" class="form-control" maxlength="255"
                               value="<?= e($old['pickup_address']) ?>" placeholder="Street, city, postal code">
                        <div class="form-text">Where customers collect items from you. It is shown to them when they choose <b>Pickup</b>.</div>
                    </div>

                    <button type="submit" class="btn btn-brand w-100">Save Profile</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
const cardDropArea = document.getElementById('cardDropArea');
const cardInput = document.getElementById('cardInput');
const cardPreviewWrap = document.getElementById('cardPreviewWrap');

cardDropArea.addEventListener('click', () => cardInput.click());

cardInput.addEventListener('change', () => {
    cardPreviewWrap.innerHTML = '';
    const file = cardInput.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = (e) => {
        const img = document.createElement('img');
        img.src = e.target.result;
        img.style.maxWidth = '280px';
        img.style.width = '100%';
        img.style.borderRadius = '10px';
        cardPreviewWrap.appendChild(img);
    };
    reader.readAsDataURL(file);
});
</script>

<?php require_once __DIR__ . '/../includes/vendor_footer.php'; ?>
