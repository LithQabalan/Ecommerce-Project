<?php

namespace App\Modules\Notifications\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Throwable;

class SendOrderEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $orderData;
    public $userEmail;
    public $traceId;

    public $tries = 3;
    public $backoff = [10, 30, 60];

    public function __construct(array $orderData, string $userEmail, ?string $traceId = null)
    {
        $this->orderData = $orderData;
        $this->userEmail = $userEmail;
        $this->traceId = $traceId ?? ('TRACE-' . strtoupper(\Illuminate\Support\Str::random(8)));
    }

    public function handle()
    {
        Log::info("Worker :  " . config('app.name'));

        Mail::send('notifications::emails.shipped', ['order' => $this->orderData], function ($message) {
            $message->to($this->userEmail)
                    ->subject('📦 Order Confirmation #' . ($this->orderData['id'] ?? ''));
        });

        $logPayload = [
            'timestamp'           => now()->format('Y-m-d H:i:s.v'),
            'trace_id'            => $this->traceId,
            'service'             => 'RABBITMQ-WORKER (' . gethostname() . ')',
            'event'               => 'Job pulled from RabbitMQ queue, processed, and confirmation email sent',
            'parameters_received' => [
                'order_id'       => $this->orderData['id'] ?? null,
                'customer_email' => $this->userEmail,
            ],
            'status'              => 'Background job processed & Email sent successfully',
        ];

        Log::channel('single')->info("TRACE_JSON::\n" . json_encode($logPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function failed(\Throwable $exception)
    {
        try {
            $payload = json_encode($this);
            Queue::connection('rabbitmq')->pushRaw($payload, 'orders-dlq');

            $failPayload = [
                'timestamp' => now()->format('Y-m-d H:i:s.v'),
                'trace_id'  => $this->traceId,
                'service'   => 'RABBITMQ-WORKER (' . gethostname() . ')',
                'event'     => 'Job failed and transferred to Dead Letter Queue (DLQ)',
                'error'     => $exception->getMessage(),
                'status'    => 'Failed and moved to DLQ',
            ];
            Log::channel('single')->info("TRACE_JSON::\n" . json_encode($failPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (Throwable $e) {
            Log::error('Failed to push message to DLQ because RabbitMQ is down: ' . $e->getMessage());
        }
    }
}
