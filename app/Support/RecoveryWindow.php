<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class RecoveryWindow
{
    public const DAYS = 30;

    /** Dùng UTC và giữ microsecond khi so sánh với cột DATETIME(6). */
    public static function cutoff(): CarbonImmutable
    {
        return now('UTC')->toImmutable()->subDays(self::DAYS);
    }

    public static function contains(?CarbonInterface $removedAt): bool
    {
        return $removedAt !== null && $removedAt->greaterThan(self::cutoff());
    }

    /** Làm tròn lên để phần còn lại của một ngày được hiển thị là 1 ngày. */
    public static function daysRemaining(CarbonInterface $removedAt): int
    {
        $seconds = self::cutoff()->diffInSeconds($removedAt, false);

        return max(0, (int) ceil($seconds / 86400));
    }
}
