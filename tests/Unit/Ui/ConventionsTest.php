<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// Garde-fous des conventions AGENTS.md sur les vues, le JS et le code applicatif.
function projectFiles(array $dirs, string $pattern): array
{
    $files = [];

    foreach (Finder::create()->files()->in(array_map(base_path(...), $dirs))->name($pattern) as $file) {
        $files[$file->getRelativePathname()] = $file->getContents();
    }

    return $files;
}

it('has no inline script nor on* attribute in views', function () {
    foreach (projectFiles(['resources/views'], '*.blade.php') as $path => $content) {
        expect($content)->not->toMatch('/<script\b/i', $path)
            ->not->toMatch('/\son[a-z]+\s*=/i', $path);
    }
});

it('uses theme tokens instead of raw colors', function () {
    $palette = 'red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|slate|gray|zinc|neutral|stone|white|black';

    foreach ([...projectFiles(['resources/views'], '*.blade.php'), ...projectFiles(['resources/js'], '*.js')] as $path => $content) {
        expect($content)->not->toMatch("/\\b[a-z-]+-({$palette})(-\\d{2,3})?\\b/", $path)
            ->not->toMatch('/#[0-9a-f]{3,8}\b/i', $path);
    }
});

it('only reads env() from the config directory', function () {
    foreach (projectFiles(['app', 'routes', 'resources', 'database', 'bootstrap'], '*.php') as $path => $content) {
        expect($content)->not->toMatch('/\benv\(/', $path);
    }
});
