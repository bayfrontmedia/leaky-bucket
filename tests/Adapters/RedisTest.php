<?php

namespace Bayfront\LeakyBucket\Tests\Adapters;

use Bayfront\LeakyBucket\Adapters\Redis;
use PHPUnit\Framework\TestCase;

/**
 * The Redis server is mocked. Skipped when the Redis PHP extension is not installed.
 */
class RedisTest extends TestCase
{

    protected function setUp(): void
    {

        if (!extension_loaded('redis')) {
            $this->markTestSkipped('The Redis PHP extension is not installed.');
        }

    }

    public function testSaveWithTtl(): void
    {

        $redis = $this->createMock(\Redis::class);
        $redis->expects($this->once())->method('setex')->with('prefix:id', 60, 'contents');
        $redis->expects($this->never())->method('set');

        (new Redis($redis, 'prefix:', 60))->save('id', 'contents');

    }

    public function testSaveWithoutTtl(): void
    {

        $redis = $this->createMock(\Redis::class);
        $redis->expects($this->never())->method('setex');
        $redis->expects($this->once())->method('set')->with('prefix:id', 'contents');

        (new Redis($redis, 'prefix:', 0))->save('id', 'contents');

    }

    public function testRead(): void
    {

        $redis = $this->createMock(\Redis::class);
        $redis->method('get')->willReturnOnConsecutiveCalls('contents', false);

        $adapter = new Redis($redis);

        $this->assertSame('contents', $adapter->read('id'));
        $this->assertSame('', $adapter->read('id'));

    }

    public function testExistsAndDelete(): void
    {

        $redis = $this->createMock(\Redis::class);
        $redis->method('exists')->willReturn(1);
        $redis->expects($this->once())->method('unlink')->with('prefix:id');

        $adapter = new Redis($redis, 'prefix:');

        $this->assertTrue($adapter->exists('id'));

        $adapter->delete('id');

    }

}
