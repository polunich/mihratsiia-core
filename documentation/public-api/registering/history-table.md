# `HistoryTable`

`Polunich\Mihratsiia\Core\Migration\Domain\Baselines\HistoryTable`

the table in which another runner kept the migrations it applied, for an extension that leaves that runner: what the table names is taken as applied and not run again. the table is read each time it is needed until the extension has a record of its own here, and never after. where each site has a table, a site reads its own alone, and the first migrate run of the network reads those of all its sites and records them. of its rows, those count that name a migration the extension ships or declares removed, of the kind of target the table stands for: a runner may keep the migrations of several plugins in one table. a migration the table names more than once counts once, applied at the earliest time its rows tell. a table is declared by the class of its runner

`final readonly class HistoryTable`
