<?php
/**
 * Big picture "choice" cards used for each step of Decor browsing
 * (Indoor / Outdoor  ->  Banquet Hall / Home Party  ->  items).
 */
require_once __DIR__ . '/site_images.php';

/** Picture for a venue / item name (keys from includes/site_images.php). Null = show the icon instead. */
function choice_image_key(string $name): ?string
{
    static $map = [
        'Indoor' => 'indoor-party-rental', 'Outdoor' => 'outdoor-party-rental',
        'Banquet Hall' => 'indoor-home-decor', 'Home Party' => 'home-party-rental',
        'Photo Booth' => null, 'Telephone Booth' => 'telephone-booth', 'Live Station' => 'live-station',
        'Catering' => 'catering-1', 'Juice Bar' => 'juice-station-1',
        'Chairs for Party' => 'chairs-for-party', 'Vehicle' => 'transport-party',
        'Visitors chairs' => 'chairs-for-party', 'Chief guest chairs' => 'party-chairs-decor',
        'Tents' => 'outdoor-party-1',
        'Photography & Videography' => 'photography-videography', 'DJ & MC' => 'dj-mc',
    ];
    return $map[$name] ?? null;
}

function choice_card_styles(): string
{
    return '<style>
    .ch-card { position:relative; display:block; height:clamp(200px,24vw,270px); border-radius:18px; overflow:hidden; background:var(--midnight);
               text-decoration:none; color:#fff; transition:transform .28s ease, box-shadow .28s ease; }
    .ch-card:hover { transform:translateY(-6px); box-shadow:0 18px 36px rgba(7,9,15,.3); color:#fff; }
    .ch-card .pbox { position:absolute; inset:0; }
    .ch-card .fg { transition:transform .5s ease; } .ch-card:hover .fg { transform:scale(1.06); }
    .ch-card .shade { position:absolute; inset:0; background:linear-gradient(to top, rgba(7,9,15,.9) 6%, rgba(7,9,15,.05) 62%); }
    .ch-card .ico { position:absolute; inset:0; display:grid; place-items:center; font-size:4rem; background:radial-gradient(circle at 50% 35%, #1b2740, #07090f); padding-bottom:40px; }
    .ch-card .cap { position:absolute; left:18px; right:18px; bottom:14px; display:flex; justify-content:space-between; align-items:flex-end; gap:10px; }
    .ch-card .nm { font-size:1.25rem; font-weight:700; color:#f0c15a; line-height:1.15; }
    .ch-card .ct { font-size:.85rem; opacity:.9; }
    .ch-card .go { opacity:0; transform:translateX(-6px); transition:all .25s; color:#f0c15a; font-weight:700; white-space:nowrap; }
    .ch-card:hover .go { opacity:1; transform:none; }
    .ch-card.empty { filter:saturate(.55); }
    .ch-crumbs { font-size:.88rem; color:var(--muted); display:flex; flex-wrap:wrap; gap:6px; align-items:center; margin-top:22px; }
    .ch-crumbs a { color:var(--gold-deep); font-weight:600; text-decoration:none; } .ch-crumbs a:hover { text-decoration:underline; }
    </style>';
}

/** $count: int items available, or null to hide the line. */
function render_choice_card(string $href, string $title, ?int $count, ?string $image_key, ?string $icon, string $count_word = 'item'): string
{
    $img = $image_key ? site_image($image_key) : null;
    $h  = '<a class="ch-card' . ($count === 0 ? ' empty' : '') . '" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">';
    $h .= $img ? render_pbox($img, 'sm', true) : '<div class="ico">' . htmlspecialchars($icon ?: '🎉', ENT_QUOTES, 'UTF-8') . '</div>';
    $h .= '<div class="shade"></div><div class="cap"><div><div class="nm">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</div>';
    if ($count !== null) {
        $h .= '<div class="ct">' . ($count > 0 ? $count . ' ' . $count_word . ($count === 1 ? '' : 's') . ' available' : 'Coming soon') . '</div>';
    }
    $h .= '</div><span class="go">Open &rarr;</span></div></a>';
    return $h;
}
