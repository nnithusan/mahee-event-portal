<?php
/**
 * Image banner shown at the top of a category page.
 * Expects $category (array with 'name') to exist in the including page.
 * Shows a crossfading slideshow of the images that belong to this category
 * (e.g. Catering -> catering + live station + juice station pictures).
 * Renders nothing if the category has no matching images.
 */
require_once __DIR__ . '/site_images.php';

if (empty($category['name'])) {
    return;
}

$cb_images = images_for_category($category['name']);
if (!$cb_images) {
    return;
}

require __DIR__ . '/motion_assets.php';
?>
<section class="cat-banner reveal">
    <div class="slideshow" data-interval="4500">
        <?php foreach ($cb_images as $i => $cb_img): ?>
            <div class="slide<?= $i === 0 ? ' active' : '' ?>">
                <?= render_pbox($cb_img, 'full', $i > 0) ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>
