# `ForgetReport`

`Polunich\Mihratsiia\Core\Ledger\Domain\Forget\ForgetReport`

what a forget did with what the ledger keeps of an extension id: dropped the rows of each of its migrations on the network and on its sites and, where no other network has a row of it, those of the installation and its owner, found nothing to drop, or refused, which changes nothing

`final readonly class ForgetReport implements `[`Report`](../running/report.md)

## properties

- `readonly `[`ExtensionId`](../values/extension-id.md)` $extensionId`
- `readonly list<`[`MigrationId`](../values/migration-id.md)`> $forgottenMigrationIds`: the migrations whose rows it dropped
- `readonly `[`Owner`](../values/owner.md)`|null $forgottenOwner`: the owner it dropped, null where none was kept, another network has a row of the extension or it was refused

## methods

### `changedCount()`

```php
changedCount(): int
```

the migrations whose rows it dropped, and the owner, one or none

### `failedCount()`

```php
failedCount(): int
```

none: a forget runs no migration

### `refusals()`

```php
refusals(): list<Refusal>
```

returns `list<`[`Refusal`](../running/refusal.md)`>`

### `isComplete()`

```php
isComplete(): bool
```

a forget runs to its end, with no time limit to cut it short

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
