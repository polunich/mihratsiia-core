# glossary

## migrations

what the code of a plugin or a theme changes in the data, and what is known of each change.

- **migration**: a change of the database that a file describes and that is applied to a target, as `2026_01_31_000001_create_orders`.
- **versioned migration**: a migration that is applied to a target once, in the order of the names.
- **repeatable migration**: a migration whose name starts with `R__` and that is applied again whenever its file changes, as one that defines a view.
- **batched migration**: a migration applied in steps, which a time limit may stop between two of them and a later run resumes.
- **extension**: the migrations that one plugin or theme registers under one id.
- **owner**: the plugin, must-use plugin or theme that an extension belongs to, by where WordPress keeps it.
- **target**: what one application of a migration changes: the installation as a whole, one network, or one site.
- **state**: where a migration stands on a target, as `pending`, `applied` or `failed`.
- **checksum**: the digest of the contents of a migration file, by which an edit of an applied migration is found.
- **baseline**: the migrations that an extension applied with a runner of its own before, recorded as applied without running.
- **ledger**: the record of where each migration stands on each target it reached.
- **refusal**: an extension or a migration that a run would not touch, with the reason.
- **reason**: why something was refused, not reached or stopped: a code and the values that its words take.

## runs

what changes the ledger, and what each change came to.

- **run**: one execution of one kind on one site that changes the ledger, recorded in the history.
- **migrate**: the kind of run that applies the migrations which are outstanding.
- **rollback**: the kind of run that undoes the migrations one migrate run applied, the last first.
- **repair**: the kind of run that accepts the edit of an applied migration, marks one deleted whose file is gone and forgets the sites and networks that no longer exist.
- **hand-over**: the kind of run that records the owner of an extension id or gives the id to another owner.
- **forget**: the kind of run that drops what the ledger keeps of an extension id.
- **outcome**: what one migration came to on one target in a run.
- **conclusion**: what a run, a site or a job came to in one word: `success`, `warning` or `error`.
- **history**: the jobs and the runs that are kept until the job is deleted.

## jobs

the work asked of one site or of many, and how it goes on.

- **job**: the work of one kind that a person, code or the core itself asked of the sites that a filter keeps.
- **site of a job**: a site that a job reached, with what the job came to there.
- **migration counts**: how many migrations the runs of a job changed, failed and refused, on one site or over all of them.
- **step**: the part of a job that one call performs: the work of one site.
- **entry point**: where work was asked from, as a signed-in session of a browser, WP-CLI or the code of a plugin.
- **trigger**: what made the core start a job by itself, as a new site.
- **lock**: what one process holds while it changes the ledger, so that no other changes it at the same time.

## sites and checks

where migrations are applied, and how the state of many sites is known at once.

- **installation**: one WordPress with its database, which holds one network of sites or several.
- **network**: a network of sites as WordPress has it; a single site is the one site of network 1.
- **site**: a site of a network, which WordPress serves by a process of its own.
- **check**: a read of the migrations of a site by a process of that site, which keeps what it found.
- **status summary**: what the last check of a site found, in counts, kept so that a list of sites reads no site.
- **overview**: the migrations of one site or of the network in counts, as they stand while it is read.
- **copy of the core**: the core as one plugin or theme bundles it; of the copies on a site WordPress loads one.
