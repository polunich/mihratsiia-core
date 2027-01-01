# `MigrationCall`

`Polunich\Mihratsiia\Core\Testing\MigrationCall`

runs one call into a migration in a test as a migrate run or a rollback runs it: `up()`, `down()`, `step()`, `stepDown()` or `isApplicable()`. the call runs at the site of the target, or at that of the process where the target is above the sites, and throws where a query of it fails (`Migration`). nothing is recorded: no row of the ledger, no run, and no lock is taken, so the status tells nothing of the call. it needs the database: wordpress is loaded and the core has booted

`final class MigrationCall`

## methods

### `run()`

```php
MigrationCall::run(Context $context, callable(Context): T $call): T
```

parameters:

- `$context`, [`Context`](../writing/migration-domain-context.md): the context of the call, which names the target (`MigrationContext::of()`)
- `$call`, `callable(`[`Context`](../writing/migration-domain-context.md)`): T`: is handed the context: `$migration->up(...)`

returns `T`: what the call returned

throws:

- [`QueryFailedException`](../exceptions/query-failed-exception.md): when a query of the call failed
- `LogicException`: where wordpress is not loaded
