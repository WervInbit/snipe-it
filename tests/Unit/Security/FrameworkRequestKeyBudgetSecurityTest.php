<?php

namespace Tests\Unit\Security;

use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TransformsRequest;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FrameworkRequestKeyBudgetSecurityTest extends TestCase
{
    #[DataProvider('middlewareProvider')]
    public function test_amplified_json_keys_are_rejected(string $middlewareClass): void
    {
        $key = str_repeat('k', 210 * 1024);
        $request = Request::create(
            '/',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode([$key => array_fill(0, 100, 'value')], JSON_THROW_ON_ERROR),
        );

        try {
            (new $middlewareClass)->handle($request, function (): void {
                $this->fail('An amplified request should not reach the next middleware.');
            });

            $this->fail('An amplified request should be rejected.');
        } catch (PostTooLargeException $exception) {
            $this->assertSame(413, $exception->getStatusCode());
        }
    }

    public static function middlewareProvider(): iterable
    {
        yield [TransformsRequest::class];
        yield [TrimStrings::class];
        yield [ConvertEmptyStringsToNull::class];
    }

    public function test_key_budget_includes_nested_paths_and_resets_between_requests(): void
    {
        $middleware = new class extends TransformsRequest
        {
            protected $maxKeyBytes = 10;

            protected function transform($key, $value)
            {
                return $key;
            }
        };

        for ($i = 0; $i < 2; $i++) {
            $middleware->handle(new Request(['foo' => ['bar' => 'value']]), function ($request): void {
                $this->assertSame('foo.bar', $request->input('foo.bar'));
            });
        }

        $this->expectException(PostTooLargeException::class);

        $middleware->handle(new Request(['foo' => ['bars' => 'value']]), fn () => null);
    }

    public function test_trim_strings_does_not_check_exclusions_for_non_string_values(): void
    {
        $middleware = new class extends TrimStrings
        {
            protected function shouldSkip($key, $except)
            {
                TestCase::fail('Non-string values should not check trimming exclusions.');
            }
        };
        $data = ['values' => [[0], [false], [null], [1.5], []]];

        $middleware->handle(new Request($data), function ($request) use ($data): void {
            $this->assertSame($data, $request->query->all());
        });
    }
}
