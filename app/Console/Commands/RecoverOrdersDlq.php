<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue;
use App\Modules\Notifications\Jobs\SendOrderEmailJob;
use RuntimeException;
use VladimirYuldashev\LaravelQueueRabbitMQ\Queue\RabbitMQQueue;

class RecoverOrdersDlq extends Command
{
    protected $signature = 'orders:recover-dlq';

    protected $description = 'Recover Laravel jobs from the orders RabbitMQ dead-letter queue';

    public function handle(): int
    {
        $queue = Queue::connection('rabbitmq');

        if (! $queue instanceof RabbitMQQueue) {
            throw new RuntimeException('The "rabbitmq" queue connection is not using the RabbitMQ driver.');
        }

        try {
            $channel = $queue->getChannel();
            $channel->confirm_select();

            $returnedMessage = null;
            $channel->set_return_listener(function ($replyCode, $replyText, $exchange, $routingKey) use (&$returnedMessage): void {
                $returnedMessage = sprintf(
                    'RabbitMQ returned the message (reply %s: %s, exchange %s, routing key %s).',
                    $replyCode,
                    $replyText,
                    $exchange,
                    $routingKey
                );
            });

            $recovered = 0;

            while ($message = $channel->basic_get('orders-dlq')) {
                $payload = $message->getBody();
                $decoded = json_decode($payload, true);

                $isLaravelPayload = is_array($decoded)
                    && is_string($decoded['job'] ?? null)
                    && is_array($decoded['data'] ?? null)
                    && is_string($decoded['data']['command'] ?? null)
                    && is_string($decoded['data']['commandName'] ?? null);
                $isLegacyOrderJob = is_array($decoded)
                    && is_array($decoded['orderData'] ?? null)
                    && is_string($decoded['userEmail'] ?? null);

                if (! $isLaravelPayload && ! $isLegacyOrderJob) {
                    $channel->basic_nack($message->getDeliveryTag(), false, true);

                    throw new RuntimeException(
                        'A message in orders-dlq is not a recognized Laravel job payload. '
                        .'It was returned to the DLQ without being acknowledged.'
                    );
                }

                $returnedMessage = null;
                if ($isLaravelPayload) {
                    $queue->pushRaw($payload, 'default');
                } else {
                    $queue->push(
                        new SendOrderEmailJob($decoded['orderData'], $decoded['userEmail']),
                        '',
                        'default'
                    );
                }

                $channel->wait_for_pending_acks_returns(5);

                if ($returnedMessage !== null) {
                    $channel->basic_nack($message->getDeliveryTag(), false, true);

                    throw new RuntimeException($returnedMessage);
                }

                $channel->basic_ack($message->getDeliveryTag());
                $recovered++;
            }

            $this->info("Recovered {$recovered} message(s) into the RabbitMQ 'default' queue.");
            $this->line('Run them with: php artisan queue:work rabbitmq --queue=default');
        } finally {
            $queue->close();
        }

        return self::SUCCESS;
    }
}
