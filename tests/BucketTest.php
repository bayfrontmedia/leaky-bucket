<?php

namespace Bayfront\LeakyBucket\Tests;

use Bayfront\LeakyBucket\AdapterException;
use Bayfront\LeakyBucket\Bucket;
use Bayfront\LeakyBucket\BucketException;
use PHPUnit\Framework\TestCase;

class BucketTest extends TestCase
{

    private MemoryAdapter $adapter;

    protected function setUp(): void
    {
        $this->adapter = new MemoryAdapter();
    }

    /**
     * Stores bucket contents directly in the adapter.
     *
     * @param string $id
     * @param mixed $drops
     * @param int $time
     * @return void
     */
    private function store(string $id, mixed $drops, int $time): void
    {
        $this->adapter->buckets[$id] = (string)json_encode([
            'drops' => $drops,
            'time' => $time
        ]);
    }

    /**
     * @param string $id
     * @return array<mixed>
     */
    private function stored(string $id): array
    {

        $contents = json_decode($this->adapter->buckets[$id], true);

        $this->assertIsArray($contents);

        return $contents;

    }

    /*
     * ############################################################
     * Construction
     * ############################################################
     */

    public function testDefaults(): void
    {

        $bucket = new Bucket('id', $this->adapter);

        $this->assertFalse($bucket->exists());
        $this->assertSame(10, $bucket->getCapacity());
        $this->assertSame(0.0, $bucket->getCapacityUsed());
        $this->assertSame(10.0, $bucket->getCapacityRemaining());
        $this->assertEqualsWithDelta(10 / 60, $bucket->getLeakPerSecond(), 0.00001);
        $this->assertEqualsWithDelta(6.0, $bucket->getSecondsPerDrop(), 0.00001);
        $this->assertSame(0.0, $bucket->get()['drops']);

    }

    public function testInvalidSettingsThrow(): void
    {
        $this->expectException(BucketException::class);
        new Bucket('id', $this->adapter, ['capacity' => '10']);
    }

    public function testNullSettingThrows(): void
    {
        $this->expectException(BucketException::class);
        new Bucket('id', $this->adapter, ['leak' => null]);
    }

    public function testUnknownSettingsAreIgnored(): void
    {

        $bucket = new Bucket('id', $this->adapter, ['capacity' => 5, 'other' => 'value']);

        $this->assertSame(5, $bucket->getCapacity());

    }

    /**
     * @return array<string, array{0: string}>
     */
    public function invalidContentsProvider(): array
    {
        return [
            'scalar' => ['5'],
            'string' => ['"text"'],
            'not json' => ['not json'],
            'missing drops' => ['{"time":1}'],
            'missing time' => ['{"drops":"1"}'],
            'non-numeric drops' => ['{"drops":"abc","time":1}'],
            'array drops' => ['{"drops":[],"time":1}'],
        ];
    }

    /**
     * @dataProvider invalidContentsProvider
     */
    public function testInvalidContentsThrowBucketException(string $contents): void
    {

        $this->adapter->buckets['id'] = $contents;

        $this->expectException(BucketException::class);

        new Bucket('id', $this->adapter);

    }

    public function testAdapterExceptionOnReadIsThrown(): void
    {

        $adapter = $this->createMock(MemoryAdapter::class);
        $adapter->method('exists')->willReturn(true);
        $adapter->method('read')->willThrowException(new AdapterException('Unable to read'));

        $this->expectException(AdapterException::class);

        new Bucket('id', $adapter);

    }

    /*
     * ############################################################
     * Saving
     * ############################################################
     */

    public function testSaveAndReload(): void
    {

        $bucket = new Bucket('id', $this->adapter);
        $bucket->fill(3)->setData('client.id', 5)->save();

        $this->assertTrue($bucket->exists());

        $reloaded = new Bucket('id', $this->adapter);

        $this->assertSame(3.0, $reloaded->getCapacityUsed());
        $this->assertSame(5, $reloaded->getData('client.id'));
        $this->assertSame($bucket->getLastTime(), $reloaded->getLastTime());

    }

    public function testSaveKeepsDropsAsFloatInMemory(): void
    {

        $bucket = new Bucket('id', $this->adapter);
        $bucket->fill(3)->save();

        $this->assertSame(3.0, $bucket->get()['drops']);
        $this->assertSame(3.0, $bucket->getCapacityUsed());

    }

    public function testSaveStoresDropsAsStringRoundedToFourDecimals(): void
    {

        $this->store('id', '1.123456789', time());

        (new Bucket('id', $this->adapter))->save();

        $this->assertSame('1.1235', $this->stored('id')['drops']);

    }

    public function testSaveSubstitutesInvalidUtf8(): void
    {

        $bucket = new Bucket('id', $this->adapter);
        $bucket->fill()->setData('name', "a\xB1b")->save();

        $this->assertNotSame('', $this->adapter->buckets['id']);

        $reloaded = new Bucket('id', $this->adapter);

        $this->assertSame(1.0, $reloaded->getCapacityUsed());
        $this->assertSame("a\u{FFFD}b", $reloaded->getData('name'));

    }

    public function testSaveUnencodableDataThrowsAdapterException(): void
    {

        $bucket = new Bucket('id', $this->adapter);
        $bucket->setData('value', NAN);

        try {
            $bucket->save();
            $this->fail('AdapterException was not thrown');
        } catch (AdapterException) {
            $this->assertArrayNotHasKey('id', $this->adapter->buckets);
        }

    }

    public function testDelete(): void
    {

        $bucket = new Bucket('id', $this->adapter);
        $bucket->fill(2)->save();
        $bucket->delete();

        $this->assertFalse($bucket->exists());
        $this->assertSame(0.0, $bucket->getCapacityUsed());

    }

    public function testDeleteMissingThrowsAdapterException(): void
    {
        $this->expectException(AdapterException::class);
        (new Bucket('id', $this->adapter))->delete();
    }

    /*
     * ############################################################
     * Capacity
     * ############################################################
     */

    public function testFill(): void
    {

        $bucket = new Bucket('id', $this->adapter, ['capacity' => 5]);

        $this->assertTrue($bucket->hasCapacity(5));
        $this->assertFalse($bucket->hasCapacity(6));

        $bucket->fill(-2); // Forced positive

        $this->assertSame(2.0, $bucket->getCapacityUsed());
        $this->assertSame(3.0, $bucket->getCapacityRemaining());
        $this->assertFalse($bucket->isFull());

        $bucket->fill(3);

        $this->assertTrue($bucket->isFull());
        $this->assertSame(0.0, $bucket->getCapacityRemaining());

    }

    public function testFillWithoutCapacityThrows(): void
    {

        $bucket = new Bucket('id', $this->adapter, ['capacity' => 1]);
        $bucket->fill();

        $this->expectException(BucketException::class);

        $bucket->fill();

    }

    public function testFillWithOverflow(): void
    {

        $bucket = new Bucket('id', $this->adapter, ['capacity' => 1]);
        $bucket->fill(3, true);

        $this->assertSame(3.0, $bucket->getCapacityUsed());
        $this->assertSame(0.0, $bucket->getCapacityRemaining());

        $bucket->overflow();

        $this->assertSame(1.0, $bucket->getCapacityUsed());

    }

    public function testSpillAndDump(): void
    {

        $bucket = new Bucket('id', $this->adapter);
        $bucket->fill(5)->spill(2);

        $this->assertSame(3.0, $bucket->getCapacityUsed());

        $bucket->spill(10);

        $this->assertSame(0.0, $bucket->getCapacityUsed());

        $dumped = (new Bucket('dumped', $this->adapter))->fill(5)->dump();

        $this->assertSame(0.0, $dumped->getCapacityUsed());

    }

    public function testReset(): void
    {

        $bucket = new Bucket('id', $this->adapter);
        $bucket->fill(5)->setData('key', 'value')->reset();

        $this->assertSame(0.0, $bucket->getCapacityUsed());
        $this->assertFalse($bucket->hasData());

    }

    public function testTouch(): void
    {

        $this->store('id', '1', 100);

        $bucket = new Bucket('id', $this->adapter);

        $this->assertSame(100, $bucket->getLastTime());
        $this->assertGreaterThan(100, $bucket->touch()->getLastTime());

    }

    public function testSubclassNumericStringsAreUsed(): void
    {

        $bucket = new class('id', $this->adapter) extends Bucket {

            public function setRaw(string $drops, string $time): void
            {
                $this->bucket['drops'] = $drops;
                $this->bucket['time'] = $time;
            }

        };

        $bucket->setRaw('5', '100');

        $this->assertSame(5.0, $bucket->getCapacityUsed());
        $this->assertSame(100, $bucket->getLastTime());
        $this->assertSame(6.0, $bucket->fill()->getCapacityUsed());

    }

    /*
     * ############################################################
     * Leaking
     * ############################################################
     */

    public function testLeak(): void
    {

        $this->store('id', '8', time() - 30); // 10 drops per minute

        $bucket = (new Bucket('id', $this->adapter))->leak();

        $this->assertEqualsWithDelta(3.0, $bucket->getCapacityUsed(), 0.34);

    }

    public function testLeakDoesNotGoBelowZero(): void
    {

        $this->store('id', '2', time() - 3600);

        $this->assertSame(0.0, (new Bucket('id', $this->adapter))->leak()->getCapacityUsed());

    }

    public function testLeakWithFutureTimeDoesNotAddDrops(): void
    {

        $this->store('id', '5', time() + 600);

        $bucket = (new Bucket('id', $this->adapter))->leak();

        $this->assertSame(5.0, $bucket->getCapacityUsed());

    }

    public function testSecondsUntilCapacity(): void
    {

        $bucket = new Bucket('id', $this->adapter); // 6 seconds per drop
        $bucket->fill(9);

        $this->assertSame(0.0, $bucket->getSecondsUntilCapacity());
        $this->assertEqualsWithDelta(12.0, $bucket->getSecondsUntilCapacity(3), 0.00001);
        $this->assertEqualsWithDelta(12.0, $bucket->getSecondsUntilCapacity(-3), 0.00001);
        $this->assertEqualsWithDelta(54.0, $bucket->getSecondsUntilEmpty(), 0.00001);

    }

    public function testZeroLeakDoesNotDivideByZero(): void
    {

        $bucket = new Bucket('id', $this->adapter, ['leak' => 0]);

        $this->assertSame(0.0, $bucket->getLeakPerSecond());
        $this->assertSame(INF, $bucket->getSecondsPerDrop());
        $this->assertSame(0.0, $bucket->getSecondsUntilEmpty());
        $this->assertSame(0.0, $bucket->getSecondsUntilCapacity());

        $bucket->fill(10);

        $this->assertSame(INF, $bucket->getSecondsUntilEmpty());
        $this->assertSame(INF, $bucket->getSecondsUntilCapacity());
        $this->assertSame(10.0, $bucket->leak()->getCapacityUsed());

    }

    /*
     * ############################################################
     * Data
     * ############################################################
     */

    public function testData(): void
    {

        $bucket = new Bucket('id', $this->adapter);

        $this->assertFalse($bucket->hasData());
        $this->assertSame('default', $bucket->getData('missing', 'default'));

        $bucket->setData('client.id', 5)->setData('client.name', 'Name');

        $this->assertTrue($bucket->hasData());
        $this->assertTrue($bucket->hasData('client.id'));
        $this->assertSame(['client' => ['id' => 5, 'name' => 'Name']], $bucket->getData());

        $bucket->forgetData('client.id');

        $this->assertFalse($bucket->hasData('client.id'));
        $this->assertTrue($bucket->hasData('client.name'));

        $bucket->forgetData();

        $this->assertFalse($bucket->hasData());
        $this->assertArrayNotHasKey('data', $bucket->get());

    }

}
