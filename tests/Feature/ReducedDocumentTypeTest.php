<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BktS2sController;
use App\Http\Controllers\VoucherController;
use App\Mail\VoucherMail;
use App\Models\DocumentType;
use App\Models\Voucher;
use App\Services\CredinsService;
use Database\Seeders\ReducedDocumentTypeSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Picqer\Barcode\BarcodeGeneratorPNG;
use Tests\TestCase;

class ReducedDocumentTypeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite PDO is required for these isolated tests.');
        }

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:',
            'checkout.paused' => false,
            'logging.default' => 'null',
        ]);
        DB::purge('sqlite');

        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->string('value')->unique();
            $table->string('main_type');
            $table->string('title');
            $table->text('description');
            $table->string('image_path');
            $table->decimal('price', 10, 2);
            $table->string('currency');
            $table->string('country');
            $table->boolean('enabled');
            $table->integer('estimate');
            $table->timestamps();
        });
    }

    public function test_seeder_creates_two_disabled_types_at_exact_prices_and_preserves_existing_state(): void
    {
        $this->seed(ReducedDocumentTypeSeeder::class);
        $this->assertDatabaseHas('document_types', [
            'value' => 'alb_np_red', 'main_type' => 'passport', 'price' => 6000,
            'currency' => '008', 'country' => 'albania', 'enabled' => 0,
        ]);
        $this->assertDatabaseHas('document_types', [
            'value' => 'alb_id_red', 'main_type' => 'idcard', 'price' => 1000,
            'currency' => '008', 'country' => 'albania', 'enabled' => 0,
        ]);
        DocumentType::where('value', 'alb_np_red')->update(['enabled' => true]);
        $this->seed(ReducedDocumentTypeSeeder::class);
        $this->assertDatabaseCount('document_types', 2);
        $this->assertDatabaseHas('document_types', ['value' => 'alb_np_red', 'enabled' => 1]);
    }

    public function test_website_and_bank_catalogue_expose_only_enabled_reduced_types(): void
    {
        $this->seed(ReducedDocumentTypeSeeder::class);
        config(['bkt_s2s.country_map' => ['AL' => 'albania']]);
        $credins = Mockery::mock(CredinsService::class);
        $controller = new VoucherController($credins);
        $bank = new BktS2sController();
        $request = \Illuminate\Http\Request::create('/api/v1/coupons', 'GET', ['countryCode' => 'AL']);

        $this->assertArrayNotHasKey('albania', $controller->showForm()->getData()['documentTypes']);
        $this->assertSame([], $bank->coupons($request)->getData(true)['data']['coupons']);

        DocumentType::query()->update(['enabled' => true]);
        app()->setLocale('sq');

        $web = collect($controller->showForm()->getData()['documentTypes']['albania'])->keyBy('price');
        $this->assertCount(2, $web);
        $this->assertSame('Pasaportë me tarifë të reduktuar', $web[6000]['title']);
        $this->assertSame('Kartë identiteti me tarifë të reduktuar', $web[1000]['title']);

        $catalogue = collect($bank->coupons($request)->getData(true)['data']['coupons'])->keyBy('couponId');
        $this->assertCount(2, $catalogue);
        $this->assertEquals(6000, $catalogue['alb_np_red']['unitPrice']);
        $this->assertEquals(1000, $catalogue['alb_id_red']['unitPrice']);
        $this->assertSame('ALL', $catalogue['alb_np_red']['currency']);
        $this->assertSame('PASSPORT_STANDARD', $catalogue['alb_np_red']['documentType']);
        $this->assertSame('ID_CARD', $catalogue['alb_id_red']['documentType']);
        $this->assertSame('Reduced-price identity card', $catalogue['alb_id_red']['enName']);
    }

    public function test_pdf_descriptions_are_translated_and_mail_builds_an_attachment(): void
    {
        $vouchers = collect([
            (new Voucher(['type' => 'alb_np_red']))->forceFill(['id' => 1, 'unique_identifier' => 'TESTPP001']),
            (new Voucher(['type' => 'alb_id_red']))->forceFill(['id' => 2, 'unique_identifier' => 'TESTID001']),
        ]);

        $barcode = new BarcodeGeneratorPNG();
        $entries = $vouchers->map(function (Voucher $voucher) use ($barcode) {
            $voucher->setRelation('purchases', collect());
            return [
                'voucher' => $voucher,
                'barcodeBase64' => base64_encode($barcode->getBarcode($voucher->unique_identifier, $barcode::TYPE_CODE_128)),
            ];
        });
        $data = [
            'vouchersWithBarcodes' => $entries,
            'buyerName' => 'Synthetic Buyer',
            'purchaseDate' => now(),
        ];

        app()->setLocale('sq');
        $html = view('emails.voucher_pdf', $data)->render();
        $this->assertStringContainsString('Pasaportë me tarifë të reduktuar', $html);
        $this->assertStringContainsString('Kartë identiteti me tarifë të reduktuar', $html);
        $this->assertStringNotContainsString('Unknown Type', $html);

        app()->setLocale('en');
        $html = view('emails.voucher_pdf', $data)->render();
        $this->assertStringContainsString('Reduced-price passport', $html);
        $this->assertStringContainsString('Reduced-price identity card', $html);

        app()->setLocale('sq');
        $mail = new VoucherMail($vouchers, 'Synthetic Buyer', 'sq');
        $mail->build();
        $this->assertCount(1, $mail->rawAttachments);
        $this->assertStringStartsWith('%PDF-', $mail->rawAttachments[0]['data']);
    }
}
