<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms;

/**
 * A thread built from the texts a bus holds, and the texts that do not count in it.
 */
final readonly class StoredThread
{
    /**
     * @param  ?Thread  $thread  null when no text opens a thread
     * @param  array<int, list<string>>  $skipped  why a text does not count, by its place in the list
     */
    public function __construct(
        public ?Thread $thread,
        public array $skipped = [],
    ) {}
}
