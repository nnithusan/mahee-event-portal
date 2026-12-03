<?php
// ============================================
// Small shared UI pieces for the admin tabs:
// summary tiles, rating bars, CSV download button/response.
// ============================================

function admin_ui_styles(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    echo <<<'CSS'
<style>
    .sum-row { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:12px; margin-bottom:14px; }
    .sum-tile { background:#fff; border:1px solid var(--panel-border); border-radius:14px; padding:13px 15px; position:relative; overflow:hidden; display:block; color:inherit; text-decoration:none; box-shadow:0 3px 10px rgba(22,18,12,.04); }
    a.sum-tile:hover { border-color:var(--gold); color:inherit; transform:translateY(-1px); }
    .sum-tile::before { content:""; position:absolute; left:0; top:0; bottom:0; width:4px; background:#D9A441; }
    .sum-tile.good::before { background:#2E9E6B; } .sum-tile.warn::before { background:#E0A100; } .sum-tile.bad::before { background:#C8442B; } .sum-tile.info::before { background:#3B6FD4; } .sum-tile.mute::before { background:#9aa0aa; }
    .sum-tile .lb { font-size:.7rem; text-transform:uppercase; letter-spacing:.06em; color:var(--muted); font-weight:700; }
    .sum-tile .vl { font-size:1.65rem; font-weight:800; line-height:1.2; color:var(--heading); }
    .sum-tile .vl small { font-size:.85rem; color:var(--muted); font-weight:700; }
    .sum-tile .ht { font-size:.74rem; color:var(--muted); }
    .sum-facts { display:flex; flex-wrap:wrap; gap:6px 18px; font-size:.84rem; color:var(--muted); margin:2px 0 16px; }
    .sum-facts b { color:var(--heading); }
    .sum-bars { background:#fff; border:1px solid var(--panel-border); border-radius:14px; padding:14px 16px; margin-bottom:14px; }
    .sum-bars .row-b { display:flex; align-items:center; gap:10px; font-size:.82rem; margin:5px 0; }
    .sum-bars .row-b .nm { width:64px; color:var(--muted); font-weight:600; }
    .sum-bars .row-b .bar { flex:1; height:12px; background:#f3eee2; border-radius:8px; overflow:hidden; }
    .sum-bars .row-b .bar i { display:block; height:100%; background:#D9A441; border-radius:8px; }
    .sum-bars .row-b .n { width:34px; text-align:right; font-weight:800; }
    .tab-head { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; }
</style>
CSS;
}

/** @param array<int, array{0:string,1:mixed,2?:string,3?:string,4?:string}> $tiles  [label, value, hint, tone, link] */
function admin_stat_tiles(array $tiles): void {
    admin_ui_styles();
    echo '<div class="sum-row">';
    foreach ($tiles as $t) {
        $tone = $t[3] ?? '';
        $tag  = !empty($t[4]) ? 'a href="' . e($t[4]) . '"' : 'div';
        $end  = !empty($t[4]) ? 'a' : 'div';
        echo '<' . $tag . ' class="sum-tile ' . e($tone) . '"><div class="lb">' . e($t[0]) . '</div><div class="vl">' . $t[1] . '</div>';
        if (!empty($t[2])) echo '<div class="ht">' . e($t[2]) . '</div>';
        echo '</' . $end . '>';
    }
    echo '</div>';
}

function admin_facts(array $facts): void {
    admin_ui_styles();
    echo '<div class="sum-facts">';
    foreach ($facts as $f) echo '<span>' . e($f[0]) . ': <b>' . e((string)$f[1]) . '</b></span>';
    echo '</div>';
}

function admin_csv_button(string $url, string $label = 'Download CSV'): string {
    return '<a class="btn btn-sm btn-outline-dark" href="' . e($url) . '">⬇ ' . e($label) . '</a>';
}

/** Stream a CSV file (UTF-8 with BOM so Excel opens it correctly) and stop. */
function csv_download(string $filename, array $headers, array $rows): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $row) fputcsv($out, array_map('csv_safe', $row));
    fclose($out);
    exit;
}
