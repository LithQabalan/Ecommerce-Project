<?php

namespace Tests\Unit;

use App\Modules\Notifications\Jobs\SendOrderEmailJob;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendOrderEmailJobTest extends TestCase
{
    public function test_it_sends_the_order_confirmation_using_the_notification_view(): void
    {
        $transport = Mail::mailer('array')->getSymfonyTransport();

        (new SendOrderEmailJob([
            'id' => 42,
            'total_amount' => 120,
            'status' => 'pending',
        ], 'customer@example.com'))->handle();

        $this->assertCount(1, $transport->messages());

        $email = $transport->messages()->first()->getOriginalMessage();

        $this->assertSame('customer@example.com', $email->getTo()[0]->getAddress());
        $this->assertSame('📦 Order Confirmation #42', $email->getSubject());
        $this->assertStringContainsString('42', $email->getHtmlBody());
    }
}
