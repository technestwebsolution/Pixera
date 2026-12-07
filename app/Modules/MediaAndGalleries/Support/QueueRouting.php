<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Support;

/**
 * Maps logical feature queues to their matching tuned Redis queue connections when Redis
 * is active, while respecting non-Redis queue drivers (`sync`, `database`) in tests/local runs.
 */
final class QueueRouting
{
    public static function queueName(string $key): string
    {
        return match ($key) {
            'drive_sync' => (string) config('media.queues.drive_sync', 'drive-sync'),
            'media_processing' => (string) config('media.queues.media_processing', 'media-processing'),
            'media_cleanup' => (string) config('media.queues.media_cleanup', 'media-cleanup'),
            'face_index' => (string) config('media.queues.face_index', 'face-index'),
            'face_webhooks' => (string) config('media.queues.face_webhooks', 'face-webhooks'),
            default => (string) config('media.queues.default', 'default'),
        };
    }

    public static function connectionFor(string $key): string
    {
        $defaultConnection = (string) config('queue.default', 'database');
        if ($defaultConnection !== 'redis' && ! str_starts_with($defaultConnection, 'redis-')) {
            return $defaultConnection;
        }

        return match ($key) {
            'drive_sync' => 'redis-drive-sync',
            'media_processing' => 'redis-media',
            'media_cleanup' => 'redis-cleanup',
            'face_index' => 'redis-face-index',
            'face_webhooks' => 'redis-face-webhooks',
            default => 'redis',
        };
    }
}
