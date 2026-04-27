<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\FileStorageService;
use App\Services\VideoMetadataService;
use InvalidArgumentException;

final class UploadController
{
    public function __construct(
        private readonly FileStorageService $storage,
        private readonly VideoMetadataService $metadata
    ) {
    }

    public function store(?array $file): array
    {
        if ($file === null) {
            $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($contentLength > 0) {
                throw new InvalidArgumentException(sprintf(
                    'The upload did not reach the app. The request may exceed PHP post_max_size. Active PHP limits: upload_max_filesize=%s, post_max_size=%s. Restart with: php -d upload_max_filesize=4096M -d post_max_size=4096M -d max_execution_time=300 -d max_input_time=300 -S localhost:8080 -t public',
                    ini_get('upload_max_filesize') ?: 'unknown',
                    ini_get('post_max_size') ?: 'unknown'
                ));
            }

            throw new InvalidArgumentException('Choose a video file first.');
        }

        $upload = $this->storage->storeUpload($file);
        $upload['metadata'] = $this->metadata->inspect($upload['path']);
        unset($upload['path']);

        return ['upload' => $upload];
    }
}
