# `Reason`

`Polunich\Mihratsiia\Core\Shared\Domain\Failures\Reason`

why something was refused, not reached or stopped, in no language: a code the class that tells it owns, qualified by the namespace of its owner (`QualifiedName`), and the values its words take. the words are chosen where it is shown, in the language of whoever reads it, so a reason kept in a table reads in the language of each later reader. the codes are an open set: a minor version may add one, so code outside that reads a code keeps a branch for a code it does not know

`final readonly class Reason`

## constants

- `FAILED = 'platform/failed'`: code that failed as a program fails, an error of PHP or of the database: `detail`, as it was thrown

## properties

- `readonly string $code`: what happened, a constant of the class that tells it, a qualified name
- `readonly array<string, string|int> $parameters`: the values its words take, by name; text a program wrote, such as the message of an error of PHP or of the database, stays as written
