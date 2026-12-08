
<?php
require_once __DIR__ . "/auth.php";

if (!$isLoggedIn || ($currentUser["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Access Denied");
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

$token = (string)($_POST["csrf_token"] ?? "");
$sessionToken = (string)($_SESSION["csrf_settings"] ?? "");

if (
    $token === "" ||
    $sessionToken === "" ||
    !hash_equals($sessionToken, $token)
) {
    header("Location: settings.php?status=csrf");
    exit;
}

$name = trim((string)($_POST["category"] ?? ""));

if ($name === "" || strlen($name) > 120) {
    header("Location: settings.php?status=invalid_category");
    exit;
}

try {
    $check = $pdo->prepare(
        "SELECT id
         FROM categories
         WHERE name = ?
           AND parent_id IS NULL
         LIMIT 1"
    );

    $check->execute([$name]);

    if ($check->fetchColumn()) {
        header("Location: settings.php?status=category_exists");
        exit;
    }

    $pdo->beginTransaction();

    $sortStmt = $pdo->query(
        "SELECT COALESCE(MAX(sort_order), 0) + 1
         FROM categories
         WHERE parent_id IS NULL"
    );

    $sortOrder = (int)$sortStmt->fetchColumn();

    $insert = $pdo->prepare(
        "INSERT INTO categories
            (name, parent_id, sort_order)
         VALUES (?, NULL, ?)"
    );

    $insert->execute([$name, $sortOrder]);

    $parentId = (int)$pdo->lastInsertId();

    /*
     * Preserve the old behavior:
     * every new category starts with a General subcategory.
     */
    $general = $pdo->prepare(
        "INSERT INTO categories
            (name, parent_id, sort_order)
         VALUES ('General', ?, 0)"
    );

    $general->execute([$parentId]);

    $pdo->commit();

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("[SoundTube Add Category] " . $e->getMessage());

    header("Location: settings.php?status=error");
    exit;
}

header("Location: settings.php?status=category_added");
exit;
