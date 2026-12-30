<?php

namespace App\Services\Ocr;

use App\Models\Asset;
use App\Services\IdentifierDuplicateService;

/**
 * Flags a read serial whose length differs from the serials of devices of
 * the same model already in the system. OCR most often misreads a serial by
 * dropping its first or last character, at full confidence, so length is
 * the one sign of such a misread when no second reading turns up.
 */
class DeviceLabelSerialLengthCheck
{
    /** Fewer known serials than this say nothing about the format. */
    private const MIN_SERIALS = 5;

    /** Share of known serials that must have the usual length. */
    private const MIN_SHARE = 0.9;

    /** The newest devices are enough to know the current format. */
    private const SAMPLE = 500;

    /**
     * The serial length nearly all devices of these models have, or null
     * when there are too few or their lengths vary.
     *
     * @param  array<int, int|null>  $modelIds
     */
    public function usualLength(array $modelIds): ?int
    {
        $modelIds = array_values(array_unique(array_filter($modelIds)));
        if ($modelIds === []) {
            return null;
        }

        $lengths = Asset::withTrashed()
            ->whereIn('model_id', $modelIds)
            ->whereNotNull('serial')
            ->where('serial', '!=', '')
            ->latest('id')
            ->limit(self::SAMPLE)
            ->pluck('serial')
            ->map(fn (string $serial): int => mb_strlen(IdentifierDuplicateService::normalize($serial)))
            ->filter()
            ->countBy();

        $total = $lengths->sum();
        if ($total < self::MIN_SERIALS) {
            return null;
        }

        $usual = $lengths->sortDesc()->keys()->first();

        return $lengths[$usual] / $total >= self::MIN_SHARE ? (int) $usual : null;
    }

    /**
     * @param  array<int, array{value: string}>  $serials
     * @return array<int, array> the same serials, with `expected_length` on those of another length
     */
    public function mark(array $serials, ?int $usualLength): array
    {
        if ($usualLength === null) {
            return $serials;
        }

        foreach ($serials as $index => $serial) {
            // A code on the label is read whole or not at all.
            if (empty($serial['from_code']) && mb_strlen(IdentifierDuplicateService::normalize($serial['value'])) !== $usualLength) {
                $serials[$index]['expected_length'] = $usualLength;
            }
        }

        return $serials;
    }
}
