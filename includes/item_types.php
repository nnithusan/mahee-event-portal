<?php
/**
 * Helpers for the Decor structure: item types + venues.
 * Used by the vendor add/edit product pages (and later by customer pages).
 */

/** Items a vendor can pick. Items with children (Chairs for Party) are replaced by their children. */
function product_item_options(PDO $pdo): array
{
    $rows = $pdo->query(
        "SELECT id, name, parent_id, in_decor, icon, sort_order FROM item_types ORDER BY sort_order, id"
    )->fetchAll();

    $by_parent = [];
    foreach ($rows as $r) { $by_parent[(int)$r['parent_id']][] = $r; }

    $options = [];
    foreach ($by_parent[0] ?? [] as $top) {
        $children = $by_parent[(int)$top['id']] ?? [];
        if ($children) {
            foreach ($children as $c) {
                $options[] = [
                    'id' => (int)$c['id'], 'label' => $top['name'] . ' › ' . $c['name'],
                    'icon' => $c['icon'] ?: $top['icon'], 'in_decor' => (int)$c['in_decor'],
                    'group' => $top['name'],
                ];
            }
        } else {
            $options[] = [
                'id' => (int)$top['id'], 'label' => $top['name'], 'icon' => $top['icon'],
                'in_decor' => (int)$top['in_decor'], 'group' => $top['name'],
            ];
        }
    }
    return $options;
}

/** The places a Decor item can be offered: Banquet Hall, Home Party, Outdoor (leaf venues), with their parent for labelling. */
function product_venue_leaves(PDO $pdo): array
{
    return $pdo->query(
        "SELECT v.id, v.name, p.name AS parent_name
         FROM venues v
         LEFT JOIN venues p ON p.id = v.parent_id
         WHERE NOT EXISTS (SELECT 1 FROM venues c WHERE c.parent_id = v.id)
         ORDER BY COALESCE(p.sort_order, v.sort_order), v.sort_order, v.id"
    )->fetchAll();
}

/**
 * Old-style category the product is also filed under, so pages that have not been
 * redesigned yet keep working. (categories.category_id is still required by the table.)
 */
function legacy_category_id(PDO $pdo, string $item_group): int
{
    $map = [
        'Photo Booth' => 'Photo Booth', 'Telephone Booth' => 'Decor',
        'Live Station' => 'Catering', 'Catering' => 'Catering', 'Juice Bar' => 'Catering',
        'Chairs for Party' => 'Chairs', 'Vehicle' => 'Transportation', 'Tents' => 'Tents',
    ];
    $name = $map[$item_group] ?? 'Decor';
    $stmt = $pdo->prepare("SELECT id FROM categories WHERE name = ?");
    $stmt->execute([$name]);
    $id = $stmt->fetchColumn();
    if (!$id) { $id = $pdo->query("SELECT id FROM categories ORDER BY id LIMIT 1")->fetchColumn(); }
    return (int)$id;
}

/**
 * Validate the item + venue selection coming from a form.
 * Returns [errors[], item_option|null, venue_ids[]]
 */
function validate_item_selection(PDO $pdo, int $item_type_id, array $posted_venue_ids): array
{
    $errors = [];
    $item = null;
    foreach (product_item_options($pdo) as $opt) {
        if ($opt['id'] === $item_type_id) { $item = $opt; break; }
    }
    if (!$item) {
        return [['Please choose what you are offering.'], null, []];
    }

    $venue_ids = [];
    if ($item['in_decor']) {
        $valid = array_column(product_venue_leaves($pdo), 'id');
        foreach ($posted_venue_ids as $vid) {
            $vid = (int)$vid;
            if (in_array($vid, array_map('intval', $valid), true)) { $venue_ids[$vid] = $vid; }
        }
        $venue_ids = array_values($venue_ids);
        if (!$venue_ids) { $errors[] = 'Please tick at least one place where this can be offered.'; }
    }
    return [$errors, $item, $venue_ids];
}

function save_product_venues(PDO $pdo, int $product_id, array $venue_ids): void
{
    $pdo->prepare("DELETE FROM product_venues WHERE product_id = ?")->execute([$product_id]);
    if ($venue_ids) {
        $ins = $pdo->prepare("INSERT INTO product_venues (product_id, venue_id) VALUES (?, ?)");
        foreach ($venue_ids as $vid) { $ins->execute([$product_id, $vid]); }
    }
}
