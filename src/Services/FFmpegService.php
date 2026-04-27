<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

final class FFmpegService
{
    public function __construct(private readonly FileStorageService $storage)
    {
    }

    public function configStatus(): array
    {
        $config = $this->readConfig();
        return [
            'configured' => $config !== null,
            'ffmpeg_path' => $config['ffmpeg_path'] ?? null,
            'ffprobe_path' => $config['ffprobe_path'] ?? null,
        ];
    }

    public function saveConfig(string $path): array
    {
        $ffmpegPath = $this->resolveExecutable($path, 'ffmpeg');
        $ffprobePath = $this->guessSiblingExecutable($ffmpegPath, 'ffprobe');

        $data = [
            'ffmpeg_path' => $ffmpegPath,
            'ffprobe_path' => $ffprobePath,
            'saved_at' => date(DATE_ATOM),
        ];
        $this->storage->writeJson($this->storage->configPath(), $data);

        return ['configured' => true] + $data;
    }

    public function ffmpegPath(): string
    {
        $config = $this->readConfig();
        if ($config === null) {
            throw new RuntimeException('FFmpeg is not configured yet.');
        }

        return $config['ffmpeg_path'];
    }

    public function ffprobePath(): ?string
    {
        $config = $this->readConfig();
        return $config['ffprobe_path'] ?? null;
    }

    public function commandForSingle(string $input, string $timestamp, string $output): array
    {
        return [$this->ffmpegPath(), '-hide_banner', '-y', '-ss', $timestamp, '-i', $input, '-frames:v', '1', '-update', '1', $output];
    }

    public function commandForFirst(string $input, string $output): array
    {
        return [$this->ffmpegPath(), '-hide_banner', '-y', '-i', $input, '-frames:v', '1', '-update', '1', $output];
    }

    public function commandForLast(string $input, string $output): array
    {
        return [$this->ffmpegPath(), '-hide_banner', '-y', '-sseof', '-10', '-i', $input, '-vf', 'reverse', '-frames:v', '1', '-update', '1', $output];
    }

    public function commandForRange(string $input, string $start, string $end, string $outputPattern): array
    {
        return [$this->ffmpegPath(), '-hide_banner', '-y', '-ss', $start, '-to', $end, '-i', $input, '-vsync', '0', $outputPattern];
    }

    public function run(array $command): array
    {
        // Keep this as an argument array. On Windows, shell escaping can break
        // FFmpeg patterns like frame_%04d.png.
        $process = proc_open($command, [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Could not start FFmpeg.');
        }

        $stdout = stream_get_contents($pipes[1]) ?: '';
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        return [
            'code' => $code,
            'output' => trim($stdout . PHP_EOL . $stderr),
            'command' => $this->stringifyCommand($command),
        ];
    }

    public function stringifyCommand(array $parts): string
    {
        // This is only for showing the command to the user, not for running it.
        return implode(' ', array_map(function (string $part): string {
            if ($part === '') {
                return '""';
            }

            if (!preg_match('/[\s"\'%]/', $part)) {
                return $part;
            }

            return '"' . str_replace('"', '\"', $part) . '"';
        }, $parts));
    }

    private function readConfig(): ?array
    {
        $path = $this->storage->configPath();
        if (!is_file($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }

    private function resolveExecutable(string $path, string $binary): string
    {
        $path = trim($path, " \t\n\r\0\x0B\"'");
        if ($path === '') {
            throw new InvalidArgumentException('Enter the path to FFmpeg.');
        }

        if (is_dir($path)) {
            $candidate = rtrim($path, '/\\') . DIRECTORY_SEPARATOR . $binary . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
            if (is_file($candidate)) {
                return realpath($candidate) ?: $candidate;
            }
        }

        if (is_file($path)) {
            return realpath($path) ?: $path;
        }

        if ($path === $binary || $path === $binary . '.exe') {
            return $binary;
        }

        throw new InvalidArgumentException('FFmpeg was not found at that path.');
    }

    private function guessSiblingExecutable(string $ffmpegPath, string $binary): ?string
    {
        if ($ffmpegPath === 'ffmpeg') {
            return 'ffprobe';
        }

        $candidate = dirname($ffmpegPath) . DIRECTORY_SEPARATOR . $binary . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
        return is_file($candidate) ? (realpath($candidate) ?: $candidate) : null;
    }
}
