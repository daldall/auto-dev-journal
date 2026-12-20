<?php

declare(strict_types=1);

/**
 * Title      : LRU Cache
 * Difficulty : Medium
 * Complexity : Time: O(1) per operasi | Space: O(capacity)
 * Date       : 2026-12-20 18:49 WIB
 *
 * Description:
 * Implementasikan struktur data Least Recently Used (LRU) Cache dengan kapasitas tetap yang mendukung operasi get(key) dan put(key, value) secara efisien.
 */

final class LruCache
{
    /** @var array<int|string, mixed> */
    private array $items = [];

    public function __construct(
        private readonly int $capacity,
    ) {
        if ($this->capacity <= 0) {
            throw new InvalidArgumentException('Capacity must be greater than zero.');
        }
    }

    public function get(int|string $key): mixed
    {
        if (! array_key_exists($key, $this->items)) {
            return null;
        }

        $value = $this->items[$key];
        unset($this->items[$key]);
        $this->items[$key] = $value;

        return $value;
    }

    public function put(int|string $key, mixed $value): void
    {
        if (array_key_exists($key, $this->items)) {
            unset($this->items[$key]);
        } elseif (count($this->items) >= $this->capacity) {
            $oldestKey = array_key_first($this->items);
            if ($oldestKey !== null) {
                unset($this->items[$oldestKey]);
            }
        }

        $this->items[$key] = $value;
    }
}
