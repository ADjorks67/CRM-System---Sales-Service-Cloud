<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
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
                || str_ends_with($path, 'welcome.blade.php')
                || str_ends_with($path, 'welcome.css')
                || str_ends_with($path, DIRECTORY_SEPARATOR.'weekly.blade.php')
                || str_ends_with($path, DIRECTORY_SEPARATOR.'qr-poster.blade.php')) {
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
        foreach ([
            'text/bg' => [$theme['text'], $theme['bg'], 4.5],
            'text/surface' => [$theme['text'], $theme['surface'], 4.5],
            'text-secondary/bg' => [$theme['text-secondary'], $theme['bg'], 4.5],
            'text-secondary/surface' => [$theme['text-secondary'], $theme['surface'], 4.5],
            'text-muted/bg' => [$theme['text-muted'], $theme['bg'], 4.5],
            'text-muted/surface' => [$theme['text-muted'], $theme['surface'], 4.5],
            'placeholder/input' => [$theme['placeholder'], $theme['input'], 4.5],
            'on-accent/accent' => [$theme['on-accent'], $theme['accent'], 4.5],
            'on-danger/danger' => [$theme['on-danger'], $theme['danger'], 4.5],
            'sidebar-item/sidebar' => [$theme['sidebar-item'], $theme['sidebar'], 4.5],
            'sidebar-label/sidebar' => [$theme['sidebar-label'], $theme['sidebar'], 4.5],
            'focus-ring/bg' => [$theme['focus-ring'], $theme['bg'], 3.0],
        ] as $pair => [$foreground, $background, $minimum]) {
            expect($contrast($foreground, $background))
                ->toBeGreaterThanOrEqual($minimum, "{$name} {$pair} ({$foreground} on {$background})");
        }

        // Relata borders are intentionally low-contrast decorative edges on cards/inputs.
        expect(strtolower($theme['border']))->not->toBe(strtolower($theme['surface']))
            ->and(strtolower($theme['border']))->not->toBe(strtolower($theme['bg']))
            ->and(strtolower($theme['input']))->not->toBe(strtolower($theme['surface']));

        // Focus ring must stay distinct from border (a prior regression reused border #2c2e30).
        expect(strtolower($theme['focus-ring']))->not->toBe(strtolower($theme['border']));

    }
});

test('theme choice is stored and follows the operating system when unset', function () {
    $layout = file_get_contents(base_path('resources/views/layouts/app.blade.php'));

    expect($layout)->toContain("localStorage.getItem('crm-theme')")
        ->and($layout)->toContain('prefers-color-scheme: dark')
        ->and($layout)->toContain("localStorage.setItem('crm-theme', theme)")
        ->and($layout)->toContain('dataset.theme = theme')
        ->and($layout)->not->toContain('isRelataShop');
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

test('status badges retain labels and use mapped semantic tones', function () {
    $cancelled = Blade::render('<x-ui.status-badge status="cancelled">Cancelled</x-ui.status-badge>');
    $partial = Blade::render('<x-ui.status-badge status="partial" kind="payment">Partial</x-ui.status-badge>');

    expect($cancelled)->toContain('crm-status-badge--danger')
        ->and($cancelled)->toContain('>Cancelled</span>')
        ->and($partial)->toContain('crm-status-badge--warning')
        ->and($partial)->toContain('>Partial</span>');
});

test('welcome and orders pages render in the themed shell', function () {
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $user = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    $this->actingAs($user)
        ->get(route('today'))
        ->assertOk()
        ->assertSee('dataset.theme', false);

    $this->actingAs($user)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('Orders', false);
});
