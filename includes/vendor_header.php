<?php
require_once __DIR__ . '/functions.php';
require_vendor_login();
$page_title = $page_title ?? 'Vendor Dashboard';
$current = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#07090F">
    <title><?= e($page_title) ?> · Vendor</title>
    <link rel="icon" type="image/x-icon" href="/mahee-event-portal/assets/images/brand/favicon.ico">
    <link rel="icon" type="image/png" sizes="64x64" href="/mahee-event-portal/assets/images/brand/favicon-64.png">
    <link rel="apple-touch-icon" href="/mahee-event-portal/assets/images/brand/apple-touch-icon.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;0,800;1,700&family=Cinzel:wght@500;600&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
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
            --panel-border: #E9DDC3;
            --ink: var(--midnight);
            --brand-dark: var(--midnight);
            --brand-teal: var(--gold);
            --brand-gold: var(--gold);
        }
        body { background: #F7F1E3; font-family: 'Inter', sans-serif; color: var(--heading); }
        h1, h2, h3, h4, h5, h6 { font-family: 'Playfair Display', serif; color: var(--heading); }
        a { color: var(--gold-deep); }
        .btn-brand {
            background: var(--gold-grad); border: 1px solid #D9A441; color: #16120C;
            font-weight: 700; border-radius: 8px; letter-spacing: .3px;
        }
        .btn-brand:hover { filter: brightness(1.07); color: #16120C; }
        .btn-outline-dark, .btn-outline-secondary { border-color: var(--panel-border); color: var(--heading); }
        .btn-outline-dark:hover, .btn-outline-secondary:hover { background: var(--midnight); border-color: var(--midnight); color: var(--gold-light); }
        .btn, a { transition: all .15s ease; }
        .card {
            border: 1px solid var(--panel-border);
            background: #fff;
            box-shadow: 0 4px 16px rgba(7,9,15,.06);
            border-radius: 12px;
            color: var(--heading);
        }
        .text-muted { color: var(--muted) !important; }
        .table { color: var(--heading); }
        .stat-card { transition: transform .15s ease, box-shadow .15s ease; }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 10px 22px rgba(7,9,15,.12); }
        .hover-lift { transition: transform .18s ease, box-shadow .18s ease; }
        .hover-lift:hover { transform: translateY(-4px); box-shadow: 0 12px 26px rgba(7,9,15,.14); }
        .upload-drop {
            cursor: pointer; background: var(--paper-alt);
            border: 1.5px dashed var(--panel-border) !important;
            transition: border-color .15s ease, background .15s ease;
        }
        .upload-drop:hover { border-color: var(--gold) !important; background: #FBF6EA; }
        .vendor-shell { display: flex; min-height: 100vh; }
        .vendor-sidebar {
            width: 230px; flex-shrink: 0; color: #fff;
            position: sticky; top: 0; height: 100vh;
            display: flex; flex-direction: column;
            background:
                radial-gradient(1.5px 1.5px at 20% 12%, rgba(254,242,161,.8) 50%, transparent 51%),
                radial-gradient(1px 1px at 72% 22%, rgba(255,255,255,.6) 50%, transparent 51%),
                radial-gradient(1px 1px at 38% 64%, rgba(254,242,161,.6) 50%, transparent 51%),
                radial-gradient(1.5px 1.5px at 80% 82%, rgba(255,255,255,.55) 50%, transparent 51%),
                linear-gradient(180deg, #07090F 0%, #0F1622 100%);
            border-right: 1px solid rgba(233,185,78,.3);
        }
        .vendor-sidebar .brand {
            padding: 20px 18px; display: flex; align-items: center; gap: 12px;
            border-bottom: 1px solid rgba(233,185,78,.25);
        }
        .vendor-sidebar .brand img { width: 46px; height: 46px; object-fit: contain; filter: drop-shadow(0 2px 8px rgba(233,185,78,.45)); }
        .vendor-sidebar .brand .nm {
            display: block; font-family: 'Playfair Display', serif; font-style: italic; font-weight: 700; font-size: 1.5rem; line-height: 1;
            background: var(--gold-grad); -webkit-background-clip: text; background-clip: text;
            -webkit-text-fill-color: transparent; color: transparent; padding-right: 3px;
        }
        .vendor-sidebar .brand small {
            display: block; font-family: 'Cinzel', serif; color: var(--gold-light);
            font-size: .6rem; letter-spacing: .26em; text-transform: uppercase; margin-top: 5px;
        }
        .vendor-nav { padding: 16px 12px; flex: 1; }
        .vendor-nav a {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 14px; border-radius: 8px; margin-bottom: 4px;
            color: rgba(255,255,255,.74); text-decoration: none; font-size: .92rem;
        }
        .vendor-nav a:hover { background: rgba(233,185,78,.1); color: var(--gold-light); }
        .vendor-nav a.active { background: var(--gold-grad); color: #16120C; font-weight: 600; }
        .vendor-footer-links { padding: 14px 20px 18px; border-top: 1px solid rgba(233,185,78,.25); }
        .vendor-footer-links a { display: block; color: rgba(255,255,255,.62); text-decoration: none; font-size: .86rem; padding: 4px 0; }
        .vendor-footer-links a:hover { color: var(--gold-light); }

        .vendor-main { flex: 1; min-width: 0; }
        .vendor-topbar {
            background: #fff; border-bottom: 1px solid var(--panel-border);
            padding: 14px 28px; display: flex; justify-content: space-between; align-items: center;
        }
        .vendor-content { padding: 24px 28px 48px; }
        @media (max-width: 768px) {
            .vendor-sidebar { position: fixed; left: -230px; z-index: 1050; transition: left .2s; }
            .vendor-sidebar.open { left: 0; }
            .vendor-main { width: 100%; }
        }
    </style>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,600;1,700&family=Cinzel:wght@500;600;700&family=Jost:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/mahee-event-portal/assets/css/typography.css?v=1">
</head>
<body>

<div class="vendor-shell">
    <aside class="vendor-sidebar" id="vendorSidebar">
        <div class="brand">
            <img src="/mahee-event-portal/assets/images/brand/logo-nav.png" alt="Mahee Event Solution">
            <div><span class="nm">Mahee</span><small>Vendor Dashboard</small></div>
        </div>
        <nav class="vendor-nav">
            <a href="/mahee-event-portal/vendor/dashboard.php" class="<?= $current === 'dashboard.php' ? 'active' : '' ?>">
                📊 Dashboard
            </a>
            <a href="/mahee-event-portal/vendor/products.php" class="<?= in_array($current, ['products.php','add_product.php','manage_gallery.php']) ? 'active' : '' ?>">
                📦 My Products
            </a>
            <a href="/mahee-event-portal/vendor/profile.php" class="<?= $current === 'profile.php' ? 'active' : '' ?>">
                🪪 Business Profile
            </a>
        </nav>
        <div class="vendor-footer-links">
            <a href="/mahee-event-portal/customer/index.php">🌐 View Public Site</a>
            <a href="/mahee-event-portal/vendor/logout.php">🚪 Logout</a>
        </div>
    </aside>

    <div class="vendor-main">
        <div class="vendor-topbar">
            <button class="btn btn-sm btn-outline-secondary d-md-none" onclick="document.getElementById('vendorSidebar').classList.toggle('open')">☰</button>
            <h6 class="mb-0" style="color: var(--muted);"><?= e($page_title) ?></h6>
            <span class="small" style="color: var(--muted);">🏬 <?= e($_SESSION['vendor_name']) ?></span>
        </div>
        <div class="vendor-content">
            <?php
            $flash = get_flash();
            if ($flash):
            ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>
