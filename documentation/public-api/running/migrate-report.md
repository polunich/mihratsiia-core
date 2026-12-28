# `MigrateReport`

`Polunich\Mihratsiia\Core\Ledger\Domain\Migrate\MigrateReport`

what a migrate run did: an outcome per migration and target it touched, its refusals, and whether it completed

`final readonly class MigrateReport implements `[`Report`](../running/report.md)

## properties

- `readonly `[`RunId`](../values/run-id.md)` $runId`

## methods

### `changedCount()`

```php
changedCount(): int
```

the migrations it applied

### `isComplete()`

```php
isComplete(): bool
```

false when the time limit stopped the migrate run before every outstanding migration was applied

### `hasProgressed()`

```php
hasProgressed(): bool
```

### `conclusion()`

```php
conclusion(): Conclusion
```

an error where a migration failed, a warning where an extension or a migration was refused, a success otherwise

returns [`Conclusion`](../jobs/conclusion.md)

### `outcomes()`

```php
outcomes(): list<Outcome>
```

what each migration came to on each target the run reached, in the order it recorded them

returns `list<`[`Outcome`](../running/outcome.md)`>`

### `outcomesWith()`

```php
outcomesWith(Result $result): list<Outcome>
```

the outcomes that came to one result

parameters:

- `$result`, [`Result`](../running/result.md)

returns `list<`[`Outcome`](../running/outcome.md)`>`

### `failedCount()`

```php
failedCount(): int
```

the migrations that failed

### `refusals()`

```php
refusals(): list<Refusal>
```

what the run would not touch, and why

returns `list<`[`Refusal`](../running/refusal.md)`>`
