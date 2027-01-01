<?php

/**
 * mihratsiia: versioned migrations for wordpress plugins and themes
 * Copyright (C) 2026  polunich
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program; if not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

// the message of an exception is plain text, which escaping as HTML would alter
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace Polunich\Mihratsiia\Core\Ledger\Domain\Registrations;

use InvalidArgumentException;
use LogicException;
use Polunich\Mihratsiia\Core\Ledger\Domain\Baselines\PendingBaseline;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Declarations\Declarations;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InstalledCode;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\InvalidExtensionException;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\Owner;
use Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Owners\OwnerKind;
use Polunich\Mihratsiia\Core\Migration\Domain\Identity\ExtensionId;
use Polunich\Mihratsiia\Core\Migration\Domain\Targets\TargetKind;

/**
 * what the code of a site registers for one extension, as a check
 * of the site found it: what the code of that site alone can tell,
 * kept so that any process reads where the extension stands on the targets
 * above the sites. it holds no path a deploy changes: the code is named
 * as its owner, and its directories from the directory of that owner
 *
 * @internal
 */
final readonly class Registration
{
    /**
     * the digest of a registration, as PHP's `hash()` names it
     */
    private const string ALGORITHM = 'sha256';

    /**
     * the length of the digest in hex digits
     */
    public const int DIGEST_LENGTH = 64;

    /**
     * @var array<value-of<TargetKind>, string> the directory registered
     *                                          for each kind of target,
     *                                          in the order of the kinds: named
     *                                          from the directory of the owner,
     *                                          absolute where no owner is known
     */
    public array $directories;

    /**
     * what the extension declares of its migrations beside their files
     */
    public Declarations $declarations;

    /**
     * @param array<value-of<TargetKind>, string> $directories
     * @param array<array-key, string|null> $after
     * @param array<array-key, bool> $neededExtensions
     */
    private function __construct(
        public ExtensionId $extensionId,
        public OwnerKind $ownerKind,
        /**
         * the code the extension belongs to, null where nothing
         * of its kind is installed at the path its factory took
         */
        public ?Owner $owner,
        /**
         * the path the factory of the extension took,
         * kept where no owner is known
         */
        public ?string $path,
        public Activation $activation,
        array $directories,
        /**
         * @var array<array-key, string|null> by the id of each extension
         *                                    this one runs after, the digest
         *                                    of that extension's registration
         *                                    on the same site,
         *                                    null where the site registers none
         */
        public array $after,
        /**
         * what a check keeps of the baseline (`PendingBaseline::kept()`),
         * or that it could not be read; null once the ledger holds a row
         * of the extension, and where it has no baseline
         */
        public ?PendingBaseline $baseline,
        ?Declarations $declarations,
        /**
         * @var array<array-key, bool> by the id of each other extension
         *                             a migration of this one needs one of
         *                             (`Extension::withDependencies()`),
         *                             whether the site registers it:
         *                             only a site that registers both
         *                             can apply the migration
         */
        public array $neededExtensions,
    ) {
        if (null === $owner && Activation::Network === $activation) {
            throw new InvalidArgumentException(
                'code that is not installed runs on no network',
            );
        }

        $ordered = [];

        foreach (TargetKind::cases() as $kind) {
            if (isset($directories[$kind->value])) {
                $ordered[$kind->value] = $directories[$kind->value];
            }
        }

        // what every extension holds (`Extension`), so that a registration
        // always names one (`extension()`)
        if ([] === $ordered || in_array('', $ordered, true)) {
            throw new InvalidArgumentException(
                'a registration names a directory, and none that is empty',
            );
        }

        if (array_key_exists($extensionId->value, $after)) {
            throw new InvalidArgumentException(
                'an extension runs after others, not after itself',
            );
        }

        $this->directories  = $ordered;
        $this->declarations = $declarations ?? Declarations::none();
    }

    /**
     * @param array<value-of<TargetKind>, string> $directories each named from
     *                                                         the directory
     *                                                         of the owner
     * @param array<array-key, string|null> $after
     * @param Declarations|null $declarations null where the code
     *                                        declares nothing
     * @param array<array-key, bool> $neededExtensions
     *
     * @throws InvalidArgumentException when no directory is named
     *                                  or one is empty, or the extension
     *                                  is said to run after itself
     */
    public static function ofOwner(
        ExtensionId $extensionId,
        Owner $owner,
        Activation $activation,
        array $directories,
        array $after,
        ?PendingBaseline $baseline,
        ?Declarations $declarations = null,
        array $neededExtensions = [],
    ): self {
        return new self(
            $extensionId,
            $owner->kind,
            $owner,
            null,
            $activation,
            $directories,
            $after,
            $baseline,
            $declarations,
            $neededExtensions,
        );
    }

    /**
     * the registration of code that is not installed as its kind
     * at the path its factory took
     *
     * @param array<value-of<TargetKind>, string> $directories each absolute
     * @param array<array-key, string|null> $after
     * @param Declarations|null $declarations null where the code
     *                                        declares nothing
     * @param array<array-key, bool> $neededExtensions
     *
     * @throws InvalidArgumentException when the code is said
     *                                  to run on the whole network,
     *                                  which is known of installed code alone;
     *                                  when no directory is named
     *                                  or one is empty, or the extension
     *                                  is said to run after itself
     */
    public static function ofUninstalledCode(
        ExtensionId $extensionId,
        OwnerKind $kind,
        string $path,
        Activation $activation,
        array $directories,
        array $after,
        ?PendingBaseline $baseline,
        ?Declarations $declarations = null,
        array $neededExtensions = [],
    ): self {
        return new self(
            $extensionId,
            $kind,
            null,
            $path,
            $activation,
            $directories,
            $after,
            $baseline,
            $declarations,
            $neededExtensions,
        );
    }

    /**
     * the extension as the code registered it, named by where that code
     * is found as it is asked: its directories from the directory
     * of its owner, or as kept where no owner is known. it carries
     * neither the adapter nor the baseline of the code
     */
    public function extension(InstalledCode $installedCode): Extension
    {
        $after = [];

        // PHP keeps an id of digits alone as an integer key
        foreach (array_keys($this->after) as $id) {
            $after[] = new ExtensionId((string) $id);
        }

        if (null === $this->owner) {
            return $this->extensionAt(
                (string) $this->path,
                $this->directories,
                $after,
            );
        }

        $directories = [];

        foreach ($this->directories as $kind => $directory) {
            $directories[$kind] = $installedCode->absoluteDirectory(
                $this->owner,
                $directory,
            );
        }

        return $this->extensionAt(
            $installedCode->path($this->owner),
            $directories,
            $after,
        );
    }

    /**
     * the digest of everything the registration holds:
     * two sites whose code registers the extension alike give the same one
     * (`PendingBaseline::facts()` tells what of a baseline may differ)
     *
     * @return string `DIGEST_LENGTH` lowercase hex digits
     */
    public function digest(): string
    {
        $facts = [
            'extension ' . $this->extensionId->value,
            $this->codeFact(),
            'activation ' . $this->activation->value,
        ];

        foreach ($this->directories as $kind => $directory) {
            $facts[] = 'directory ' . $kind . ' ' . base64_encode($directory);
        }

        foreach ($this->after as $id => $digest) {
            // PHP keeps an id of digits alone as an integer key
            $facts[] = 'after ' . (string) $id . ' ' . ($digest ?? '-');
        }

        array_push($facts, ...$this->declarations->facts());

        foreach ($this->neededExtensions as $id => $isRegistered) {
            // PHP keeps an id of digits alone as an integer key
            $facts[] = implode(
                ' ',
                ['needed', (string) $id, $isRegistered ? 'registered' : '-'],
            );
        }

        array_push($facts, ...$this->baseline?->facts() ?? []);

        return hash(self::ALGORITHM, implode("\n", $facts));
    }

    /**
     * @param array<value-of<TargetKind>, string> $directories
     * @param list<ExtensionId> $after
     */
    private function extensionAt(
        string $path,
        array $directories,
        array $after,
    ): Extension {
        try {
            return Extension::of(
                $this->extensionId,
                $this->ownerKind,
                $path,
                $directories,
                $after,
            )->declaring($this->declarations);
        } catch (InvalidExtensionException $exception) {
            // the constructor holds what an extension checks
            throw new LogicException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * the code as the digest tells it: its owner, or the kind and the path
     * its factory took where it has none
     */
    private function codeFact(): string
    {
        if (null === $this->owner) {
            return 'code ' . $this->ownerKind->value . ' '
                . base64_encode((string) $this->path);
        }

        return 'owner ' . $this->ownerKind->value . ' '
            . base64_encode($this->owner->location);
    }
}
