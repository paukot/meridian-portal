<?php

declare(strict_types=1);

it('describes the app to sites that preview the link', function (): void {
    $this->get('/login')
        ->assertOk()
        ->assertSee('<meta name="description" content="A wholesale ordering portal', false)
        ->assertSee('<meta property="og:url" content="'.url('/login').'">', false)
        ->assertSee('<meta property="og:image" content="'.asset('og.png').'">', false);
});

it('ships the images its pages link to', function (string $file, string $type): void {
    expect(mime_content_type(public_path($file)))->toBe($type);
})->with([
    ['favicon.ico', 'image/vnd.microsoft.icon'],
    ['favicon.svg', 'image/svg+xml'],
    ['apple-touch-icon.png', 'image/png'],
    ['og.png', 'image/png'],
]);
