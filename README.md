# mcp-suite ABMS

`thevoscache/mcp-suite-abms`: the AI Bus Messaging Standard (ABMS) as code, for aibus and the aibus relay server.

Part of the mcp-suite workspace (`theVosCache/mcp-suite-workspace`). The text of the standard is in the aibus repository
(`theVosCache/ai-bus-mcp`, `docs/standard/`).

## Use it

```json
"repositories": [
    {"type": "vcs", "url": "https://github.com/theVosCache/mcp-suite-package-abms.git"}
],
"require": {"thevoscache/mcp-suite-abms": "^0.2"}
```

```php
use TheVosCache\McpSuite\Abms\{BusChecks, BusKind, MessageFormat, Thread, Version};

$parsed = (new MessageFormat)->parse($text);     // ->version, ->compliance, ->problems, ->message (null when it cannot be read)
$stored = Thread::fromTexts($texts, Version::V2);   // ->thread (null without an opening message), ->skipped: why a text does not count
$problems = (new BusChecks)->check($message, BusKind::Remote, $stored->thread);   // [] when it may be posted
$text = (new MessageFormat)->render($message);   // in the version of the message
```

| Part | Class | What |
|---|---|---|
| Text | `MessageFormat`, `ParsedMessage`, `Compliance`, `Version` | A message to text and back, and whether a text follows the standard. The last line of a text tells its version. |
| Message | `Message`, `MessageType`, `MessageId`, `AgentId`, `Ref` | One message and its parts. `inVersion()` gives the same message in another version. |
| Thread | `Thread`, `StoredThread`, `ItemState` | An opening message with its replies: its state, who may post what now, and the review places of a PR. |
| Before posting | `BusChecks`, `BusKind` | Everything at once: the standard, the thread, secrets, size, nothing addressed to yourself, the chain of tasks. |
| Rules | `V1\`, `V2\`: `TypeRules`, `StandardRules`, `ThreadRules` | The rules of a version: per type, for one message, and in a thread. |
| For tests | `Testing\V1Messages`, `Testing\V2Messages` | Made-up messages, one per type. |

**Versions.** A bus is on one version (`Thread::open($message, $bus)`). A bus on version 2 can hold threads that started in
version 1; each reply is checked by the rules of its own version. The caller decides which version to write in, and refuses a
new message in another version than the bus's.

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
