# compatibility

## versions

the Mihratsiia core follows Semantic Versioning 2.0.0 from version 1.0.0: a patch version fixes what does not work as promised and changes nothing else, a minor version adds to what is promised and marks what it deprecates, and only a major version breaks what is promised.

what is promised is what the references of the public API, of WP-CLI and of the REST API list, and what this page names. each release is compared with the newest release of its major version before it, so a break shows before it is released.

## what is promised

the classes, interfaces and enums of the public API reference, with their public constants, cases, properties and methods, and the hooks it lists. code outside builds an object of the core with `new` only where the reference lists the constructor: the core hands out most of its objects.

the names and the order of the parameters of every method the reference lists, so code outside may pass them by name.

the file `testing.php` of the package by its path: a test that requires it reaches the types of the public API reference where WordPress is not loaded.

a hook keeps its name and its parameters. a minor version may append a parameter to a hook, which reaches a callback only where it accepts that many arguments.

the commands of the WP-CLI reference with their arguments, their options, the fields of their formatted output and their exit codes.

the addresses of the REST API with their methods and parameters, and the fields of its requests and its responses with their types and their values. a minor version may add to each of them, so a client passes over a field or a value of a response it does not know.

the checksum of a migration file, which the ledger keeps and a baseline entry takes: the SHA-256 of its contents in lowercase hex digits, with `\r\n` hashed as `\n` and a leading byte order mark left out.

the use of the tables by older copies of the core. the sites of an installation share the tables, and each runs the newest copy its own plugins and themes bundle. a copy of a newer minor version that upgrades the tables leaves them usable by every copy that could use them before: that of another site, or the one that runs here again once the plugin with the newer copy is deactivated. only a major version may raise the lowest version of the core that may use the tables, and a copy below it refuses to read and to write them.

## what is not promised

code the references do not list, and whatever is marked `@internal`; the paths of the other files of the package; the tables of the core and their columns; the words of messages and of the output of WP-CLI outside its fields; and the form of the JSON files that hold the pages of this documentation as data.

## implementing and calling

code outside implements the interfaces listed below and calls the rest of the reference. a minor version adds no method to these interfaces and changes no type of their methods, since a class that implements one breaks on either; a new capability comes as an interface of its own.

a sealed interface is implemented by the core alone: code outside catches it or reads it, and a minor version may add a method to it.

the classes of the reference are final: code outside extends none of them, so a minor version may append an optional parameter to their methods, and to no method of an interface code outside implements.

### interfaces code outside may implement

- `Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Adapter`
- `Polunich\Mihratsiia\Core\Migration\Domain\Creation\MigrationWriter`
- `Polunich\Mihratsiia\Core\Migration\Domain\Baselines\Baseline`
- `Polunich\Mihratsiia\Core\Migration\Domain\Migration`
- `Polunich\Mihratsiia\Core\Migration\Domain\Batched`
- `Polunich\Mihratsiia\Core\Migration\Domain\Reversible`
- `Polunich\Mihratsiia\Core\Migration\Domain\BatchedReversible`
- `Polunich\Mihratsiia\Core\Migration\Domain\Conditional`
- `Polunich\Mihratsiia\Core\Seed\Domain\Seed`
- `Polunich\Mihratsiia\Core\Seed\Domain\Batched`

### sealed interfaces

- `Polunich\Mihratsiia\Core\Ledger\Domain\Runs\Reports\Report`
- `Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained`

## sets that grow

an enum of the reference may gain a case in a minor version, so a `match` over it keeps a `default` arm: PHP throws an `UnhandledMatchError` for a value no arm handles.

an enum marked exhaustive keeps its cases within a major version, and a field of WP-CLI marked exhaustive keeps its values.

the codes of a `Reason` grow as well: a minor version may add one, so code that reads a code keeps a branch for one it does not know.

### exhaustive enums

- `Polunich\Mihratsiia\Core\Ledger\Domain\Status\ChecksumState`
- `Polunich\Mihratsiia\Core\Job\Domain\Kinds\Conclusion`
- `Polunich\Mihratsiia\Core\Ledger\Domain\Runs\RunState`

### exhaustive fields of WP-CLI

- `wp mihratsiia migration status`, field `is_outstanding`
- `wp mihratsiia migration status`, field `is_automatic`
- `wp mihratsiia migration status`, field `checksum`
- `wp mihratsiia migration run list`, field `state`
- `wp mihratsiia migration run list`, field `conclusion`
- `wp mihratsiia migration run list`, field `is_complete`
- `wp mihratsiia migration run get`, field `state`
- `wp mihratsiia migration run get`, field `conclusion`
- `wp mihratsiia migration run get`, field `is_complete`
- `wp mihratsiia job list`, field `conclusion`
- `wp mihratsiia job get`, field `conclusion`
- `wp mihratsiia job site list`, field `conclusion`
- `wp mihratsiia site list`, field `is_blocked`
- `wp mihratsiia site list`, field `is_archived`
- `wp mihratsiia site list`, field `is_spam`
- `wp mihratsiia site list`, field `is_deleted`
- `wp mihratsiia site list`, field `is_stale`
- `wp mihratsiia site get`, field `is_blocked`
- `wp mihratsiia site get`, field `is_archived`
- `wp mihratsiia site get`, field `is_spam`
- `wp mihratsiia site get`, field `is_deleted`
- `wp mihratsiia site get`, field `is_stale`
- `wp mihratsiia core-copy list`, field `can_use_tables`

## deprecation

a minor version marks what it deprecates and what replaces it, in the code with `@deprecated` and in the REST API in its reference, and keeps it working; the next major version is the first that may remove it.

## breaks within a major version

a change that breaks code outside for certain, as a method removed or a parameter renamed, waits for the next major version. a minor version makes one only to give back what an earlier release of the same major version promised, where that release broke it by mistake, and its notes name that release.

a change that may break code outside only by what it does with a value, as a wider type of a parameter of a method code outside only calls, is released within a major version with the reason it breaks no code.
