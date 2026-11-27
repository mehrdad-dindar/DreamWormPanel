<?php

namespace App\Traits;

use App\Models\Product;
use Exception;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Http;

trait Woo
{
    public function getProducts(): array
    {
        try {
            $baseUrl = rtrim((string) config('services.woocommerce.base_url'), '/');
            $consumerKey = (string) config('services.woocommerce.consumer_key');
            $consumerSecret = (string) config('services.woocommerce.consumer_secret');

            $response = Http::withBasicAuth($consumerKey, $consumerSecret)
                ->timeout(15)
                ->get("{$baseUrl}/products");

            if ($response->successful()) {
                $data = $response->json();

                Notification::make()
                    ->success()
                    ->title('اطلاعات با موفقیت از API دریافت شد')
                    ->body('لیست محصولات به صورت کامل دریافت شد')
                    ->send();

                return array_map(function ($item) {
                    return [
                        'id' => $item['id'],
                        'name' => $item['name'],
                        'price' => $item['sale_price'],
                    ];
                }, $data);
            }

            Notification::make()
                ->danger()
                ->title('خطا در پردازش API')
                ->body($response->json('message'))
                ->send();

            return [
                'error' => 'خطا در پردازش API',
                'message' => $response->json('message'),
            ];
        } catch (Exception $e) {
            Notification::make()
                ->danger()
                ->title((string) $e->getCode())
                ->body($e->getMessage())
                ->send();

            return [
                'error' => $e->getCode(),
                'message' => $e->getMessage(),
            ];
        }
    }

    public function updateProducts(): void
    {
        $products = $this->getProducts();

        if (! array_key_exists('error', $products)) {
            foreach ($products as $product) {
                Product::updateOrCreate(['id' => $product['id']], [
                    'name' => $product['name'],
                    'price' => $product['price'],
                ]);
            }

            Notification::make()
                ->success()
                ->title('بروزرسانی کامل شد')
                ->body('اطلاعات محصولات در پایگاه داده بروزرسانی شد.')
                ->send();
        }
    }
}
