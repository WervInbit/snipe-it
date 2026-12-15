<?php

namespace App\Services;

use App\Models\Setting;

class LabelPrinterConfiguration
{
    public const QUEUE_PATTERN = '/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,99}\z/';

    public function isManaged(): bool
    {
        return Setting::getSettings()?->label_printers !== null;
    }

    /** @return list<string> */
    public function queues(): array
    {
        $managed = Setting::getSettings()?->label_printers;

        if ($managed !== null) {
            return array_values($managed['queues'] ?? []);
        }

        $queues = array_values(array_filter(config('qr_templates.queues') ?? []));
        $default = config('qr_templates.print_queue');
        if ($default && ! in_array($default, $queues, true)) {
            $queues[] = $default;
        }

        return $queues;
    }

    public function defaultQueue(): ?string
    {
        $managed = Setting::getSettings()?->label_printers;
        $queues = $this->queues();

        if ($managed !== null) {
            $default = $managed['default'] ?? null;

            return in_array($default, $queues, true) ? $default : ($queues[0] ?? null);
        }

        return config('qr_templates.print_queue') ?: ($queues[0] ?? null);
    }
}
