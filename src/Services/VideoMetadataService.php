<?php

declare(strict_types=1);

namespace App\Services;

final class VideoMetadataService
{
    public function __construct(private readonly FFmpegService $ffmpeg)
    {
    }

    public function inspect(string $path): array
    {
        $ffprobe = $this->ffmpeg->ffprobePath();
        if ($ffprobe === null) {
            return [];
        }

        $command = [
            $ffprobe,
            '-v',
            'error',
            '-show_entries',
            'format=duration:stream=codec_type,width,height,codec_name,avg_frame_rate,r_frame_rate',
            '-of',
            'json',
            $path,
        ];

        $result = $this->runProbe($command);
        if ($result['code'] !== 0) {
            return [];
        }

        $data = json_decode($result['output'], true);
        if (!is_array($data)) {
            return [];
        }

        $stream = $this->firstVideoStream($data['streams'] ?? []);
        return [
            'duration' => isset($data['format']['duration']) ? round((float) $data['format']['duration'], 2) : null,
            'width' => $stream['width'] ?? null,
            'height' => $stream['height'] ?? null,
            'codec' => $stream['codec_name'] ?? null,
            'fps' => $this->frameRate($stream['avg_frame_rate'] ?? $stream['r_frame_rate'] ?? null),
        ];
    }

    private function runProbe(array $command): array
    {
        $process = proc_open($command, [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);

        if (!is_resource($process)) {
            return ['code' => 1, 'output' => ''];
        }

        $stdout = stream_get_contents($pipes[1]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [
            'code' => proc_close($process),
            'output' => $stdout,
        ];
    }

    private function firstVideoStream(array $streams): array
    {
        // FFprobe can return audio streams too. The first video stream is the one
        // with the dimensions, codec, and FPS the preview cares about.
        foreach ($streams as $stream) {
            if (($stream['codec_type'] ?? '') === 'video') {
                return $stream;
            }
        }

        return $streams[0] ?? [];
    }

    private function frameRate(?string $rate): ?float
    {
        if ($rate === null || $rate === '' || $rate === '0/0') {
            return null;
        }

        // FFprobe usually gives FPS as a fraction, for example 30000/1001.
        if (str_contains($rate, '/')) {
            [$numerator, $denominator] = array_map('floatval', explode('/', $rate, 2));
            if ($denominator <= 0.0) {
                return null;
            }

            return round($numerator / $denominator, 3);
        }

        $fps = (float) $rate;
        return $fps > 0.0 ? round($fps, 3) : null;
    }
}
