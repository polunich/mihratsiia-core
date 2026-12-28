# `QueryFailedException`

`Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryFailedException`

a query a migration sent failed, and no later query of that call into it that may change data ran: the migration failed, whatever it answered. what the call threw after the failure follows from it, and is the previous of this one

`final class QueryFailedException extends RuntimeException`
