<?php

namespace Bayfront\LeakyBucket\Tests;

use Bayfront\LeakyBucket\AdapterException;
use Bayfront\LeakyBucket\AdapterInterface;

/**
 * In-memory adapter used for testing.
 */
class MemoryAdapter implements AdapterInterface
{

    /**
     * @var array<string, string>
     */
    public array $buckets = [];

    public function exists(string $id): bool
    {
        return isset($this->buckets[$id]);
    }

    public function save(string $id, string $contents): void
    {
        $this->buckets[$id] = $contents;
    }

    public function read(string $id): string
    {

        if (!isset($this->buckets[$id])) {
            throw new AdapterException('Unable to read (' . $id . ')');
        }

        return $this->buckets[$id];

    }

    public function delete(string $id): void
    {

        if (!isset($this->buckets[$id])) {
            throw new AdapterException('Unable to delete (' . $id . ')');
        }

        unset($this->buckets[$id]);

    }

}
