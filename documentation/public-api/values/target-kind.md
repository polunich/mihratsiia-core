# `TargetKind`

`Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind`

what a migration changes, decided by the directory its file sits in, from the widest to the narrowest. a single site is the one site of one network, which is the whole installation. a minor version may add a case, so code outside that matches on one keeps a `default` arm

`enum TargetKind: string`

## cases

- `Installation = 'installation'`: once for the installation: what its networks share, as a table without the prefix of a site
- `Network = 'network'`: once for each network: what the sites of one share, as an option of the network
- `Site = 'site'`: once for each site where the extension is active
