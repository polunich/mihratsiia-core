# `Explained`

`Polunich\Mihratsiia\Core\Shared\Domain\Failures\Explained`

a failure the core tells the operator why of, in no language (`Reason`): its message is the reason in one line, its code and its values, for a log and for the code that catches it. it is a throwable, so a contract that serves the work of any kind declares the failures that work explains as this, without naming their classes. the core alone implements it: code outside catches it and reads its reason, and implements none, so a minor version may add a method to it

`interface Explained extends Throwable`

this interface is sealed, as [compatibility](../../compatibility.md) tells.

## properties

- [`Reason`](../values/reason.md)` $reason { get; }`
