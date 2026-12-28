# `MigrationCategory`

`Polunich\Mihratsiia\Core\Migration\Domain\Files\MigrationCategory`

how often a migration applies to a target, decided by its name (`MigrationName`): a versioned one once, a repeatable one again whenever its file changes. a repeatable one holds a definition, roles, options, a view, reference data, written so that applying it again is safe. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum MigrationCategory: string`

## cases

- `Versioned = 'versioned'`
- `Repeatable = 'repeatable'`
