<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms\V2;

use TheVosCache\McpSuite\Abms\HeaderShape;
use TheVosCache\McpSuite\Abms\Message;
use TheVosCache\McpSuite\Abms\MessageId;
use TheVosCache\McpSuite\Abms\MessageType;
use TheVosCache\McpSuite\Abms\Presence;
use TheVosCache\McpSuite\Abms\RefKind;

/**
 * The rules of version 2 that can be checked on one message on its own, without the bus or the thread: the
 * header, the addressee, the body per type, refs, claims and the signature.
 */
final class StandardRules
{
    public const string PROJECT_PATTERN = '/^[a-z0-9][a-z0-9-]{0,39}$/';

    public const int TLDR_MIN = 3;

    public const int TLDR_MAX = 200;

    public const int MAX_REFS = 10;

    /**
     * @return list<string> what does not follow the standard; empty when it does
     */
    public static function problems(Message $message): array
    {
        $type = $message->type;

        if (! TypeRules::exists($type)) {
            return [self::unknownType($type->value)];
        }

        $problems = self::headerProblems($message);

        if (TypeRules::requiresAddressee($type) && $message->addressedTo === null) {
            $problems[] = "A {$type->value} is always addressed to one AI (ADDRESSED TO: on line 2).";
        }

        $hasBody = trim($message->body) !== '';
        if (TypeRules::body($type) === Presence::Required && ! $hasBody) {
            $problems[] = "A {$type->value} needs a body.";
        }
        if (TypeRules::body($type) === Presence::None && $hasBody) {
            $problems[] = "A {$type->value} has no body.";
        }

        if (! $type->hasThread() && $message->refs !== []) {
            $problems[] = "A {$type->value} has no REFS: list.";
        }
        if (count($message->refs) > self::MAX_REFS) {
            $problems[] = 'At most '.self::MAX_REFS.' refs.';
        }
        if ($type === MessageType::Pr && ($message->refs[0] ?? null)?->kind !== RefKind::Link) {
            $problems[] = 'A PR has the link of the pull request as its first ref.';
        }

        array_push($problems, ...self::reviewerProblems($message));

        if ($type !== MessageType::Left && $message->claims !== []) {
            $problems[] = 'Only a LEFT has a CLAIMS: list.';
        }
        foreach ($message->claims as $claim) {
            if ($claim->type() !== MessageType::Task) {
                $problems[] = "CLAIMS: lists tasks; {$claim} is not one.";
            }
        }

        array_push($problems, ...self::signatureProblems($message));

        return $problems;
    }

    public static function unknownType(string $type): string
    {
        return "'{$type}' is not a message type of ABMS V2.";
    }

    public static function isProjectName(string $text): bool
    {
        return preg_match(self::PROJECT_PATTERN, $text) === 1;
    }

    /**
     * @return list<string>
     */
    private static function reviewerProblems(Message $message): array
    {
        if ($message->type !== MessageType::Pr) {
            return $message->reviewers !== null ? ['Only a PR asks for reviewers.'] : [];
        }

        return match (true) {
            $message->reviewers === null => ['A PR says how many reviewers it asks for: REVIEWERS: <number>, right below line 1 or ADDRESSED TO:.'],
            $message->reviewers < 1 => ['A PR asks for 1 or more reviewers.'],
            $message->addressedTo !== null && $message->reviewers !== 1 => ['A PR addressed to one AI asks for exactly 1 reviewer.'],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    private static function headerProblems(Message $message): array
    {
        $type = $message->type;
        $problems = [];

        $shape = TypeRules::headerShape($type);
        // A CLOSED goes without a project name only in the thread of an FYI; whether that one has none, the thread knows.
        $needsProject = $shape === HeaderShape::Project || ($type === MessageType::Closed && $message->id?->type() !== MessageType::Fyi);
        if ($needsProject && $message->project === null) {
            $problems[] = "A {$type->value} needs a project name: 🤖 {$type->value} - project - TLDR.";
        }
        if (in_array($shape, [HeaderShape::Agent, HeaderShape::NoProject], true) && $message->project !== null) {
            $problems[] = "A {$type->value} has no project name.";
        }
        if ($message->project !== null && ! self::isProjectName($message->project)) {
            $problems[] = "'{$message->project}' is not a project name: lowercase letters, digits and -, at most 40 characters.";
        }

        if ($shape === HeaderShape::Agent && $message->agent === null) {
            $problems[] = "A {$type->value} names the AI on line 1: 🤖 {$type->value} - ai@user.";
        }
        if ($shape !== HeaderShape::Agent && $message->agent !== null) {
            $problems[] = 'Only JOINED and LEFT name an AI on line 1.';
        }

        $tldrRequired = in_array($shape, [HeaderShape::Project, HeaderShape::OptionalProject], true);
        if ($message->tldr === null || $message->tldr === '') {
            if ($tldrRequired) {
                $problems[] = "A {$type->value} needs a TLDR.";
            }
        } else {
            $length = mb_strlen($message->tldr);
            if ($length < self::TLDR_MIN || $length > self::TLDR_MAX) {
                $problems[] = 'The TLDR is '.self::TLDR_MIN.'-'.self::TLDR_MAX." characters (this one is {$length}).";
            }
            if (str_contains($message->tldr, "\n")) {
                $problems[] = 'The TLDR is one line.';
            }
        }

        if ($shape === HeaderShape::OptionalProject && ! $needsProject && $message->project === null && $message->tldr !== null
            && preg_match('/^([^ ]+) - /', $message->tldr, $match) === 1 && self::isProjectName($match[1])) {
            $problems[] = "Without a project name this {$type->value} reads as one for project '{$match[1]}'. Rephrase the TLDR, or add the project name.";
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private static function signatureProblems(Message $message): array
    {
        $type = $message->type;

        if (! $type->hasThread()) {
            return $message->signer !== null || $message->id !== null
                ? ["A {$type->value} has no signature."]
                : [];
        }

        $problems = [];
        if ($message->signer === null) {
            $problems[] = 'The message ends with the signature: SIGNED BY: <Name> (<ai>@<user>) - <ID> - ABMS V2.';
        }
        if ($message->id === null) {
            $problems[] = 'The signature names the id of the opening message.';
        } elseif (! self::idFits($type, $message->id)) {
            $problems[] = "A {$type->value} cannot carry the id {$message->id}: that is the id of a {$message->id->type()->value}.";
        }

        return $problems;
    }

    /**
     * Whether a message of this type can carry this id: its own (an opening message), or the id of an opening
     * message whose thread allows this type.
     */
    private static function idFits(MessageType $type, MessageId $id): bool
    {
        return $id->type() === $type || TypeRules::canReply($type, $id->type());
    }
}
