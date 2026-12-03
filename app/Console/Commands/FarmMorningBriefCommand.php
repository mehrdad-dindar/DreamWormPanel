<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\BreedingEngineService;
use App\Services\MessengerService;
use App\Services\OpenRouterService;
use App\Services\TelegramBotService;
use App\Support\JalaliHelper;
use Illuminate\Console\Command;

class FarmMorningBriefCommand extends Command
{
    protected $signature = 'farm:morning-brief
                            {--dry-run : Print the briefing in terminal without sending to Telegram/Bale}';

    protected $description = 'Send the daily 08:00 Asia/Tehran operational morning briefing to team groups';

    public function handle(
        BreedingEngineService $engine,
        OpenRouterService $ai,
        MessengerService $messenger
    ): int {
        $data = $engine->analyze();
        $message = $this->buildMessage($data, $ai);

        if ($this->option('dry-run')) {
            $this->line(strip_tags($message));

            return self::SUCCESS;
        }

        $replyMarkup = [
            'inline_keyboard' => [
                [
                    ['text' => '📦 موجودی و توری‌ها', 'callback_data' => 'farm:status'],
                    ['text' => '📋 کارهای باز من', 'callback_data' => 'farm:my_tasks'],
                ],
                [
                    ['text' => '🌡 اقلیم ۳ روزه', 'callback_data' => 'farm:climate'],
                    ['text' => '🦋 نیاز شفیره‌گیری', 'callback_data' => 'farm:pupation'],
                ],
            ],
        ];

        $messenger->broadcastToTeam($message, $replyMarkup);
        $this->info("Morning briefing sent successfully for {$data['jalali_date']}.");

        return self::SUCCESS;
    }

    private function buildMessage(array $data, OpenRouterService $ai): string
    {
        $lines = [
            "☀️ <b>برنامه عملیاتی صبحگاهی کارگاه</b> — {$data['jalali_full_date']}",
        ];

        // 1. Today's Shift with Real Mentions
        if ($data['shifts']['has_schedule']) {
            $shiftParts = array_map(function (array $s) {
                $userModel = ! empty($s['user_id']) ? User::find($s['user_id']) : null;
                $nameTag = $userModel
                    ? TelegramBotService::mentionTag($userModel, $s['name'])
                    : TelegramBotService::escape($s['name']);

                return $nameTag . ' (' . JalaliHelper::toPersianDigits($s['planned_hours']) . ' ساعت - ' . TelegramBotService::escape($s['shift_type_label']) . ')';
            }, $data['shifts']['items']);
            $lines[] = '🧑‍🌾 <b>مسئول شیفت امروز:</b> ' . implode(' + ', $shiftParts);
        } else {
            $lines[] = '🧑‍🌾 <b>مسئول شیفت امروز:</b> برنامه شیفت ثبت نشده است.';
        }

        // 2. Wet Feeding Every-Other-Day Watchdog (Kasra's Rule) + Hygiene
        $wf = $data['wet_feed'];
        $wfIcon = match ($wf['status']) {
            'overdue_critical' => '🚨',
            'due_today' => '🥕',
            default => '🥣',
        };
        $lines[] = "{$wfIcon} <b>خوراک‌دهی تر (یک‌روزدرمیان):</b> " . TelegramBotService::escape($wf['message']);
        if ($wf['is_due']) {
            $lines[] = '  🧹 <i>یادآوری بهداشت سالن: پس از خوراک‌دهی، هیچ ماده فاسدشدنی یا پسماندی روی سینک و کف سالن باقی نماند (جلوگیری از مگس و کپک).</i>';
        }

        // 3. Climate 3-day average & alerts
        $climate = $data['climate'];
        $tempStr = $climate['avg_temp'] !== null ? JalaliHelper::toPersianDigits($climate['avg_temp']) . '°C' : 'ثبت‌نشده';
        $humStr = $climate['avg_humidity'] !== null ? JalaliHelper::toPersianDigits($climate['avg_humidity']) . '%' : 'ثبت‌نشده';
        $lines[] = "🌡 <b>میانگین اقلیم ۳ روزه:</b> دما {$tempStr} (هدف ۲۵-۲۸) | رطوبت {$humStr} (هدف ۵۵-۶۵)";

        foreach ($climate['alerts'] as $alert) {
            $lines[] = '  ⚠️ ' . TelegramBotService::escape($alert);
        }

        // 4. 50-Tray Breeder Fleet & Pupation Pipeline
        $bf = $data['breeder_fleet'];
        $pp = $data['pupation_pipeline'];
        $lines[] = '';
        $lines[] = '🪲 <b>ناوگان ۵۰ توری مولد:</b> '
            . JalaliHelper::toPersianDigits($bf['active_boxes']) . '/' . JalaliHelper::toPersianDigits($bf['target_boxes'])
            . ' فعال (خالی: ' . JalaliHelper::toPersianDigits($bf['empty_boxes']) . ($bf['empty_boxes'] > 0 ? "؛ توری‌های {$bf['formatted_empty_trays']}" : '') . ')';

        if ($bf['due_harvest_count'] > 0) {
            $overdueTag = $bf['overdue_harvest_count'] > 0
                ? ' (شامل ' . JalaliHelper::toPersianDigits($bf['overdue_harvest_count']) . ' توری معوق!)'
                : '';
            $lines[] = "  🥚 <b>تخم‌گیری ۵ روزه امروز:</b> توری‌های {$bf['formatted_due_trays']}{$overdueTag}";
        } else {
            $lines[] = '  🥚 <b>تخم‌گیری امروز:</b> مورد سررسیدشده‌ای نیست.';
        }

        if ($bf['needs_sorting_count'] > 0) {
            $lines[] = "  🚨 <b>الزامی - زنده‌مرده‌گیری سیکل ۸ (تجمیع ۴۰۰ گرمی):</b> توری‌های {$bf['formatted_sorting_trays']}";
        }
        if ($bf['needs_retirement_count'] > 0) {
            $lines[] = "  🛑 <b>خروج قطعی سیکل ۱۱:</b> توری‌های {$bf['formatted_retirement_trays']}";
        }
        if ($pp['net_deficit_trays'] > 0) {
            $candidateStr = ! empty($pp['candidate_larvae_batches'])
                ? ' | بچ‌های آماده شفیره‌گیری (الک ۳mm): ' . implode('، ', array_map(
                    fn (array $c) => "#{$c['batch_number']} (" . JalaliHelper::toPersianDigits($c['age_days']) . ' روز)',
                    $pp['candidate_larvae_batches']
                ))
                : '';
            $lines[] = '  🦋 <b>نیاز شفیره‌گیری (افق ۲۱ روزه):</b> '
                . JalaliHelper::toPersianDigits($pp['needed_pupa_kg']) . ' کیلوگرم شفیره باکیفیت (جبران '
                . JalaliHelper::toPersianDigits($pp['net_deficit_trays']) . " توری){$candidateStr}";
        }

        // 5. DreamWorm 2-Pass Sifting & Sizing Biological Actions
        $ba = $data['batch_actions'];
        $batchLines = [];
        if (! empty($ba['first_sift_split_overdue'])) {
            $batchLines[] = '  • 🔴 اولویت کودگیری اول و تقسیم ۱۵۰ گرمی (≥۶۵ روز): ' . $this->formatBatchList($ba['first_sift_split_overdue']);
        }
        if (! empty($ba['first_sift_split_window'])) {
            $batchLines[] = '  • 🔀 پنجره بازرسی کودگیری اول و تقسیم ۱ به ۳ (روز ۴۵-۶۵): ' . $this->formatBatchList($ba['first_sift_split_window']);
        }
        if (! empty($ba['sizing_harvest_ready'])) {
            $batchLines[] = '  • 🧺 آماده کودگیری دوم و سایزگیری ۳ / ۱.۵ / ۱.۷ میلی‌متر (روز ۸۰-۱۰۰): ' . $this->formatBatchList($ba['sizing_harvest_ready']);
        }
        if (! empty($ba['stalled_over_100d'])) {
            $batchLines[] = '  • ⚠️ بچ‌های معوق بالای ۱۰۰ روز (بررسی دما و الک ۱.۷mm): ' . $this->formatBatchList($ba['stalled_over_100d']);
        }
        if (! empty($ba['pupa_emergence_ready'])) {
            $batchLines[] = '  • 🪲 خروج سوسک از شفیره (≥۷ روز - آماده‌سازی توری ۳۰۰ گرمی): ' . $this->formatBatchList($ba['pupa_emergence_ready']);
        }
        if (! empty($ba['pupa_overdue'])) {
            $batchLines[] = '  • ⚠️ پیگیری شفیره بالای ۱۴ روز: ' . $this->formatBatchList($ba['pupa_overdue']);
        }

        if (! empty($batchLines)) {
            $lines[] = '';
            $lines[] = '🧬 <b>عملیات بیولوژیک و الک امروز سینی‌های پرورشی:</b>';
            $lines = array_merge($lines, $batchLines);
        }

        // 6. Bran Runway & Hall Capacity
        $fi = $data['feed_and_inventory'];
        $cap = $data['capacity'];
        $runwayLabel = $fi['bran_runway_days'] !== null
            ? JalaliHelper::toPersianDigits($fi['bran_runway_days']) . ' روز'
            : 'نامشخص';
        $branIcon = $fi['bran_alert'] === 'ok' ? '🌾' : '🔴';

        $lines[] = '';
        $lines[] = "{$branIcon} <b>انبار سبوس:</b> موجودی موثر "
            . JalaliHelper::toPersianDigits($fi['effective_bran_stock_kg'])
            . " کیلوگرم (Runway: <b>{$runwayLabel}</b>)";

        if ($fi['bran_alert'] !== 'ok') {
            $warningDays = JalaliHelper::toPersianDigits($fi['bran_warning_days'] ?? 10);
            $lines[] = "  🚨 <b>هشدار تدارکات:</b> موجودی سبوس زیر {$warningDays} روز است! هماهنگی خرید فوری با یوسف و مهرداد عزیز.";
        }

        $lines[] = '🏭 <b>اشغال سالن:</b> '
            . JalaliHelper::toPersianDigits($cap['used_trays']) . '/' . JalaliHelper::toPersianDigits($cap['total_capacity'])
            . ' سینی (' . JalaliHelper::toPersianDigits($cap['utilization_pct']) . '%)';

        // 7. Open Tasks per Team Member
        $tasks = $data['tasks'];
        if ($tasks['open_count'] > 0) {
            $lines[] = '';
            $lines[] = '📌 <b>وظایف باز تیم (' . JalaliHelper::toPersianDigits($tasks['open_count']) . ' مورد):</b>';
            foreach ($tasks['by_assignee'] as $member => $items) {
                $summary = collect($items)->take(3)->map(function (array $t) {
                    $overdueMark = $t['is_overdue'] ? '🔴' : '';

                    return "{$overdueMark}<code>{$t['code']}</code> " . TelegramBotService::escape($t['description']);
                })->implode(' | ');
                $lines[] = '  • <b>' . TelegramBotService::escape($member) . ':</b> ' . $summary;
            }
        }

        // 8. Respectful AI Motivational Note
        $aiNote = $this->generateAiMotivation($data, $ai);
        $lines[] = '';
        $lines[] = '✨ ' . TelegramBotService::escape($aiNote);

        return implode("\n", $lines);
    }

    private function formatBatchList(array $items): string
    {
        return collect($items)
            ->map(fn (array $i) => "#{$i['batch_number']} (" . JalaliHelper::toPersianDigits($i['days']) . ' روز / ' . JalaliHelper::toPersianDigits($i['boxes']) . ' سینی)')
            ->implode('، ');
    }

    private function generateAiMotivation(array $data, OpenRouterService $ai): string
    {
        $systemPrompt = <<<'PROMPT'
You are "الکس", a respectful, encouraging Iranian Agri-Tech operations coordinator for DreamWorm mealworm farm.
Write ONE short, warm, motivating Persian morning note (max 2 sentences, plain text only, NO markdown/HTML/asterisks).
Rules:
- NEVER use the word "کارگر".
- Highlight today's top priority (especially if wet feeding is overdue/due or cycle 8 sorting is due) cleanly without inventing numbers.
PROMPT;

        $shiftNames = collect($data['shifts']['items'])->pluck('name')->implode(' و ') ?: 'تیم محترم';
        $context = "مسئول شیفت امروز: {$shiftNames}\n"
            . "وضعیت خوراک تر: {$data['wet_feed']['status']} ({$data['wet_feed']['message']})\n"
            . "توری‌های نیازمند تخم‌گیری: {$data['breeder_fleet']['due_harvest_count']}\n"
            . "توری‌های نیازمند زنده‌مرده‌گیری سیکل ۸: {$data['breeder_fleet']['needs_sorting_count']}\n"
            . "وضعیت سبوس: {$data['feed_and_inventory']['bran_alert']}\n"
            . "وظایف باز: {$data['tasks']['open_count']}";

        $generated = $ai->generateText($systemPrompt, $context, 1800);

        if (filled($generated)) {
            return trim(strip_tags($generated));
        }

        return "{$shiftNames} عزیز، روزتان بخیر و پرانرژی؛ لطفاً پس از انجام امور شیفت امروز، گزارش دما، رطوبت و خوراک‌دهی را با #گزارش ثبت بفرمایید.";
    }
}
