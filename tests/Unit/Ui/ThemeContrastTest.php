<?php

declare(strict_types=1);

// Contrastes WCAG AA des jetons du thème (resources/css/app.css @theme).
function themeColor(string $token): string
{
    $css = (string) file_get_contents(resource_path('css/app.css'));

    preg_match('/--color-'.preg_quote($token, '/').':\s*#([0-9a-f]{6});/i', $css, $match);

    return $match[1] ?? throw new RuntimeException("Jeton --color-{$token} introuvable");
}

function luminance(string $hex): float
{
    [$r, $g, $b] = array_map(function (string $pair): float {
        $c = hexdec($pair) / 255;

        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }, str_split($hex, 2));

    return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
}

function contrast(string $a, string $b): float
{
    [$light, $dark] = [max(luminance($a), luminance($b)), min(luminance($a), luminance($b))];

    return ($light + 0.05) / ($dark + 0.05);
}

it('keeps readable text contrast (4.5:1)', function (string $text, string $background) {
    expect(contrast(themeColor($text), themeColor($background)))->toBeGreaterThanOrEqual(4.5);
})->with([
    ['primary-contrast', 'primary'],
    ['primary-contrast', 'primary-hover'],
    ['text', 'surface'],
    ['text', 'surface-alt'],
    ['muted', 'surface'],
    ['muted', 'surface-alt'],
    ['danger', 'surface-alt'],
    ['success', 'surface-alt'],
]);

it('keeps visible UI boundaries and large text (3:1)', function (string $foreground, string $background) {
    expect(contrast(themeColor($foreground), themeColor($background)))->toBeGreaterThanOrEqual(3.0);
})->with([
    ['border', 'surface'],
    ['border', 'surface-alt'],
    ['primary', 'surface'],
    ['primary', 'surface-alt'],
    ['primary-hover', 'surface'],
]);
