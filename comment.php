
<?php

$ref = trim((string)($_GET['id'] ?? ''));

if (
    $ref === '' ||
    strlen($ref) > 255 ||
    strpos($ref, "\0") !== false
) {
    http_response_code(400);
    exit('Invalid video reference.');
}

header(
    'Location: comments.php?id=' . rawurlencode($ref),
    true,
    302
);

exit;

?>
