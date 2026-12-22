<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms;

/**
 * Writes a message as text and reads text back, in the version of the message.
 */
final readonly class MessageFormat
{
    public function __construct(private V1\MessageFormat $v1 = new V1\MessageFormat) {}

    public function render(Message $message): string
    {
        return $this->v1->render($message);
    }

    public function parse(string $text): ParsedMessage
    {
        return $this->v1->parse($text);
    }
}
