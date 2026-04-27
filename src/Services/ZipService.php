<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use ZipArchive;

final class ZipService
{
    public function __construct(private readonly FileStorageService $storage)
    {
    }

    public function create(string $jobId, array $framePaths): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP Zip extension is required to download all frames.');
        }

        $zipPath = $this->storage->zipPath($jobId);
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the ZIP file.');
        }

        foreach ($framePaths as $path) {
            if (is_file($path)) {
                $zip->addFile($path, basename($path));
            }
        }

        $zip->close();
        return $zipPath;
    }
}
