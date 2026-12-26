<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public static function numbers(): array
    {
        return [
            'international with spaces' => ['+251 911 22 33 44', '0911223344'],
            'international without plus' => ['251911223344', '0911223344'],
            'without the leading zero' => ['911223344', '0911223344'],
            'with dashes' => ['0911-223-344', '0911223344'],
            'empty' => [null, null],
            'no digits' => ['abc', null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_numbers_are_normalized(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, Phone::normalize($input));
    }
}