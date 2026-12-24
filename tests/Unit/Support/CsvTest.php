<?php

namespace Tests\Unit\Support;

use App\Support\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function cells(): array
    {
        return [
            'plain text' => ['Asha Patel', 'Asha Patel'],
            'empty' => ['', ''],
            'formula' => ['=SUM(A1:A2)', "'=SUM(A1:A2)"],
            'at sign' => ['@cmd', "'@cmd"],
            'plus formula' => ['+cmd|calc', "'+cmd|calc"],
            'minus formula' => ['-2+3+cmd', "'-2+3+cmd"],
            'tab' => ["\tx", "'\tx"],
            'phone number' => ['+91 98765 43210', '+91 98765 43210'],
            'negative number' => ['-15.50', '-15.50'],
        ];
    }

    #[DataProvider('cells')]
    public function test_escape_neutralises_formulas_but_keeps_numbers(string $input, string $expected): void
    {
        $this->assertSame($expected, Csv::escape($input));
    }

    public function test_headers_are_normalised(): void
    {
        $this->assertSame(['name', 'email'], Csv::normaliseHeaders(["\xEF\xBB\xBF Name ", 'EMAIL']));
    }

    public function test_blank_rows_are_detected(): void
    {
        $this->assertTrue(Csv::isBlankRow([null]));
        $this->assertTrue(Csv::isBlankRow(['', ' ']));
        $this->assertFalse(Csv::isBlankRow(['', 'x']));
    }
}
