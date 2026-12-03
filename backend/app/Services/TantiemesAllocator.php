<?php

namespace App\Services;

use InvalidArgumentException;

final class TantiemesAllocator
{
    /** @param array<int,int> $lots lot ID => tantièmes @return array<int,int> lot ID => centimes */
    public function allocate(int $totalCentimes, array $lots): array
    {
        if ($totalCentimes < 0 || $lots === []) {
            throw new InvalidArgumentException('Non-negative amount and lots required.');
        }
        foreach ($lots as $v) {
            if (! is_int($v) || $v < 0) {
                throw new InvalidArgumentException('Tantièmes must be non-negative integers.');
            }
        }
        $sum = array_sum($lots);
        if ($sum <= 0) {
            throw new InvalidArgumentException('Total tantièmes must be positive.');
        }
        $out = [];
        $remainders = [];
        $allocated = 0;
        foreach ($lots as $id => $t) {
            $n = $totalCentimes * $t;
            $out[$id] = intdiv($n, $sum);
            $remainders[$id] = $n % $sum;
            $allocated += $out[$id];
        }
        $ids = array_keys($lots);
        usort($ids, fn ($a, $b) => ($remainders[$b] <=> $remainders[$a]) ?: ($a <=> $b));
        for ($i = 0,$left = $totalCentimes - $allocated; $i < $left; $i++) {
            $out[$ids[$i]]++;
        }
        ksort($out);

        return $out;
    }
}
