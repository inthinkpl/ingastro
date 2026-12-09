<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderPlaced implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public Order $order;

    /**
     * Tworzy nową instancję zdarzenia.
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Definiuje kanał rozgłoszeniowy.
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('kds'),
        ];
    }

    /**
     * Nazwa zdarzenia, którą odbierze frontend Vue 3.
     */
    public function broadcastAs(): string
    {
        return 'order.placed';
    }

    /**
     * Lekki ładunek danych (poniżej limitu 10 KB Pushera).
     */
    public function broadcastWith(): array
    {
        return [
            'id'    => $this->order->id,
            'order' => [
                'id'             => $this->order->id,
                'table_number'   => $this->order->table_number,
                'type'           => $this->order->type,
                'status'         => $this->order->status,
                'payment_method' => $this->order->payment_method,
                'payment_status' => $this->order->payment_status,
                'total_price'    => $this->order->total_price,
                'created_at'     => $this->order->created_at?->toISOString(),
            ],
        ];
    }
}