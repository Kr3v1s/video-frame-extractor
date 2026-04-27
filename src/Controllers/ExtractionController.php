<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Jobs\ExtractionJob;
use App\Services\FFmpegService;
use App\Services\FileStorageService;
use App\Services\VideoMetadataService;
use App\Services\ZipService;
use App\Utils\Validator;
use InvalidArgumentException;
use RuntimeException;

final class ExtractionController
{
    private ExtractionJob $jobs;

    public function __construct(
        private readonly FileStorageService $storage,
        private readonly FFmpegService $ffmpeg,
        private readonly VideoMetadataService $metadata,
        private readonly ZipService $zip
    ) {
        $this->jobs = new ExtractionJob($storage);
    }

    public function create(array $input): array
    {
        $this->ffmpeg->ffmpegPath();

        $mode = $input['mode'] ?? '';
        $uploadId = $this->storage->sanitizeToken((string) ($input['upload_id'] ?? ''));
        $extension = strtolower((string) ($input['extension'] ?? ''));
        if (!in_array($extension, ['mp4', 'mov', 'webm', 'mkv'], true)) {
            throw new InvalidArgumentException('Upload metadata is invalid. Upload the video again.');
        }

        $videoPath = $this->storage->uploadPath($uploadId, $extension);
        if (!is_file($videoPath)) {
            throw new InvalidArgumentException('Uploaded video was not found. Upload it again.');
        }

        $job = $this->jobs->create([
            'mode' => $mode,
            'upload_id' => $uploadId,
            'output_folder' => '',
        ]);

        $folderName = trim((string) ($input['output_folder'] ?? ''));
        $frameDirectory = $this->storage->createFrameDirectory($job['id'], $folderName);
        $folder = basename($frameDirectory);

        $job['output_folder'] = $folder;
        $job['status'] = 'processing';
        $this->jobs->save($job);

        try {
            $command = $this->buildCommand($mode, $input, $videoPath, $frameDirectory);
            $result = $this->ffmpeg->run($command);
            $job['command'] = $result['command'];

            if ($result['code'] !== 0) {
                throw new RuntimeException($result['output'] ?: 'FFmpeg failed while extracting frames.');
            }

            $frames = $this->collectFrames($frameDirectory, $folder, $job['id']);
            if ($frames === []) {
                $details = trim($result['output']);
                throw new RuntimeException('FFmpeg completed but no frames were created.' . ($details !== '' ? ' FFmpeg output: ' . $details : ''));
            }

            $job['status'] = 'completed';
            $job['frames'] = $frames;
            $job['metadata'] = $this->metadata->inspect($videoPath);
        } catch (\Throwable $exception) {
            $job['status'] = 'failed';
            $job['error'] = $exception->getMessage();
        }

        $this->jobs->save($job);
        return ['job' => $this->publicJob($job)];
    }

    public function show(string $jobId): array
    {
        return ['job' => $this->publicJob($this->jobs->find($jobId))];
    }

    public function downloadZip(string $jobId): void
    {
        $job = $this->jobs->find($jobId);
        if (($job['status'] ?? '') !== 'completed') {
            throw new RuntimeException('Frames are not ready yet.');
        }

        $paths = array_map(fn (array $frame): string => $frame['path'], $job['frames'] ?? []);
        $zipPath = $this->zip->create($jobId, $paths);

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $jobId . '_frames.zip"');
        header('Content-Length: ' . filesize($zipPath));
        readfile($zipPath);
    }

    public function downloadFrame(string $folder, string $filename): void
    {
        $folder = $this->storage->sanitizeToken($folder);
        $filename = $this->storage->sanitizeFilename($filename);
        $path = $this->storage->assertInsideRoot($this->storage->root() . '/frames/' . $folder . '/' . $filename);

        if (!is_file($path) || pathinfo($path, PATHINFO_EXTENSION) !== 'png') {
            throw new RuntimeException('Frame not found.');
        }

        $disposition = isset($_GET['download']) ? 'attachment' : 'inline';
        header('Content-Type: image/png');
        header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Content-Length: ' . filesize($path));
        readfile($path);
    }

    private function buildCommand(string $mode, array $input, string $videoPath, string $frameDirectory): array
    {
        return match ($mode) {
            'single' => $this->ffmpeg->commandForSingle(
                $videoPath,
                Validator::timestamp((string) ($input['timestamp'] ?? '')),
                $frameDirectory . '/frame_0001.png'
            ),
            'first' => $this->ffmpeg->commandForFirst($videoPath, $frameDirectory . '/frame_0001.png'),
            'last' => $this->ffmpeg->commandForLast($videoPath, $frameDirectory . '/frame_0001.png'),
            'range' => $this->rangeCommand($input, $videoPath, $frameDirectory),
            default => throw new InvalidArgumentException('Choose a valid extraction mode.'),
        };
    }

    private function rangeCommand(array $input, string $videoPath, string $frameDirectory): array
    {
        $start = Validator::timestamp((string) ($input['start_time'] ?? ''), 'start time');
        $end = Validator::timestamp((string) ($input['end_time'] ?? ''), 'end time');

        if (Validator::timestampToSeconds($end) <= Validator::timestampToSeconds($start)) {
            throw new InvalidArgumentException('End time must be after start time.');
        }

        return $this->ffmpeg->commandForRange($videoPath, $start, $end, $frameDirectory . '/frame_%04d.png');
    }

    private function collectFrames(string $frameDirectory, string $folder, string $jobId): array
    {
        $files = glob($frameDirectory . '/frame_*.png') ?: [];
        sort($files, SORT_NATURAL);

        return array_map(function (string $path) use ($folder, $jobId): array {
            $filename = basename($path);
            return [
                'filename' => $filename,
                'path' => $path,
                'url' => $this->storage->framePublicPath($folder, $filename, $jobId),
                'size' => filesize($path),
            ];
        }, $files);
    }

    private function publicJob(array $job): array
    {
        $job['frames'] = array_map(function (array $frame): array {
            unset($frame['path']);
            return $frame;
        }, $job['frames'] ?? []);

        return $job;
    }
}
