<?php
declare(strict_types=1);

use KwFaceID\Encoder;
use KwFaceID\Embedder;

require __DIR__ . '/../vendor/autoload.php';

header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'POST only']);
        exit;
    }
    if (!isset($_FILES['image'])) {
        http_response_code(400);
        echo json_encode(['error' => 'image required']);
        exit;
    }
    $dim  = isset($_POST['dim']) ? max(16, min(2048, (int)$_POST['dim'])) : 256;
    $seed = isset($_POST['seed']) ? (int)$_POST['seed'] : 12345;

    $tmp  = $_FILES['image']['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        http_response_code(400);
        echo json_encode(['error' => 'invalid upload']);
        exit;
    }

    $uploadDir = __DIR__ . '/uploads';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
    $dest = $uploadDir . '/' . uniqid('img_', true) . '.jpg';
    move_uploaded_file($tmp, $dest);

    $enc = new Encoder();
    $vec3776 = $enc->encodeFromFile($dest);

    $emb = new Embedder($dim, $seed);
    $vecK = $emb->project($vec3776);

    echo json_encode(['ok' => true, 'dim' => $dim, 'vector' => $vecK]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
