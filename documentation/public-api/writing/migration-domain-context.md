# `Migration\Domain\Context`

`Polunich\Mihratsiia\Core\Migration\Domain\Context`

what a migration is told about the one application it performs. for a site target the runner has already switched to that site, so `$wpdb->prefix` and the options are the site's; a migration reads its site from here, never from state its plugin or theme computed while loading for another site. a text is translated to the language the site is set to, not to that of the user who started the run

`final class Context`

## properties

- `readonly `[`MigrationId`](../values/migration-id.md)` $migrationId`
- `readonly `[`Target`](../values/target.md)` $target`

## methods

### `log()`

```php
log(string $message): void
```

keeps a line the migration logs in this application and publishes it as it is logged. the history keeps the line with the outcome of the run, as long as the run; no export or erasure of personal data reaches it, so a line names no person

throws:

- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of the line throws; a migration lets it through

### `messages()`

```php
messages(): list<string>
```

the lines the migration logged so far, in their order
