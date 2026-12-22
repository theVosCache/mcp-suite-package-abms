<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms;

/**
 * The result of reading a text: the message (when line 1 has a known type), whether it follows the standard, and
 * what does not.
 */
final readonly class ParsedMessage
{
    /**
     * @param  list<string>  $problems
     * @param  ?Version  $version  null for a person's message and for a version that is not known here
     */
    public function __construct(
        public string $text,
        public Compliance $compliance,
        public ?Message $message = null,
        public array $problems = [],
        public ?Version $version = null,
    ) {}

    public function followsStandard(): bool
    {
        return $this->compliance === Compliance::Standard;
    }
}
