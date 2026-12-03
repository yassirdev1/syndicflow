<?php

use App\Services\TantiemesAllocator;

it('allocates centimes proportionally with deterministic largest remainder', function () {
    $r = (new TantiemesAllocator)->allocate(10001, [10 => 3333, 20 => 3333, 30 => 3334]);
    expect(array_sum($r))->toBe(10001)->and($r)->toBe([10 => 3333, 20 => 3333, 30 => 3335]);
});
it('rejects an empty lot list', function () {
    (new TantiemesAllocator)->allocate(100, []);
})->throws(InvalidArgumentException::class);
