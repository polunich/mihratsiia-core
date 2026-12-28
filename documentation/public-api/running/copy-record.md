# `CopyRecord`

`Polunich\Mihratsiia\Core\App\Presentation\PublicApi\CopyRecord`

a copy of the core on the site, read once: what the selection made of it and whether it is as new as the tables need, as the REST API and WP-CLI show it

`final readonly class CopyRecord`

## properties

- `readonly string $version`
- `readonly `[`Standing`](../running/standing.md)` $standing`
- `readonly string $directory`: where the copy is, inside the plugin or theme that bundles it
- `readonly string $namespace`: the namespace of its classes, another where a tool prefixed them
- `readonly string $requiredPhpVersion`
- `readonly string $requiredWordPressVersion`
- `readonly bool $canUseTables`: false for a copy older than the lowest version of the core the tables of the installation need: where the site runs it, the core refuses to use them; true for any other copy, and for every copy where no tables were made
