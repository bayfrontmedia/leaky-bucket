<?php

namespace Bayfront\LeakyBucket\Adapters;

use Bayfront\LeakyBucket\AdapterException;
use Bayfront\LeakyBucket\AdapterInterface;

class Local implements AdapterInterface
{

    protected string $root;

    public function __construct(string $root = '')
    {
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
     * Returns the full path to a bucket file.
     *
     * @param string $id
     * @return string
     */
    protected function _getPath(string $id): string
    {
        return $this->root . '/' . $this->_getFilename($id);
    }

    /**
     * Does the bucket exist.
     *
     * @param string $id
     * @return bool
     */
    public function exists(string $id): bool
    {
        return file_exists($this->_getPath($id));
    }

    /**
     * Save bucket.
     *
     * The bucket is written using an exclusive lock, so a bucket is never read while partially written.
     * If the filesystem does not support locking, the bucket is written without a lock.
     *
     * @param string $id
     * @param string $contents
     * @returns void
     * @throws AdapterException
     */
    public function save(string $id, string $contents): void
    {

        $file = $this->_getPath($id);

        $dirname = dirname($file);

        // Another process may create the directory at the same time

        if (!is_dir($dirname) && !@mkdir($dirname, 0755, true) && !is_dir($dirname)) {
            throw new AdapterException('Unable to save (' . $this->_getFilename($id) . ')');
        }

        if (false === @file_put_contents($file, $contents, LOCK_EX)
            && false === @file_put_contents($file, $contents)) {
            throw new AdapterException('Unable to save (' . $this->_getFilename($id) . ')');
        }

    }

    /**
     * Read contents of bucket.
     *
     * The bucket is read using a shared lock, so it is never read while partially written.
     * If the filesystem does not support locking, the bucket is read without a lock.
     *
     * @param string $id
     * @return string
     * @throws AdapterException
     */
    public function read(string $id): string
    {

        $file = $this->_getPath($id);

        $read = false;

        $handle = is_file($file) ? @fopen($file, 'rb') : false;

        if (false !== $handle) {

            $locked = @flock($handle, LOCK_SH);

            $read = @stream_get_contents($handle);

            if ($locked) {
                flock($handle, LOCK_UN);
            }

            fclose($handle);

        }

        if ($read) {
            return $read;
        }

        throw new AdapterException('Unable to read (' . $this->_getFilename($id) . ')');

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

        $file = $this->_getPath($id);

        if (is_file($file) && @unlink($file)) {
            return;
        }

        throw new AdapterException('Unable to delete (' . $this->_getFilename($id) . ')');

    }

}
