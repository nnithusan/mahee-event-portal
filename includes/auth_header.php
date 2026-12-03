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
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;0,800;1,700&family=Cinzel:wght@500;600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --gold-light: #FEF2A1;
            --gold: #E9B94E;
            --gold-deep: #94610F;
            --gold-grad: linear-gradient(135deg, #FEF2A1 0%, #F0C45A 38%, #D9A441 68%, #BD6A2F 100%);
            --heading: #16120C;
            --panel-border: #E9DDC3;
        }
        body {
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            background:
                radial-gradient(1.5px 1.5px at 8% 22%, rgba(254,242,161,.9) 50%, transparent 51%),
                radial-gradient(1px 1px at 18% 70%, rgba(255,255,255,.7) 50%, transparent 51%),
                radial-gradient(2px 2px at 30% 35%, rgba(254,242,161,.8) 50%, transparent 51%),
                radial-gradient(1px 1px at 44% 88%, rgba(255,255,255,.6) 50%, transparent 51%),
                radial-gradient(1.5px 1.5px at 62% 14%, rgba(254,242,161,.85) 50%, transparent 51%),
                radial-gradient(1px 1px at 74% 66%, rgba(255,255,255,.7) 50%, transparent 51%),
                radial-gradient(2px 2px at 88% 30%, rgba(254,242,161,.9) 50%, transparent 51%),
                radial-gradient(1px 1px at 94% 80%, rgba(255,255,255,.6) 50%, transparent 51%),
                radial-gradient(700px 400px at 12% 0%, rgba(189,106,47,.28), transparent 70%),
                radial-gradient(700px 420px at 92% 100%, rgba(233,185,78,.18), transparent 70%),
                #07090F;
        }
        .auth-wrap { width: 100%; max-width: 440px; margin: 32px auto; padding: 0 12px; }
        .auth-logo { text-align: center; margin-bottom: 18px; }
        .auth-logo img { width: 128px; height: 128px; filter: drop-shadow(0 8px 26px rgba(233,185,78,.4)); }
        .auth-logo .name {
            font-family: 'Playfair Display', serif; font-style: italic; font-weight: 700; font-size: 1.7rem; margin-top: 6px;
            background: var(--gold-grad); -webkit-background-clip: text; background-clip: text;
            -webkit-text-fill-color: transparent; color: transparent;
        }
        .auth-logo .tag { font-family: 'Cinzel', serif; font-size: .72rem; color: var(--gold-light); text-transform: uppercase; letter-spacing: .3em; margin-top: 4px; }
        .card {
            border: 1px solid rgba(233,185,78,.55);
            background: #fff;
            box-shadow: 0 18px 44px rgba(0,0,0,.5);
            border-radius: 14px;
        }
        .btn-brand {
            background: var(--gold-grad); border: 1px solid #D9A441; color: #16120C;
            font-weight: 700; border-radius: 8px; letter-spacing: .3px;
        }
        .btn-brand:hover { filter: brightness(1.07); color: #16120C; }
        .back-link { display: block; text-align: center; margin-top: 16px; color: rgba(255,255,255,.65); font-size: .85rem; text-decoration: none; }
        .back-link:hover { color: var(--gold-light); }
        a { color: var(--gold-deep); }
        .form-label { font-weight: 500; }
        .alert { border-radius: 10px; }
    </style>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,600;1,700&family=Cinzel:wght@500;600;700&family=Jost:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/mahee-event-portal/assets/css/typography.css?v=1">
</head>
<body>
<div class="auth-wrap">
    <div class="auth-logo">
        <img src="/mahee-event-portal/assets/images/brand/logo.png" alt="Mahee Event Solution" width="128" height="128">
        <div class="name">Mahee Event Solution</div>
        <div class="tag"><?= e($auth_role ?? '') ?></div>
    </div>

    <?php
    $flash = get_flash();
    if ($flash):
    ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>
