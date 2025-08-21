<?php
declare(strict_types=1);

use KwFaceID\Encoder;
use KwFaceID\Store;

require __DIR__ . '/../vendor/autoload.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php recognize_cli.php <image_path> [threshold]\n");
    exit(1);
}
$path = $argv[1];
$threshold = isset($argv[2]) ? (float)$argv[2] : 0.45;

$encoder = new Encoder();
$vec = $encoder->encodeFromFile($path);

$store = new Store(__DIR__ . '/../faceid.sqlite');
$res = $store->recognize($vec, $threshold);

if ($res['is_match']) {
    echo "MATCH person_id={$res['person_id']} name={$res['name']} dist={$res['distance']}\n";
} else {
    echo "NO MATCH (best dist={$res['distance']})\n";
}
