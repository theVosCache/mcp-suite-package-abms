<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms;

/**
 * Writes a message as text in its own version, and reads text back in the version its last line names.
 */
final readonly class MessageFormat
{
    /** The version tag: the last part of the signature, or a last line of its own (JOINED and LEFT). */
    private const string TAG = '/(?:^|\n)(?:SIGNED BY: [^\n]* - )?ABMS V([1-9][0-9]*)$/D';

    public function __construct(
        private V1\MessageFormat $v1 = new V1\MessageFormat,
        private V2\MessageFormat $v2 = new V2\MessageFormat,
    ) {}

    public function render(Message $message): string
    {
        return match ($message->version) {
            Version::V1 => $this->v1->render($message),
            Version::V2 => $this->v2->render($message),
        };
    }

    public function parse(string $text): ParsedMessage
    {
        $lines = rtrim(str_replace(["\r\n", "\r"], "\n", $text));
        $isAgent = str_starts_with($lines, V1\MessageFormat::MARK.' ');
        $version = $isAgent && preg_match(self::TAG, $lines, $match) === 1 ? $match[1] : '1';

        // Version 1 has no tag; a text that says V1 is read as version 1, which refuses it.
        return match ($version) {
            '1' => $this->v1->parse($text),
            '2' => $this->v2->parse($text),
            default => new ParsedMessage($lines, Compliance::NotStandard, problems: ["This message is written in ABMS V{$version}, a version that is not known here. A newer aibus can read it."]),
        };
    }
}
