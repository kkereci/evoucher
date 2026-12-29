<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class LowVoucherStockNotification extends Mailable
{
    use Queueable, SerializesModels;

    public $lowStockVouchers;

    /**
     * Create a new message instance.
     */
    public function __construct($lowStockVouchers)
    {
        $this->lowStockVouchers = $lowStockVouchers;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        return $this->subject('Low Voucher Stock Notification')
            ->view('emails.low_voucher_stock')
            ->with(['lowStockVouchers' => $this->lowStockVouchers]);
    }
}
