# `Target`

`Polunich\Mihratsiia\Core\Migration\Domain\Targets\Target`

what one application of a migration changes: the installation as a whole, one network, or one site

`final readonly class Target`

## properties

- `readonly `[`NetworkId`](../values/network-id.md)`|null $networkId`: the network it is, null for the installation and for a site
- `readonly `[`SiteId`](../values/site-id.md)`|null $siteId`: the site it is, null for the installation and for a network

## methods

### `installation()`

```php
Target::installation(): Target
```

the installation as a whole, whatever its networks

returns [`Target`](../values/target.md)

### `network()`

```php
Target::network(NetworkId $networkId): Target
```

one network as a whole; a single site is the one site of the network 1

parameters:

- `$networkId`, [`NetworkId`](../values/network-id.md)

returns [`Target`](../values/target.md)

### `site()`

```php
Target::site(SiteId $siteId): Target
```

parameters:

- `$siteId`, [`SiteId`](../values/site-id.md)

returns [`Target`](../values/target.md)

### `isSite()`

```php
isSite(): bool
```

whether it is a site, and neither a network nor the installation

### `kind()`

```php
kind(): TargetKind
```

returns [`TargetKind`](../values/target-kind.md)

### `label()`

```php
label(): string
```

`installation`, `network <id>` or `site <id>`
