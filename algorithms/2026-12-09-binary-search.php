<?php

declare(strict_types=1);

/**
 * Title      : Binary Search
 * Difficulty : Easy
 * Complexity : Time: O(log n) | Space: O(1)
 * Date       : 2026-12-09 17:26 WIB
 *
 * Description:
 * Cari indeks dari elemen $target di dalam array terurut menaik $nums. Kembalikan -1 jika tidak ditemukan.
 */

/**
 * @param  list<int>  $nums
 */
function binarySearch(array $nums, int $target): int
{
    $left = 0;
    $right = count($nums) - 1;

    while ($left <= $right) {
        $mid = $left + intdiv($right - $left, 2);

        if ($nums[$mid] === $target) {
            return $mid;
        }

        if ($nums[$mid] < $target) {
            $left = $mid + 1;
        } else {
            $right = $mid - 1;
        }
    }

    return -1;
}
