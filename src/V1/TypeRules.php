<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms\V1;

use TheVosCache\McpSuite\Abms\HeaderShape;
use TheVosCache\McpSuite\Abms\MessageType;
use TheVosCache\McpSuite\Abms\Presence;

/**
 * Version 1: which replies a thread allows, and what line 1 and the body look like, per type.
 */
final class TypeRules
{
    /**
     * Whether this type may be posted as a reply in the thread of an opening message of the other type.
     */
    public static function canReply(MessageType $type, MessageType $opening): bool
    {
        return in_array($type, match ($opening) {
            MessageType::Task => [
                MessageType::Claim, MessageType::Update, MessageType::Ask, MessageType::Answer, MessageType::Done, MessageType::Failed, MessageType::Released,
                MessageType::Fyi, MessageType::Closed,
            ],
            MessageType::Ask => [MessageType::Answer, MessageType::Fyi, MessageType::Closed],
            MessageType::Fyi => [MessageType::Fyi, MessageType::Closed],
            MessageType::Pr => [MessageType::Approved, MessageType::RequestChanges, MessageType::Update, MessageType::Merged, MessageType::Closed],
            MessageType::CheckInRequest => [MessageType::CheckIn],
            default => [],
        }, true);
    }

    public static function headerShape(MessageType $type): HeaderShape
    {
        return match ($type) {
            MessageType::Fyi => HeaderShape::OptionalProject,
            MessageType::Joined, MessageType::Left => HeaderShape::Agent,
            MessageType::CheckInRequest, MessageType::CheckIn => HeaderShape::NoProject,
            default => HeaderShape::Project,
        };
    }

    public static function body(MessageType $type): Presence
    {
        return match ($type) {
            MessageType::Task, MessageType::Ask, MessageType::Pr, MessageType::Done, MessageType::Failed, MessageType::Released, MessageType::Answer,
            MessageType::RequestChanges => Presence::Required,
            MessageType::Joined, MessageType::Left, MessageType::CheckInRequest, MessageType::CheckIn => Presence::None,
            default => Presence::Optional,
        };
    }

    /**
     * Types that are always addressed to one AI; without ADDRESSED TO they do not follow the standard.
     */
    public static function requiresAddressee(MessageType $type): bool
    {
        return $type === MessageType::RequestChanges || $type === MessageType::CheckInRequest;
    }

    /**
     * A concept type is written down but not settled and not built (FAILED).
     */
    public static function isConcept(MessageType $type): bool
    {
        return $type === MessageType::Failed;
    }
}
