<?php

namespace Bayfront\LeakyBucket\Tests\Adapters;

use Bayfront\LeakyBucket\AdapterException;
use Bayfront\LeakyBucket\Adapters\Local;
use Bayfront\LeakyBucket\Bucket;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class LocalTest extends TestCase
{

    private string $dir;

    private Local $adapter;

    protected function setUp(): void
    {

        $this->dir = sys_get_temp_dir() . '/leaky-bucket-tests-' . bin2hex(random_bytes(6));

        mkdir($this->dir);

        $this->adapter = new Local($this->dir . '/root/buckets');

    }

    protected function tearDown(): void
    {

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->dir);

    }

    /**
     * Returns all files below the temporary directory, relative to it.
     *
     * @return list<string>
     */
    private function files(): array
    {

        $return = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $return[] = substr($file->getPathname(), strlen($this->dir) + 1);
        }

        sort($return);

        return $return;

    }

    public function testSaveReadDelete(): void
    {

        $this->assertFalse($this->adapter->exists('id'));

        $this->adapter->save('id', 'contents');

        $this->assertTrue($this->adapter->exists('id'));
        $this->assertSame('contents', $this->adapter->read('id'));
        $this->assertSame(['root/buckets/bucket-id.json'], $this->files()); // No temporary files remain

        $this->adapter->save('id', 'updated');

        $this->assertSame('updated', $this->adapter->read('id'));

        $this->adapter->delete('id');

        $this->assertFalse($this->adapter->exists('id'));

    }

    public function testReadMissingThrowsAdapterException(): void
    {
        $this->expectException(AdapterException::class);
        $this->adapter->read('missing');
    }

    public function testDeleteMissingThrowsAdapterException(): void
    {
        $this->expectException(AdapterException::class);
        $this->adapter->delete('missing');
    }

    public function testSaveToUnwritableRootThrowsAdapterException(): void
    {

        file_put_contents($this->dir . '/file', '');

        $this->expectException(AdapterException::class);

        (new Local($this->dir . '/file/buckets'))->save('id', 'contents');

    }

    public function testIdsCannotEscapeRoot(): void
    {

        foreach (['../step', '../../escaped', '..\\..\\escaped', "null\0byte"] as $id) {

            $this->adapter->save($id, 'contents');

            $this->assertTrue($this->adapter->exists($id));
            $this->assertSame('contents', $this->adapter->read($id));

        }

        foreach ($this->files() as $file) {
            $this->assertMatchesRegularExpression('#^root/buckets/bucket-[0-9a-f]{40}\.json$#', $file);
        }

    }

    public function testWithBucket(): void
    {

        (new Bucket('id', $this->adapter))->fill(2)->save();

        $this->assertSame(2.0, (new Bucket('id', $this->adapter))->getCapacityUsed());

    }

}
