# `OwnerKind`

`Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind`

what an extension belongs to: the kind of code that registers it, as wordpress loads it. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum OwnerKind: string`

## cases

- `MustUsePlugin = 'must-use plugin'`
- `Plugin = 'plugin'`
- `Theme = 'theme'`
