<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$page_title = 'How It Works - Mahee Event Solutions';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .hiw-hero { text-align: center; padding: 40px 0 20px; }
    .hiw-hero .eyebrow { letter-spacing: 2.5px; text-transform: uppercase; font-size: .78rem; color: var(--gold-deep); font-weight: 600; }
    .hiw-hero p { color: var(--muted); max-width: 560px; margin: 12px auto 0; }

    .hiw-step {
        display: flex;
        gap: 24px;
        align-items: flex-start;
        padding: 32px 0;
        border-bottom: 1px solid var(--panel-border);
    }
    .hiw-step:last-child { border-bottom: none; }
    .hiw-num {
        width: 52px; height: 52px; border-radius: 50%;
        background: var(--paper-alt); border: 2px solid var(--gold);
        display: flex; align-items: center; justify-content: center;
        font-family: var(--font-display, 'Playfair Display'), serif; font-weight: 700; font-size: 1.45rem;
        color: var(--gold-deep); flex-shrink: 0;
    }
    .hiw-step h5 { margin-bottom: 6px; }
    .hiw-step p { color: var(--muted); margin: 0; max-width: 620px; }

    .faq-item { border-bottom: 1px solid var(--panel-border); padding: 20px 0; }
    .faq-item h6 { margin-bottom: 6px; }
    .faq-item p { color: var(--muted); margin: 0; font-size: .92rem; }
</style>

<div class="hiw-hero">
    <div class="eyebrow">How It Works</div>
    <h1 class="mt-2">Simple Steps to a Beautiful Event</h1>
    <p>
        Mahee Events connects you directly with vetted local vendors across the Greater Toronto Area.
        Here's exactly how it works, from browsing to the big day.
    </p>
</div>

<div class="pt-3 pb-5">
    <div class="hiw-step">
        <div class="hiw-num">1</div>
        <div>
            <h5>Browse &amp; Select</h5>
            <p>
                Explore our categories — chairs, tents, catering, photo booths, décor, and transportation —
                each showing real listings from local vendors we've personally reviewed and approved.
                Add anything you like to your request, mixing items from different vendors if you want to.
                Each listing shows whether that vendor delivers or is pickup-only, so there are no surprises.
            </p>
        </div>
    </div>

    <div class="hiw-step">
        <div class="hiw-num">2</div>
        <div>
            <h5>Submit Your Event Details</h5>
            <p>
                Once your request list is ready, tell us your name, contact details, event date, and location.
                It takes about two minutes. You'll get an instant confirmation email so you know we've received it.
            </p>
        </div>
    </div>

    <div class="hiw-step">
        <div class="hiw-num">3</div>
        <div>
            <h5>We Connect You With Vendors</h5>
            <p>
                Your request goes straight to our team and the relevant vendors. We review it, confirm availability,
                and follow up by email as your request moves from <em>New</em> to <em>Reviewed</em> to <em>Confirmed</em>.
                You'll always know where things stand.
            </p>
        </div>
    </div>

    <div class="hiw-step">
        <div class="hiw-num">4</div>
        <div>
            <h5>Enjoy Your Event</h5>
            <p>
                On the day, your vendors bring your event to life — whether that's delivery and setup or
                pickup, depending on what each vendor offers. Sit back and enjoy.
            </p>
        </div>
    </div>

    <div class="hiw-step">
        <div class="hiw-num">5</div>
        <div>
            <h5>Share How It Went</h5>
            <p>
                After your event, we'll email you a simple link to rate and review the items and vendors you used.
                Your feedback helps future customers choose with confidence — and helps our vendors grow.
            </p>
        </div>
    </div>
</div>

<div class="pb-4">
    <div class="eyebrow">Frequently Asked</div>
    <h2 class="mb-4">Common Questions</h2>

    <div class="faq-item">
        <h6>Is there a fee to submit a request?</h6>
        <p>No. Browsing and submitting a request is completely free — you only pay whatever you agree directly with the vendor(s) you work with.</p>
    </div>
    <div class="faq-item">
        <h6>Can I request items from more than one vendor at once?</h6>
        <p>Yes. Your request can include items from different vendors — chairs from one, catering from another — all submitted together.</p>
    </div>
    <div class="faq-item">
        <h6>How are vendors vetted?</h6>
        <p>Every vendor applies and is personally reviewed by our team before their listings go live. Only approved vendors appear on the site.</p>
    </div>
    <div class="faq-item">
        <h6>What if a vendor doesn't deliver to my area?</h6>
        <p>Each listing clearly shows whether that vendor offers delivery or pickup only, so you know before you add it to your request.</p>
    </div>
    <div class="faq-item">
        <h6>How do I know my request was received?</h6>
        <p>You'll get an instant confirmation email the moment you submit, and another update whenever your request's status changes.</p>
    </div>
</div>

<div class="card p-5 text-center mb-5" style="background: var(--paper-alt);">
    <h2 class="mb-2">Ready to Start Planning?</h2>
    <p style="color: var(--muted); margin-bottom: 20px;">Browse categories and build your request in minutes.</p>
    <div><a href="/mahee-event-portal/customer/index.php#categories" class="btn btn-brand btn-lg px-4">Browse Categories</a></div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
