<?php
/**
 * Loads the shared motion CSS/JS once per page.
 * Include it from any page that uses slideshows / reveal animations.
 */
if (!defined('MOTION_ASSETS_LOADED')) {
    define('MOTION_ASSETS_LOADED', true);
    $__css_v = @filemtime(__DIR__ . '/../assets/css/motion.css') ?: 1;
    $__js_v  = @filemtime(__DIR__ . '/../assets/js/motion.js') ?: 1;
?>
<script>document.documentElement.classList.add('js-motion');</script>
<link rel="stylesheet" href="/mahee-event-portal/assets/css/motion.css?v=<?= (int)$__css_v ?>">
<script src="/mahee-event-portal/assets/js/motion.js?v=<?= (int)$__js_v ?>" defer></script>
<?php
}
