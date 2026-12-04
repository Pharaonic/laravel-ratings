## AI Ready

Laravel Ratings is AI ready. It ships [Laravel Boost](https://laravel.com/docs/boost) resources, so the coding agent in your application (Claude Code, Cursor, Codex, Copilot, Gemini CLI, Junie…) knows how to use the package.

### Install

With Laravel Boost in your application, run:

```bash title="Terminal" no-line-numbers
php artisan boost:install
```

Boost finds the package's resources in `vendor/` and adds them for the agents you choose. After updating the package, refresh them with:

```bash title="Terminal" no-line-numbers
php artisan boost:update
```

### What the Agent Learns

| Resource | Loaded | Covers |
| --- | --- | --- |
| Guideline (`resources/boost/guidelines/core.blade.php`) | In every session | The two traits, `rate()` and its result, comments, scales, aggregates and scopes, events, and the configuration keys |
| Skill `ratings-development` | When the agent works on ratings | Every public method and scope, the configuration, comments, values, the Rating model, events, pitfalls such as key collation and query deletes, and testing |

:::note Boost versions
Boost 2 (Laravel 11.45.3 and later, PHP 8.2 and later) installs the guideline and the skill. Boost 1 (1.8) installs the guideline only. Earlier Laravel 11 releases have no Boost.
:::

:::tip Keep Them Current
Add `@php artisan boost:update --ansi` to your Composer `post-update-cmd` scripts so the agent always matches the installed release.
:::
