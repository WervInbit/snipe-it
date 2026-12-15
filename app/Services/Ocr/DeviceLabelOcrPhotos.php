<?php

namespace App\Services\Ocr;

use Illuminate\Support\Facades\Storage;

class DeviceLabelOcrPhotos
{
    public const DIRECTORY = 'framework/device-label-ocr-debug';

    public static function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && config('device_label_ocr.enabled')
            && config('device_label_ocr.share_photos');
    }

    public static function share(array $image, int $userId): void
    {
        abort_unless(self::enabled(), 404);
        $disk = Storage::disk('local');
        $prefix = self::DIRECTORY . '/photo-' . $userId . '.';
        $path = $prefix . $image['extension'];
        abort_unless($disk->put($path, $image['contents'], 'private'), 503);
        foreach (['jpg', 'png', 'gif'] as $extension) {
            if ($prefix . $extension !== $path) {
                $disk->delete($prefix . $extension);
            }
        }
        self::prune();
    }

    public static function prune(): void
    {
        $disk = Storage::disk('local');
        $cutoff = time() - 86400;
        foreach ($disk->files(self::DIRECTORY) as $path) {
            if (preg_match('/^photo-\d+\.(jpg|png|gif)$/D', basename($path)) && $disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
            }
        }
        // Expire any earlier report-format captures under their existing retention policy.
        foreach ($disk->directories(self::DIRECTORY) as $path) {
            if (
                preg_match('/^[A-F0-9]{12}$/D', basename($path)) && $disk->exists($path . '/report.json')
                && $disk->lastModified($path . '/report.json') < $cutoff
            ) {
                $disk->deleteDirectory($path);
            }
        }
    }
}
