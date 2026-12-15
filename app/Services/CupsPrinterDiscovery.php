<?php

namespace App\Services;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class CupsPrinterDiscovery
{
    /**
     * @return array{queues: list<string>, available: bool,
     *     statuses?: array<string, array{state: string, reason: string}>}
     */
    public function discover(): array
    {
        $process = new Process(['lpstat', '-a', '-p']);
        $environment = ['LC_ALL' => 'C'];
        if ($server = config('qr_templates.cups_server')) {
            $environment['CUPS_SERVER'] = $server;
        }
        $process->setEnv($environment);
        $process->setTimeout(3);

        try {
            $process->run();
        } catch (ProcessTimedOutException $exception) {
            return ['queues' => [], 'available' => false];
        }

        if (! $process->isSuccessful()) {
            return ['queues' => [], 'available' => false];
        }

        return [
            'queues' => $this->parseQueues($process->getOutput()),
            'available' => true,
            'statuses' => $this->parseStatuses($process->getOutput()),
        ];
    }

    /** @return list<string> */
    public function parseQueues(string $output): array
    {
        $queues = [];
        foreach (preg_split('/\R/', $output) as $line) {
            if (! preg_match('/^\S+ (?:not )?accepting requests\b/', $line)) {
                continue;
            }
            $name = preg_split('/\s+/', trim($line))[0] ?? '';
            if (preg_match(LabelPrinterConfiguration::QUEUE_PATTERN, $name)) {
                $queues[strtolower($name)] = $name;
            }
        }
        natcasesort($queues);

        return array_values($queues);
    }

    /** @return array<string, array{state: string, reason: string}> */
    public function parseStatuses(string $output): array
    {
        $statuses = [];
        $rejecting = [];
        $current = null;
        foreach (preg_split('/\R/', $output) as $line) {
            if (preg_match('/^(\S+) not accepting requests\b/', $line, $match)) {
                $current = $match[1];
                $rejecting[$current] = true;
                $statuses[$current] = ['state' => 'rejecting', 'reason' => ''];
            } elseif (preg_match('/^printer (\S+) (is idle|(?:is )?now printing|disabled)\b/', $line, $match)) {
                $current = $match[1];
                if (isset($rejecting[$current])) {
                    $current = null;
                    continue;
                }
                $statuses[$current] = ['state' => match ($match[2]) {
                    'is idle' => 'idle', 'now printing', 'is now printing' => 'printing', default => 'paused',
                }, 'reason' => ''];
            } elseif ($current !== null && preg_match('/^\s+\S/', $line)) {
                $statuses[$current]['reason'] = trim($line);
            } else {
                $current = null;
            }
        }

        return $statuses;
    }
}
