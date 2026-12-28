# `Report`

`Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\Report`

what a run of any kind reports: what it changed and the migrations that failed, what it refused, the conclusion of both, and whether it went through everything it had to

`interface Report`

this interface is sealed, as [compatibility](../../compatibility.md) tells.

## methods

### `changedCount()`

```php
changedCount(): int
```

what the run changed: the migrations applied by a migrate run on its targets, undone by a rollback, realigned, marked deleted or forgotten by a repair or forgotten by a forget, and the owner of an extension a hand-over recorded or handed over, or a forget dropped

### `failedCount()`

```php
failedCount(): int
```

the migrations that failed, or whose undoing did

### `refusals()`

```php
refusals(): list<Refusal>
```

returns `list<`[`Refusal`](../running/refusal.md)`>`

### `conclusion()`

```php
conclusion(): Conclusion
```

an error where a migration failed, a warning where an extension or a migration was refused, a success otherwise

returns [`Conclusion`](../jobs/conclusion.md)

### `isComplete()`

```php
isComplete(): bool
```

false where a time limit stopped the run with work left

### `hasProgressed()`

```php
hasProgressed(): bool
```

whether the run moved its work on, by a change or by a step of a batched migration: one that a time limit stopped before it did would do no better run again within the same limit
