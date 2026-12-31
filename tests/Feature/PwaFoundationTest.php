<?php

it('serves a manifest built from the application name', function () {
    $response = $this->get('/manifest.webmanifest');

    $response->assertOk();
    $response->assertHeader('Content-Type', 'application/manifest+json');

    $manifest = $response->json();

    expect($manifest['name'])->toBe(config('app.name'))
        ->and($manifest['short_name'])->toBe(config('app.name'))
        ->and($manifest['start_url'])->toBe('/home')
        ->and($manifest['scope'])->toBe('/')
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['icons'])->toHaveCount(3);

    expect(collect($manifest['icons'])->pluck('purpose'))->toContain('maskable');
});

it('ships the pwa assets referenced by the shell', function () {
    expect(public_path('offline.html'))->toBeFile()
        ->and(public_path('sw.js'))->toBeFile()
        ->and(public_path('favicon.ico'))->toBeFile()
        ->and(public_path('icons/icon-16x16.png'))->toBeFile()
        ->and(public_path('icons/icon-32x32.png'))->toBeFile()
        ->and(public_path('icons/icon-180x180.png'))->toBeFile()
        ->and(public_path('icons/icon-192.png'))->toBeFile()
        ->and(public_path('icons/icon-512.png'))->toBeFile()
        ->and(public_path('icons/icon-maskable-512.png'))->toBeFile()
        ->and(public_path('icons/apple-touch-icon.png'))->toBeFile()
        ->and(public_path('logo/barnee-mark.svg'))->toBeFile()
        ->and(public_path('logo/barnee-mark-transparent.png'))->toBeFile();
});

it('links the manifest and install metadata from the shell head', function () {
    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('rel="manifest"', false)
        ->assertSee('/manifest.webmanifest', false)
        ->assertSee('apple-touch-icon', false)
        ->assertSee('name="theme-color"', false);
});
