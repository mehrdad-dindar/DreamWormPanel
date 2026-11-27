<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use App\Support\JalaliHelper;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ProcessWooOrderCreate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $topic;
    public $payload;

    public function __construct($topic, array $payload)
    {
        $this->topic = $topic;
        $this->payload = $payload;
    }

    public function handle(): void
    {
        try {
            switch ($this->topic) {
                case 'order.created':
                case 'order.updated':
                    $this->syncOrder();
                    break;
                case 'order.deleted':
                    $this->deleteOrder();
                    break;
                default:
                    Log::info('Unhandled Woo topic', ['topic' => $this->topic]);
            }
        } catch (Throwable $e) {
            Log::error('Error processing Woo webhook', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    protected function syncOrder(): void
    {
        $orderData = $this->payload['order'] ?? $this->payload;

        $customer = $this->getCustomer($orderData);
        $wooId = $orderData['id'] ?? null;
        $price = (int) round((float) ($orderData['total'] ?? 0));
        $deliverType = $this->getDeliverType($orderData['shipping_lines'] ?? []);
        $status = $orderData['status'] ?? 'pending';

        $match = [];
        if ($wooId) {
            $match['woo_id'] = $wooId;
        }

        $data = [
            'customer_id' => $customer->id,
            'user_id' => $customer->id,
            'price' => $price,
            'deliver_type' => $deliverType,
            'status' => $status,
        ];

        $order = Order::updateOrCreate($match, $data);
        $this->syncOrderItems($order, $orderData['line_items'] ?? []);

        if ($status === 'processing') {
            $this->setTransaction($customer, $orderData);
        }

        Log::info('order synced from Woo', ['order_id' => $order->id, 'woo_id' => $wooId]);
    }

    protected function deleteOrder(): void
    {
        //
    }

    private function getCustomer(array $orderData): User
    {
        $match = [];
        if (isset($orderData['billing']['phone'])) {
            $phone = $orderData['billing']['phone'];
            if (Str::startsWith($phone, '+98')) {
                $phone = (string) Str::of($phone)->replace('+98', '0');
            }
            $match['phone'] = $phone;
        } elseif (isset($orderData['customer_id'])) {
            $match['woo_id'] = $orderData['customer_id'];
        }

        $name = trim(($orderData['billing']['first_name'] ?? '') . ' ' . ($orderData['billing']['last_name'] ?? ''));

        $data = [
            'name' => $name !== '' ? $name : 'مشتری',
            'email' => $orderData['billing']['email'] ?? null,
        ];

        return User::updateOrCreate($match, $data);
    }

    private function getDeliverType(array $shipping_lines): bool
    {
        $shippingId = $shipping_lines[0]['instance_id'] ?? null;

        return $shippingId === '2' || $shippingId === '6';
    }

    protected function syncOrderItems(Order $order, array $lineItems): void
    {
        if (empty($lineItems)) {
            Log::warning('Order has no line items', ['order_id' => $order->id]);

            return;
        }

        foreach ($lineItems as $item) {
            $wooProductId = $item['product_id'] ?? null;
            $quantity = $item['quantity'] ?? 1;
            $price = (int) ($item['total'] ?? 0) + (int) ($item['total_tax'] ?? 0);

            $product = Product::where('woo_id', $wooProductId)->first();

            $match = [
                'order_id' => $order->id,
                'product_id' => $product?->id,
            ];

            $data = [
                'quantity' => $quantity,
                'price' => $price,
                'custom_price' => false,
            ];

            OrderItem::updateOrCreate($match, $data);
        }

        Log::info('Order items synced', ['order_id' => $order->id]);
    }

    protected function setTransaction(User $customer, array $orderData): void
    {
        $orderId = $orderData['id'] ?? 'نامشخص';
        $description = "پرداخت سفارش شماره: {$orderId}\n";

        if (isset($orderData['payment_method_title'])) {
            $description .= $orderData['payment_method_title'] . "\n";
        }

        if (isset($orderData['transaction_id'])) {
            $description .= $orderData['transaction_id'] . "\n";
        }

        if (isset($orderData['customer_note'])) {
            $description .= "================ توضیحات سفارش ===============\n";
            $description .= $orderData['customer_note'] . "\n";
        }

        $customer->transactions()->create([
            'type' => Transaction::TYPE_INCOME,
            'amount' => (int) round((float) ($orderData['total'] ?? 0)),
            'category' => 'سفارش سایت',
            'transaction_date' => JalaliHelper::today()->toDateString(),
            'description' => $description,
            'source' => 'woocommerce',
        ]);
    }
}
