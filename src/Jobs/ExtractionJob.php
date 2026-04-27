<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\FileStorageService;

final class ExtractionJob
{
    public function __construct(private readonly FileStorageService $storage)
    {
    }

    public function create(array $payload): array
    {
        $jobId = $this->storage->newId('job');

        // A JSON job record is enough for this version and keeps the processing
        // flow easy to inspect while building.
        $job = [
            'id' => $jobId,
            'status' => 'pending',
            'frames' => [],
            'command' => '',
            'error' => null,
            'created_at' => date(DATE_ATOM),
            'updated_at' => date(DATE_ATOM),
        ] + $payload;

        $this->save($job);
        return $job;
    }

    public function find(string $jobId): array
    {
        return $this->storage->readJson($this->storage->jobPath($jobId));
    }

    public function save(array $job): void
    {
        $job['updated_at'] = date(DATE_ATOM);
        $this->storage->writeJson($this->storage->jobPath($job['id']), $job);
    }
}
