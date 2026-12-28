# `NetworkId`

`Polunich\Mihratsiia\Core\Shared\Domain\Sites\NetworkId`

the id wordpress gives a network of sites. an installation holds one network, or several, each with its own sites, options and administrators; a single site counts as the one site of the network 1

`final readonly class NetworkId`

## properties

- `readonly int $value`

## methods

### `__construct()`

```php
new NetworkId(int $value)
```

throws:

- `InvalidArgumentException`: when the value is below `MINIMUM`

### `equals()`

```php
equals(NetworkId $other): bool
```

parameters:

- `$other`, [`NetworkId`](../values/network-id.md)
