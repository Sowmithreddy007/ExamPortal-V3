<?php
require_once __DIR__ . '/../db.php';

function extractMetaImageUrl($html, $baseUrl)
{
    $patterns = [
        '/<meta[^>]+property=[\"\']og:image[\"\'][^>]+content=[\"\']([^\"\']+)[\"\']/i',
        '/<meta[^>]+content=[\"\']([^\"\']+)[\"\'][^>]+property=[\"\']og:image[\"\']/i',
        '/<meta[^>]+name=[\"\']twitter:image(?::src)?[\"\'][^>]+content=[\"\']([^\"\']+)[\"\']/i',
        '/<meta[^>]+content=[\"\']([^\"\']+)[\"\'][^>]+name=[\"\']twitter:image(?::src)?[\"\']/i'
    ];

    $candidate = null;
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $html, $m)) {
            $candidate = trim((string) ($m[1] ?? ''));
            if ($candidate !== '') {
                break;
            }
        }
    }

    if ($candidate === null || $candidate === '') {
        return null;
    }
    if (preg_match('/^https?:\/\//i', $candidate)) {
        return $candidate;
    }

    $parsed = parse_url($baseUrl);
    if (!$parsed || empty($parsed['scheme']) || empty($parsed['host'])) {
        return null;
    }
    $scheme = $parsed['scheme'];
    $host = $parsed['host'];

    if (strpos($candidate, '//') === 0) {
        return $scheme . ':' . $candidate;
    }
    if (strpos($candidate, '/') === 0) {
        return $scheme . '://' . $host . $candidate;
    }
    $basePath = isset($parsed['path']) ? dirname($parsed['path']) : '';
    if ($basePath === DIRECTORY_SEPARATOR || $basePath === '\\') {
        $basePath = '';
    }
    return $scheme . '://' . $host . rtrim($basePath, '/') . '/' . ltrim($candidate, '/');
}

function downloadImage($url, $uploadDir, $depth = 0)
{
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 20,
            'follow_location' => 1,
            'max_redirects' => 5,
            'header' => "User-Agent: Mozilla/5.0\r\nAccept: image/*,*/*;q=0.8\r\n"
        ],
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false
        ]
    ]);

    $raw = @file_get_contents($url, false, $ctx);
    $headers = $http_response_header ?? [];
    if ($raw === false || $raw === '') {
        return null;
    }

    $contentType = '';
    foreach ($headers as $line) {
        if (stripos($line, 'Content-Type:') === 0) {
            $contentType = trim(substr($line, strlen('Content-Type:')));
            break;
        }
    }

    $meta = @getimagesizefromstring($raw);
    $isImageFromHeader = stripos($contentType, 'image/') === 0;
    $isImageFromBody = $meta !== false;

    if (!$isImageFromHeader && !$isImageFromBody) {
        if ($depth < 1) {
            $metaUrl = extractMetaImageUrl($raw, $url);
            if ($metaUrl) {
                return downloadImage($metaUrl, $uploadDir, $depth + 1);
            }
        }
        return null;
    }

    $ext = 'jpg';
    if ($isImageFromBody && isset($meta[2])) {
        $derived = image_type_to_extension($meta[2], false);
        if (!empty($derived)) {
            $ext = $derived;
        }
    } elseif (preg_match('/^image\/([a-z0-9.+-]+)/i', $contentType, $m)) {
        $mimeExt = strtolower($m[1]);
        if ($mimeExt === 'jpeg') {
            $mimeExt = 'jpg';
        } elseif ($mimeExt === 'svg+xml') {
            $mimeExt = 'svg';
        }
        $ext = preg_replace('/[^a-z0-9]/', '', $mimeExt) ?: 'jpg';
    }

    $filename = 'repaired_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
    $target = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $filename;
    if (@file_put_contents($target, $raw) === false) {
        return null;
    }
    return 'uploads/question_images/' . $filename;
}

$uploadDir = __DIR__ . '/../uploads/question_images';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$res = $conn->query("SELECT id, image_path FROM ExamPortal_exam_questions WHERE image_path IS NOT NULL AND image_path <> '' AND image_path LIKE 'http%'");
if (!$res) {
    echo "Query failed: " . $conn->error . PHP_EOL;
    exit(1);
}

$updated = 0;
while ($row = $res->fetch_assoc()) {
    $qid = intval($row['id']);
    $url = trim((string) $row['image_path']);
    $newPath = downloadImage($url, $uploadDir);
    if (!$newPath) {
        echo "Skipped Q#{$qid}: unable to resolve image from URL." . PHP_EOL;
        continue;
    }

    $upd = $conn->prepare("UPDATE ExamPortal_exam_questions SET image_path = ? WHERE id = ?");
    $upd->bind_param("si", $newPath, $qid);
    if ($upd->execute()) {
        $updated++;
        echo "Updated Q#{$qid} => {$newPath}" . PHP_EOL;
    }
    $upd->close();
}

echo "Done. Updated rows: {$updated}" . PHP_EOL;

