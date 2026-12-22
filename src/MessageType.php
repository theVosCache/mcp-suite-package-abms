<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms;

/**
 * The message types of every version of the standard, and which of them open a thread. What a type looks like and where it
 * may be posted depends on the version: see the TypeRules of that version.
 */
enum MessageType: string
{
    case Task = 'TASK';
    case Ask = 'ASK';
    case Fyi = 'FYI';
    case Pr = 'PR';
    case Joined = 'JOINED';
    case Left = 'LEFT';
    case CheckInRequest = 'CHECK IN REQUEST';
    case CheckIn = 'CHECK IN';
    case Claim = 'CLAIM';
    case Update = 'UPDATE';
    case Done = 'DONE';
    case Failed = 'FAILED';
    case Released = 'RELEASED';
    case Answer = 'ANSWER';
    case Approved = 'APPROVED';
    case RequestChanges = 'REQUEST CHANGES';
    case Merged = 'MERGED';
    case Closed = 'CLOSED';

    /**
     * The id prefix of a type that opens a thread; null for a type that never does.
     */
    public function idPrefix(): ?string
    {
        return match ($this) {
            self::Task => 'TK',
            self::Ask => 'AS',
            self::Fyi => 'FY',
            self::Pr => 'PR',
            self::CheckInRequest => 'CK',
            default => null,
        };
    }

    public static function fromIdPrefix(string $prefix): ?self
    {
        foreach (self::cases() as $type) {
            if ($type->idPrefix() === $prefix) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Whether this type can start a thread. JOINED and LEFT are new messages too, but have no thread.
     */
    public function opensThread(): bool
    {
        return $this->idPrefix() !== null;
    }

    /**
     * JOINED and LEFT have no thread: no id, no signature, no replies.
     */
    public function hasThread(): bool
    {
        return $this !== self::Joined && $this !== self::Left;
    }
}
