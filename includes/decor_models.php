<?php
/**
 * Décor models: ready-made décor designs added ONLY by the admin.
 * Customers pick one (or "Customize my own design") after choosing
 * Banquet Hall / Home Party / Outdoor, and only then add extra services.
 *
 * Tables (SQL step 9): decor_models, decor_model_venues, decor_model_photos,
 * request_design_photos, and design columns on quote_requests.
 */
require_once __DIR__ . '/item_types.php';   // product_venue_leaves()

const DECOR_MAX_PHOTOS = 12;   // extra photos per model

/** Has SQL step 9 been run? (so pages can show a friendly message instead of crashing) */
function decor_models_ready(PDO $pdo): bool
{
    try {
        $pdo->query("SELECT 1 FROM decor_models LIMIT 1");
        $pdo->query("SELECT 1 FROM decor_model_venues LIMIT 1");
        $pdo->query("SELECT 1 FROM decor_model_photos LIMIT 1");
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** The places a model can be shown: Banquet Hall, Home Party, Outdoor (with parent name for labels). */
function decor_venue_leaves(PDO $pdo): array
{
    return product_venue_leaves($pdo);
}

function decor_price_label($price): string
{
    return ($price === null || $price === '') ? 'Price on request' : 'From $' . number_format((float)$price, 2);
}

function decor_model_find(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare("SELECT * FROM decor_models WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

/** @return int[] */
function decor_model_venue_ids(PDO $pdo, int $model_id): array
{
    $st = $pdo->prepare("SELECT venue_id FROM decor_model_venues WHERE model_id = ?");
    $st->execute([$model_id]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

function decor_model_save_venues(PDO $pdo, int $model_id, array $venue_ids): void
{
    $pdo->prepare("DELETE FROM decor_model_venues WHERE model_id = ?")->execute([$model_id]);
    $ins = $pdo->prepare("INSERT INTO decor_model_venues (model_id, venue_id) VALUES (?, ?)");
    foreach ($venue_ids as $vid) { $ins->execute([$model_id, (int)$vid]); }
}

function decor_model_photos(PDO $pdo, int $model_id): array
{
    $st = $pdo->prepare("SELECT * FROM decor_model_photos WHERE model_id = ? ORDER BY sort_order, id");
    $st->execute([$model_id]);
    return $st->fetchAll();
}

/** Only ever delete files inside assets/uploads/. */
function decor_delete_file(?string $url): void
{
    if (!$url || strpos($url, 'assets/uploads/') !== 0 || strpos($url, '..') !== false) { return; }
    $path = __DIR__ . '/../' . $url;
    if (is_file($path)) { @unlink($path); }
}

/** Delete a model, its venue ticks, its photos and the photo files. Old orders keep the model name. */
function decor_model_delete(PDO $pdo, int $model_id): void
{
    $model = decor_model_find($pdo, $model_id);
    if (!$model) { return; }
    $files = array_column(decor_model_photos($pdo, $model_id), 'image_url');
    $files[] = $model['cover_image'];

    // Explicit deletes (do not rely on cascades, in case of MyISAM tables)
    $pdo->prepare("DELETE FROM decor_model_photos WHERE model_id = ?")->execute([$model_id]);
    $pdo->prepare("DELETE FROM decor_model_venues WHERE model_id = ?")->execute([$model_id]);
    $pdo->prepare("DELETE FROM decor_models WHERE id = ?")->execute([$model_id]);

    foreach ($files as $f) { decor_delete_file($f); }
}

/**
 * Save every photo of a multi-file input (name="x[]").
 * Returns [urls[], errors[]]. Empty slots are skipped.
 */
function decor_save_uploads(array $files, int $owner_id, string $prefix, int $max): array
{
    $urls = []; $errors = [];
    if (empty($files['name']) || !is_array($files['name'])) { return [$urls, $errors]; }
    $count = count($files['name']);
    for ($i = 0; $i < $count; $i++) {
        if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) { continue; }
        if (count($urls) >= $max) { $errors[] = "Only $max photos can be added. The rest were skipped."; break; }
        $one = [
            'name' => $files['name'][$i], 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i],
            'error' => $files['error'][$i], 'size' => $files['size'][$i],
        ];
        $r = save_uploaded_image($one, $owner_id, $prefix);
        if ($r['error']) { $errors[] = $r['error']; } else { $urls[] = $r['url']; }
    }
    return [$urls, $errors];
}

/* =====================================================================
 * Customer side
 * ===================================================================== */

/** Visible models ticked for one place (Banquet Hall / Home Party / Outdoor), with photo counts. */
function decor_models_for_venue(PDO $pdo, int $venue_id): array
{
    $st = $pdo->prepare(
        "SELECT m.*, (SELECT COUNT(*) FROM decor_model_photos p WHERE p.model_id = m.id) AS extra_photos
         FROM decor_models m
         JOIN decor_model_venues mv ON mv.model_id = m.id AND mv.venue_id = ?
         WHERE m.status = 'active'
         ORDER BY m.sort_order, m.name"
    );
    $st->execute([$venue_id]);
    return $st->fetchAll();
}

/** Number of visible models per place id: [venue_id => count] */
function decor_model_counts(PDO $pdo): array
{
    $out = [];
    foreach ($pdo->query(
        "SELECT mv.venue_id, COUNT(*) c FROM decor_model_venues mv
         JOIN decor_models m ON m.id = mv.model_id AND m.status = 'active' GROUP BY mv.venue_id"
    )->fetchAll() as $r) { $out[(int)$r['venue_id']] = (int)$r['c']; }
    return $out;
}

/** Is the "Customize my own design" page installed yet? (Step 4) */
function decor_custom_enabled(): bool
{
    return is_file(__DIR__ . '/../customer/design_custom.php');
}

/**
 * The customer's chosen design for this request (one per request), kept in the session:
 * ['type' => 'model'|'custom', 'venue_id' => int, 'venue_name' => string,
 *  'model_id' => ?int, 'model_name' => ?string, 'notes' => ?string, 'photos' => string[]]
 */
function decor_design_get(): ?array
{
    $d = $_SESSION['design'] ?? null;
    return (is_array($d) && !empty($d['type']) && !empty($d['venue_id'])) ? $d : null;
}

/** The chosen design, only if it was made for this place. */
function decor_design_for_venue(int $venue_id): ?array
{
    $d = decor_design_get();
    return ($d && (int)$d['venue_id'] === $venue_id) ? $d : null;
}

function decor_design_set_model(array $model, int $venue_id, string $venue_name): void
{
    decor_design_clear();
    $_SESSION['design'] = [
        'type' => 'model', 'venue_id' => $venue_id, 'venue_name' => $venue_name,
        'model_id' => (int)$model['id'], 'model_name' => (string)$model['name'],
        'notes' => null, 'photos' => [],
    ];
}

/** Forget the design. Custom-design photos that were never sent with a request are deleted. */
function decor_design_clear(): void
{
    $d = $_SESSION['design'] ?? null;
    if (is_array($d) && ($d['type'] ?? '') === 'custom' && empty($d['submitted'])) {
        foreach ((array)($d['photos'] ?? []) as $u) { decor_delete_file($u); }
    }
    unset($_SESSION['design']);
}

/* =====================================================================
 * Requests: saving and showing the chosen design
 * ===================================================================== */

/** https://host  (for links inside emails) */
function decor_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

/** Save the session design onto a new request (+ the customer's reference photos). */
function decor_design_save_to_request(PDO $pdo, int $request_id, array $design): void
{
    $pdo->prepare(
        "UPDATE quote_requests SET design_choice = ?, decor_venue_id = ?, decor_model_id = ?, decor_model_name = ?, custom_design_notes = ? WHERE id = ?"
    )->execute([
        $design['type'], (int)$design['venue_id'],
        $design['type'] === 'model' ? (int)$design['model_id'] : null,
        $design['type'] === 'model' ? mb_substr((string)$design['model_name'], 0, 150) : null,
        $design['type'] === 'custom' ? (string)$design['notes'] : null,
        $request_id,
    ]);
    if ($design['type'] === 'custom') {
        $ins = $pdo->prepare("INSERT INTO request_design_photos (request_id, image_url) VALUES (?, ?)");
        foreach ((array)$design['photos'] as $u) { $ins->execute([$request_id, $u]); }
    }
}

/**
 * Design details for a list of requests: [request_id => [...]]. Requests without a design are left out.
 * Works (returns []) on databases where SQL step 9 has not been run.
 */
function decor_request_designs(PDO $pdo, array $request_ids): array
{
    $ids = array_values(array_unique(array_map('intval', $request_ids)));
    if (!$ids) { return []; }
    $in = implode(',', array_fill(0, count($ids), '?'));
    try {
        $st = $pdo->prepare(
            "SELECT r.id, r.design_choice, r.decor_model_id, r.decor_model_name, r.custom_design_notes,
                    v.name AS venue_name, m.cover_image, m.id AS model_exists
             FROM quote_requests r
             LEFT JOIN venues v ON v.id = r.decor_venue_id
             LEFT JOIN decor_models m ON m.id = r.decor_model_id
             WHERE r.id IN ($in) AND r.design_choice IS NOT NULL"
        );
        $st->execute($ids);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(int)$r['id']] = [
                'type' => $r['design_choice'], 'venue_name' => (string)$r['venue_name'],
                'model_id' => $r['model_exists'] ? (int)$r['decor_model_id'] : null,
                'model_name' => $r['decor_model_name'], 'cover' => $r['cover_image'],
                'notes' => $r['custom_design_notes'], 'photos' => [],
            ];
        }
        if ($out) {
            $st = $pdo->prepare("SELECT request_id, image_url FROM request_design_photos WHERE request_id IN ($in) ORDER BY id");
            $st->execute($ids);
            foreach ($st->fetchAll() as $p) {
                if (isset($out[(int)$p['request_id']])) { $out[(int)$p['request_id']]['photos'][] = $p['image_url']; }
            }
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/** Email block for a design. Admin emails get clickable photo links. */
function decor_design_email_html(?array $d, bool $for_admin = false): string
{
    if (!$d) { return ''; }
    $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $base = decor_base_url() . '/mahee-event-portal/';
    $out = '<div style="border:1px solid #e9ddc3;border-radius:10px;padding:12px 14px;margin:12px 0;background:#fffaf0;">'
         . '<p style="margin:0 0 6px;"><b>🎨 Décor design' . ($d['venue_name'] !== '' ? ' (' . $h($d['venue_name']) . ')' : '') . ':</b> ';
    if ($d['type'] === 'model') {
        $out .= $h($d['model_name']) . '</p>';
        if (!empty($d['cover'])) {
            $out .= '<img src="' . $h($base . $d['cover']) . '" alt="" style="max-width:260px;border-radius:8px;display:block;">';
        }
    } else {
        $out .= 'Customer\'s own design</p>'
              . '<p style="margin:0 0 6px;white-space:pre-line;">' . $h($d['notes']) . '</p>';
        if ($d['photos']) {
            $out .= '<p style="margin:0;">' . count($d['photos']) . ' reference photo(s)' . ($for_admin ? ':' : ' received.') . '</p>';
            if ($for_admin) {
                foreach ($d['photos'] as $i => $u) {
                    $out .= '<a href="' . $h($base . $u) . '" style="display:inline-block;margin:6px 6px 0 0;"><img src="' . $h($base . $u)
                          . '" alt="Photo ' . ($i + 1) . '" style="width:120px;height:90px;object-fit:cover;border-radius:6px;"></a>';
                }
            }
        }
    }
    return $out . '</div>';
}
