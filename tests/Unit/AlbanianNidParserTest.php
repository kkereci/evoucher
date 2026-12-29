<?php

namespace Tests\Unit;

use App\Services\AlbanianNidParser;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class AlbanianNidParserTest extends TestCase
{
    public function test_it_parses_birth_date_and_age_from_nid(): void
    {
        $parser = new AlbanianNidParser();

        $result = $parser->parse('J20219079D', CarbonImmutable::parse('2026-06-26'));

        $this->assertNotNull($result);
        $this->assertSame('19/02/1992', $result['birth_date_formatted']);
        $this->assertSame(34, $result['age']);
        $this->assertSame('male', $result['gender']);
    }

    public function test_it_accepts_female_month_offset(): void
    {
        $parser = new AlbanianNidParser();

        $result = $parser->parse('K55201001A', CarbonImmutable::parse('2026-06-26'));

        $this->assertNotNull($result);
        $this->assertSame('01/02/2005', $result['birth_date_formatted']);
        $this->assertSame('female', $result['gender']);
    }

    public function test_it_rejects_invalid_dates(): void
    {
        $parser = new AlbanianNidParser();

        $this->assertNull($parser->parse('J20230079D', CarbonImmutable::parse('2026-06-26')));
    }
}
