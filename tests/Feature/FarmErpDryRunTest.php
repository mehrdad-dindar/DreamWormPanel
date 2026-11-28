<?php

use App\Models\Batch;
use App\Models\BreederTray;
use App\Models\DailyReport;
use App\Models\InventoryMovement;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BreedingEngineService;
use Database\Seeders\BreederTraySeeder;
use Database\Seeders\FarmPermissionsSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ShieldSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('queue.default', 'sync');
    Config::set('services.telegram-bot-api.token', 'test-tg-token');
    Config::set('services.telegram-bot-api.secret_token', 'tg-secret-123');
    Config::set('services.telegram-bot-api.team_chat_id', '-100111');
    Config::set('services.telegram-bot-api.partners_chat_id', '-100222');

    Config::set('services.bale.enabled', true);
    Config::set('services.bale.token', 'test-bale-token');
    Config::set('services.bale.webhook_secret', 'bale-secret-456');
    Config::set('services.bale.team_chat_id', '999000');
    Config::set('services.bale.mirror_cross_platform', true);

    Config::set('services.openrouter.api_key', 'test-openrouter-key');

    $this->seed([
        ShieldSeeder::class,
        RoleSeeder::class,
        UserSeeder::class,
        BreederTraySeeder::class,
        FarmPermissionsSeeder::class,
    ]);

    User::where('name', 'Mehrdad')->update(['telegram_id' => 1111, 'bale_id' => 2111]);
    User::where('name', 'Kasra')->update(['telegram_id' => 1222, 'bale_id' => 2222]);
    User::where('name', 'Yousef')->update(['telegram_id' => 1333, 'bale_id' => 2333]);
});

it('rejects unauthorized telegram and bale webhooks and enforces idempotency', function () {
    Http::fake();

    // Telegram invalid secret -> 403
    $this->postJson('/api/v1/telegram/webhook', ['update_id' => 1])
        ->assertStatus(403);

    // Bale invalid secret -> 403
    $this->postJson('/api/v1/bale/webhook/wrong-secret', ['update_id' => 1])
        ->assertStatus(403);

    // Valid Telegram #انجام with unknown code, then duplicate update_id
    $payload = [
        'update_id' => 777001,
        'message' => [
            'message_id' => 50,
            'from' => ['id' => 1111, 'first_name' => 'Mehrdad', 'is_bot' => false],
            'chat' => ['id' => -100111],
            'text' => '#انجام T-99999',
        ],
    ];

    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-123'])
        ->postJson('/api/v1/telegram/webhook', $payload)
        ->assertOk()
        ->assertJson(['ok' => true, 'queued' => true]);

    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-123'])
        ->postJson('/api/v1/telegram/webhook', $payload)
        ->assertOk()
        ->assertJson(['ok' => true, 'duplicate' => true]);
});

it('processes daily report, finance RBAC, task lifecycle, and breeder tray ranges across Telegram and Bale', function () {
    Http::fake(function ($request) {
        $url = $request->url();

        if (str_contains($url, 'openrouter.ai')) {
            $system = data_get($request->data(), 'messages.0.content', '');
            $user = data_get($request->data(), 'messages.1.content', '');

            if (str_contains($system, 'daily report')) {
                return Http::response([
                    'choices' => [['message' => ['content' => json_encode([
                        'bran_bags' => 2,
                        'bran_kg' => null,
                        'carrot_barrels' => 1,
                        'carrot_kg' => null,
                        'carrot_pulp_kg' => 0,
                        'larvae_harvested_kg' => 12,
                        'frass_kg' => 30,
                        'temperature' => 26.5,
                        'humidity' => 60.0,
                        'mortality_status' => 'normal',
                        'notes' => 'همه‌چیز نرمال',
                    ])]]],
                ], 200);
            }

            if (str_contains($system, 'financial parser')) {
                $isCapital = str_contains($user, 'تنخواه');

                return Http::response([
                    'choices' => [['message' => ['content' => json_encode([
                        'type' => $isCapital ? 'capital_injection' : 'expense',
                        'amount_toman' => $isCapital ? 5000000 : 200000,
                        'category' => $isCapital ? 'تامین سرمایه / تنخواه' : 'خرید سبوس',
                        'description' => $isCapital ? 'تامین تنخواه' : 'خرید سبوس',
                        'bran_bags' => $isCapital ? null : 4,
                        'bran_kg' => null,
                    ])]]],
                ], 200);
            }

            if (str_contains($system, 'task parser')) {
                return Http::response([
                    'choices' => [['message' => ['content' => json_encode([
                        'assignee' => 'کسرا',
                        'accountable' => 'مهرداد',
                        'task_type' => 'periodic',
                        'description' => 'تخم‌گیری توری ۱ تا ۵',
                        'deadline_text' => 'فردا',
                    ])]]],
                ], 200);
            }

            if (str_contains($system, 'breeder mesh trays')) {
                if (str_contains($user, 'پر شد')) {
                    return Http::response([
                        'choices' => [['message' => ['content' => json_encode([
                            'action' => 'stock_trays',
                            'tray_ranges' => ['1-5'],
                            'grams_per_tray' => 300,
                        ])]]],
                    ], 200);
                }

                return Http::response([
                    'choices' => [['message' => ['content' => json_encode([
                        'action' => 'egg_harvest',
                        'tray_ranges' => ['1-5'],
                        'actual_boxes' => 8,
                    ])]]],
                ], 200);
            }

            return Http::response([
                'choices' => [['message' => ['content' => 'خدا قوت همکار عزیز، وضعیت سالن عالی است.']]],
            ], 200);
        }

        return Http::response(['ok' => true, 'result' => ['message_id' => 999]], 200);
    });

    // 1. #گزارش from Kasra via Bale -> 2 bags bran = 100kg, 1 barrel carrot = 40kg
    $this->postJson('/api/v1/bale/webhook/bale-secret-456', [
        'update_id' => 101,
        'message' => [
            'message_id' => 1001,
            'from' => ['id' => 2222, 'first_name' => 'Kasra', 'is_bot' => false],
            'chat' => ['id' => 999000],
            'text' => '#گزارش امروز ۲ گونی سبوس و ۱ بشکه هویج مصرف شد دما ۲۶.۵ رطوبت ۶۰',
        ],
    ])->assertOk();

    expect(DailyReport::count())->toBe(1);
    expect((float) DailyReport::first()->bran_kg)->toBe(100.0);
    expect((float) DailyReport::first()->carrot_kg)->toBe(40.0);

    // 2. #مالی from Kasra (unauthorized role) -> rejected politely, 0 transactions created
    $this->postJson('/api/v1/bale/webhook/bale-secret-456', [
        'update_id' => 102,
        'message' => [
            'message_id' => 1002,
            'from' => ['id' => 2222, 'first_name' => 'Kasra', 'is_bot' => false],
            'chat' => ['id' => 999000],
            'text' => '#مالی 200 تومن خرید',
        ],
    ])->assertOk();
    expect(Transaction::count())->toBe(0);

    // 3. #مالی from Mehrdad (capital_injection) and Yousef (bran purchase -> adds 200kg to inventory)
    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-123'])
        ->postJson('/api/v1/telegram/webhook', [
            'update_id' => 103,
            'message' => [
                'message_id' => 1003,
                'from' => ['id' => 1111, 'first_name' => 'Mehrdad', 'is_bot' => false],
                'chat' => ['id' => -100111],
                'text' => '#مالی ۵ میلیون واریز تنخواه',
            ],
        ])->assertOk();

    $this->postJson('/api/v1/bale/webhook/bale-secret-456', [
        'update_id' => 104,
        'message' => [
            'message_id' => 1004,
            'from' => ['id' => 2333, 'first_name' => 'Yousef', 'is_bot' => false],
            'chat' => ['id' => 999000],
            'text' => '#مالی ۲۰۰ تومن خرید ۴ گونی سبوس',
        ],
    ])->assertOk();

    expect(Transaction::capitalInjection()->sum('amount'))->toBe(5000000);
    expect(Transaction::operationalExpense()->sum('amount'))->toBe(200000);
    expect(InventoryMovement::currentStockKg(InventoryMovement::ITEM_BRAN))->toBe(100.0); // +200 -100

    // 4. #وظیفه from Mehrdad on Bale -> creates TB-1005, then #انجام TB-1005 from Kasra on Telegram (0 AI tokens)
    $this->postJson('/api/v1/bale/webhook/bale-secret-456', [
        'update_id' => 105,
        'message' => [
            'message_id' => 1005,
            'from' => ['id' => 2111, 'first_name' => 'Mehrdad', 'is_bot' => false],
            'chat' => ['id' => 999000],
            'text' => '#وظیفه کسرا فردا تخم‌گیری توری ۱ تا ۵ را انجام بده',
        ],
    ])->assertOk();

    expect(Task::where('code', 'TB-1005')->exists())->toBeTrue();

    $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-123'])
        ->postJson('/api/v1/telegram/webhook', [
            'update_id' => 106,
            'message' => [
                'message_id' => 1006,
                'from' => ['id' => 1222, 'first_name' => 'Kasra', 'is_bot' => false],
                'chat' => ['id' => -100111],
                'text' => '#انجام TB-1005',
            ],
        ])->assertOk();

    expect(Task::where('code', 'TB-1005')->first()->status)->toBe(Task::STATUS_COMPLETED);

    // 5. #بچ stock trays 1..5 then egg harvest 1..5 + 8 new egg_micro trays
    $this->postJson('/api/v1/bale/webhook/bale-secret-456', [
        'update_id' => 107,
        'message' => [
            'message_id' => 1007,
            'from' => ['id' => 2222, 'first_name' => 'Kasra', 'is_bot' => false],
            'chat' => ['id' => 999000],
            'text' => '#بچ توری ۱ تا ۵ با سوسک جوان ۳۰۰ گرمی پر شد',
        ],
    ])->assertOk();

    $this->postJson('/api/v1/bale/webhook/bale-secret-456', [
        'update_id' => 108,
        'message' => [
            'message_id' => 1008,
            'from' => ['id' => 2222, 'first_name' => 'Kasra', 'is_bot' => false],
            'chat' => ['id' => 999000],
            'text' => '#بچ تخم‌گیری توری ۱ تا ۵ انجام شد و ۸ سینی جدید اضافه شد',
        ],
    ])->assertOk();

    expect(BreederTray::inUse()->count())->toBe(5);
    expect(BreederTray::where('tray_number', 5)->first()->egg_harvest_count)->toBe(1);
    expect(Batch::active()->where('stage', Batch::STAGE_EGG_MICRO)->sum('actual_boxes'))->toBe(8);

    // 6. BreedingEngineService deterministic check
    $analysis = app(BreedingEngineService::class)->analyze();
    expect($analysis['breeder_fleet']['active_boxes'])->toBe(5);
    expect($analysis['capacity']['used_trays'])->toBe(13); // 5 breeders + 8 egg_micro
});

it('enforces strict read-only permissions for partner role', function () {
    $kasra = User::where('name', 'Kasra')->first();
    $kasra->syncRoles([User::ROLE_PARTNER]);

    expect($kasra->can('ViewAny:DailyReport'))->toBeTrue();
    expect($kasra->can('Create:DailyReport'))->toBeFalse();
    expect($kasra->can('Delete:Transaction'))->toBeFalse();
    expect($kasra->can('Update:Batch'))->toBeFalse();
});
