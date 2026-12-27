<?php

namespace Tests\Unit;

use App\Modules\Orders\Events\NewOrderCreated;
use App\Modules\Orders\Events\OrderStatusUpdated;
use App\Modules\Orders\Models\Order;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OrderBroadcastTest extends TestCase
{
    public function test_order_events_use_the_expected_private_channels_and_names(): void
    {
        $order = new Order(['user_id' => 42]);
        $order->id = 314;
        $created = new NewOrderCreated($order);
        $updated = new OrderStatusUpdated($order);

        $this->assertSame('order.created', $created->broadcastAs());
        $this->assertSame('private-admin.dashboard', $created->broadcastOn()[0]->name);

        $this->assertSame('status.updated', $updated->broadcastAs());
        $this->assertSame('private-order.314', $updated->broadcastOn()[0]->name);
    }

    public function test_private_order_and_admin_channels_are_registered(): void
    {
        $channels = Broadcast::getChannels();

        $this->assertArrayHasKey('order.{orderId}', $channels);
        $this->assertTrue(($channels['admin.dashboard'])((object) ['role' => 'admin']));
        $this->assertFalse(($channels['admin.dashboard'])((object) ['role' => 'customer']));
    }

    public function test_order_events_are_queued_as_broadcast_jobs(): void
    {
        Queue::fake();

        $order = new Order(['user_id' => 42]);

        event(new NewOrderCreated($order));
        event(new OrderStatusUpdated($order));

        $this->assertCount(2, Queue::pushed(BroadcastEvent::class));
    }
}
