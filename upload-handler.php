<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';

if (!$isLoggedIn || !is_array($currentUser) || empty($currentUser['id'])) {
    header('Location: login.php');
    exit;
}

$theme = $_COOKIE['theme'] ?? 'dark';
$allowedThemes = ['dark', 'red', 'blue', 'purple', 'light'];
if (!in_array($theme, $allowedThemes, true)) $theme = 'dark';

function renderVideoUploadResult($title, $message, $theme, $type = 'info') {
    $title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    $theme = htmlspecialchars($theme, ENT_QUOTES, 'UTF-8');
    $icon = $type === 'success' ? '✓' : ($type === 'error' ? '!' : '🎬');
    echo '<!DOCTYPE html><html lang="en" dir="ltr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>'.$title.'</title><link rel="stylesheet" href="style.css?v=3"><style>
    .result-page{width:100%;max-width:560px;margin:35px auto;padding:0 14px}.result-card{padding:30px 24px;text-align:center;background:var(--card);border:1px solid var(--border);border-radius:23px}.result-icon{width:75px;height:75px;margin:0 auto 20px;display:flex;align-items:center;justify-content:center;border-radius:23px;background:var(--card2);font-size:35px}.result-card h2{color:var(--text);font-size:23px;margin:0 0 12px}.result-card p{color:var(--muted);line-height:1.9;font-size:14px;overflow-wrap:anywhere}.result-actions{display:flex;flex-direction:column;gap:12px;margin-top:25px}.result-link{display:flex;align-items:center;justify-content:center;min-height:52px;border-radius:14px;background:var(--accent);color:white;text-decoration:none;font-weight:bold}.result-link.secondary{background:var(--card2);color:var(--text);border:1px solid var(--border)}.result-card.success .result-icon{color:#22c55e}.result-card.error .result-icon{color:#ef4444}
    </style></head><body class="'.$theme.'"><div class="container"><main class="result-page"><section class="result-card '.$type.'"><div class="result-icon">'.$icon.'</div><h2>'.$title.'</h2><p>'.$message.'</p><div class="result-actions"><a class="result-link" href="panel.php">Back to Panel</a><a class="result-link secondary" href="index.php">Back to Library</a></div></section></main></div></body></html>';
    exit;
}

function videoShellArgument($value) {
    return DIRECTORY_SEPARATOR === '\\' ? '"' . str_replace('"', '""', $value) . '"' : escapeshellarg($value);
}
function findMediaTool($tool) {
    $path = 'E:\\Misc\\ffmpeg\\ffmpeg-8.1.2-essentials_build\\bin\\' . $tool . '.exe';
    return is_file($path) ? $path : $tool;
}
function generateVideoThumbnail($videoPath, $thumbPath) {
    if (!function_exists('shell_exec') || !is_file($videoPath)) return false;
    $ffmpeg = findMediaTool('ffmpeg');
    $cmd = is_file($ffmpeg) ? videoShellArgument($ffmpeg) : 'ffmpeg';
    $input = videoShellArgument($videoPath);
    $output = videoShellArgument($thumbPath);
    foreach ([true, false] as $seek) {
        if (is_file($thumbPath)) @unlink($thumbPath);
        $seekArg = $seek ? ' -ss 1' : '';
        $result = @shell_exec($cmd . ' -hide_banner -loglevel error -y' . $seekArg . ' -i ' . $input . ' -map 0:v:0 -frames:v 1 -q:v 3 ' . $output . ' 2>&1');
        clearstatcache(true, $thumbPath);
        if (is_file($thumbPath) && filesize($thumbPath) > 0) return true;
    }
    error_log('[Soundtube thumbnail] ' . (string)($result ?? 'FFmpeg failed'));
    if (is_file($thumbPath)) @unlink($thumbPath);
    return false;
}
function getVideoDuration($videoPath) {
    if (!function_exists('shell_exec')) return 0;
    $ffprobe = findMediaTool('ffprobe');
    $cmd = is_file($ffprobe) ? videoShellArgument($ffprobe) : 'ffprobe';
    $output = @shell_exec($cmd . ' -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 ' . videoShellArgument($videoPath) . ' 2>&1');
    $duration = (float)trim((string)$output);
    return is_finite($duration) && $duration > 0 ? (int)round($duration) : 0;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') renderVideoUploadResult('Invalid Request', 'Please submit the upload form first.', $theme, 'error');
if (!isset($_FILES['video']['error'])) renderVideoUploadResult('No Video Selected', 'Please select a video file and try again.', $theme, 'error');

$uploadError = (int)$_FILES['video']['error'];
if ($uploadError !== UPLOAD_ERR_OK) {
    $errors = [UPLOAD_ERR_INI_SIZE=>'The video is larger than the server upload limit.',UPLOAD_ERR_FORM_SIZE=>'The selected video is too large.',UPLOAD_ERR_PARTIAL=>'The video upload was interrupted.',UPLOAD_ERR_NO_FILE=>'Please select a video file.',UPLOAD_ERR_NO_TMP_DIR=>'The server temporary upload directory is missing.',UPLOAD_ERR_CANT_WRITE=>'The server could not write the uploaded file.',UPLOAD_ERR_EXTENSION=>'A server extension stopped the upload.'];
    renderVideoUploadResult('Upload Error', $errors[$uploadError] ?? 'An unknown upload error occurred.', $theme, 'error');
}

$originalName = basename(str_replace('\\', '/', (string)$_FILES['video']['name']));
$extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
$allowedExtensions = ['mp4','m4v','mov','webm','mkv','avi','wmv','flv','mpeg','mpg','3gp','ogv'];
if (!in_array($extension, $allowedExtensions, true)) renderVideoUploadResult('Unsupported File', 'Please select a supported video format.', $theme, 'error');
if (!is_uploaded_file($_FILES['video']['tmp_name'])) renderVideoUploadResult('Invalid Upload', 'The uploaded file could not be verified.', $theme, 'error');

$videoFolder = __DIR__ . DIRECTORY_SEPARATOR . 'videos';
$thumbFolder = __DIR__ . DIRECTORY_SEPARATOR . 'thumbnails';
foreach ([$videoFolder, $thumbFolder] as $folder) {
    if (!is_dir($folder) && !@mkdir($folder, 0775, true)) renderVideoUploadResult('Storage Error', 'A media storage folder could not be created.', $theme, 'error');
    if (!is_writable($folder)) renderVideoUploadResult('Permission Error', 'The server cannot write to the media storage folders.', $theme, 'error');
}

$newName = 'video_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(8)), 0, 14) . '.' . $extension;
$videoID = 'vid_' . bin2hex(random_bytes(10));
$thumbName = pathinfo($newName, PATHINFO_FILENAME) . '.jpg';
$videoPath = $videoFolder . DIRECTORY_SEPARATOR . $newName;
$thumbPath = $thumbFolder . DIRECTORY_SEPARATOR . $thumbName;
if (!move_uploaded_file($_FILES['video']['tmp_name'], $videoPath)) renderVideoUploadResult('Upload Failed', 'The server could not save your video file.', $theme, 'error');

$thumbnailCreated = generateVideoThumbnail($videoPath, $thumbPath);
if (!$thumbnailCreated) $thumbName = '';
$duration = getVideoDuration($videoPath);
$caption = trim((string)($_POST['caption'] ?? ''));
$category = trim((string)($_POST['category'] ?? '')) ?: 'Uncategorized';
$subcategory = trim((string)($_POST['subcategory'] ?? '')) ?: 'General';
$caption = mb_substr($caption, 0, 500, 'UTF-8');
$category = mb_substr($category, 0, 120, 'UTF-8');
$subcategory = mb_substr($subcategory, 0, 120, 'UTF-8');
$uploaderId = (int)$currentUser['id'];
$uploaderUsername = trim((string)($currentUser['username'] ?? ''));

try {
    $stmt = $pdo->prepare('INSERT INTO pending_videos (id,file,original_name,caption,thumbnail,category_name,subcategory_name,duration,uploader_id,uploader_username,date_label) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$videoID,$newName,$originalName,$caption,$thumbName,$category,$subcategory,$duration,$uploaderId,$uploaderUsername,date('d M Y')]);
} catch (Throwable $e) {
    error_log('[Soundtube video upload DB] ' . $e->getMessage());
    @unlink($videoPath);
    if (is_file($thumbPath)) @unlink($thumbPath);
    renderVideoUploadResult('Database Error', 'The video could not be registered in the pending uploads list. No pending record was created. Please check the database and try again.', $theme, 'error');
}

$message = 'Your video has been uploaded successfully and is waiting for admin approval.';
if (!$thumbnailCreated) $message .= ' Its thumbnail could not be generated; please check the FFmpeg installation.';
renderVideoUploadResult('Upload Pending', $message, $theme, 'success');
