<?php
require_once __DIR__ . '/functions.php';
$page_title = $page_title ?? 'Mahee Event Solutions';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#07090F">
    <title><?= e($page_title) ?></title>
    <link rel="icon" type="image/x-icon" href="/mahee-event-portal/assets/images/brand/favicon.ico">
    <link rel="icon" type="image/png" sizes="64x64" href="/mahee-event-portal/assets/images/brand/favicon-64.png">
    <link rel="apple-touch-icon" href="/mahee-event-portal/assets/images/brand/apple-touch-icon.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,500;1,600;1,700&family=Cinzel:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            /* palette taken from the Mahee logo: night black, gold foil, ember amber */
            --midnight: #07090F;
            --midnight-2: #0F1622;
            --gold-light: #FEF2A1;
            --gold: #E9B94E;
            --gold-deep: #94610F;
            --ember: #BD6A2F;
            --gold-grad: linear-gradient(135deg, #FEF2A1 0%, #F0C45A 38%, #D9A441 68%, #BD6A2F 100%);
            --paper: #FBF6EA;
            --paper-alt: #F3EAD6;
            --heading: #16120C;
            --muted: #6A604F;
            --panel: #FFFFFF;
            --panel-border: #E9DDC3;
            /* names used by older pages */
            --ink: var(--midnight);
            --brand-dark: var(--midnight);
            --brand-teal: var(--gold);
            --brand-gold: var(--gold);
            --pink: var(--ember);
        }
        body { background: var(--paper); font-family: 'Inter', sans-serif; color: var(--heading); }
        h1, h2, h3, h4, h5, h6, .display-font { font-family: 'Playfair Display', serif; font-weight: 700; color: var(--heading); }
        .gold-text {
            background: var(--gold-grad);
            -webkit-background-clip: text; background-clip: text;
            -webkit-text-fill-color: transparent; color: transparent;
        }
        a { color: var(--gold-deep); }
        hr { border-color: var(--panel-border); }

        .btn-brand {
            background: var(--gold-grad);
            border: 1px solid #D9A441;
            color: #16120C;
            font-weight: 700;
            border-radius: 8px;
            letter-spacing: .3px;
            box-shadow: 0 2px 10px rgba(217,164,65,.28);
        }
        .btn-brand:hover, .btn-brand:focus { filter: brightness(1.07); color: #16120C; box-shadow: 0 5px 18px rgba(217,164,65,.45); }
        .btn-outline-dark { border-color: var(--midnight); color: var(--midnight); }
        .btn-outline-dark:hover { background: var(--midnight); color: var(--gold-light); }
        .btn-outline-light:hover { color: var(--midnight); }
        .btn, a { transition: all .15s ease; }

        .auth-card { max-width: 480px; margin: 48px auto; }
        .card {
            border: 1px solid var(--panel-border);
            background: var(--panel);
            box-shadow: 0 4px 18px rgba(7,9,15,.07);
            border-radius: 14px;
            color: var(--heading);
        }
        .card .text-muted, .text-muted { color: var(--muted) !important; }
        .badge.bg-warning { background: var(--gold) !important; color: #16120C !important; }

        /* ---------- Navbar ---------- */
        .bg-brand {
            background: linear-gradient(180deg, #07090F 0%, #0F1622 100%) !important;
            border-bottom: 1px solid rgba(233,185,78,.4);
            position: relative;
        }
        .navbar { padding: 10px 0; }
        .brand-lockup { display: flex; align-items: center; gap: 12px; text-decoration: none; }
        .brand-emblem { width: 54px; height: 54px; object-fit: contain; filter: drop-shadow(0 2px 10px rgba(233,185,78,.45)); }
        .brand-text { display: flex; flex-direction: column; line-height: 1; }
        .brand-text .nm {
            font-family: 'Playfair Display', serif; font-style: italic; font-weight: 700; font-size: 1.85rem;
            background: var(--gold-grad); -webkit-background-clip: text; background-clip: text;
            -webkit-text-fill-color: transparent; color: transparent; padding-right: 4px;
        }
        .brand-text .sub { font-family: 'Cinzel', serif; font-size: .62rem; letter-spacing: .34em; color: rgba(255,255,255,.82); margin-top: 4px; }
        .navbar-nav .nav-link {
            color: rgba(246,238,221,.86) !important;
            font-weight: 500; font-size: .93rem;
            padding: 8px 12px !important; border-radius: 999px;
        }
        .navbar-nav .nav-link { white-space: nowrap; }
        .mh-menu { background:#0F1622; border:1px solid rgba(233,185,78,.35); border-radius:14px; padding:6px; }
        .mh-menu .dropdown-item { color:rgba(246,238,221,.9); border-radius:10px; font-weight:500; }
        .mh-menu .dropdown-item:hover { background:rgba(233,185,78,.15); color:#FEF2A1; }
        .navbar-nav .nav-link:hover { color: var(--gold-light) !important; background: rgba(233,185,78,.1); }

        /* ---------- Starry dark sections (footer) ---------- */
        .starry {
            background:
                radial-gradient(1.5px 1.5px at 8% 22%, rgba(254,242,161,.9) 50%, transparent 51%),
                radial-gradient(1px 1px at 18% 70%, rgba(255,255,255,.7) 50%, transparent 51%),
                radial-gradient(2px 2px at 30% 35%, rgba(254,242,161,.8) 50%, transparent 51%),
                radial-gradient(1px 1px at 44% 80%, rgba(255,255,255,.6) 50%, transparent 51%),
                radial-gradient(1.5px 1.5px at 58% 18%, rgba(254,242,161,.85) 50%, transparent 51%),
                radial-gradient(1px 1px at 70% 62%, rgba(255,255,255,.7) 50%, transparent 51%),
                radial-gradient(2px 2px at 84% 28%, rgba(254,242,161,.9) 50%, transparent 51%),
                radial-gradient(1px 1px at 93% 75%, rgba(255,255,255,.6) 50%, transparent 51%),
                radial-gradient(600px 300px at 15% 0%, rgba(189,106,47,.18), transparent 70%),
                radial-gradient(600px 320px at 90% 100%, rgba(233,185,78,.13), transparent 70%),
                #07090F;
        }
    </style>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,600;1,700&family=Cinzel:wght@500;600;700&family=Jost:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/mahee-event-portal/assets/css/typography.css?v=1">
</head>
<body>

<!-- Public site navbar: customers and vendors only.
     Deliberately no admin links here or anywhere else in this layout -
     the admin panel lives on its own sidebar layout (admin_header.php)
     and is reached only via a direct login at /admin/login.php. -->
<nav class="navbar navbar-expand-lg navbar-dark bg-brand">
    <div class="container">
        <a class="brand-lockup" href="/mahee-event-portal/customer/index.php">
            <img class="brand-emblem" src="/mahee-event-portal/assets/images/brand/logo-nav.png" alt="Mahee Event Solution" width="54" height="54">
            <span class="brand-text"><span class="nm">Mahee</span><span class="sub">EVENT SOLUTION</span></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item">
                    <a class="nav-link" href="/mahee-event-portal/customer/index.php">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/mahee-event-portal/customer/decor.php">Décor</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/mahee-event-portal/customer/properties.php">Properties</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/mahee-event-portal/customer/how-it-works.php">How It Works</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/mahee-event-portal/customer/feedback.php">Feedback</a>
                </li>
                <?php if (is_vendor_logged_in()): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="/mahee-event-portal/vendor/dashboard.php">🏬 Back to My Dashboard</a>
                    </li>
                <?php else: ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Login</a>
                        <ul class="dropdown-menu dropdown-menu-end mh-menu">
                            <li><a class="dropdown-item" href="/mahee-event-portal/vendor/login.php">🏬 Vendor Login</a></li>
                            <li><a class="dropdown-item" href="/mahee-event-portal/admin/login.php">🔐 Admin Login</a></li>
                        </ul>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<div class="container">
<?php
$flash = get_flash();
if ($flash):
?>
    <div class="alert alert-<?= e($flash['type']) ?> mt-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span><?= e($flash['message']) ?></span>
        <?php if (!empty($flash['link_url'])): ?>
            <a href="<?= e($flash['link_url']) ?>" class="btn btn-brand btn-sm px-3"><?= e($flash['link_label'] ?? 'Open') ?></a>
        <?php endif; ?>
    </div>
<?php endif; ?>
