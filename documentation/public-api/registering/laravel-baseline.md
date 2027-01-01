# `Laravel\Baseline`

`Polunich\Mihratsiia\Core\Migration\Infrastructure\Laravel\Baseline`

names the table a baseline is read from: the one laravel's migrator keeps the migrations it ran in, for an extension that leaves that migrator (`Extension::withBaseline()`). the migrator makes its table under the prefix of its connection, so the factory tells which prefix that was and what a row of the table stands for

`final class Baseline`

## methods

### `ofEachSite()`

```php
Laravel\Baseline::ofEachSite(string $table = self::TABLE): HistoryTable
```

the connection had the prefix of the site it ran on: each site has a table of its own, under the prefix of that site, and a row tells of the site of its table

parameters:

- `$table`, `string`: the name of the table without the prefix, as the configuration of the migrator names it: `migrations` where it names none

returns [`HistoryTable`](../registering/history-table.md)

throws:

- `InvalidArgumentException`: when the name is empty

### `ofNetwork()`

```php
Laravel\Baseline::ofNetwork(string $table = self::TABLE): HistoryTable
```

the connection had the prefix of the installation, and the migrator ran for the whole network: its table tells of the network. every network of the installation reads the same rows

parameters:

- `$table`, `string`: the name of the table without the prefix, as the configuration of the migrator names it: `migrations` where it names none

returns [`HistoryTable`](../registering/history-table.md)

throws:

- `InvalidArgumentException`: when the name is empty

### `ofInstallation()`

```php
Laravel\Baseline::ofInstallation(string $table = self::TABLE): HistoryTable
```

the connection had the prefix of the installation, and the migrator ran for the whole installation: its table tells of it

parameters:

- `$table`, `string`: the name of the table without the prefix, as the configuration of the migrator names it: `migrations` where it names none

returns [`HistoryTable`](../registering/history-table.md)

throws:

- `InvalidArgumentException`: when the name is empty
