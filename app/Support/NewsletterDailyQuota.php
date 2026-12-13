<?php

namespace App\Support;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\DB;

class NewsletterDailyQuota
{
    private const SENT_DATE_KEY = 'newsletter_daily_sent_date';
    private const SENT_COUNT_KEY = 'newsletter_daily_sent_count';
    private const QUEUED_DATE_KEY = 'newsletter_daily_queued_date';
    private const QUEUED_COUNT_KEY = 'newsletter_daily_queued_count';

    /**
     * @return array{reserved:int,queued_before:int,queued_after:int,sent_today:int}
     */
    public static function reserveQueuedForToday(string $today, int $dailyLimit, int $requested): array
    {
        $normalizedDailyLimit = max(1, $dailyLimit);
        $normalizedRequested = max(0, $requested);

        return DB::transaction(static function () use ($today, $normalizedDailyLimit, $normalizedRequested): array {
            $values = SiteSetting::query()
                ->whereIn('key', [
                    self::SENT_DATE_KEY,
                    self::SENT_COUNT_KEY,
                    self::QUEUED_DATE_KEY,
                    self::QUEUED_COUNT_KEY,
                ])
                ->lockForUpdate()
                ->pluck('value', 'key');

            $queuedDate = (string) ($values[self::QUEUED_DATE_KEY] ?? '');
            $queuedBefore = $queuedDate === $today
                ? max(0, (int) ($values[self::QUEUED_COUNT_KEY] ?? 0))
                : 0;
            $sentDate = (string) ($values[self::SENT_DATE_KEY] ?? '');
            $sentToday = $sentDate === $today
                ? max(0, (int) ($values[self::SENT_COUNT_KEY] ?? 0))
                : 0;
            $remaining = max(0, $normalizedDailyLimit - $queuedBefore);
            $reserved = min($normalizedRequested, $remaining);
            $queuedAfter = $queuedBefore + $reserved;

            self::upsert(self::QUEUED_DATE_KEY, $today);
            self::upsert(self::QUEUED_COUNT_KEY, (string) $queuedAfter);

            return [
                'reserved' => $reserved,
                'queued_before' => $queuedBefore,
                'queued_after' => $queuedAfter,
                'sent_today' => $sentToday,
            ];
        });
    }

    public static function releaseQueuedForToday(string $today, int $count): int
    {
        $releaseCount = max(0, $count);

        if ($releaseCount === 0) {
            return 0;
        }

        return DB::transaction(static function () use ($today, $releaseCount): int {
            $values = SiteSetting::query()
                ->whereIn('key', [self::QUEUED_DATE_KEY, self::QUEUED_COUNT_KEY])
                ->lockForUpdate()
                ->pluck('value', 'key');

            $queuedDate = (string) ($values[self::QUEUED_DATE_KEY] ?? '');
            $queuedCount = $queuedDate === $today
                ? max(0, (int) ($values[self::QUEUED_COUNT_KEY] ?? 0))
                : 0;
            $updatedQueuedCount = max(0, $queuedCount - $releaseCount);

            self::upsert(self::QUEUED_DATE_KEY, $today);
            self::upsert(self::QUEUED_COUNT_KEY, (string) $updatedQueuedCount);

            return $updatedQueuedCount;
        });
    }

    public static function incrementSentToday(string $today, int $count): int
    {
        $increment = max(0, $count);

        if ($increment === 0) {
            return 0;
        }

        return DB::transaction(static function () use ($today, $increment): int {
            $values = SiteSetting::query()
                ->whereIn('key', [self::SENT_DATE_KEY, self::SENT_COUNT_KEY])
                ->lockForUpdate()
                ->pluck('value', 'key');

            $sentDate = (string) ($values[self::SENT_DATE_KEY] ?? '');
            $sentCount = $sentDate === $today
                ? max(0, (int) ($values[self::SENT_COUNT_KEY] ?? 0))
                : 0;
            $updatedSentCount = $sentCount + $increment;

            self::upsert(self::SENT_DATE_KEY, $today);
            self::upsert(self::SENT_COUNT_KEY, (string) $updatedSentCount);

            return $updatedSentCount;
        });
    }

    private static function upsert(string $key, string $value): void
    {
        SiteSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
    }
}
