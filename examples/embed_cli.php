<?php
declare(strict_types=1);

use KwFaceID\Encoder;
use KwFaceID\Embedder;

require __DIR__ . '/../vendor/autoload.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php embed_cli.php <image_path> [dim=256] [seed=12345]\n");
    exit(1);
}
$path = $argv[1];
$dim  = isset($argv[2]) ? (int)$argv[2] : 256;
$seed = isset($argv[3]) ? (int)$argv[3] : 12345;

$enc = new Encoder();
$vec3776 = $enc->encodeFromFile($path);

$emb = new Embedder($dim, $seed);
$vecK = $emb->project($vec3776);

echo json_encode(['dim'=>$dim, 'seed'=>$seed, 'vector'=>$vecK], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) . PHP_EOL;
