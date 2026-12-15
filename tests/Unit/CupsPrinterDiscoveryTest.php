<?php

namespace Tests\Unit;

use App\Services\CupsPrinterDiscovery;
use PHPUnit\Framework\TestCase;

class CupsPrinterDiscoveryTest extends TestCase
{
    public function testPausedQueuesKeepTheirReasonAndDoNotBecomeExtraQueues(): void
    {
        $output = "workshop accepting requests since today\nprinter workshop disabled since today -\n"
            . "\tPrint node: unknown\nprinter intake is idle. enabled since today\n"
            . "printer labels now printing labels-42. enabled since today\n";
        $cups = new CupsPrinterDiscovery();
        $this->assertSame(['workshop'], $cups->parseQueues($output));
        $this->assertSame(
            ['state' => 'paused', 'reason' => 'Print node: unknown'],
            $cups->parseStatuses($output)['workshop']
        );
        $this->assertSame('idle', $cups->parseStatuses($output)['intake']['state']);
        $this->assertSame('printing', $cups->parseStatuses($output)['labels']['state']);
    }

    public function testAcceptingAndRejectingQueuesAreBothListedWithoutTheirStatusText(): void
    {
        $output = "workshop accepting requests since yesterday\nintake not accepting requests since yesterday\n"
            . "WORKSHOP accepting requests since today\n--bad accepting requests\n\n"
            . "printer intake is idle. enabled since today\n";
        $this->assertSame(['intake', 'WORKSHOP'], (new CupsPrinterDiscovery())->parseQueues($output));
        $this->assertSame('rejecting', (new CupsPrinterDiscovery())->parseStatuses($output)['intake']['state']);
    }
}
