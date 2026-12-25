<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    ->beforeEach(fn () => Storage::fake('local'))
    ->in('Feature');

// These tests need committed rows, because several database connections must see them.
pest()->extend(TestCase::class)
    ->use(DatabaseMigrations::class)
    ->beforeEach(fn () => Storage::fake('local'))
    ->in('Concurrency');
