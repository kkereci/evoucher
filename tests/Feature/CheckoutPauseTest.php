<?php

namespace Tests\Feature;

use App\Http\Controllers\VoucherController;
use Mockery;
use Tests\TestCase;

class CheckoutPauseTest extends TestCase
{
    public function test_paused_checkout_blocks_new_orders_and_shows_notice(): void
    {
        config(['checkout.paused' => true]);
        $controller = Mockery::mock(VoucherController::class)->makePartial();
        $controller->shouldNotReceive('purchase');
        $controller->shouldNotReceive('initiatePayment');
        $controller->shouldNotReceive('showForm');
        $this->app->instance(VoucherController::class, $controller);

        $this->get('/')->assertStatus(503)->assertSee(__('checkout.paused_title'));
        $this->post('/purchase')->assertStatus(503);
        $this->postJson('/payment/initiate')->assertStatus(503)
            ->assertJsonPath('message', __('checkout.paused_message'));
    }

    public function test_payment_returns_and_downloads_still_reach_controller_while_paused(): void
    {
        config(['checkout.paused' => true]);
        $controller = Mockery::mock(VoucherController::class)->makePartial();
        foreach (['handleResponse', 'paymentSuccess', 'handleFail', 'result', 'downloadVoucher'] as $method) {
            $controller->shouldReceive($method)->once()->andReturn(response('available'));
        }
        $this->app->instance(VoucherController::class, $controller);

        foreach (['/payment/response', '/payment/success', '/payment/fail', '/voucher/result', '/voucher/download'] as $uri) {
            $this->get($uri)->assertOk()->assertSee('available');
        }
    }

    public function test_checkout_can_be_reopened(): void
    {
        config(['checkout.paused' => false]);
        $controller = Mockery::mock(VoucherController::class)->makePartial();
        foreach (['showForm', 'purchase', 'initiatePayment'] as $method) {
            $controller->shouldReceive($method)->once()->andReturn(response('open'));
        }
        $this->app->instance(VoucherController::class, $controller);

        $this->get('/')->assertOk();
        $this->post('/purchase')->assertOk();
        $this->post('/payment/initiate')->assertOk();
    }
}
