<?php

declare(strict_types=1);

/**
 * Title      : BFS Shortest Path in Unweighted Graph
 * Difficulty : Medium
 * Complexity : Time: O(V + E) | Space: O(V)
 * Date       : 2026-12-29 13:29 WIB
 *
 * Description:
 * Hitung jarak langkah terpendek dari node $start ke node $target pada graph tak berbobot menggunakan Breadth-First Search (BFS).
 */

/**
 * @param  array<string, list<string>>  $graph
 */
function shortestPathBfs(array $graph, string $start, string $target): int
{
    if ($start === $target) {
        return 0;
    }

    $queue = new SplQueue();
    $queue->enqueue([$start, 0]);
    $visited = [$start => true];

    while (! $queue->isEmpty()) {
        /** @var array{0: string, 1: int} $entry */
        $entry = $queue->dequeue();
        [$node, $distance] = $entry;

        foreach ($graph[$node] ?? [] as $neighbor) {
            if ($neighbor === $target) {
                return $distance + 1;
            }

            if (! isset($visited[$neighbor])) {
                $visited[$neighbor] = true;
                $queue->enqueue([$neighbor, $distance + 1]);
            }
        }
    }

    return -1;
}
