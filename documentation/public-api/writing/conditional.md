# `Conditional`

`Polunich\Mihratsiia\Core\Migration\Domain\Conditional`

a migration that applies to a target only while a condition holds: until it does, a migrate run skips the migration and the next one asks again. a skipped migration is not outstanding: the status and the checks of the site ask the condition as well, until the migration is applied. a `Batched` one is not asked again once its first step ended: paused or stopped by a failure, it goes on from its cursor, whatever its steps made of the condition

`interface Conditional`

## methods

### `isApplicable()`

```php
isApplicable(Migration\Domain\Context $context): bool
```

whether the migration applies to the target the context tells of, as the target stands now. every run, check and read of the status asks it, so it must change nothing and answer fast. where it throws, the migration counts as outstanding, and the migrate run that asks it records the migration failed

parameters:

- `$context`, [`Migration\Domain\Context`](../writing/migration-domain-context.md)
