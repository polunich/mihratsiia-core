# `wp mihratsiia migration hand-over`

hands an extension id over to the code that registers it on this site

the ledger keeps one owner to each extension id for the installation: the plugin, must-use plugin or theme whose code first wrote its rows. code that registers the id from another directory is refused while that owner is installed, two products sharing one id, and while it is gone, until this command names the code active on this site its owner. run it only once you know that code is the same product, moved: the rows the owner applied become its own. an id with no owner kept gets that code as its owner; an id that already belongs to it is left as it is

```sh
wp mihratsiia migration hand-over <extension> [--wait=<seconds>]
```

## options

- `<extension>`: the extension id the plugin or theme registers
- `[--wait=<seconds>]`: how long to wait for another process to let go of the lock
  - default: `0`

## exit status

- `0`: the id was handed over to the code on this site, or recorded as its own, or already belonged to it
- `1`: no code on this site registers the id, its code is not installed, the owner kept is installed, the lock is held elsewhere, the site was not reached or failed, the job was stopped, or the command could not start: the lines above tell why

## examples

```sh
wp --url=example.org/ mihratsiia migration hand-over gallery
```
