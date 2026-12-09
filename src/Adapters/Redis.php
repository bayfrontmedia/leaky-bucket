<?php /** @noinspection PhpComposerExtensionStubsInspection */

namespace Bayfront\LeakyBucket\Adapters;

use Bayfront\LeakyBucket\AdapterInterface;

class Redis implements AdapterInterface
{

    protected \Redis $redis;
    protected string $prefix;
    protected int $ttl;

    public function __construct(\Redis $redis, string $prefix = '', int $ttl = 3600)
    {
        $this->redis = $redis;
        $this->prefix = $prefix;
        $this->ttl = $ttl;
    }

    /**
     * @inheritDoc
     */
    public function exists(string $id): bool
    {
        return (bool)$this->redis->exists($this->prefix . $id);
    }

    /**
     * @inheritDoc
     */
    public function save(string $id, string $contents): void
    {
        if ($this->ttl > 0) {
            $this->redis->setex($this->prefix . $id, $this->ttl, $contents);
        } else {
            $this->redis->set($this->prefix . $id, $contents); // No expiration
        }
    }

    /**
     * @inheritDoc
     */
    public function read(string $id): string
    {
        $contents = $this->redis->get($this->prefix . $id);

        return is_string($contents) ? $contents : '';
    }

    /**
     * @inheritDoc
     */
    public function delete(string $id): void
    {
        $this->redis->unlink($this->prefix . $id);
    }

}