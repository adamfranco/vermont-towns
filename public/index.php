<?php

declare(strict_types=1);

use VermontTowns\AppFactory;
use VermontTowns\Database;
use VermontTowns\Middleware\NativeSession;

// PHP's development server asks this script for every URL. Let it serve the
// files in this directory, as Apache does in production.
if (PHP_SAPI === 'cli-server') {
    $file = realpath(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    if ($file !== false && is_file($file) && str_starts_with($file, __DIR__ . '/')) {
        return false;
    }
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$app = AppFactory::create(Database::open($root . '/var/visits.sqlite'));
$app->add(new NativeSession($root . '/var/sessions'));
$app->run();
