<?php

declare(strict_types=1);

/**
 * Title      : Maximum Subarray (Kadane's Algorithm)
 * Difficulty : Medium
 * Complexity : Time: O(n) | Space: O(1)
 * Date       : 2026-12-19 18:40 WIB
 *
 * Description:
 * Temukan jumlah terbesar dari subarray berurutan (minimal 1 elemen) di dalam array bilangan bulat $nums menggunakan algoritma Kadane.
 */

/**
 * @param  non-empty-list<int>  $nums
 */
function maxSubArray(array $nums): int
{
    $currentSum = $nums[0];
    $bestSum = $nums[0];
    $count = count($nums);

    for ($i = 1; $i < $count; $i++) {
        $currentSum = max($nums[$i], $currentSum + $nums[$i]);
        $bestSum = max($bestSum, $currentSum);
    }

    return $bestSum;
}
