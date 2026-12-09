<?php

namespace Bayfront\LeakyBucket\Tests\Adapters;

use Bayfront\LeakyBucket\AdapterException;
use Bayfront\LeakyBucket\Adapters\Flysystem;
use Bayfront\LeakyBucket\Bucket;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\TestCase;

class FlysystemTest extends TestCase
{

    private string $dir;

    private Filesystem $filesystem;

    private Flysystem $adapter;

    protected function setUp(): void
    {

        $this->dir = sys_get_temp_dir() . '/leaky-bucket-tests-' . bin2hex(random_bytes(6));

        $this->filesystem = new Filesystem(new LocalFilesystemAdapter($this->dir));

        $this->adapter = new Flysystem($this->filesystem, '/buckets/');

    }

    protected function tearDown(): void
    {
        $this->filesystem->deleteDirectory('/');
    }

    public function testSaveReadDelete(): void
    {

        $this->assertFalse($this->adapter->exists('id'));

        $this->adapter->save('id', 'contents');

        $this->assertTrue($this->adapter->exists('id'));
        $this->assertSame('contents', $this->adapter->read('id'));
        $this->assertTrue($this->filesystem->fileExists('buckets/bucket-id.json'));

        $this->adapter->delete('id');

        $this->assertFalse($this->adapter->exists('id'));

    }

    public function testDirectoryIsNotABucket(): void
    {

        $this->filesystem->createDirectory('buckets/bucket-id.json');

        $this->assertFalse($this->adapter->exists('id'));

    }

    public function testReadMissingThrowsAdapterException(): void
    {
        $this->expectException(AdapterException::class);
        $this->adapter->read('missing');
    }

    public function testIdsCannotEscapeRoot(): void
    {

        foreach (['../step', '../../escaped', '../../../../escaped', '..\\..\\escaped', "null\0byte"] as $id) {

            $this->adapter->save($id, 'contents');

            $this->assertTrue($this->adapter->exists($id));
            $this->assertSame('contents', $this->adapter->read($id));

        }

        foreach ($this->filesystem->listContents('/', true) as $item) {

            if ($item->isFile()) {
                $this->assertMatchesRegularExpression('#^buckets/bucket-[0-9a-f]{40}\.json$#', $item->path());
            }

        }

    }

    public function testWithBucket(): void
    {

        (new Bucket('id', $this->adapter))->fill(2)->save();

        $this->assertSame(2.0, (new Bucket('id', $this->adapter))->getCapacityUsed());

    }

}
