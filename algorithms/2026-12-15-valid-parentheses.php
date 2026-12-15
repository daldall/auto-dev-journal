<?php

declare(strict_types=1);

/**
 * Title      : Valid Parentheses
 * Difficulty : Easy
 * Complexity : Time: O(n) | Space: O(n)
 * Date       : 2026-12-15 08:00 WIB
 *
 * Description:
 * Tentukan apakah string yang hanya berisi karakter '(', ')', '{', '}', '[' dan ']' memiliki pasangan kurung yang valid dan tertutup dengan urutan yang benar.
 */

function isValidParentheses(string $input): bool
{
    $stack = [];
    $pairs = [
        ')' => '(',
        '}' => '{',
        ']' => '[',
    ];

    $length = strlen($input);
    for ($i = 0; $i < $length; $i++) {
        $char = $input[$i];

        if (! isset($pairs[$char])) {
            $stack[] = $char;
            continue;
        }

        if ($stack === [] || array_pop($stack) !== $pairs[$char]) {
            return false;
        }
    }

    return $stack === [];
}
