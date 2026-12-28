# `BaselineEntry`

`Polunich\Mihratsiia\Core\Migration\Domain\Baselines\BaselineEntry`

one migration an extension applied on one target before it moved here

`final readonly class BaselineEntry`

## properties

- `readonly `[`MigrationName`](../values/migration-name.md)` $migrationName`
- `readonly `[`Checksum`](../values/checksum.md)`|null $checksum`
- `readonly `[`Target`](../values/target.md)` $target`
- `readonly DateTimeImmutable|null $applicationTime`: when the old runner applied it; null when the old record has none

## methods

### `__construct()`

```php
new BaselineEntry(string $migration, Target $target, string|null $checksum = null, DateTimeImmutable|null $applicationTime = null)
```

parameters:

- `$migration`, `string`: the file name without `.php`
- `$target`, [`Target`](../values/target.md)
- `$checksum`, `string|null`: null to take the file as it is now; the checksum the old record holds, when the file has changed since, so the migration shows as invalid instead of being accepted silently
- `$applicationTime`, `DateTimeImmutable|null`: when the old runner applied it; null when the old record has none

throws:

- `InvalidArgumentException`: when the name or the checksum breaks its rule
