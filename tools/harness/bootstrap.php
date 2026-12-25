<?php
/**
 * Test bootstrap: Composer's autoloader for the harness and PHPUnit, the fake
 * framework, the game's global constants, and the database connection. Each
 * Harness registers its game's own autoloader.
 */
declare(strict_types=1);

use BgaTools\Harness\Db;

$root = dirname(__DIR__, 2);

require $root . '/vendor/autoload.php';
require __DIR__ . '/framework.php';
require_once $root . '/modules/php/constants.inc.php';

Db::connect(
    getenv('HARNESS_DB_HOST') ?: '127.0.0.1',
    (int) (getenv('HARNESS_DB_PORT') ?: 3307),
    getenv('HARNESS_DB_USER') ?: 'root',
    getenv('HARNESS_DB_PASSWORD') ?: 'root',
);
