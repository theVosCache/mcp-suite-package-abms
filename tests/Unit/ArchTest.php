<?php

declare(strict_types=1);

/**
 * @return list<SplFileInfo> the PHP files of the package, below a folder of it
 */
function phpFiles(string $folder = ''): array
{
    $root = dirname(__DIR__, 2);
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.$folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php' && ! str_contains($file->getPathname(), $root.'/vendor/')) {
            $files[] = $file;
        }
    }

    return $files;
}

it('has strict types in every PHP file, tests included', function () {
    $missing = array_filter(phpFiles(), fn (SplFileInfo $file) => ! str_contains((string) file_get_contents($file->getPathname()), 'declare(strict_types=1);'));

    expect(phpFiles())->not->toBeEmpty()
        ->and(array_map(fn (SplFileInfo $file) => $file->getPathname(), array_values($missing)))->toBe([]);
});

it('is plain PHP: no framework, files, database, network, clock or settings', function () {
    expect(phpFiles('/src'))->not->toBeEmpty();
    foreach (phpFiles('/src') as $file) {
        expect((string) file_get_contents($file->getPathname()))
            ->not->toMatch('/^use (?!TheVosCache\\\\McpSuite\\\\Abms\\\\)[A-Z]\w*\\\\/m')
            ->not->toMatch('/(?<![\w>:$])(file_get_contents|file_put_contents|fopen|curl_init|getenv|env|config|app|now|time|date)\(|\bPDO\b/');
    }
});

arch('every class is final')
    ->expect('TheVosCache\McpSuite\Abms')
    ->classes()
    ->toBeFinal();

arch('no debugging left behind')
    ->expect(['dd', 'dump', 'var_dump', 'print_r', 'ray'])
    ->not->toBeUsed();
