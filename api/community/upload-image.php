<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../src/PlayerAuth.php';
require_once __DIR__ . '/../../src/AdminAuth.php';

PlayerAuth::bootSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

$player = PlayerAuth::currentPlayer();
$isAdmin = AdminAuth::isAuthenticated();
if (!$player && !$isAdmin) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => '请先登录官网账号后再上传图片。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? null);
if (!PlayerAuth::verifyCsrf(is_string($csrf) ? $csrf : null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'CSRF 校验失败，请刷新页面重试。'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_FILES['image']) || !is_array($_FILES['image'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '未接收到上传的图片文件。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$file = $_FILES['image'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '图片上传中断或超出服务器限制。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$maxBytes = 8 * 1024 * 1024; // 8 MB
if ((int) ($file['size'] ?? 0) > $maxBytes) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '单张图片大小不能超过 8 MB。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = @file_get_contents((string) $file['tmp_name']);
if ($raw === false || $raw === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '读取上传文件失败。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$info = @getimagesizefromstring($raw);
if ($info === false) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '不支持的图片格式，请上传 PNG / JPG / WebP / GIF。'], JSON_UNESCAPED_UNICODE);
    exit;
}

[$origW, $origH, $type] = $info;
if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '仅允许上传 JPG、PNG、WebP 或 GIF 图片。'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($origW < 1 || $origH < 1 || $origW > 8192 || $origH > 8192) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '图片分辨率超出合理范围。'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 通过 GD 重新解码并重编码为纯净 WebP，彻底剥离 EXIF 隐私与潜在恶意载荷，并自动压缩超宽 4K 游戏截图
$srcImg = @imagecreatefromstring($raw);
if ($srcImg === false) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '图片解码失败，文件可能已损坏。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$maxDim = 1920;
$dstW = $origW;
$dstH = $origH;
if ($origW > $maxDim || $origH > $maxDim) {
    $ratio = min($maxDim / $origW, $maxDim / $origH);
    $dstW = max(1, (int) round($origW * $ratio));
    $dstH = max(1, (int) round($origH * $ratio));
}

$canvas = imagecreatetruecolor($dstW, $dstH);
imagealphablending($canvas, false);
imagesavealpha($canvas, true);
$transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
imagefilledrectangle($canvas, 0, 0, $dstW, $dstH, $transparent);
imagecopyresampled($canvas, $srcImg, 0, 0, 0, 0, $dstW, $dstH, $origW, $origH);
imagedestroy($srcImg);

$subDir = date('Y/m');
$targetDir = __DIR__ . '/../../uploads/community/' . $subDir;
if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
    imagedestroy($canvas);
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => '服务器图片目录创建失败。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$filename = bin2hex(random_bytes(12)) . '.webp';
$fullPath = $targetDir . '/' . $filename;
$ok = function_exists('imagewebp')
    ? @imagewebp($canvas, $fullPath, 86)
    : @imagepng($canvas, $fullPath, 6);
imagedestroy($canvas);

if (!$ok || !is_file($fullPath)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => '保存压缩图片失败。'], JSON_UNESCAPED_UNICODE);
    exit;
}
@chmod($fullPath, 0644);

$publicUrl = '/uploads/community/' . $subDir . '/' . $filename;
echo json_encode([
    'ok'     => true,
    'url'    => $publicUrl,
    'width'  => $dstW,
    'height' => $dstH,
], JSON_UNESCAPED_UNICODE);
