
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

if ($category === "" || $subcategory === "") {
    header("Location: settings.php");
    exit;
}

try {
    $stmt = $pdo->prepare(
        "DELETE child
         FROM categories AS child
         INNER JOIN categories AS parent
            ON parent.id = child.parent_id
         WHERE parent.name = ?
           AND parent.parent_id IS NULL
           AND child.name = ?
         LIMIT 1"
    );

    $stmt->execute([
        $category,
        $subcategory
    ]);

} catch (Throwable $e) {
    error_log("[SoundTube Delete Subcategory] " . $e->getMessage());

    header("Location: settings.php?status=error");
    exit;
}

header("Location: settings.php?status=subcategory_deleted");
exit;
