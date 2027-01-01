# `RollBackReport`

`Polunich\Mihratsiia\Core\Ledger\Domain\RollBack\RollBackReport`

what a rollback did: an outcome per migration and target it undid, paused at or failed to undo, its refusals, and whether it completed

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

false when the time limit stopped the rollback before every migration of the migrate run was undone: a rollback of the same run goes on with what is left. a step of the rollback of a whole job is not complete either while a run of the job is left to undo on its site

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
