# `wp mihratsiia seed create`

creates the file of a new seed of a plugin or theme

writes it in the directory of seeds the extension registers for the kind of target, making the directory where it is missing, and runs nothing: write what the seed fills, then run it.

the seeds of a target run in the order of their names, so a number before the words, as in `10_customers`, gives a seed its place. a run takes each seed from its start every time, so write one that is safe to repeat

```sh
wp mihratsiia seed create <extension> <name> [--target-kind=<kind>]
```

## options

- `<extension>`: the extension id of the plugin or theme, which this site loads
- `<name>`: the file name without `.php`, in a-z, A-Z, 0-9, `_` and `-`
- `[--target-kind=<kind>]`: what it fills: the installation, each network or each site
  - options: `installation`, `network`, `site`

## exit status

- `0`: the file was created
- `1`: no plugin or theme this site loads registers the id, it registers no directory of seeds for the kind of target, or several where none is named, a directory of it is there and cannot be read, the name breaks its rule or is taken, the file could not be written, or the command could not start: the line above tells why

## examples

```sh
wp mihratsiia seed create shop 10_customers
wp mihratsiia seed create shop 20_orders --target-kind=site
```
