<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([__DIR__.'/src'])
    // The package runs on PHP 8.3 to 8.5 (the platform pin), so no 8.4-only syntax or functions.
    ->withPhpSets(php83: true)
    ->withImportNames(removeUnusedImports: true);
