<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ProductionSiteRecoveryConfigurationTest extends TestCase
{
    private string $basePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basePath = realpath(__DIR__.'/../..');
    }

    public function test_shared_edge_does_not_require_frigate_dns_to_start(): void
    {
        $nginx = file_get_contents(
            $this->basePath.'/docker/production/site/edge-nginx-frigate.conf'
        );

        $this->assertStringContainsString('proxy_pass http://web:8080;', $nginx);
        $this->assertStringContainsString(
            'resolver 127.0.0.11 valid=10s ipv6=off;',
            $nginx,
        );
        $this->assertStringContainsString(
            'set $frigate_upstream https://frigate:8971;',
            $nginx,
        );
        $this->assertStringContainsString('proxy_pass $frigate_upstream;', $nginx);
        $this->assertStringNotContainsString('proxy_pass https://frigate:8971;', $nginx);
    }

    public function test_frigate_service_waits_for_its_bind_address_and_retries(): void
    {
        $unit = file_get_contents(
            $this->basePath.'/docker/production/site/frigate.service'
        );

        $this->assertStringContainsString('Restart=on-failure', $unit);
        $this->assertStringContainsString('RestartSec=15s', $unit);
        $this->assertStringContainsString('/usr/bin/timeout 120', $unit);
        $this->assertStringContainsString(
            '/usr/sbin/ip -4 address show dev enp100s0',
            $unit,
        );
        $this->assertStringContainsString('inet 10.10.10.249/', $unit);

        $this->assertLessThan(
            strpos($unit, 'ExecStart=/usr/bin/docker compose'),
            strpos($unit, 'ExecStartPre=/usr/bin/timeout'),
        );
    }

    public function test_snipe_service_does_not_depend_on_the_validator_file_mode(): void
    {
        $unit = file_get_contents(
            $this->basePath.'/docker/production/site/snipeit-v1-production.service'
        );

        $this->assertStringContainsString('Restart=on-failure', $unit);
        $this->assertStringContainsString(
            'ExecStartPre=/bin/bash /srv/snipeit-v1/current/scripts/production/validate-config.sh',
            $unit,
        );
        $this->assertStringNotContainsString(
            'ExecStartPre=/srv/snipeit-v1/current/scripts/production/validate-config.sh',
            $unit,
        );
    }
}
