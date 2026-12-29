<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPort;
use App\Models\User;
use App\Services\CredinsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class CouponLaunchGuardTest extends TestCase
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
            $table->string('value');
            $table->boolean('enabled');
        });
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->boolean('is_sold')->default(false);
            $table->boolean('is_reserved')->default(false);
            $table->timestamp('scanned_at')->nullable();
            $table->unsignedBigInteger('scanned_by')->nullable();
            $table->timestamps();
        });

        DB::table('document_types')->insert([
            ['id' => 1, 'value' => 'TEST_ENABLED', 'enabled' => true],
            ['id' => 2, 'value' => 'TEST_DISABLED', 'enabled' => false],
        ]);
    }

    public function test_disabled_and_unknown_coupon_types_are_rejected_before_reservation(): void
    {
        $payment = Mockery::mock(CredinsService::class);
        $payment->shouldNotReceive('generatePaymentLink');
        $this->app->instance(CredinsService::class, $payment);

        foreach ([[2 => 1], [1 => 1, 2 => 1], [999 => 1]] as $documents) {
            $this->from('/')->post('/purchase', $this->payload($documents))
                ->assertRedirect('/')
                ->assertSessionHas('error', 'One or more selected document types are invalid.');
        }

        $this->assertDatabaseCount('vouchers', 0);
    }

    public function test_enabled_coupon_passes_type_check_and_reaches_stock_check(): void
    {
        $payment = Mockery::mock(CredinsService::class);
        $payment->shouldNotReceive('generatePaymentLink');
        $this->app->instance(CredinsService::class, $payment);

        $this->from('/')->post('/purchase', $this->payload([1 => 1]))
            ->assertRedirect('/')
            ->assertSessionHas('error', 'Not enough vouchers available for TEST_ENABLED. Only 0 available.');
    }

    public function test_special_form_and_script_are_visible_to_an_ordinary_operator(): void
    {
        $operator = new User(['name' => 'Test Operator', 'is_admin' => 0]);
        $operator->id = 9999;
        $this->actingAs($operator, 'web');
        $this->withoutMiddleware(CheckPort::class);
        $this->withoutVite();

        $this->get('/operator/panel')->assertOk()
            ->assertSee('Kupona Speciale')
            ->assertSee('name="special_serial"', false)
            ->assertSee('name="nid"', false)
            ->assertSee('updateSerialPreview();', false);
    }

    private function payload(array $documents): array
    {
        return [
            'country' => 'albania',
            'documents' => $documents,
            'name' => 'Test',
            'surname' => 'Buyer',
            'email' => 'test@example.com',
            'confirm_email' => 'test@example.com',
            'terms' => 'on',
        ];
    }
}
