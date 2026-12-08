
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

$category = trim((string)($_POST["category"] ?? ""));
$subcategory = trim((string)($_POST["subcategory"] ?? ""));

if (
    $category === "" ||
    $subcategory === "" ||
    strlen($subcategory) > 120
) {
    header("Location: settings.php?status=invalid_category");
    exit;
}

try {
    $parentStmt = $pdo->prepare(
        "SELECT id
         FROM categories
         WHERE name = ?
           AND parent_id IS NULL
         LIMIT 1"
    );

    $parentStmt->execute([$category]);

    $parentId = $parentStmt->fetchColumn();

    if ($parentId === false) {
        header("Location: settings.php?status=category_not_found");
        exit;
    }

    $check = $pdo->prepare(
        "SELECT id
         FROM categories
         WHERE name = ?
           AND parent_id = ?
         LIMIT 1"
    );

    $check->execute([
        $subcategory,
        (int)$parentId
    ]);

    if ($check->fetchColumn()) {
        header("Location: settings.php?status=subcategory_exists");
        exit;
    }

    $sortStmt = $pdo->prepare(
        "SELECT COALESCE(MAX(sort_order), 0) + 1
         FROM categories
         WHERE parent_id = ?"
    );

    $sortStmt->execute([(int)$parentId]);

    $sortOrder = (int)$sortStmt->fetchColumn();

    $insert = $pdo->prepare(
        "INSERT INTO categories
            (name, parent_id, sort_order)
         VALUES (?, ?, ?)"
    );

    $insert->execute([
        $subcategory,
        (int)$parentId,
        $sortOrder
    ]);

} catch (Throwable $e) {
    error_log("[SoundTube Add Subcategory] " . $e->getMessage());

    header("Location: settings.php?status=error");
    exit;
}

header("Location: settings.php?status=subcategory_added");
exit;
