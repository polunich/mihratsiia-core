# `NewMigration`

`Polunich\Mihratsiia\Core\Migration\Domain\Creation\NewMigration`

a migration whose file is about to be written (`MigrationWriter`)

`final readonly class NewMigration`

## properties

- `readonly `[`MigrationCategory`](../values/migration-category.md)` $category`: how often it applies, as its name says
- `readonly `[`MigrationId`](../values/migration-id.md)` $id`
- `readonly `[`TargetKind`](../values/target-kind.md)` $targetKind`: what it applies to
- `readonly bool $isReversible`: whether its file has a `down()`
