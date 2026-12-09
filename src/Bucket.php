<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\LeakyBucket;

use Bayfront\ArrayHelpers\Arr;

class Bucket
{

    protected string $id; // Bucket ID
    protected AdapterInterface $storage; // AdapterInterface

    /**
     * @var array<string, int>
     */
    protected array $settings;

    /**
     * This bucket.
     *
     * Always contains the keys "drops" (float) and "time" (int), and optionally "data" (array).
     *
     * @var array<mixed>
     */
    protected mixed $bucket;

    /**
     * Bucket constructor.
     *
     * @param string $id
     * @param AdapterInterface $storage
     * @param array<string, mixed> $settings
     * @throws BucketException
     * @throws AdapterException
     */
    public function __construct(string $id, AdapterInterface $storage, array $settings = [])
    {

        $this->id = $id;
        $this->storage = $storage;

        $capacity = array_key_exists('capacity', $settings) ? $settings['capacity'] : 10;
        $leak = array_key_exists('leak', $settings) ? $settings['leak'] : 10;

        if (!is_int($capacity) || !is_int($leak)) {
            throw new BucketException('Invalid bucket configuration for bucket ID: ' . $id);
        }

        $this->settings = [
            'capacity' => $capacity,
            'leak' => $leak
        ];

        if ($this->exists()) {

            /* @throws AdapterException */
            $bucket = json_decode($this->storage->read($id), true);

            if (!is_array($bucket)
                || !isset($bucket['drops'], $bucket['time'])
                || !is_numeric($bucket['drops'])
                || !is_numeric($bucket['time'])) {
                throw new BucketException('Invalid bucket contents for bucket ID: ' . $id);
            }

            /*
             * See save() for why the number of drops are stored as a string
             */

            $bucket['drops'] = (float)$bucket['drops'];
            $bucket['time'] = (int)$bucket['time'];

            $this->bucket = $bucket;

        } else {
            $this->reset();
        }

    }

    /**
     * Returns the number of drops in the bucket.
     *
     * @return float
     */
    private function getDrops(): float
    {
        return is_int($this->bucket['drops']) || is_float($this->bucket['drops']) ? (float)$this->bucket['drops'] : 0.0;
    }

    /**
     * Returns the bucket's timestamp.
     *
     * @return int
     */
    private function getTime(): int
    {
        return is_int($this->bucket['time']) ? $this->bucket['time'] : 0;
    }

    /*
     * ############################################################
     * Bucket
     * ############################################################
     */

    /**
     * Checks if this bucket ID already exists in storage.
     *
     * @return bool
     * @throws AdapterException (Only thrown by adapters which are unable to check existence)
     * @noinspection PhpDocRedundantThrowsInspection
     */
    public function exists(): bool
    {
        return $this->storage->exists($this->id);
    }

    /**
     * Saves the bucket.
     *
     * @return self
     * @throws AdapterException
     */
    public function save(): self
    {

        /*
         * The number of drops are stored as a string to prevent
         * extremely long decimal places due to the way PHP works with
         * json_encode and serialize_precision.
         *
         * Only the stored copy is converted, so the drops remain a float in memory.
         */

        $bucket = $this->bucket;
        $bucket['drops'] = (string)round($this->getDrops(), 4);

        $contents = json_encode($bucket, JSON_INVALID_UTF8_SUBSTITUTE);

        if (false === $contents) {
            throw new AdapterException('Unable to save bucket (' . $this->id . '): ' . json_last_error_msg());
        }

        $this->storage->save($this->id, $contents);

        return $this;

    }

    /**
     * Returns entire bucket contents.
     *
     * @return array<mixed>
     */
    public function get(): array
    {
        return $this->bucket;
    }

    /**
     * Reset all bucket information and data.
     *
     * @return self
     */
    public function reset(): self
    {

        $this->bucket = [
            'drops' => 0.0,
            'time' => time()
        ];

        return $this;

    }

    /**
     * Resets bucket and deletes the file in storage.
     *
     * @return self
     * @throws AdapterException
     */
    public function delete(): self
    {

        $this->reset();
        $this->storage->delete($this->id);
        return $this;

    }

    /**
     * Checks if bucket is full.
     *
     * @return bool
     */
    public function isFull(): bool
    {
        return $this->getCapacityUsed() >= $this->settings['capacity'];
    }

    /**
     * Returns the total bucket capacity.
     *
     * @return int
     */
    public function getCapacity(): int
    {
        return $this->settings['capacity'];
    }

    /**
     * Returns the number of drops in the bucket.
     *
     * @return float
     */
    public function getCapacityUsed(): float
    {
        return $this->getDrops();
    }

    /**
     * Returns the remaining bucket capacity.
     *
     * @return float
     */
    public function getCapacityRemaining(): float
    {

        if ($this->isFull()) {
            return 0.0;
        }

        return $this->settings['capacity'] - $this->getCapacityUsed();
    }

    /**
     * Checks if bucket has the capacity to fill by a given number of drops.
     *
     * @param int $drops
     * @return bool
     */
    public function hasCapacity(int $drops = 1): bool
    {
        return $this->settings['capacity'] >= ($this->getCapacityUsed() + abs($drops));
    }

    /**
     * Returns the number of drops per second the bucket will leak.
     *
     * @return float
     */
    public function getLeakPerSecond(): float
    {
        return $this->settings['leak'] / 60;
    }

    /**
     * Returns the number of seconds required to leak one drop.
     * Returns INF if the bucket does not leak.
     *
     * @return float
     */
    public function getSecondsPerDrop(): float
    {

        $leak_per_second = $this->getLeakPerSecond();

        if (0.0 === $leak_per_second) {
            return INF;
        }

        return 1 / $leak_per_second;

    }

    /**
     * Returns the number of seconds until bucket has capacity for number of drops.
     * Returns 0 if bucket has capacity.
     *
     * @param int $drops
     * @return float
     */
    public function getSecondsUntilCapacity(int $drops = 1): float
    {

        $overage = ($this->getCapacityUsed() + abs($drops)) - $this->getCapacity();

        if ($overage <= 0) {
            return 0.0;
        }

        return $this->getSecondsPerDrop() * $overage;

    }

    /**
     * Returns the number of seconds until bucket would be empty.
     *
     * @return float
     */
    public function getSecondsUntilEmpty(): float
    {

        if ($this->getCapacityUsed() <= 0) {
            return 0.0;
        }

        return $this->getCapacityUsed() * $this->getSecondsPerDrop();

    }

    /**
     * Manually update the bucket's timestamp.
     *
     * The bucket's timestamp is automatically updated when any of the following methods are called:
     * - fill
     * - leak
     * - spill
     * - dump
     *
     * @return self
     */
    public function touch(): self
    {
        $this->bucket['time'] = time();
        return $this;
    }

    /**
     * Returns the bucket's last timestamp.
     *
     * @return int
     */
    public function getLastTime(): int
    {
        return $this->getTime();
    }

    /*
     * ############################################################
     * Add
     * ############################################################
     */

    /**
     * Fills the bucket with a given number of drops.
     *
     * If not allowed to overflow and the bucket does not have the required capacity,
     * a BucketException will be thrown. Otherwise, the bucket will be allowed to overflow.
     *
     * @param int $drops
     * @param bool $allow_overflow
     * @return self
     * @throws BucketException
     */
    public function fill(int $drops = 1, bool $allow_overflow = false): self
    {

        if (false === $allow_overflow && !$this->hasCapacity($drops)) {
            throw new BucketException('Unable to fill ' . abs($drops) . ' drops to bucket (' . $this->id . '): Not enough capacity');
        }

        $this->bucket['drops'] = $this->getDrops() + abs($drops); // Force positive integer
        $this->bucket['time'] = time();

        return $this;

    }

    /*
     * ############################################################
     * Subtract
     * ############################################################
     */

    /**
     * Updates the bucket by calculating how many drops to leak since its last timestamp.
     *
     * @return self
     */
    public function leak(): self
    {

        $now = time();

        $elapsed_secs = max(0, $now - $this->getTime()); // Seconds since last update (never negative)

        $leakage = $elapsed_secs * $this->getLeakPerSecond(); // How much the bucket needs to leak

        if ($leakage > $this->getDrops()) { // Do not leak under 0
            $this->bucket['drops'] = 0.0;
        } else {
            $this->bucket['drops'] = $this->getDrops() - $leakage;
        }

        $this->bucket['time'] = $now;

        return $this;

    }

    /**
     * Spills a given number of drops from the bucket.
     *
     * @param int $drops
     * @return self
     */
    public function spill(int $drops = 1): self
    {

        $total = $this->getDrops() - abs($drops); // Force positive integer

        if ($total < 0) {
            $total = 0.0;
        }

        $this->bucket['drops'] = $total;
        $this->bucket['time'] = time();

        return $this;

    }

    /**
     * Dumps (empties) all drops from the bucket in excess of its capacity.
     *
     * @return self
     */
    public function overflow(): self
    {

        if ($this->getDrops() > $this->settings['capacity']) {
            $this->bucket['drops'] = (float)$this->settings['capacity'];
        }

        return $this;

    }

    /**
     * Dumps (empties) all drops from the bucket.
     *
     * @return self
     */
    public function dump(): self
    {

        $this->bucket['drops'] = 0.0;
        $this->bucket['time'] = time();

        return $this;

    }

    /*
     * ############################################################
     * Data
     * ############################################################
     */

    /**
     * Checks if this bucket contains any additional data, or a specific key in dot notation.
     *
     * @param string|null $key (If NULL, checks if any additional data exists)
     * @return bool
     */
    public function hasData(?string $key = NULL): bool
    {

        if (NULL === $key) {
            return (isset($this->bucket['data']) && !empty($this->bucket['data']));
        }

        return Arr::has($this->bucket, 'data.' . $key);

    }

    /**
     * Sets additional data for this bucket in dot notation.
     *
     * @param string $key
     * @param mixed $value
     * @return self
     */
    public function setData(string $key, mixed $value): self
    {

        Arr::set($this->bucket, 'data.' . $key, $value);
        return $this;

    }

    /**
     * Returns this bucket's additional data key in dot notation, or an optional default value if not found.
     *
     * @param string|null $key (Returns the entire data array when NULL)
     * @param mixed|null $default
     * @return mixed
     */
    public function getData(?string $key = NULL, mixed $default = NULL): mixed
    {

        if (NULL === $key) {
            return Arr::get($this->bucket, 'data', $default);
        }

        return Arr::get($this->bucket, 'data.' . $key, $default);

    }

    /**
     * Removes additional data key in dot notation for this bucket.
     *
     * @param string|null $key (Removes the entire data array when NULL)
     * @return self
     */
    public function forgetData(?string $key = NULL): self
    {

        if (NULL === $key) {
            Arr::forget($this->bucket, 'data');
        } else {
            Arr::forget($this->bucket, 'data.' . $key);
        }

        return $this;

    }

}