# mcp-suite ABMS

`thevoscache/mcp-suite-abms`: the AI Bus Messaging Standard (ABMS) as code, for aibus and the aibus relay server.

Part of the mcp-suite workspace (`theVosCache/mcp-suite-workspace`). The text of the standard is in the aibus repository
(`theVosCache/ai-bus-mcp`, `docs/standard/`).

## Develop

```bash
composer install
./vendor/bin/pest
composer check
```

Tests run on PHP 8.3, 8.4 and 8.5 (CI); `composer.json` pins the platform to 8.3.0, so the lock file only holds packages
that run on 8.3.
