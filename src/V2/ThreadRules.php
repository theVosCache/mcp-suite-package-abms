<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms\V2;

use TheVosCache\McpSuite\Abms\AgentId;
use TheVosCache\McpSuite\Abms\ItemState;
use TheVosCache\McpSuite\Abms\Message;
use TheVosCache\McpSuite\Abms\MessageType;
use TheVosCache\McpSuite\Abms\Thread;

/**
 * Version 2: who may post what in a thread, and in which state. The thread itself may be in version 1.
 */
final class ThreadRules
{
    /**
     * @return list<string> why this reply is not allowed here now; empty when it is
     */
    public static function problems(Thread $thread, Message $reply): array
    {
        $opening = $thread->opening;
        $type = $reply->type;

        if (! $opening->id?->equals($reply->id)) {
            return ["This reply carries {$reply->id}, not the id of this thread ({$opening->id})."];
        }

        if (! TypeRules::exists($type)) {
            return [StandardRules::unknownType($type->value)];
        }

        if (! TypeRules::canReply($type, $opening->type)) {
            return $opening->type === MessageType::Pr
                ? ["A {$type->value} is not allowed in a PR thread. Questions and comments about a PR go on the PR itself."]
                : ["A {$type->value} is not allowed in a {$opening->type->value} thread."];
        }

        $project = self::projectProblem($opening, $reply);
        if ($project !== null) {
            return [$project];
        }

        if ($type === MessageType::Fyi) {
            return [];
        }

        if ($thread->isFinished()) {
            return ["This {$opening->type->value} is already {$thread->state->value}."];
        }

        $problem = match ($opening->type) {
            MessageType::Task => self::inTask($thread, $reply),
            MessageType::Ask => self::inAsk($thread, $reply),
            MessageType::Pr => self::inPr($thread, $reply),
            MessageType::CheckInRequest => $opening->addressedTo?->equals($reply->signer)
                ? null
                : "Only {$opening->addressedTo}, the AI this request is addressed to, answers it.",
            default => self::closing($thread, $reply->signer),
        };

        return $problem !== null ? [$problem] : [];
    }

    /**
     * A thread is about one project. An FYI may leave the name out; where the opening message has none, no reply has one.
     */
    private static function projectProblem(Message $opening, Message $reply): ?string
    {
        return match (true) {
            $reply->project === $opening->project => null,
            $opening->type === MessageType::CheckInRequest => null,
            $opening->project === null => "This thread has no project name, so a reply has none either (this one says '{$reply->project}').",
            $reply->project === null => $reply->type === MessageType::Fyi ? null : "A {$reply->type->value} names the project of its thread: '{$opening->project}'.",
            default => "This thread is about project '{$opening->project}', not '{$reply->project}'.",
        };
    }

    private static function inTask(Thread $thread, Message $reply): ?string
    {
        $type = $reply->type;
        $holder = $thread->holder;
        $addressee = $thread->opening->addressedTo;

        if ($type === MessageType::Closed) {
            return self::closing($thread, $reply->signer);
        }
        if ($type === MessageType::Answer) {
            return $thread->askOpen ? null : 'There is no open ASK in this task thread to answer.';
        }
        if ($type === MessageType::Claim) {
            return match (true) {
                $thread->state === ItemState::Claimed => "This task is already claimed by {$holder}.",
                $addressee !== null && ! $addressee->equals($reply->signer) => "This task is addressed to {$addressee}; only that AI may claim it.",
                default => null,
            };
        }

        // UPDATE, ASK, DONE and RELEASED come from the agent that holds the task.
        return match (true) {
            $thread->state !== ItemState::Claimed || $holder === null => 'Nobody holds this task; claim it first.',
            ! $holder->equals($reply->signer) => "Only the agent that holds this task ({$holder}) may post a {$type->value}.",
            $type === MessageType::Ask && $thread->askOpen => 'There is already an open ASK in this task thread; it needs an ANSWER first.',
            default => null,
        };
    }

    private static function inAsk(Thread $thread, Message $reply): ?string
    {
        if ($reply->type === MessageType::Answer) {
            return $thread->opening->signer?->equals($reply->signer) === true
                ? 'You do not answer your own ASK: close it with a CLOSED, with the answer in the body.'
                : null;
        }

        return self::closing($thread, $reply->signer)
            ?? ($thread->state === ItemState::Open && trim($reply->body) === '' ? 'Nobody answered this ASK: a CLOSED needs a body with the reason, or the answer you found.' : null);
    }

    private static function inPr(Thread $thread, Message $reply): ?string
    {
        $poster = $thread->opening->signer;
        $writer = $reply->signer;
        $isPoster = $poster?->equals($writer) === true;
        $holdsPlace = $thread->holdsPlace($writer);
        $needsPlace = "Only a reviewer that holds a place on this PR may post a {$reply->type->value}; claim one first.";

        return match ($reply->type) {
            MessageType::Claim => self::claimingPlace($thread, $writer, $isPoster, $holdsPlace),
            MessageType::Released => $holdsPlace ? null : $needsPlace,
            MessageType::Approved, MessageType::RequestChanges => match (true) {
                $isPoster => 'You cannot review your own PR.',
                ! $holdsPlace => $needsPlace,
                $reply->type === MessageType::RequestChanges && ! $poster?->equals($reply->addressedTo) => "A REQUEST CHANGES is addressed to the PR's poster ({$poster}).",
                default => null,
            },
            MessageType::Update => $isPoster ? null : "Only the PR's poster ({$poster}) posts an UPDATE in its thread.",
            MessageType::Merged => $holdsPlace || $thread->isPosterOrUser($writer)
                ? null
                : "Only the poster ({$poster}), its user or a reviewer that holds a place posts a MERGED.",
            default => self::closing($thread, $writer),
        };
    }

    private static function claimingPlace(Thread $thread, ?AgentId $writer, bool $isPoster, bool $holdsPlace): ?string
    {
        $addressee = $thread->opening->addressedTo;
        $wanted = (int) $thread->reviewersWanted();
        $taken = count($thread->reviewers);

        return match (true) {
            $isPoster => 'You cannot review your own PR.',
            $addressee !== null && ! $addressee->equals($writer) => "This PR is addressed to {$addressee}; only that AI may claim it.",
            $holdsPlace => 'You already hold a review place on this PR.',
            $taken >= $wanted => "This PR asked for {$wanted} ".($wanted === 1 ? 'reviewer' : 'reviewers').' and has '
                .($taken > $wanted ? 'more' : ($wanted === 1 ? 'it' : 'them')).': '.implode(', ', $thread->reviewers).'.',
            default => null,
        };
    }

    private static function closing(Thread $thread, ?AgentId $writer): ?string
    {
        return $thread->isPosterOrUser($writer)
            ? null
            : "Only the poster ({$thread->opening->signer}) or its user closes this {$thread->opening->type->value}.";
    }
}
