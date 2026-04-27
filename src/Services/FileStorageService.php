<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

final class FileStorageService
{
    private const VIDEO_EXTENSIONS = ['mp4', 'mov', 'webm', 'mkv'];
    private const VIDEO_MIME_TYPES = [
        'video/mp4',
        'video/quicktime',
        'video/webm',
        'video/x-matroska',
        'application/octet-stream',
    ];

    public function __construct(private readonly string $root)
    {
        foreach (['uploads', 'frames', 'zips', 'jobs', 'config'] as $directory) {
            $this->ensureDirectory($this->root . '/' . $directory);
        }
    }

    public function root(): string
    {
        return realpath($this->root) ?: $this->root;
    }

    public function configPath(): string
    {
        return $this->root . '/config/ffmpeg.json';
    }

    public function storeUpload(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException($this->uploadErrorMessage((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE), $file));
        }

        $originalName = $file['name'] ?? 'video';
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, self::VIDEO_EXTENSIONS, true)) {
            throw new InvalidArgumentException('Unsupported video type. Use MP4, MOV, WEBM, or MKV.');
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mimeType, self::VIDEO_MIME_TYPES, true)) {
            throw new InvalidArgumentException('The uploaded file does not look like a supported video.');
        }

        $id = $this->newId('upload');
        $filename = $id . '.' . $extension;
        $target = $this->root . '/uploads/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $target)) {
            throw new RuntimeException('Could not save the uploaded video.');
        }

        return [
            'id' => $id,
            'path' => $target,
            'name' => $this->sanitizeFilename($originalName),
            'extension' => $extension,
            'size' => (int) ($file['size'] ?? 0),
        ];
    }

    public function uploadPath(string $uploadId, string $extension): string
    {
        return $this->assertInsideRoot($this->root . '/uploads/' . $this->sanitizeToken($uploadId) . '.' . $extension);
    }

    public function createFrameDirectory(string $jobId, string $folderName = ''): string
    {
        $folder = $folderName !== '' ? $this->sanitizeToken($folderName) : $jobId;
        $directory = $this->root . '/frames/' . $folder;
        $this->ensureDirectory($directory);

        // If the user reuses an output folder, make sure the gallery does not
        // show old frames mixed with the new extraction.
        foreach (glob($directory . '/frame_*.png') ?: [] as $oldFrame) {
            if (is_file($oldFrame)) {
                unlink($oldFrame);
            }
        }

        return $this->assertInsideRoot($directory);
    }

    public function framePublicPath(string $folder, string $filename, string $version = ''): string
    {
        $path = '/download/frame/' . rawurlencode($folder) . '/' . rawurlencode($filename);
        return $version !== '' ? $path . '?v=' . rawurlencode($version) : $path;
    }

    public function zipPath(string $jobId): string
    {
        return $this->assertInsideRoot($this->root . '/zips/' . $this->sanitizeToken($jobId) . '.zip');
    }

    public function jobPath(string $jobId): string
    {
        return $this->assertInsideRoot($this->root . '/jobs/' . $this->sanitizeToken($jobId) . '.json');
    }

    public function readJson(string $path): array
    {
        if (!is_file($path)) {
            throw new InvalidArgumentException('The requested job does not exist.');
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            throw new RuntimeException('Stored job data is unreadable.');
        }

        return $data;
    }

    public function writeJson(string $path, array $data): void
    {
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function sanitizeFilename(string $filename): string
    {
        $filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'video';
        return trim($filename, '.-') ?: 'video';
    }

    public function sanitizeToken(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9_-]+/', '-', $value) ?: '';
        $value = trim($value, '-_');
        if ($value === '') {
            throw new InvalidArgumentException('Invalid file or folder identifier.');
        }

        return $value;
    }

    public function newId(string $prefix): string
    {
        return $prefix . '_' . bin2hex(random_bytes(8));
    }

    public function assertInsideRoot(string $path): string
    {
        $root = realpath($this->root);
        $resolvedParent = realpath(dirname($path));

        // Most paths are built by us, but this guard keeps folder/file IDs from
        // ever walking out of storage.
        if ($root === false || $resolvedParent === false || !str_starts_with($resolvedParent, $root)) {
            throw new RuntimeException('Refusing to access a path outside controlled storage.');
        }

        return $path;
    }

    private function ensureDirectory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0775, true) && !is_dir($path)) {
            throw new RuntimeException("Could not create storage directory: {$path}");
        }
    }

    private function uploadErrorMessage(int $error, array $file): string
    {
        $limits = sprintf(
            ' Active PHP limits: upload_max_filesize=%s, post_max_size=%s.',
            ini_get('upload_max_filesize') ?: 'unknown',
            ini_get('post_max_size') ?: 'unknown'
        );
        $name = isset($file['name']) ? ' File: ' . $this->sanitizeFilename((string) $file['name']) . '.' : '';

        return match ($error) {
            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE => 'The video is larger than PHP allows.' . $name . $limits . ' Restart the server with higher limits, for example: php -d upload_max_filesize=4096M -d post_max_size=4096M -d max_execution_time=300 -d max_input_time=300 -S localhost:8080 -t public',
            UPLOAD_ERR_PARTIAL => 'The upload was interrupted before the full video arrived. Try again.' . $name . $limits,
            UPLOAD_ERR_NO_FILE => 'Choose a video file first.',
            UPLOAD_ERR_NO_TMP_DIR => 'PHP cannot find a temporary upload directory.',
            UPLOAD_ERR_CANT_WRITE => 'PHP could not write the uploaded file to disk.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the upload.',
            default => 'Upload failed. Choose a valid video file and try again.',
        };
    }
}
