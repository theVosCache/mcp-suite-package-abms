<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms\V1;

use TheVosCache\McpSuite\Abms\ItemState;
use TheVosCache\McpSuite\Abms\Message;
use TheVosCache\McpSuite\Abms\MessageType;
use TheVosCache\McpSuite\Abms\Thread;

/**
 * Version 1: who may post what in a thread, and in which state.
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
        $writer = $reply->signer;

        if (! $opening->id?->equals($reply->id)) {
            return ["This reply carries {$reply->id}, not the id of this thread ({$opening->id})."];
        }

        if (! TypeRules::canReply($type, $opening->type)) {
            return $opening->type === MessageType::Pr
                ? ["A {$type->value} is not allowed in a PR thread. Questions and comments about a PR go on the PR itself."]
                : ["A {$type->value} is not allowed in a {$opening->type->value} thread."];
        }

        if (TypeRules::isConcept($type)) {
            return ["{$type->value} is a concept type and not supported yet."];
        }

        if ($type === MessageType::Fyi) {
            return [];
        }

        if ($thread->isFinished()) {
            return ["This {$opening->type->value} is already {$thread->state->value}."];
        }

        $holder = $thread->holder;
        $isHolder = $thread->state === ItemState::Claimed && $holder !== null && $holder->equals($writer);
        $notHolder = $thread->state === ItemState::Claimed
            ? "Only the agent that holds this task ({$holder}) may post a {$type->value}."
            : 'Nobody holds this task; claim it first.';

        return match ($type) {
            MessageType::Claim => match (true) {
                $thread->state === ItemState::Claimed => ["This task is already claimed by {$holder}."],
                $opening->addressedTo !== null && ! $opening->addressedTo->equals($writer) => ["This task is addressed to {$opening->addressedTo}; only that AI may claim it."],
                default => [],
            },
            MessageType::Update => $opening->type === MessageType::Pr
                ? ($opening->signer?->equals($writer) ? [] : ["Only the PR's poster ({$opening->signer}) posts an UPDATE in its thread."])
                : ($isHolder ? [] : [$notHolder]),
            MessageType::Ask => match (true) {
                ! $isHolder => [$notHolder],
                $thread->askOpen => ['There is already an open ASK in this task thread; it needs an ANSWER first.'],
                default => [],
            },
            MessageType::Answer => $opening->type === MessageType::Task && ! $thread->askOpen
                ? ['There is no open ASK in this task thread to answer.']
                : [],
            MessageType::Done, MessageType::Released => $isHolder ? [] : [$notHolder],
            MessageType::Closed => $thread->isPosterOrUser($writer)
                ? []
                : ["Only the poster ({$opening->signer}) or its user closes this {$opening->type->value}."],
            MessageType::Approved, MessageType::RequestChanges => match (true) {
                $opening->signer?->equals($writer) === true => ['You cannot review your own PR.'],
                $type === MessageType::RequestChanges && ! $opening->signer?->equals($reply->addressedTo) => ["A REQUEST CHANGES is addressed to the PR's poster ({$opening->signer})."],
                default => [],
            },
            MessageType::CheckIn => $opening->addressedTo?->equals($writer)
                ? []
                : ["Only {$opening->addressedTo}, the AI this request is addressed to, answers it."],
            default => [],
        };
    }
}
