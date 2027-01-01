# `Trigger`

`Polunich\Mihratsiia\Core\Shared\Domain\Origin\Trigger`

what made the core run on its own. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum Trigger: string`

## cases

- `NewSite = 'new site'`: a site that was created
- `Check = 'check'`: the check a site makes of its own code, which found something to do
