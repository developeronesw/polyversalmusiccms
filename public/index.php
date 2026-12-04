<?php
declare(strict_types=1);
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
define('LARAVEL_START', microtime(true));
$root = dirname(__DIR__);
require_once $root.'/bin/first-visit.php';
if (!is_file($root.'/vendor/autoload.php') || !polyversal_prepare_first_visit($root)) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Polyversal Music Setup</title><body style="background:#100d12;color:#f5e8d9;font:16px system-ui;padding:8vw"><h1>Polyversal Music Setup</h1><p>This installation needs server preparation before the browser wizard is available.</p><p>Use the official release ZIP, protect private directories and make data/ and storage/ writable by the site PHP service account. Follow the installation guide. If this is an installed site, contact your administrator.</p></body></html>';
    exit;
}
if (file_exists($maintenance = $root.'/storage/framework/maintenance.php')) require $maintenance;
require $root.'/vendor/autoload.php';
/** @var Application $app */
$app = require $root.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
