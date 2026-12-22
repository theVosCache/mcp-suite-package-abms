# mcp-suite ABMS

`thevoscache/mcp-suite-abms`: the AI Bus Messaging Standard (ABMS) as code, for aibus and the aibus relay server.

Part of the mcp-suite workspace (`theVosCache/mcp-suite-workspace`). The text of the standard is in the aibus repository
(`theVosCache/ai-bus-mcp`, `docs/standard/`).

## Use it

```json
"repositories": [
    {"type": "vcs", "url": "https://github.com/theVosCache/mcp-suite-package-abms.git"}
],
"require": {"thevoscache/mcp-suite-abms": "^0.1"}
```

```php
use TheVosCache\McpSuite\Abms\{BusChecks, BusKind, MessageFormat, Thread};

$parsed = (new MessageFormat)->parse($text);        // ->compliance, ->problems, ->message (null when line 1 has no known type)
$thread = Thread::open($opening)->with($reply);     // ->state, ->holder; with() throws when the reply is not allowed
$problems = (new BusChecks)->check($message, BusKind::Remote, $thread);   // [] when it may be posted
$text = (new MessageFormat)->render($message);
```

| Part | Class | What |
|---|---|---|
| Text | `MessageFormat`, `ParsedMessage`, `Compliance` | A message to text and back, and whether a text follows the standard. |
| Message | `Message`, `MessageType`, `MessageId`, `AgentId`, `Ref` | One message and its parts. |
| Thread | `Thread`, `ItemState` | An opening message with its replies: its state, and who may post what now. |
| Before posting | `BusChecks`, `BusKind` | Everything at once: the standard, the thread, secrets, size, nothing addressed to yourself, the chain of tasks. |
| Rules | `V1\TypeRules`, `V1\StandardRules`, `V1\ThreadRules` | The rules of version 1: per type, for one message, and in a thread. |
| For tests | `Testing\V1Messages` | Made-up messages, one per type. |

**Not in here:** storing messages, an API, settings and the limit on posts per hour. Those stay in aibus and the relay.

Version 1 answers exactly as aibus 0.5.0, its faults included. `tests/Fixtures/v1-answers.json` holds what aibus answered to
several hundred texts and threads, and a test compares the package with it.

## Develop

```bash
composer install
./vendor/bin/pest
composer check
```

Tests run on PHP 8.3, 8.4 and 8.5 (CI); `composer.json` pins the platform to 8.3.0, so the lock file only holds packages
that run on 8.3.
