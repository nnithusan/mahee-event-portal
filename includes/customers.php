<?php
// ============================================
// Customer (lead) helpers
// A "customer" is saved the moment a visitor adds their first item
// (name + phone). If they later submit a request, it is linked to them.
// ============================================

/** Digits only; compare numbers by their last 10 digits so "+1 (416) 555-0123" == "4165550123". */
function phone_key(string $phone): string {
    $d = preg_replace('/\D+/', '', $phone);
    return strlen($d) > 10 ? substr($d, -10) : $d;
}

function valid_phone(string $phone): bool {
    $n = strlen(preg_replace('/\D+/', '', $phone));
    return $n >= 7 && $n <= 15;
}

/** Create the customers table / link column if the SQL was not run yet (safe to call repeatedly). */
function customers_ensure_schema(PDO $pdo): void {
    if (!empty($_SESSION['_cust_schema_ok'])) return;
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS customers (
                id           INT AUTO_INCREMENT PRIMARY KEY,
                name         VARCHAR(150) NOT NULL,
                phone        VARCHAR(30)  NOT NULL,
                phone_key    VARCHAR(15)  NOT NULL,
                email        VARCHAR(150) NULL,
                last_items   VARCHAR(500) NULL,
                admin_notes  TEXT NULL,
                created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                last_seen_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_customer_phone (phone_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $has = $pdo->query(
            "SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'quote_requests' AND column_name = 'customer_id'"
        )->fetchColumn();
        if (!$has) {
            $pdo->exec("ALTER TABLE quote_requests ADD COLUMN customer_id INT NULL, ADD INDEX idx_qr_customer (customer_id)");
        }
        $_SESSION['_cust_schema_ok'] = 1;
    } catch (Throwable $e) {
        // Never break the public site over this; the SQL file can be run by hand instead.
    }
}

/** Find-or-create a customer by phone number. Returns the customer id. */
function customer_upsert(PDO $pdo, string $name, string $phone, ?string $email = null): int {
    customers_ensure_schema($pdo);
    $key   = phone_key($phone);
    $name  = mb_substr(trim($name), 0, 150);
    $phone = mb_substr(trim($phone), 0, 30);
    $email = ($email !== null && trim($email) !== '') ? mb_substr(trim($email), 0, 150) : null;

    $stmt = $pdo->prepare("SELECT id FROM customers WHERE phone_key = ?");
    $stmt->execute([$key]);
    $id = $stmt->fetchColumn();

    if ($id) {
        $pdo->prepare(
            "UPDATE customers SET name = ?, phone = ?, email = COALESCE(?, email), last_seen_at = NOW() WHERE id = ?"
        )->execute([$name, $phone, $email, $id]);
        return (int)$id;
    }
    $pdo->prepare("INSERT INTO customers (name, phone, phone_key, email) VALUES (?, ?, ?, ?)")
        ->execute([$name, $phone, $key, $email]);
    return (int)$pdo->lastInsertId();
}

/** Remember in the customer's record which items are in their request cart right now. */
function customer_touch_interest(PDO $pdo, int $customer_id): void {
    if ($customer_id <= 0 || empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) return;
    try {
        $ids = array_map('intval', array_keys($_SESSION['cart']));
        $in  = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT name FROM vendor_products WHERE id IN ($in)");
        $stmt->execute($ids);
        $names = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $summary = mb_substr(implode(', ', $names), 0, 500);
        $pdo->prepare("UPDATE customers SET last_items = ?, last_seen_at = NOW() WHERE id = ?")
            ->execute([$summary, $customer_id]);
    } catch (Throwable $e) { /* non-critical */ }
}

/** Is a visitor "known" (gave name + phone) in this session? */
function current_lead(): ?array {
    if (empty($_SESSION['lead_id'])) return null;
    return ['id' => (int)$_SESSION['lead_id'],
            'name' => (string)($_SESSION['lead_name'] ?? ''),
            'phone' => (string)($_SESSION['lead_phone'] ?? '')];
}

function set_current_lead(int $id, string $name, string $phone): void {
    $_SESSION['lead_id'] = $id;
    $_SESSION['lead_name'] = $name;
    $_SESSION['lead_phone'] = $phone;
}

function clear_current_lead(): void {
    unset($_SESSION['lead_id'], $_SESSION['lead_name'], $_SESSION['lead_phone'], $_SESSION['pending_add']);
}

/**
 * Old requests (made before this feature) have no customer link.
 * Create/link customers for them once, so the admin sees full history.
 */
function customers_backfill(PDO $pdo): void {
    customers_ensure_schema($pdo);
    try {
        $rows = $pdo->query(
            "SELECT id, customer_name, email, phone FROM quote_requests
             WHERE customer_id IS NULL AND phone IS NOT NULL AND phone <> '' ORDER BY id"
        )->fetchAll();
        if (!$rows) return;
        $link = $pdo->prepare("UPDATE quote_requests SET customer_id = ? WHERE id = ?");
        foreach ($rows as $r) {
            if (!valid_phone($r['phone'])) continue;
            $cid = customer_upsert($pdo, $r['customer_name'], $r['phone'], $r['email']);
            $link->execute([$cid, $r['id']]);
        }
    } catch (Throwable $e) { /* non-critical */ }
}

/**
 * Gate for browsing pages: visitors must give name + phone once before going inside.
 * Remembers the page they wanted and sends them back to it afterwards.
 */
function require_lead_or_gate(PDO $pdo): void {
    if (current_lead()) return;
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $qs   = (string)($_SERVER['QUERY_STRING'] ?? '');
    $target = $page . ($qs !== '' ? '?' . $qs : '');
    if (preg_match('/^(decor|decor_model|design_custom|properties|vendors|vendor_profile)\.php(\?[A-Za-z0-9_=&%+.-]*)?$/', $target)) {
        $_SESSION['gate_return'] = $target;
    }
    header('Location: start.php');
    exit;
}
