<?php

declare(strict_types=1);

namespace App\Domain\Feedback;

/**
 * The app version attached to feedback reports (docs/10-PILOT-FEEDBACK.md §5): `AVANTI_VERSION` when set,
 * otherwise the short git commit read from `.git` (HEAD → ref file or packed-refs), otherwise null.
 * The git lookup runs once per process.
 */
final class AppVersion
{
    private const int SHORT = 7;

    private static ?string $git = null;

    private static bool $resolved = false;

    public static function current(): ?string
    {
        $configured = config('avanti.version');

        if (is_string($configured) && trim($configured) !== '') {
            return mb_substr(trim($configured), 0, 40);
        }

        if (! self::$resolved) {
            self::$git = self::fromGit(base_path('.git'));
            self::$resolved = true;
        }

        return self::$git;
    }

    /** Short commit of the repository at $gitDir (a `.git` directory), or null. */
    public static function fromGit(string $gitDir): ?string
    {
        $head = self::read($gitDir.'/HEAD');

        if ($head === null) {
            return null;
        }

        if (! str_starts_with($head, 'ref:')) {
            return self::short($head);
        }

        $ref = trim(substr($head, 4));

        if ($ref === '' || str_contains($ref, '..')) {
            return null;
        }

        $commit = self::read($gitDir.'/'.$ref);

        if ($commit !== null) {
            return self::short($commit);
        }

        $packed = self::read($gitDir.'/packed-refs');

        foreach (explode("\n", $packed ?? '') as $line) {
            $parts = preg_split('/\s+/', trim($line));

            if (is_array($parts) && count($parts) === 2 && $parts[1] === $ref) {
                return self::short($parts[0]);
            }
        }

        return null;
    }

    /** Forgets the cached git lookup (tests). */
    public static function flush(): void
    {
        self::$git = null;
        self::$resolved = false;
    }

    private static function read(string $file): ?string
    {
        if (! is_file($file) || ! is_readable($file)) {
            return null;
        }

        $content = file_get_contents($file);

        return $content === false ? null : trim($content);
    }

    private static function short(string $commit): ?string
    {
        return preg_match('/^[0-9a-f]{40,64}$/', $commit) === 1 ? substr($commit, 0, self::SHORT) : null;
    }
}
