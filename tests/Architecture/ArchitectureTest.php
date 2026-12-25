<?php

declare(strict_types=1);

arch()->preset()->php();

arch()->preset()->security();

arch('app code declares strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('no debugging helpers are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('actions and services do not depend on the HTTP request')
    ->expect(['App\Actions', 'App\Services'])
    ->not->toUse('Illuminate\Http\Request');

arch('enums are string backed')
    ->expect('App\Enums')
    ->toBeStringBackedEnums()
    ->ignoring('App\Enums\Concerns');
