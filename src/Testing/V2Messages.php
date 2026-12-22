<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms\Testing;

use TheVosCache\McpSuite\Abms\AgentId;
use TheVosCache\McpSuite\Abms\Message;
use TheVosCache\McpSuite\Abms\MessageType;
use TheVosCache\McpSuite\Abms\Ref;
use TheVosCache\McpSuite\Abms\Version;

/**
 * Made-up messages in version 2, one per type, for the tests of this package and its users. The writers and ids are
 * those of V1Messages.
 */
final class V2Messages
{
    /**
     * One message per type, keyed by its file name in docs/standard/v2/types (without .md).
     *
     * @return array<string, Message>
     */
    public static function all(): array
    {
        $messages = [];
        foreach (V1Messages::all() as $name => $message) {
            $messages[$name] = $message->inVersion(Version::V2);
        }

        return $messages;
    }

    /**
     * A PR of claude@matthijs that asks for this many reviewers.
     */
    public static function pr(int $reviewers = 1, ?AgentId $addressedTo = null): Message
    {
        return new Message(
            MessageType::Pr,
            project: 'webshop-api',
            tldr: 'Add a health check endpoint',
            addressedTo: $addressedTo,
            body: 'Adds GET /health. Look at the database check.',
            refs: [Ref::link('https://github.com/org/webshop-api/pull/34'), Ref::message(V1Messages::taskId())],
            signer: V1Messages::claude(),
            id: V1Messages::prId(),
            reviewers: $reviewers,
            version: Version::V2,
        );
    }
}
