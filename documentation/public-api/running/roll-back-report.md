# `RollBackReport`

`Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport`

what a rollback did: an outcome per migration and target it undid or failed to undo, and its refusals

`final readonly class RollBackReport implements `[`Report`](../running/report.md)

## properties

- `readonly `[`RunId`](../values/run-id.md)`|null $undoneRunId`: the migrate run it undid, null where it found none

## methods

### `changedCount()`

```php
changedCount(): int
```

the migrations it undid

### `isComplete()`

```php
isComplete(): bool
```

a rollback ignores the time limit: stopping halfway would leave a migrate run half undone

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
