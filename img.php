<?php
declare(strict_types=1);

/**
 * Imagini redimensionate pentru pozele din containerul Azure „poze”.
 *
 *   /img.php?w=480&src=2025/07/DSC07514-scaled.jpg
 *
 * Prima cerere descarcă originalul, îl micșorează la lățimea cerută, îl salvează ca WebP
 * (sau JPEG, dacă serverul nu are WebP) în cache/img/ și îl servește cu cache de 1 an.
 * Cererile următoare servesc direct fișierul din cache.
 * Dacă ceva nu merge (GD lipsă, timeout, memorie), redirecționează la poza originală — pagina nu se strică.
 */

const IMG_SOURCE_BASE = 'https://alinabradupozestorage.blob.core.windows.net/poze/';
const IMG_ALLOWED_WIDTHS = [240, 360, 480, 640, 720, 960, 1280, 1600];
const IMG_MAX_SOURCE_BYTES = 30 * 1024 * 1024;
const IMG_CACHE_DIR = __DIR__ . '/cache/img';

$src = (string) ($_GET['src'] ?? '');
$width = (int) ($_GET['w'] ?? 0);

// Validare strictă: doar căi din containerul nostru, doar imagini, doar lățimi permise (fără SSRF / umplere disc).
if (
    $src === ''
    || strlen($src) > 600
    || str_contains($src, '..')
    || str_contains($src, '\\')
    || preg_match('/[?#\x00-\x1F]/', $src)
    || !preg_match('/\.(jpe?g|png|webp)$/i', $src)
    || !in_array($width, IMG_ALLOWED_WIDTHS, true)
) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bad image request';
    exit;
}

$sourceUrl = IMG_SOURCE_BASE . ltrim($src, '/');

function imgFallback(string $sourceUrl): void
{
    header('Cache-Control: public, max-age=3600');
    header('Location: ' . $sourceUrl, true, 302);
    exit;
}

function imgBytesFromIni(string $value): int
{
    $value = trim($value);
    if ($value === '' || $value === '-1') {
        return 0;
    }
    $number = (int) $value;
    return match (strtolower(substr($value, -1))) {
        'g' => $number * 1024 * 1024 * 1024,
        'm' => $number * 1024 * 1024,
        'k' => $number * 1024,
        default => $number,
    };
}

$canWebp = function_exists('imagewebp');
$ext = $canWebp ? 'webp' : 'jpg';
$mime = $canWebp ? 'image/webp' : 'image/jpeg';
$cacheFile = IMG_CACHE_DIR . '/' . sha1($src . '|' . $width) . '.' . $ext;

function imgServe(string $file, string $mime): void
{
    $mtime = (int) filemtime($file);
    $etag = '"' . dechex($mtime) . '-' . dechex((int) filesize($file)) . '"';
    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=31536000, immutable');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    header('X-Content-Type-Options: nosniff');
    if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        exit;
    }
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
}

if (is_file($cacheFile)) {
    imgServe($cacheFile, $mime);
}

if (!function_exists('imagecreatefromstring') || !function_exists('curl_init')) {
    imgFallback($sourceUrl);
}

@ini_set('memory_limit', '512M');
@set_time_limit(60);

$ch = curl_init($sourceUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_MAXFILESIZE => IMG_MAX_SOURCE_BYTES,
    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
]);
$data = curl_exec($ch);
$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);

if (!is_string($data) || $data === '' || $status !== 200 || strlen($data) > IMG_MAX_SOURCE_BYTES) {
    if ($status === 404) {
        http_response_code(404);
        exit;
    }
    imgFallback($sourceUrl);
}

$info = @getimagesizefromstring($data);
if ($info === false || $info[0] < 1 || $info[1] < 1 || ($info[0] * $info[1]) > 60_000_000) {
    imgFallback($sourceUrl);
}

// Verificăm memoria înainte de decodare: un JPEG mare (ex. 6000×4000) are nevoie de ~5 octeți/pixel.
// Dacă hostingul nu permite atât, servim originalul în loc să dăm eroare 500.
$memoryLimit = imgBytesFromIni((string) ini_get('memory_limit'));
$memoryNeeded = (int) ($info[0] * $info[1] * 5 + $width * $width * 2 * 5) + memory_get_usage() + strlen($data) + 16 * 1024 * 1024;
if ($memoryLimit > 0 && $memoryNeeded > $memoryLimit) {
    imgFallback($sourceUrl);
}

$image = @imagecreatefromstring($data);
unset($data);
if ($image === false) {
    imgFallback($sourceUrl);
}

$srcW = imagesx($image);
$srcH = imagesy($image);
$targetW = min($width, $srcW);
$targetH = (int) max(1, round($srcH * $targetW / $srcW));

if ($targetW !== $srcW) {
    $resized = imagescale($image, $targetW, $targetH, IMG_BICUBIC);
    imagedestroy($image);
    if ($resized === false) {
        imgFallback($sourceUrl);
    }
    $image = $resized;
}

if (!is_dir(IMG_CACHE_DIR) && !@mkdir(IMG_CACHE_DIR, 0755, true) && !is_dir(IMG_CACHE_DIR)) {
    imgFallback($sourceUrl);
}

$tmpFile = $cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
if ($canWebp) {
    imagepalettetotruecolor($image);
    imagealphablending($image, true);
    imagesavealpha($image, true);
    $ok = imagewebp($image, $tmpFile, 80);
} else {
    $ok = imagejpeg($image, $tmpFile, 82);
}
imagedestroy($image);

if (!$ok || !is_file($tmpFile) || filesize($tmpFile) === 0 || !@rename($tmpFile, $cacheFile)) {
    @unlink($tmpFile);
    imgFallback($sourceUrl);
}

imgServe($cacheFile, $mime);
