# `RepairReport`

`Polunich\Mihratsiia\Core\Ledger\Domain\Repair\RepairReport`

what a repair changed, and what it refused

`final readonly class RepairReport implements `[`Report`](../running/report.md)

## properties

- `readonly list<`[`RepairedMigration`](../running/repaired-migration.md)`> $realignedMigrations`: those whose checksum was made to match the edited file
- `readonly list<`[`RepairedMigration`](../running/repaired-migration.md)`> $deletedMigrations`: those marked deleted, as their file is gone
- `readonly list<`[`ForgottenTarget`](../running/forgotten-target.md)`> $forgottenTargets`: the sites and networks that no longer exist, whose rows it dropped

## methods

### `changedCount()`

```php
changedCount(): int
```

the migrations it realigned or marked deleted, and those it forgot, each once for every site or network that no longer exists

### `failedCount()`

```php
failedCount(): int
```

none: a repair runs no migration

### `refusals()`

```php
refusals(): list<Refusal>
```

the extensions it refused, and the invalid migrations whose files it could not read

returns `list<`[`Refusal`](../running/refusal.md)`>`

### `isComplete()`

```php
isComplete(): bool
```

a repair ignores the time limit, so it is never cut short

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
