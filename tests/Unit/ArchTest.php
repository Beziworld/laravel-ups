<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\Ups')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\Ups\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\Ups\Exceptions')
    ->toExtend('Beziworld\Ups\Exceptions\UpsException')
    ->ignoring('Beziworld\Ups\Exceptions\UpsException');
