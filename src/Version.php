<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms;

/**
 * A version of the AI Bus Messaging Standard.
 */
enum Version: int
{
    case V1 = 1;
    case V2 = 2;

    /**
     * What the last line of a message ends with; version 1 has no tag.
     */
    public function tag(): ?string
    {
        return $this === self::V1 ? null : "ABMS V{$this->value}";
    }
}
