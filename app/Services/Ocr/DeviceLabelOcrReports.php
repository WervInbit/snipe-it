<?php

namespace App\Services\Ocr;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

class DeviceLabelOcrReports
{
    public const DIRECTORY = 'framework/device-label-ocr-debug';

    public static function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && config('device_label_ocr.enabled')
            && config('device_label_ocr.debug_reports');
    }

    // Keep the result with the browser until the operator explicitly saves it.
    public static function seal(array $result, string $image, int $userId): string
    {
        return Crypt::encryptString(json_encode([
            'user' => $userId,
            'time' => time(),
            'sha256' => hash('sha256', $image),
            'observed' => $result,
        ], JSON_THROW_ON_ERROR));
    }

    public static function save(string $token, array $image, int $userId, array $expected): string
    {
        abort_unless(self::enabled(), 404);
        try {
            $scan = json_decode(Crypt::decryptString($token), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException | \JsonException) {
            abort(422);
        }
        abort_unless(
            ($scan['user'] ?? null) === $userId && ($scan['time'] ?? 0) >= time() - 3600
            && ($scan['sha256'] ?? null) === hash('sha256', $image['contents'])
            && is_array($scan['observed'] ?? null),
            422
        );

        $disk = Storage::disk('local');
        $reference = strtoupper(bin2hex(random_bytes(6)));
        $path = self::DIRECTORY . '/' . $reference;
        $report = [
            'reference' => $reference,
            'scanned_at' => gmdate(DATE_ATOM, $scan['time']),
            'photo' => 'label.' . $image['extension'],
            'expected' => $expected,
            'observed' => $scan['observed'],
        ];
        $json = json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        try {
            if (
                !$disk->put($path . '/' . $report['photo'], $image['contents'], 'private')
                || !$disk->put($path . '/report.json', $json, 'private')
            ) {
                abort(503);
            }
        } catch (\Throwable $e) {
            $disk->deleteDirectory($path);
            throw $e;
        }
        self::prune();

        return $reference;
    }

    public static function prune(): void
    {
        $disk = Storage::disk('local');
        $reports = [];
        foreach ($disk->directories(self::DIRECTORY) as $path) {
            if (preg_match('/^[A-F0-9]{12}$/D', basename($path)) && $disk->exists($path . '/report.json')) {
                $reports[$path] = $disk->lastModified($path . '/report.json');
            }
        }
        arsort($reports);
        foreach (array_keys($reports) as $index => $path) {
            if ($index >= 20 || $reports[$path] < time() - 86400) {
                $disk->deleteDirectory($path);
            }
        }
    }
}
