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

/**
 * What the code of a file reaches for outside the package: functions, classes, superglobals, and language constructs that
 * load, print or stop. Only what is listed here is allowed, so anything new is a choice.
 *
 * @return list<string>
 */
function reachesOutside(string $code): array
{
    // Only functions that work on what they are given; random_int makes ids, and a caller can pass its own.
    $functions = [
        'array_filter', 'array_pad', 'array_push', 'array_slice', 'array_unique', 'array_values', 'count', 'in_array', 'max',
        'explode', 'implode', 'mb_strlen', 'mb_substr', 'preg_match', 'rtrim', 'str_contains', 'str_replace',
        'str_starts_with', 'strlen', 'substr', 'trim', 'ucfirst',
        'random_int',
    ];
    $classes = ['Closure', 'InvalidArgumentException', 'Stringable'];
    $constructs = [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE, T_EVAL, T_ECHO, T_PRINT, T_EXIT, T_INLINE_HTML, T_GLOBAL];

    $tokens = array_values(array_filter(PhpToken::tokenize($code), fn (PhpToken $token) => ! $token->isIgnorable()));
    $found = [];
    foreach ($tokens as $i => $token) {
        $before = $tokens[$i - 1] ?? null;
        $after = $tokens[$i + 1] ?? null;

        if ($token->is($constructs) || ($token->text === '`' && ! $token->is(T_ENCAPSED_AND_WHITESPACE))) {
            $found[] = $token->text;
        } elseif ($token->is(T_VARIABLE) && preg_match('/^\$(_[A-Z]+|GLOBALS)$/', $token->text) === 1) {
            $found[] = $token->text;
        } elseif ($token->is(T_NAME_FULLY_QUALIFIED)) {
            $found[] = $token->text;
        } elseif ($token->is(T_USE) && $after?->is([T_STRING, T_NAME_QUALIFIED, T_FUNCTION, T_CONST])) {
            if (! str_starts_with($after->text, 'TheVosCache\McpSuite\Abms\\') && ! in_array($after->text, $classes, true)) {
                $found[] = "use {$after->text}";
            }
        } elseif ($token->is(T_STRING) && $after?->text === '(' && ! $before?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW])
            && ! in_array(strtolower($token->text), $functions, true)) {
            $found[] = "{$token->text}()";
        }
    }

    return $found;
}

it('sees everything a file reaches for', function (string $code, string $what) {
    expect(reachesOutside("<?php\n{$code}"))->toContain($what);
})->with([
    'a clock class' => ['use DateTimeImmutable; new DateTimeImmutable;', 'use DateTimeImmutable'],
    'a clock class, in full' => ['new \DateTimeImmutable;', '\DateTimeImmutable'],
    'a clock function' => ['$x = microtime(true);', 'microtime()'],
    'a file' => ['if (is_file($x)) {}', 'is_file()'],
    'a file, in full' => ['\mkdir($x);', '\mkdir'],
    'in capitals' => ['UNLINK($x);', 'UNLINK()'],
    'as a callable' => ['$x = time(...);', 'time()'],
    'a socket' => ['stream_socket_client($x);', 'stream_socket_client()'],
    'settings' => ['$x = $_ENV["A"];', '$_ENV'],
    'the framework' => ['use Illuminate\Support\Str;', 'use Illuminate\Support\Str'],
    'an imported function' => ['use function React\Async\await;', 'use function'],
    'another file' => ['require "x.php";', 'require'],
    'output' => ['echo "x";', 'echo'],
    'the shell' => ['$x = `ls`;', '`'],
]);

it('leaves the package\'s own names alone', function () {
    expect(reachesOutside('<?php use TheVosCache\McpSuite\Abms\Version; class A { function date() {} } $a->date(); A::time(); fn () => 1; $f = function () use ($a) {}; $x = "`{$a}`";'))->toBe([]);
});

it('is plain PHP: no framework, files, database, network, clock or settings', function () {
    expect(phpFiles('/src'))->not->toBeEmpty();
    foreach (phpFiles('/src') as $file) {
        expect([$file->getFilename() => reachesOutside((string) file_get_contents($file->getPathname()))])->toBe([$file->getFilename() => []]);
    }
});

arch('every class is final')
    ->expect('TheVosCache\McpSuite\Abms')
    ->classes()
    ->toBeFinal();

arch('no debugging left behind')
    ->expect(['dd', 'dump', 'var_dump', 'print_r', 'ray'])
    ->not->toBeUsed();
