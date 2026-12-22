<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms;

use InvalidArgumentException;
use TheVosCache\McpSuite\Abms\V1\StandardRules as StandardRulesV1;
use TheVosCache\McpSuite\Abms\V1\ThreadRules as ThreadRulesV1;
use TheVosCache\McpSuite\Abms\V2\ThreadRules as ThreadRulesV2;

/**
 * An opening message with its replies, and the state that follows from them. Which reply is allowed, by whom and
 * in which state, is in the ThreadRules of the version the reply is written in. Immutable: with() returns a new thread.
 *
 * A thread on a bus that is on version 2 may have started in version 1 and go on in version 2. On a bus that is on
 * version 1 everything is as version 1 has it.
 */
final readonly class Thread
{
    /**
     * @param  list<Message>  $replies
     * @param  Version  $bus  the version the bus is on
     * @param  list<AgentId>  $reviewers  who holds a review place on a PR, first claimed first (from version 2 on)
     */
    private function __construct(
        public Message $opening,
        public array $replies,
        public ItemState $state,
        public ?AgentId $holder,
        public bool $askOpen,
        public Version $bus,
        public array $reviewers,
    ) {}

    /**
     * @param  ?Version  $bus  the version the bus is on; left out, the version of the opening message
     */
    public static function open(Message $opening, ?Version $bus = null): self
    {
        $bus ??= $opening->version;
        if ($opening->version->value > $bus->value) {
            throw new InvalidArgumentException("This bus is on ABMS V{$bus->value}; this message is written in ABMS V{$opening->version->value}.");
        }

        if (! $opening->type->opensThread() || ! $opening->isOpening()) {
            throw new InvalidArgumentException('A thread starts with an opening message that carries its own id.');
        }

        return new self($opening, [], ItemState::Open, null, false, $bus, []);
    }

    /**
     * The thread of the texts a bus holds, in their order. On version 2 a text that does not count (it breaks the
     * standard, or the thread does not allow it) is skipped and listed, so nothing a remote sent can break a thread.
     * On a bus on version 1 it throws, as version 1 always did.
     *
     * A bus that moved to version 2 holds texts in version 1 that read back wrong although version 1 posted them: it never
     * looked at bodies with a REFS: or ADDRESSED TO: line. Those keep counting, so a thread does not change by the move:
     * the opening message always, a reply when the message itself follows the rules of version 1.
     *
     * @param  list<string>  $texts
     *
     * @throws InvalidArgumentException on version 1, when a text does not fit in the thread
     */
    public static function fromTexts(array $texts, Version $bus): StoredThread
    {
        $format = new MessageFormat;
        $thread = null;
        $skipped = [];

        foreach ($texts as $i => $text) {
            $parsed = $format->parse($text);
            $message = $parsed->message;

            if ($bus === Version::V1) {
                if ($thread === null) {
                    if ($message === null) {
                        break;
                    }
                    $thread = self::open($message, $bus);
                } elseif ($message !== null) {
                    $thread = $thread->with($message);
                }

                continue;
            }

            $breaksV1 = $thread !== null && $message?->version === Version::V1 ? StandardRulesV1::problems($message) : [];
            $problems = match (true) {
                $parsed->compliance === Compliance::Person => ['This is written by a person: it has no type and changes nothing.'],
                $message === null, $message->version !== Version::V1 && ! $parsed->followsStandard() => $parsed->problems,
                $breaksV1 !== [] => $parsed->problems,
                $thread !== null => $thread->problemsFor($message),
                ! $message->type->opensThread() || ! $message->isOpening() => ['There is no opening message before it.'],
                default => [],
            };
            if ($problems !== [] || $message === null) {
                $skipped[$i] = $problems;
            } else {
                $thread = $thread?->with($message) ?? self::open($message, $bus);
            }
        }

        return new StoredThread($thread, $skipped);
    }

    /**
     * @return list<string> why this reply is not allowed here now; empty when it is
     */
    public function problemsFor(Message $reply): array
    {
        return match (true) {
            $reply->version->value > $this->bus->value => ["This bus is on ABMS V{$this->bus->value}; this reply is written in ABMS V{$reply->version->value}."],
            $reply->version->value < $this->opening->version->value => ["This thread is in ABMS V{$this->opening->version->value}; a reply in version {$reply->version->value} does not fit in it."],
            $reply->version === Version::V1 => ThreadRulesV1::problems($this, $reply),
            default => ThreadRulesV2::problems($this, $reply),
        };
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

        if ($this->opening->type === MessageType::Pr && $this->bus !== Version::V1) {
            return new self($this->opening, [...$this->replies, $reply], match ($reply->type) {
                MessageType::Merged => ItemState::Merged,
                MessageType::Closed => ItemState::Closed,
                default => $this->state,
            }, null, false, $this->bus, $this->reviewersAfter($reply));
        }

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

        return new self($this->opening, [...$this->replies, $reply], $state, $holder, $askOpen, $this->bus, []);
    }

    /**
     * How many reviewers a PR asks for; one written in version 1 asks for 1. Null where there are no review places.
     */
    public function reviewersWanted(): ?int
    {
        return $this->opening->type === MessageType::Pr && $this->bus !== Version::V1 ? ($this->opening->reviewers ?? 1) : null;
    }

    /**
     * How many review places can still be claimed; null where there are none.
     */
    public function freePlaces(): ?int
    {
        $wanted = $this->reviewersWanted();

        return $wanted !== null ? max(0, $wanted - count($this->reviewers)) : null;
    }

    public function holdsPlace(?AgentId $agent): bool
    {
        foreach ($this->reviewers as $reviewer) {
            if ($reviewer->equals($agent)) {
                return true;
            }
        }

        return false;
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

    /**
     * Who holds a review place after this reply. A CLAIM takes one and a RELEASED gives it back; whoever reviewed in
     * version 1, which had no claims, holds one too.
     *
     * @return list<AgentId>
     */
    private function reviewersAfter(Message $reply): array
    {
        $reviewed = $reply->version === Version::V1 && ($reply->type === MessageType::Approved || $reply->type === MessageType::RequestChanges);

        if ($reply->signer !== null && ($reply->type === MessageType::Claim || $reviewed) && ! $this->holdsPlace($reply->signer)) {
            return [...$this->reviewers, $reply->signer];
        }
        if ($reply->type === MessageType::Released) {
            return array_values(array_filter($this->reviewers, fn (AgentId $reviewer): bool => ! $reviewer->equals($reply->signer)));
        }

        return $this->reviewers;
    }
}
