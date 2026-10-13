<?php

use App\Enums\RoleSlug;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Blade;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('colour values stay in tokens.css', function () {
    $roots = [
        base_path('resources/css'),
        base_path('resources/views'),
        base_path('resources/js'),
    ];

    $hits = [];

    foreach ($roots as $root) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $path = $file->getPathname();

            if (str_contains($path, 'tokens.css')
                || str_contains($path, DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'mail'.DIRECTORY_SEPARATOR)
                || str_ends_with($path, 'welcome.blade.php')) {
                continue;
            }

            $contents = file_get_contents($path);

            if (preg_match_all('/#[0-9a-fA-F]{3,8}/', $contents, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as [$token]) {
                    if (! preg_match('/[0-9]/', $token)) {
                        continue;
                    }

                    $hits[] = $path.' '.$token;
                }
            }
        }
    }

    expect($hits)->toBe([]);
});

test('both themes meet text and border contrast', function () {
    $css = file_get_contents(base_path('resources/css/tokens.css'));

    preg_match("/:root\\[data-theme='dark'\\]\\s*\\{(.*?)\\n\\}/s", $css, $darkMatch);
    preg_match("/:root\\[data-theme='light'\\]\\s*\\{(.*?)\\n\\}/s", $css, $lightMatch);

    $read = function (string $block): array {
        preg_match_all('/--([a-z0-9-]+):\s*(#[0-9a-fA-F]{6})/', $block, $pairs, PREG_SET_ORDER);
        $vars = [];

        foreach ($pairs as $pair) {
            $vars[$pair[1]] = $pair[2];
        }

        return $vars;
    };

    $contrast = function (string $hexA, string $hexB): float {
        $lum = function (string $hex): float {
            $hex = ltrim($hex, '#');
            $channels = [
                hexdec(substr($hex, 0, 2)) / 255,
                hexdec(substr($hex, 2, 2)) / 255,
                hexdec(substr($hex, 4, 2)) / 255,
            ];
            $linear = array_map(fn (float $channel): float => $channel <= 0.03928
                ? $channel / 12.92
                : (($channel + 0.055) / 1.055) ** 2.4, $channels);

            return (0.2126 * $linear[0]) + (0.7152 * $linear[1]) + (0.0722 * $linear[2]);
        };

        $lighter = max($lum($hexA), $lum($hexB));
        $darker = min($lum($hexA), $lum($hexB));

        return ($lighter + 0.05) / ($darker + 0.05);
    };

    foreach (['dark' => $read($darkMatch[1]), 'light' => $read($lightMatch[1])] as $name => $theme) {
        expect($contrast($theme['text'], $theme['bg']))->toBeGreaterThanOrEqual(4.5)
            ->and($contrast($theme['text'], $theme['surface']))->toBeGreaterThanOrEqual(4.5)
            ->and($contrast($theme['text-secondary'], $theme['bg']))->toBeGreaterThanOrEqual(4.5)
            ->and($contrast($theme['text-secondary'], $theme['surface']))->toBeGreaterThanOrEqual(4.5)
            ->and($contrast($theme['text-muted'], $theme['bg']))->toBeGreaterThanOrEqual(4.5)
            ->and($contrast($theme['text-muted'], $theme['surface']))->toBeGreaterThanOrEqual(4.5)
            ->and($contrast($theme['placeholder'], $theme['input']))->toBeGreaterThanOrEqual(4.5)
            ->and($contrast($theme['on-accent'], $theme['accent']))->toBeGreaterThanOrEqual(4.5)
            ->and($contrast($theme['on-danger'], $theme['danger']))->toBeGreaterThanOrEqual(4.5)
            ->and($contrast($theme['sidebar-item'], $theme['sidebar']))->toBeGreaterThanOrEqual(4.5)
            ->and($contrast($theme['sidebar-label'], $theme['sidebar']))->toBeGreaterThanOrEqual(4.5)
            ->and($contrast($theme['focus-ring'], $theme['bg']))->toBeGreaterThanOrEqual(3)
            ->and($contrast($theme['border'], $theme['bg']))->toBeGreaterThanOrEqual(3);

        if ($name === 'light') {
            expect($contrast($theme['focus-ring'], $theme['accent']))->toBeGreaterThanOrEqual(3);
        }
    }
});

test('theme choice is stored and follows the operating system when unset', function () {
    $layout = file_get_contents(base_path('resources/views/layouts/app.blade.php'));

    expect($layout)->toContain("localStorage.getItem('crm-theme')")
        ->and($layout)->toContain('prefers-color-scheme: dark')
        ->and($layout)->toContain("localStorage.setItem('crm-theme', theme)")
        ->and($layout)->toContain('dataset.theme = theme');
});

test('button component renders each variant and a disabled reason', function () {
    foreach (['primary', 'secondary', 'ghost', 'danger', 'icon'] as $variant) {
        $html = Blade::render('<x-button variant="'.$variant.'">Go</x-button>');

        expect($html)->toContain('btn-'.$variant);
    }

    $disabled = Blade::render('<x-button variant="danger" disabled>Delete</x-button>');

    expect($disabled)->toContain('aria-disabled="true"')
        ->and($disabled)->toContain('This action is unavailable');
});

test('home leads list and a form render in the themed shell', function () {
    $user = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create();

    $this->actingAs($user)
        ->get(route('welcome'))
        ->assertOk()
        ->assertSee('Add your first lead', false)
        ->assertSee('dataset.theme', false)
        ->assertSee('Create deal', false);

    $this->actingAs($user)
        ->get(route('leads.index'))
        ->assertOk()
        ->assertSee('Leads', false);

    $this->actingAs($user)
        ->get(route('leads.create'))
        ->assertOk()
        ->assertSee('Save &amp; New', false)
        ->assertSee('btn-ghost', false)
        ->assertSee('Cancel', false);
});
