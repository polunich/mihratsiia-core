# `Seed\Domain\Context`

`Polunich\Mihratsiia\Core\Seed\Domain\Context`

what a seed is told about the one run of it. for a site target the runner has already switched to that site, so `$wpdb->prefix` and the options are the site's; a seed reads its site from here, never from state its plugin or theme computed while loading for another site. a text is translated to the language the site is set to, not to that of the user who started the job

`final class Context`

## properties

- `readonly `[`Target`](../values/target.md)` $target`

## methods

### `log()`

```php
log(string $message): void
```

keeps a line the seed logs with its outcome, as long as its job. no export or erasure of personal data reaches it, so a line names no person

### `messages()`

```php
messages(): list<string>
```

the lines the seed logged so far, in their order
