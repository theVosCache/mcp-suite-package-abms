<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms;

use InvalidArgumentException;
use TheVosCache\McpSuite\Abms\V1\ThreadRules;

/**
 * An opening message with its replies, and the state that follows from them. Which reply is allowed, by whom and
 * in which state, is in the ThreadRules of the version. Immutable: with() returns a new thread.
 */
final readonly class Thread
{
    /**
     * @param  list<Message>  $replies
     */
    private function __construct(
        public Message $opening,
        public array $replies,
        public ItemState $state,
        public ?AgentId $holder,
        public bool $askOpen,
    ) {}

    public static function open(Message $opening): self
    {
        if (! $opening->type->opensThread() || ! $opening->isOpening()) {
            throw new InvalidArgumentException('A thread starts with an opening message that carries its own id.');
        }

        return new self($opening, [], ItemState::Open, null, false);
    }

    /**
     * @return list<string> why this reply is not allowed here now; empty when it is
     */
    public function problemsFor(Message $reply): array
    {
        return ThreadRules::problems($this, $reply);
    }

    /**
     * The thread with this reply added and its state changed.
     *
     * @throws InvalidArgumentException when the reply is not allowed (see problemsFor)
     */
    public function with(Message $reply): self
    {
        $problems = $this->problemsFor($reply);
        if ($problems !== []) {
            throw new InvalidArgumentException(implode(' ', $problems));
        }

        $state = $this->state;
        $holder = $this->holder;
        $askOpen = $this->askOpen;
        $isTask = $this->opening->type === MessageType::Task;

        switch ($reply->type) {
            case MessageType::Claim:
                [$state, $holder] = [ItemState::Claimed, $reply->signer];
                break;
            case MessageType::Released:
                [$state, $holder, $askOpen] = [ItemState::Open, null, false];
                break;
            case MessageType::Done:
                [$state, $askOpen] = [ItemState::Done, false];
                break;
            case MessageType::Ask:
                $askOpen = true;
                break;
            case MessageType::Answer:
                if ($isTask) {
                    $askOpen = false;
                } else {
                    $state = ItemState::Answered;
                }
                break;
            case MessageType::Merged:
                $state = ItemState::Merged;
                break;
            case MessageType::Closed:
                [$state, $askOpen] = [$isTask ? ItemState::Cancelled : ItemState::Closed, false];
                break;
            case MessageType::CheckIn:
                $state = ItemState::Answered;
                break;
            default:
                break;
        }

        return new self($this->opening, [...$this->replies, $reply], $state, $holder, $askOpen);
    }

    /**
     * Whether the thread takes no more replies that change something. A CHECK IN REQUEST ends when it is answered;
     * other answered items (an ASK) are closed after that.
     */
    public function isFinished(): bool
    {
        return $this->state->isFinished()
            || ($this->opening->type === MessageType::CheckInRequest && $this->state === ItemState::Answered);
    }

    /**
     * The poster, or the poster's user writing as themself (user@<person>, from the TUI).
     */
    public function isPosterOrUser(?AgentId $writer): bool
    {
        $poster = $this->opening->signer;

        return $poster !== null && $writer !== null
            && ($poster->equals($writer) || ($writer->isPerson() && $writer->user === $poster->user));
    }
}
