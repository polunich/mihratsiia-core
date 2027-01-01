# `QueryFailedException`

`Polunich\Mihratsiia\Core\Migration\Domain\Queries\QueryFailedException`

a query that a call into the code of an extension sent failed, and no later query of the call that may change data ran: the call failed, whatever it answered. what it threw after the failure follows from it, and is the previous of this one

`final class QueryFailedException extends RuntimeException`
