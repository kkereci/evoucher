<?php

namespace Tests\Unit;

use App\Services\AlbanianNidParser;
use App\Services\SpecialCouponService;
use PHPUnit\Framework\TestCase;

class SpecialCouponServiceTest extends TestCase
{
    public function test_it_identifies_id_card_serials(): void
    {
        $service = new SpecialCouponService(new AlbanianNidParser());

        $serialInfo = $service->classifySerial('00912345678');

        $this->assertSame('id_card', $serialInfo['document_type']);
        $this->assertSame('Karte ID', $serialInfo['document_label']);
    }

    public function test_it_identifies_passport_serials(): void
    {
        $service = new SpecialCouponService(new AlbanianNidParser());

        $serialInfo = $service->classifySerial('10912345678');

        $this->assertSame('passport', $serialInfo['document_type']);
        $this->assertSame('Pasaporte', $serialInfo['document_label']);
    }

    public function test_it_rejects_serials_without_required_prefix(): void
    {
        $service = new SpecialCouponService(new AlbanianNidParser());

        $this->assertNull($service->classifySerial('00812345678'));
        $this->assertNull($service->classifySerial('20912345678'));
        $this->assertNull($service->classifySerial('13912345678'));
        $this->assertNull($service->classifySerial('009123456'));
    }

    public function test_it_requires_passports_for_children(): void
    {
        $service = new SpecialCouponService(new AlbanianNidParser());

        $ageRule = $service->classifyAge(15);
        $idSerial = $service->classifySerial('00912345678');
        $passportSerial = $service->classifySerial('10912345678');

        $this->assertSame('child', $ageRule['key']);
        $this->assertFalse($service->isEligibleCombination($idSerial, $ageRule));
        $this->assertTrue($service->isEligibleCombination($passportSerial, $ageRule));
    }

    public function test_it_requires_id_cards_for_pensionists(): void
    {
        $service = new SpecialCouponService(new AlbanianNidParser());

        $ageRule = $service->classifyAge(65);
        $idSerial = $service->classifySerial('00912345678');
        $passportSerial = $service->classifySerial('10912345678');

        $this->assertSame('pensionist', $ageRule['key']);
        $this->assertTrue($service->isEligibleCombination($idSerial, $ageRule));
        $this->assertFalse($service->isEligibleCombination($passportSerial, $ageRule));
    }

    public function test_it_rejects_people_outside_special_age_ranges(): void
    {
        $service = new SpecialCouponService(new AlbanianNidParser());

        $this->assertNull($service->classifyAge(16));
        $this->assertNull($service->classifyAge(64));
    }
}
