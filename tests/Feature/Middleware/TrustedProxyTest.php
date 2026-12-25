<?php

declare(strict_types=1);

it('takes the scheme and the visitor address from the proxy', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
        ->get('http://meridian.example.com/dashboard', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.7'])
        ->assertRedirect('https://meridian.example.com/login');

    expect(request()->ip())->toBe('203.0.113.7');
});
