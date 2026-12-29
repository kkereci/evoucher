<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\App;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;
use Picqer\Barcode\BarcodeGeneratorPNG;

class VoucherMail extends Mailable
{
    use Queueable, SerializesModels;

    public $vouchers;
    public $buyerName;
    public $locale;

    /**
     * Create a new message instance.
     */
    public function __construct($vouchers, $buyerName, $locale = 'en')
    {
        $this->vouchers = $vouchers;
        $this->locale = $locale;
        $this->buyerName = $buyerName;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('messages.your_e_voucher_subject'),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        App::setLocale($this->locale);

        return new Content(
            view: 'emails.voucher',
            with: [
                'message' => __('messages.voucher_message'),
                'buyerName' => $this->buyerName,
            ],
        );
    }

    /**
     * Build and attach the combined PDF.
     */
    public function build()
    {
        $barcodeGenerator = new BarcodeGeneratorPNG();
        $vouchersWithBarcodes = [];

        foreach ($this->vouchers as $voucher) {
            $barcodeBinary = $barcodeGenerator->getBarcode(
                $voucher->unique_identifier,
                $barcodeGenerator::TYPE_CODE_128
            );

            $barcodeBase64 = base64_encode($barcodeBinary);

            Log::info('Barcode manually generated successfully in VoucherMail', [
                'voucher_id' => $voucher->id,
                'barcode_base64_length' => strlen($barcodeBase64),
            ]);

            $vouchersWithBarcodes[] = [
                'voucher' => $voucher,
                'barcodeBase64' => $barcodeBase64,
            ];
        }

        $pdf = Pdf::loadView('emails.voucher_pdf', [
            'vouchersWithBarcodes' => $vouchersWithBarcodes,
            'buyerName'            => $this->buyerName,
            'purchaseDate'         => $this->vouchers->first()?->purchases->first()?->created_at,
        ])->setPaper('a4');

        $pdfContents = $pdf->output();

        return $this->subject(__('messages.your_e_voucher_subject'))
            ->view('emails.voucher', [
                'buyerName'       => $this->buyerName,
                'headerImagePath' => public_path('images/mail/header.png'),
                'footerPath'    => public_path('images/mail/footer.png'),
            ])
            ->attachData($pdfContents, 'e-voucher' . time() . '.pdf', [
                'mime' => 'application/pdf',
            ]);
    }
}
