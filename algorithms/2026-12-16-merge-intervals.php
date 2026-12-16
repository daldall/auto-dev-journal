<?php

declare(strict_types=1);

/**
 * Title      : Merge Overlapping Intervals
 * Difficulty : Medium
 * Complexity : Time: O(n log n) | Space: O(n)
 * Date       : 2026-12-16 18:24 WIB
 *
 * Description:
 * Diberikan kumpulan interval [start, end], gabungkan semua interval yang saling tumpang tindih dan kembalikan daftar interval yang tidak saling bertumpuk.
 */

/**
 * @param  list<array{0: int, 1: int}>  $intervals
 * @return list<array{0: int, 1: int}>
 */
function mergeIntervals(array $intervals): array
{
    if ($intervals === []) {
        return [];
    }

    usort($intervals, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

    $merged = [$intervals[0]];
    $total = count($intervals);

    for ($i = 1; $i < $total; $i++) {
        $lastIndex = count($merged) - 1;
        [$currentStart, $currentEnd] = $intervals[$i];

        if ($currentStart <= $merged[$lastIndex][1]) {
            $merged[$lastIndex][1] = max($merged[$lastIndex][1], $currentEnd);
        } else {
            $merged[] = [$currentStart, $currentEnd];
        }
    }

    return $merged;
}
