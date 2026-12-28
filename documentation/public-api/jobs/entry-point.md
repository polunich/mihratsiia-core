# `EntryPoint`

`Polunich\Mihratsiia\Core\Shared\Domain\Origin\EntryPoint`

where the work came in. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum EntryPoint: string`

## cases

- `Admin = 'admin'`: a signed-in browser session
- `Application = 'application'`: a request authenticated by an application password
- `Cli = 'cli'`
- `Php = 'php'`: a call from code outside the core
- `Automatic = 'automatic'`: the core itself, without an operator (`Trigger`)
