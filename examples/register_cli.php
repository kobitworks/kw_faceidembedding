<?php
declare(strict_types=1);

use KwFaceID\Encoder;
use KwFaceID\Store;

require __DIR__ . '/../vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php register_cli.php <name> <image_path>\n");
    exit(1);
}
[$script, $name, $path] = $argv;

$encoder = new Encoder();
$vec = $encoder->encodeFromFile($path);

$store = new Store(__DIR__ . '/../faceid.sqlite');
$pid = $store->addPerson($name);
$sid = $store->addSample($pid, $vec);

echo "Registered person_id={$pid} sample_id={$sid}\n";
