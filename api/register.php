<?php
declare(strict_types=1);

use KwFaceID\Encoder;
use KwFaceID\Store;

require __DIR__ . '/../vendor/autoload.php';

header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'POST only']);
        exit;
    }
    if (!isset($_POST['name']) || !isset($_FILES['image'])) {
        http_response_code(400);
        echo json_encode(['error' => 'name and image required']);
        exit;
    }
    $name = trim((string)$_POST['name']);
    $tmp  = $_FILES['image']['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        http_response_code(400);
        echo json_encode(['error' => 'invalid upload']);
        exit;
    }
    // Save tmp file
    $uploadDir = __DIR__ . '/uploads';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
    $dest = $uploadDir . '/' . uniqid('img_', true) . '.jpg';
    move_uploaded_file($tmp, $dest);

    $encoder = new Encoder();
    $vec = $encoder->encodeFromFile($dest);
    $store = new Store(__DIR__ . '/../faceid.sqlite');

    // Create or reuse person by name (simple demo logic)
    $pdo = $store->getPDO();
    $stmt = $pdo->prepare("SELECT id FROM persons WHERE name = ? LIMIT 1");
    $stmt->execute([$name]);
    $pid = $stmt->fetchColumn();
    if (!$pid) {
        $pid = $store->addPerson($name);
    }
    $sid = $store->addSample((int)$pid, $vec);

    echo json_encode(['ok' => true, 'person_id' => (int)$pid, 'sample_id' => (int)$sid]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
