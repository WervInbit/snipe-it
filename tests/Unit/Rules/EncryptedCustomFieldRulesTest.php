<?php

namespace Tests\Unit\Rules;

use App\Rules\AlphaEncrypted;
use App\Rules\BooleanEncrypted;
use App\Rules\DateEncrypted;
use App\Rules\EmailEncrypted;
use App\Rules\IPEncrypted;
use App\Rules\IPv4Encrypted;
use App\Rules\IPv6Encrypted;
use App\Rules\MacEncrypted;
use App\Rules\NumericEncrypted;
use App\Rules\UrlEncrypted;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EncryptedCustomFieldRulesTest extends TestCase
{
    public static function rules(): array
    {
        return [
            'letters' => [AlphaEncrypted::class, 'abc', 'abc1'],
            'yes or no' => [BooleanEncrypted::class, '1', 'maybe'],
            'date' => [DateEncrypted::class, '2026-12-30', 'not a date'],
            'email' => [EmailEncrypted::class, 'someone@example.com', 'someone'],
            'ip' => [IPEncrypted::class, '192.0.2.1', '192.0.2'],
            'ip version 4' => [IPv4Encrypted::class, '192.0.2.1', '2001:db8::1'],
            'ip version 6' => [IPv6Encrypted::class, '2001:db8::1', '192.0.2.1'],
            'mac' => [MacEncrypted::class, '00:00:5e:00:53:01', '00:00:5e'],
            'number' => [NumericEncrypted::class, '1234567890', '12a'],
            'web address' => [UrlEncrypted::class, 'https://example.com', 'example'],
        ];
    }

    #[DataProvider('rules')]
    public function testRuleChecksTheDecryptedValue(string $rule, string $right, string $wrong): void
    {
        $this->assertTrue($this->passes(new $rule, $right));
        $this->assertFalse($this->passes(new $rule, $wrong));
    }

    private function passes(ValidationRule $rule, string $value): bool
    {
        return Validator::make(['_snipeit_field_1' => Crypt::encrypt($value)], ['_snipeit_field_1' => [$rule]])->passes();
    }
}
