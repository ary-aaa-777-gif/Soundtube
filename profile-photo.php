
<?php
require_once __DIR__ . '/auth.php';

if (!$isLoggedIn || empty($currentUser['id'])) {
    header('Location: login.php');
    exit;
}

function st_profile_redirect(string $message): void {

    $_SESSION['profile_message'] = $message;

    header('Location: panel.php', true, 303);
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !isset($_POST['update_profile_photo'])
) {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

/* CSRF protection */

$sessionToken = (string)(
    $_SESSION['profile_upload_token'] ?? ''
);

$postedToken = (string)(
    $_POST['profile_upload_token'] ?? ''
);

if (
    $sessionToken === '' ||
    $postedToken === '' ||
    !hash_equals($sessionToken, $postedToken)
) {
    st_profile_redirect(
        'Invalid request. Refresh the page and try again.'
    );
}

/* Check uploaded file */

if (
    !isset($_FILES['profile_picture']) ||
    !is_array($_FILES['profile_picture'])
) {
    st_profile_redirect('Please choose an image first.');
}

$file = $_FILES['profile_picture'];

if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {

    st_profile_redirect(
        ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE
            ? 'Please choose an image first.'
            : 'Image upload failed.'
    );
}

if (
    !isset($file['size']) ||
    (int)$file['size'] < 1 ||
    (int)$file['size'] > 8 * 1024 * 1024
) {
    st_profile_redirect(
        'Image size must be between 1 byte and 8 MB.'
    );
}

$tmp = (string)($file['tmp_name'] ?? '');

if ($tmp === '' || !is_uploaded_file($tmp)) {
    st_profile_redirect('Invalid uploaded file.');
}

/* Validate real image type */

$allowed = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif'
];

$info = @getimagesize($tmp);
$mime = '';

if (class_exists('finfo')) {

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmp);

} elseif (is_array($info) && isset($info['mime'])) {

    $mime = strtolower((string)$info['mime']);
}

if (
    !$info ||
    !isset($info[0], $info[1]) ||
    !isset($allowed[$mime]) ||
    strtolower((string)($info['mime'] ?? '')) !== $mime
) {
    st_profile_redirect(
        'Unsupported or invalid image. Use JPG, PNG, WEBP or GIF.'
    );
}

if (
    $info[0] < 1 ||
    $info[1] < 1 ||
    ($info[0] * $info[1]) > 20000000
) {
    st_profile_redirect('Image dimensions are too large.');
}

/* Create profile directory */

$directory = __DIR__
    . DIRECTORY_SEPARATOR
    . 'uploads'
    . DIRECTORY_SEPARATOR
    . 'profile';

if (
    !is_dir($directory) &&
    !@mkdir($directory, 0755, true) &&
    !is_dir($directory)
) {
    st_profile_redirect(
        'Could not create the profile image folder.'
    );
}

/* Generate a random filename */

$filename = 'avatar_'
    . bin2hex(random_bytes(16))
    . '.'
    . $allowed[$mime];

$destination = $directory
    . DIRECTORY_SEPARATOR
    . $filename;

$relative = 'uploads/profile/' . $filename;

if (!move_uploaded_file($tmp, $destination)) {
    st_profile_redirect('Could not save the image.');
}

/* Update MySQL */

try {

    $update = $pdo->prepare(
        'UPDATE users
         SET profile_image = ?
         WHERE id = ?
         LIMIT 1'
    );

    $update->execute([
        $relative,
        (int)$currentUser['id']
    ]);

    if ($update->rowCount() < 1) {

        $check = $pdo->prepare(
            'SELECT id FROM users WHERE id = ? LIMIT 1'
        );

        $check->execute([
            (int)$currentUser['id']
        ]);

        if (!$check->fetchColumn()) {

            @unlink($destination);

            st_profile_redirect(
                'Could not identify your account in the database.'
            );
        }
    }

    /* Delete previous local avatar only after DB update */

    $old = trim(
        (string)($currentUser['profile_image'] ?? '')
    );

    $_SESSION['profile_message'] =
        'Profile photo updated successfully.';

    if (
        $old !== '' &&
        strpos($old, 'uploads/profile/') === 0 &&
        strpos($old, '..') === false
    ) {

        $oldName = substr(
            $old,
            strlen('uploads/profile/')
        );

        if (
            $oldName !== '' &&
            basename($oldName) === $oldName
        ) {

            $oldPath = $directory
                . DIRECTORY_SEPARATOR
                . $oldName;

            if (
                is_file($oldPath) &&
                $oldPath !== $destination
            ) {
                @unlink($oldPath);
            }
        }
    }

    header('Location: panel.php', true, 303);
    exit;

} catch (Throwable $e) {

    error_log(
        '[SoundTube Profile Photo] ' . $e->getMessage()
    );

    @unlink($destination);

    st_profile_redirect(
        'Could not update your profile photo. Please try again.'
    );
}
?>
