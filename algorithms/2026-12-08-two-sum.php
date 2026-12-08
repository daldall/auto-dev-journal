<?php

declare(strict_types=1);

/**
 * Title      : Two Sum
 * Difficulty : Easy
 * Complexity : Time: O(n) | Space: O(n)
 * Date       : 2026-12-08 07:59 WIB
 *
 * Description:
 * Diberikan array bilangan bulat $nums dan bilangan bulat $target, temukan dua indeks berbeda sehingga penjumlahan kedua elemennya sama dengan $target.
 */

/**
 * @param  array<int, int>  $nums
 * @return array{0: int, 1: int}|null
 */
function twoSum(array $nums, int $target): ?array
{
    $seen = [];

    foreach ($nums as $index => $num) {
        $complement = $target - $num;

        if (array_key_exists($complement, $seen)) {
            return [$seen[$complement], $index];
        }

        $seen[$num] = $index;
    }

    return null;
}
