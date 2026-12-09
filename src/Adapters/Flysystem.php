<?php

namespace Bayfront\LeakyBucket\Adapters;

use Bayfront\LeakyBucket\AdapterException;
use Bayfront\LeakyBucket\AdapterInterface;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;

class Flysystem implements AdapterInterface
{

    protected Filesystem $storage;

    protected string $root;

    public function __construct(Filesystem $storage, string $root = '')
    {
        $this->storage = $storage;
        $this->root = '/' . trim($root, '/'); // Trim slashes
    }

    /**
     * Returns the filename for a bucket ID.
     *
     * IDs containing a path separator or null byte are hashed,
     * so that buckets can never be stored outside the root directory.
     *
     * @param string $id
     * @return string
     */
    protected function _getFilename(string $id): string
    {

        if (false !== strpbrk($id, "/\\\0")) {
            $id = sha1($id);
        }

        return 'bucket-' . $id . '.json';

    }

    /**
     * Does the bucket exist.
     *
     * @param string $id
     * @return bool
     * @throws AdapterException
     */
    public function exists(string $id): bool
    {

        try {
            return $this->storage->fileExists($this->root . '/' . $this->_getFilename($id));
        } catch (FilesystemException $e) {
            throw new AdapterException($e->getMessage(), 0, $e);
        }

    }

    /**
     * Save bucket.
     *
     * @param string $id
     * @param string $contents
     * @returns void
     * @throws AdapterException
     */
    public function save(string $id, string $contents): void
    {

        try {
            $this->storage->write($this->root . '/' . $this->_getFilename($id), $contents);
        } catch (FilesystemException $e) {
            throw new AdapterException($e->getMessage(), 0, $e);
        }

    }

    /**
     * Read contents of bucket.
     *
     * @param string $id
     * @return string
     * @throws AdapterException
     */
    public function read(string $id): string
    {

        try {
            return $this->storage->read($this->root . '/' . $this->_getFilename($id));
        } catch (FilesystemException $e) {
            throw new AdapterException($e->getMessage(), 0, $e);
        }

    }

    /**
     * Delete bucket.
     *
     * @param string $id
     * @return void
     * @throws AdapterException
     */
    public function delete(string $id): void
    {

        try {
            $this->storage->delete($this->root . '/' . $this->_getFilename($id));
        } catch (FilesystemException $e) {
            throw new AdapterException($e->getMessage(), 0, $e);
        }

    }

}