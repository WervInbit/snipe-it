<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ProductionComposerPatchConfigurationTest extends TestCase
{
    private string $basePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basePath = realpath(__DIR__.'/../..');
    }

    public function test_every_patch_is_pinned_in_composer_and_patch_lock(): void
    {
        $composer = $this->readJson('composer.json');
        $patchLock = $this->readJson('patches.lock.json');

        $this->assertSame('~2.0', $composer['require']['cweagans/composer-patches']);
        $this->assertTrue($composer['config']['allow-plugins']['cweagans/composer-patches']);

        $configured = $this->patchChecksums($composer['extra']['patches'] ?? []);
        $this->assertSame($configured, $this->patchChecksums($patchLock['patches']));

        $files = array_map(fn (string $file) => 'patches/'.basename($file), glob($this->basePath.'/patches/*.patch'));
        $this->assertEqualsCanonicalizing($files, array_keys($configured));

        foreach ($configured as $path => $checksum) {
            $this->assertSame($checksum, hash_file('sha256', $this->basePath.'/'.$path));
        }
    }

    public function test_laravel_has_the_fixes_that_used_to_be_patched_in(): void
    {
        $composer = $this->readJson('composer.json');
        $locked = array_column($this->readJson('composer.lock')['packages'], 'version', 'name');

        $this->assertSame('^12.78', $composer['require']['laravel/framework']);
        $this->assertTrue(version_compare(ltrim($locked['laravel/framework'], 'v'), '12.78.0', '>='));
    }

    public function test_composer_security_policy_blocks_unreviewed_advisories(): void
    {
        $composer = $this->readJson('composer.json');
        $advisories = $composer['config']['policy']['advisories'];

        $this->assertTrue($advisories['block']);
        $this->assertSame('fail', $advisories['audit']);

        // Composer has no end date of its own, so every exception names one and ends here.
        foreach ($advisories['ignore-id'] as $advisoryId => $reason) {
            $this->assertMatchesRegularExpression('/^.{40,} Until \d{4}-\d{2}-\d{2}\.$/', $reason, $advisoryId);
            $this->assertGreaterThanOrEqual(
                date('Y-m-d'),
                substr($reason, -11, 10),
                "The exception for {$advisoryId} has ended: look for a version that passes the audit, or decide again.",
            );
        }
    }

    public function test_application_does_not_use_laravel_concurrency(): void
    {
        foreach (['app', 'routes'] as $directory) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(
                    $this->basePath.'/'.$directory,
                    \FilesystemIterator::SKIP_DOTS,
                ),
            );

            foreach ($files as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $contents = file_get_contents($file->getPathname());

                $this->assertStringNotContainsString('Facades\\Concurrency', $contents, $file->getPathname());
                $this->assertStringNotContainsString('Concurrency::run', $contents, $file->getPathname());
            }
        }
    }

    public function test_production_build_installs_the_locked_patch_before_copying_application_source(): void
    {
        $dockerfile = file_get_contents($this->basePath.'/docker/production/Dockerfile');
        $applicationBuild = $this->stage($dockerfile, 'application-build', 'app');
        $runtime = $this->stage($dockerfile, 'app', 'web');
        $phpBase = $this->stage($dockerfile, 'php-base', 'application-build');

        $this->assertStringContainsString('apt-get install -y --no-install-recommends git', $applicationBuild);
        $this->assertStringContainsString('COPY composer.json composer.lock patches.lock.json ./', $applicationBuild);
        $this->assertStringContainsString('COPY patches/ patches/', $applicationBuild);
        $this->assertStringContainsString('composer install', $applicationBuild);
        $this->assertStringContainsString('--no-dev', $applicationBuild);

        $this->assertLessThan(
            strpos($applicationBuild, 'composer install'),
            strpos($applicationBuild, 'COPY patches/ patches/'),
        );
        $this->assertLessThan(
            strpos($applicationBuild, 'COPY . .'),
            strpos($applicationBuild, 'composer install'),
        );

        $this->assertStringNotContainsString('apt-get install -y --no-install-recommends git', $phpBase);
        $this->assertStringNotContainsString('apt-get install -y --no-install-recommends git', $runtime);
        $this->assertStringNotContainsString('/usr/bin/git', $runtime);
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $path): array
    {
        $contents = file_get_contents($this->basePath.'/'.$path);

        return json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $packages
     * @return array<string, string>
     */
    private function patchChecksums(array $packages): array
    {
        return array_column(array_merge(...array_values($packages)), 'sha256', 'url');
    }

    private function stage(string $dockerfile, string $stage, string $nextStage): string
    {
        $pattern = sprintf(
            '/^FROM [^\r\n]+ AS %s\R(?<contents>.*?)^FROM [^\r\n]+ AS %s\R/ms',
            preg_quote($stage, '/'),
            preg_quote($nextStage, '/'),
        );

        $this->assertSame(1, preg_match($pattern, $dockerfile, $matches));

        return $matches['contents'];
    }
}
