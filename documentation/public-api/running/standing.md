# `Standing`

`Polunich\Mihratsiia\Core\App\Domain\Standing`

what the selection made of a copy of the core

`enum Standing: string`

## cases

- `Selected = 'selected'`: the copy that runs: its classes are the core's in this process
- `Prefixed = 'prefixed'`: a tool moved its classes into another namespace, so it never runs: a site runs the core under its own namespace alone
- `NeedsNewerPhp = 'needs a newer php'`
- `NeedsNewerWordPress = 'needs a newer wordpress'`
- `Superseded = 'superseded'`: the site can run it, and runs a copy of a version as new or newer
- `RegisteredLate = 'registered late'`: newer than the copy that runs, registered after the selection, as a plugin is on the request that activates it; it is selected on the next request
