<?php

declare(strict_types=1);

use TheVosCache\McpSuite\Abms\Version;

it('has no tag for version 1, and ABMS V2 for version 2', function () {
    expect(Version::V1->tag())->toBeNull()
        ->and(Version::V2->tag())->toBe('ABMS V2')
        ->and(Version::from(2))->toBe(Version::V2);
});
