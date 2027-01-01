# `InvalidSeedFileException`

`Polunich\Mihratsiia\Core\Seed\Domain\Files\InvalidSeedFileException`

a seed file that cannot take part in a run: misnamed, named twice, in a directory that cannot be read, or returning no seed; or one that cannot be created: its extension registers no directory for it, its name is taken, or its path cannot be written. it tells why in no language as well (`Explained`)

`final class InvalidSeedFileException extends RuntimeException implements `[`Explained`](../exceptions/explained.md)

## constants

- `INVALID_NAME = 'seed/seed file misnamed'`: a file whose name breaks the rule of `SeedName`: `path`
- `NAMED_TWICE = 'seed/seed file named twice'`: a name in two directories of the extension: `extension`, `seed`
- `UNREADABLE_DIRECTORY = 'seed/seed directory unreadable'`: a directory of seeds that does not exist or cannot be read: `extension`, `directory`
- `UNKNOWN_FORMAT = 'seed/seed file of unknown format'`: a file that returns no seed: `path`, `type`
- `AMBIGUOUS = 'seed/seed file ambiguous'`: a file whose seed is both a `Seed` and `Batched`: `path`
- `NO_DIRECTORY_FOR_TARGET_KIND = 'seed/extension without seed directory for target kind'`: a file to be created for a kind of target its extension registers no directory of seeds for: `extension`, `targetKind`
- `SEVERAL_DIRECTORIES = 'seed/extension with several seed directories'`: a file to be created for no kind of target in particular, where its extension registers directories of seeds for several: `extension`, `targetKinds`, joined by commas
- `EXISTS = 'seed/seed file exists'`: a file to be created whose name a seed of the extension has, or whose path is taken: `path`, that of the one there
- `UNWRITABLE = 'seed/seed file unwritable'`: a file to be created, or the directory for it, that cannot be written: `path`

## properties

- `readonly `[`Reason`](../values/reason.md)` $reason`
