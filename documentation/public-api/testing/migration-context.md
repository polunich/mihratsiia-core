# `MigrationContext`

`Polunich\Mihratsiia\Core\Testing\MigrationContext`

makes the context a test hands to a migration it calls, without a run around it: nothing is recorded and no hook fires. the test reads what the migration logged from the context (`Context::messages()`). where wordpress is not loaded the test calls the migration itself; on a database it calls it as a run does (`MigrationCall::run()`)

`final class MigrationContext`

## methods

### `of()`

```php
MigrationContext::of(Target $target): Migration\Domain\Context
```

parameters:

- `$target`, [`Target`](../values/target.md): what the migration is told it runs on

returns [`Migration\Domain\Context`](../writing/migration-domain-context.md)
