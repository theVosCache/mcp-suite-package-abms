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

    /**
     * Who wrote it: also of a message that cannot be read (an unknown type or version), when its signature can.
     */
    public function writer(): ?AgentId
    {
        return $this->message !== null ? $this->message->writer() : AgentId::tryParse($this->signature()[0]);
    }

    /**
     * The id of the thread it says it belongs to: also of a message that cannot be read, when its signature can.
     */
    public function threadId(): ?MessageId
    {
        return $this->message !== null ? $this->message->id : MessageId::tryParse($this->signature()[1]);
    }

    /**
     * @return array{string, string} the writer and the id in the last line, as text; empty when there is no signature
     */
    private function signature(): array
    {
        $signed = '/\nSIGNED BY: [^\n]+ \(([^()\s]+)\) - (\S+)(?: - ABMS V[0-9]+)?$/D';

        return $this->compliance !== Compliance::Person && preg_match($signed, $this->text, $match) === 1 ? [$match[1], $match[2]] : ['', ''];
    }
}
