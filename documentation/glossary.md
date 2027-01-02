# glossary

## migrations

what the code of a plugin or a theme changes in the data, and what is known of each change.

- **migration**: a change of the database that a file describes and that is applied to a target, as `2026_01_31_000001_create_orders`.
- **versioned migration**: a migration that is applied to a target once, in the order of the names.
- **repeatable migration**: a migration whose name starts with `R__` and that is applied again whenever its file changes, as one that defines a view.
- **reversible migration**: a migration that a rollback can undo, whole by its `down()` or in steps by its `stepDown()`.
- **batched migration**: a migration applied or undone in steps, which a time limit may stop between two of them and a later run resumes.
- **automatic migration**: the work of a site that applies the migrations of an extension with no operator asking for it, where the code of the extension switched it on.
- **seen code**: the code whose automatic migrations a site has seen to, kept by its fingerprint, so that a request of the same code looks no further.
- **fingerprint**: the digest of the facts a process read, as of the code of a site, by which a later one tells whether any of them has changed.
- **manual migration**: a migration that a run which starts by itself passes over and leaves to an operator, as one that takes long.
- **removed migration**: a migration that its extension no longer ships and declares removed, with the version that removed it.
- **dependency**: a migration that another one needs applied before it, mostly one of another extension, as the code of either extension declares.
- **dependent**: a migration that waits for another one, seen from the one it needs.
- **extension**: the migrations and the seeds that one plugin or theme registers under one id.
- **owner**: the plugin, must-use plugin or theme that an extension belongs to, by where WordPress keeps it.
- **target**: what one application of a migration changes, or one run of a seed fills: the installation as a whole, one network, or one site.
- **target kind**: what a migration is applied once for, or a seed run for: the installation, each network or each site, as the directory of its file tells.
- **state**: where a migration stands on a target, as `pending`, `applied` or `failed`.
- **checksum**: the digest of the contents of a migration file, by which an edit of an applied migration is found.
- **baseline**: the migrations that an extension applied with a runner of its own before, recorded as applied without running.
- **history table**: the table in which another runner kept the migrations it applied, which the core reads as a baseline.
- **ledger**: the record of where each migration stands on each target it reached.
- **skip**: a migration whose condition does not hold on its target, which a migrate run passes over and asks again the next time.
- **planned migration**: a migration that a migrate run would apply, numbered in the order of the run.
- **refusal**: an extension or a migration that a run would not touch, or an extension whose seeds would not be run or a job did not run, with the reason.
- **reason**: why something was refused, not reached or stopped: a code and the values that its words take.

## runs

what changes the ledger, and what each change came to.

- **run**: one execution of one kind on one site that changes the ledger, recorded in the history.
- **migrate**: the kind of run that applies the migrations which are outstanding.
- **rollback**: the kind of run that undoes the migrations one migrate run applied, the last first. a job is rolled back by a rollback of each of its migrate runs, on the sites and then above them.
- **rollback plan**: what a rollback would undo, in its order, and why it would refuse, read before it runs.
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
- **trigger**: what made the core start a job by itself: a new site, or a page load that brought code the site had not seen to.
- **lock**: what one process holds while it changes the ledger or runs seeds, so that no other does either at the same time.

## seeds

data for development, a demonstration or tests, and what came of writing it.

- **seed**: a file that fills the tables of a target with data for development, a demonstration or tests, and that runs only where it is asked for.
- **batched seed**: a seed run in steps, which a time limit may stop between two of them and a later call of the job resumes.
- **seed outcome**: what one seed came to on one target in a job.

## sites and checks

where migrations are applied, and how the state of many sites is known at once.

- **installation**: one WordPress with its database, which holds one network of sites or several.
- **network**: a network of sites as WordPress has it; a single site is the one site of network 1.
- **site**: a site of a network, which WordPress serves by a process of its own.
- **check**: a read of the migrations of a site by a process of that site, which keeps what it found.
- **status summary**: what the last check of a site found, in counts, kept so that a list of sites reads no site.
- **overview**: the migrations of one site or of the network in counts, as they stand while it is read.
- **copy of the core**: the core as one plugin or theme bundles it; of the copies on a site WordPress loads one.
