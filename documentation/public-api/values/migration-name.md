# `MigrationName`

`Polunich\Mihratsiia\Core\Migration\Domain\Identity\MigrationName`

the name of a migration, the file name without `.php`, unique within its extension. a versioned one starts with its date, so name order is the order of authoring; a repeatable one starts with `REPEATABLE_PREFIX`

`final readonly class MigrationName`

## constants

- `MAXIMUM_LENGTH = 251`: the 255 bytes that linux takes for the name of a file (`NAME_MAX`), less the 4 of `.php`
- `REPEATABLE_PREFIX = 'R__'`
- `PATTERN = '(?:[0-9]{4}_[0-9]{2}_[0-9]{2}_|R__)[A-Za-z0-9_]+'`: the rule as a bare pattern to embed: no delimiters, anchors or capturing group. it bounds no length, which the two prefixes of different lengths would split
- `RULE = '<yyyy>_<mm>_<dd>_<name>, or R__<name> for a repeatable one, in a-z, A-Z, 0-9 and "_", 251 characters at most'`: the rule in words, for a message that refuses a name

## properties

- `readonly string $value`

## methods

### `equals()`

```php
equals(MigrationName $other): bool
```

parameters:

- `$other`, [`MigrationName`](../values/migration-name.md)
