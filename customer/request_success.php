<?php
require_once __DIR__ . '/../includes/functions.php';

if (empty($_SESSION['last_request_id'])) {
    redirect('index.php');
}
$request_id = $_SESSION['last_request_id'];
unset($_SESSION['last_request_id']);

$page_title = 'Request Submitted - Mahee Event Solutions';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .ok-wrap { max-width: 720px; margin: 40px auto 60px; text-align: center; }
    .ok-badge { width: 92px; height: 92px; margin: 0 auto 18px; border-radius: 50%; background: var(--gold-grad); display: grid; place-items: center;
                font-size: 2.6rem; box-shadow: 0 0 0 10px rgba(233,185,78,.18); animation: okpop .6s cubic-bezier(.2,1.4,.4,1) both; }
    @keyframes okpop { from { transform: scale(.3); opacity: 0; } to { transform: scale(1); opacity: 1; } }
    .ok-ref { display: inline-block; padding: 6px 16px; border-radius: 999px; background: var(--midnight); color: var(--gold); font-weight: 700; letter-spacing: .04em; }
    .ok-steps { display: grid; gap: 14px; margin: 30px 0; text-align: left; }
    .ok-step { display: flex; gap: 14px; align-items: flex-start; background: #fff; border: 1px solid var(--panel-border); border-radius: 16px; padding: 16px 18px; }
    .ok-step .n { flex: 0 0 34px; height: 34px; border-radius: 50%; background: var(--midnight); color: var(--gold); display: grid; place-items: center; font-weight: 700; }
    .ok-step b { display: block; }
    .ok-step span { color: var(--muted); font-size: .92rem; }
    @media (prefers-reduced-motion: reduce) { .ok-badge { animation: none; } }
</style>
<div class="ok-wrap">
    <div class="ok-badge">✓</div>
    <h2>Request Submitted!</h2>
    <p class="text-muted mb-3">Thank you. We've received your request and sent you a confirmation email.</p>
    <span class="ok-ref">Reference #<?= (int)$request_id ?></span>

    <div class="ok-steps">
        <div class="ok-step"><div class="n">1</div><div><b>Check your inbox</b><span>Your confirmation email lists everything you requested. Check spam if you don't see it.</span></div></div>
        <div class="ok-step"><div class="n">2</div><div><b>We contact the vendors</b><span>Our team reviews your request and confirms availability and pricing.</span></div></div>
        <div class="ok-step"><div class="n">3</div><div><b>Enjoy your event</b><span>After your event we'll send a link so you can rate the vendors.</span></div></div>
    </div>

    <a href="index.php" class="btn btn-brand btn-lg px-4">Continue Browsing</a>
    <a href="how-it-works.php" class="btn btn-outline-dark btn-lg px-4 ms-2">How it works</a>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
