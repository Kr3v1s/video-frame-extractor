<?php

declare(strict_types=1);

use App\Controllers\ExtractionController;
use App\Controllers\UploadController;
use App\Services\FFmpegService;
use App\Services\FileStorageService;
use App\Services\VideoMetadataService;
use App\Services\ZipService;
use App\Utils\JsonResponse;

spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    // Tiny PSR-4 style loader so this project does not need Composer just to run.
    $path = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

$storage = new FileStorageService(__DIR__ . '/../storage');
$ffmpeg = new FFmpegService($storage);
$metadata = new VideoMetadataService($ffmpeg);
$zip = new ZipService($storage);

$uploadController = new UploadController($storage, $metadata);
$extractionController = new ExtractionController($storage, $ffmpeg, $metadata, $zip);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

try {
    if ($path === '/' && $method === 'GET') {
        require __DIR__ . '/views/app.php';
        exit;
    }

    // The app is small enough that keeping the API routes here is easier to read
    // than introducing a router package.
    if ($path === '/api/config' && $method === 'GET') {
        JsonResponse::ok($ffmpeg->configStatus());
    }

    if ($path === '/api/health' && $method === 'GET') {
        JsonResponse::ok([
            'php_version' => PHP_VERSION,
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'max_execution_time' => ini_get('max_execution_time'),
            'max_input_time' => ini_get('max_input_time'),
            'storage_root' => $storage->root(),
        ]);
    }

    if ($path === '/api/config' && $method === 'POST') {
        JsonResponse::ok($ffmpeg->saveConfig($_POST['ffmpeg_path'] ?? ''));
    }

    if ($path === '/api/upload' && $method === 'POST') {
        JsonResponse::ok($uploadController->store($_FILES['video'] ?? null));
    }

    if ($path === '/api/extractions' && $method === 'POST') {
        JsonResponse::ok($extractionController->create($_POST));
    }

    if (preg_match('#^/api/jobs/([A-Za-z0-9_-]+)$#', $path, $matches) && $method === 'GET') {
        JsonResponse::ok($extractionController->show($matches[1]));
    }

    if (preg_match('#^/api/jobs/([A-Za-z0-9_-]+)/zip$#', $path, $matches) && $method === 'GET') {
        $extractionController->downloadZip($matches[1]);
        exit;
    }

    if (preg_match('#^/download/frame/([A-Za-z0-9_-]+)/([A-Za-z0-9_.-]+)$#', $path, $matches) && $method === 'GET') {
        $extractionController->downloadFrame($matches[1], $matches[2]);
        exit;
    }

    JsonResponse::error('Route not found.', 404);
} catch (Throwable $exception) {
    JsonResponse::error($exception->getMessage(), 400);
}
