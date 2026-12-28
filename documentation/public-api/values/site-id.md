# `SiteId`

`Polunich\Mihratsiia\Core\Shared\Domain\Sites\SiteId`

the `blog_id` wordpress gives a site

`final readonly class SiteId`

## properties

- `readonly int $value`

## methods

### `__construct()`

```php
new SiteId(int $value)
```

throws:

- `InvalidArgumentException`: when the value is below `MINIMUM`

### `equals()`

```php
equals(SiteId $other): bool
```

parameters:

- `$other`, [`SiteId`](../values/site-id.md)
