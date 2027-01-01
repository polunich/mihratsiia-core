# `WpMigrations\Baseline`

`Polunich\Mihratsiia\Core\Migration\Infrastructure\WpMigrations\Baseline`

names the table a baseline is read from: the one the runner of `deliciousbrains/wp-migrations` keeps the migrations it ran in, for an extension that leaves that runner (`Extension::withBaseline()`). the runner makes its table under the prefix of the site it runs on, so the factory tells what a row of the table stands for

`final class Baseline`

## methods

### `ofEachSite()`

```php
WpMigrations\Baseline::ofEachSite(string $table = self::TABLE): HistoryTable
```

the runner ran on each site: each site has a table of its own, under the prefix of that site, and a row tells of the site of its table

parameters:

- `$table`, `string`: the name of the table without the prefix: `dbrns_migrations` unless code of the site gave the runner another

returns [`HistoryTable`](../registering/history-table.md)

throws:

- `InvalidArgumentException`: when the name is empty

### `ofNetwork()`

```php
WpMigrations\Baseline::ofNetwork(string $table = self::TABLE): HistoryTable
```

the runner ran on the main site alone, for the whole network: the table under the prefix of the installation tells of the network. every network of the installation reads the same rows

parameters:

- `$table`, `string`: the name of the table without the prefix: `dbrns_migrations` unless code of the site gave the runner another

returns [`HistoryTable`](../registering/history-table.md)

throws:

- `InvalidArgumentException`: when the name is empty

### `ofInstallation()`

```php
WpMigrations\Baseline::ofInstallation(string $table = self::TABLE): HistoryTable
```

the runner ran on the main site alone, for the whole installation: the table under the prefix of the installation tells of it

parameters:

- `$table`, `string`: the name of the table without the prefix: `dbrns_migrations` unless code of the site gave the runner another

returns [`HistoryTable`](../registering/history-table.md)

throws:

- `InvalidArgumentException`: when the name is empty
