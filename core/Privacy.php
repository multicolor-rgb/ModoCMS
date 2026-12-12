<?php
declare(strict_types=1);

namespace Core;

/**
 * Shared privacy helpers for analytics, forms and the consent log.
 *
 * IP addresses are hashed with a per-day random salt stored outside the
 * database. Rotating the salt daily makes the hashes non-reversible and keeps
 * unique-visitor counts comparable only inside the same day.
 */
final class Privacy
{
    private const SALT_RETENTION_DAYS = 7;

    private static function saltPath(?string $day = null): string
    {
        $day = $day ?? gmdate('Y-m-d');
        return dirname(__DIR__) . '/data/privacy-salt-' . $day . '.key';
    }

    public static function salt(): string
    {
        $path = self::saltPath();
        if (is_file($path)) {
            $salt = trim((string) @file_get_contents($path));
            if ($salt !== '') {
                return $salt;
            }
        }

        $salt = bin2hex(random_bytes(32));
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($path, $salt . "\n", LOCK_EX);
        @chmod($path, 0600);

        return $salt;
    }

    public static function hashIp(string $ip): string
    {
        return hash_hmac('sha256', trim($ip), self::salt());
    }

    /** Removes salts older than the retention window (called by cron). */
    public static function pruneSalts(int $days = self::SALT_RETENTION_DAYS): int
    {
        $cutoff = time() - (max(1, $days) * 86400);
        $removed = 0;
        foreach (glob(dirname(__DIR__) . '/data/privacy-salt-*.key') ?: [] as $file) {
            if ((int) @filemtime($file) < $cutoff && @unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }
}
