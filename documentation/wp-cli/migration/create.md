# `wp mihratsiia migration create`

creates the file of a new migration of a plugin or theme

writes it in the directory the extension registers for the kind of target, making the directory where it is missing, and runs nothing: write what the migration does, then migrate. the file is of the core's own format, or of the one the adapter of the extension writes.

the name of a migration is its place in the order they apply in, so the core puts the day in UTC and a number before the words: `2026_01_31_000001_create_orders`, after every migration the extension has or declares removed. a repeatable migration, which applies again whenever its file changes, is `R__` and the words.

where the extension registers a directory for one kind of target alone, the migration applies to that kind; where it does for several, `--target-kind` names one. `--reversible` gives the migration a `down()`, which a rollback runs; a rollback leaves a repeatable one applied, so that one has none

```sh
wp mihratsiia migration create <extension> <name> [--target-kind=<kind>] [--repeatable] [--reversible]
```

## options

- `<extension>`: the extension id of the plugin or theme, which this site loads
- `<name>`: what the migration does, in a-z, A-Z, 0-9 and `_`, as `create_orders`
- `[--target-kind=<kind>]`: what it applies once for: the installation, each network or each site
  - options: `installation`, `network`, `site`
- `[--repeatable]`: create one that applies again whenever its file changes
- `[--reversible]`: give the migration a `down()`

## exit status

- `0`: the file was created
- `1`: no plugin or theme this site loads registers the id, it registers no directory for the kind of target, or several where none is named, a directory of it is there and cannot be read, the name breaks its rule or is taken, `--repeatable` comes with `--reversible`, the file could not be written, or the command could not start: the line above tells why

## examples

```sh
wp mihratsiia migration create shop create_orders
wp mihratsiia migration create shop add_totals --target-kind=site
wp mihratsiia migration create shop add_notes --reversible
wp mihratsiia migration create shop roles --repeatable
```
