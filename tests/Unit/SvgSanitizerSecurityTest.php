<?php

namespace Tests\Unit;

use enshrined\svgSanitize\Sanitizer;
use PHPUnit\Framework\TestCase;

class SvgSanitizerSecurityTest extends TestCase
{
    public function test_dtd_entity_collision_cannot_preserve_a_javascript_href(): void
    {
        $dirty = <<<'SVG'
<!DOCTYPE svg [<!ENTITY Tab "#">]>
<svg xmlns="http://www.w3.org/2000/svg">
    <a href="&Tab;javascript:alert(document.domain)"><text>Safe label</text></a>
</svg>
SVG;

        $clean = (new Sanitizer())->sanitize($dirty);

        $this->assertSafeResult($clean);
    }

    public function test_dtd_fixed_attribute_payload_fails_closed_without_throwing(): void
    {
        $dirty = <<<'SVG'
<!DOCTYPE svg [
    <!ATTLIST svg badhref CDATA #FIXED "javascript:alert(document.domain)">
]>
<svg xmlns="http://www.w3.org/2000/svg" badhref="javascript:alert(document.domain)">
    <rect width="10" height="10" />
</svg>
SVG;

        $clean = (new Sanitizer())->sanitize($dirty);

        $this->assertSafeResult($clean);
    }

    public function test_truncated_svg_fails_closed_instead_of_throwing(): void
    {
        $sanitizer = new Sanitizer();

        $this->assertFalse($sanitizer->sanitize('<svg xmlns="http://www.w3.org/2000/svg"><'));
        $this->assertNotSame([], $sanitizer->getXmlIssues());
    }

    private function assertSafeResult(string|false $clean): void
    {
        if ($clean === false) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->assertStringNotContainsStringIgnoringCase('javascript:', $clean);
        $this->assertStringNotContainsStringIgnoringCase('badhref', $clean);
        $this->assertStringNotContainsString('&Tab;', $clean);
    }
}
