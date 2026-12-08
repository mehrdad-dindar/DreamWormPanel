<?php

namespace App\Services;

use App\Support\JalaliHelper;
use Carbon\Carbon;

class BankSmsParserService
{
    /**
     * Parse Iranian bank SMS (specifically B.QMEHRIRAN format) deterministically.
     *
     * Sample:
     * ‌301470009932893001‌
     * 35,000,000+
     * 1405/6/21-12:56
     * مانده:35,300,000
     */
    public function parse(string $rawBody, string $sender = 'B.QMEHRIRAN'): ?array
    {
        $cleaned = $this->normalizeText($rawBody);
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R+/u', $cleaned) ?: []),
            fn (string $line) => $line !== ''
        ));

        if (count($lines) < 2) {
            return null;
        }

        // 1. Account number (10..24 consecutive digits)
        $accountNumber = null;
        foreach ($lines as $line) {
            if (preg_match('/^(\d{10,24})$/', str_replace([' ', '-', '_'], '', $line), $m) === 1) {
                $accountNumber = $m[1];
                break;
            }
        }

        // 2. Amount & direction (+ or -)
        $direction = null;
        $rawAmount = null;
        foreach ($lines as $line) {
            // Skip balance line
            if (str_contains($line, 'مانده') || str_contains($line, 'موجودی')) {
                continue;
            }

            // Format A: 35,000,000+ or 35,000,000-
            if (preg_match('/^([\d,]+)\s*([+\-])$/', $line, $m) === 1) {
                $rawAmount = (int) str_replace(',', '', $m[1]);
                $direction = $m[2] === '+' ? 'credit' : 'debit';
                break;
            }

            // Format B: +35,000,000 or -35,000,000
            if (preg_match('/^([+\-])\s*([\d,]+)$/', $line, $m) === 1) {
                $rawAmount = (int) str_replace(',', '', $m[2]);
                $direction = $m[1] === '+' ? 'credit' : 'debit';
                break;
            }
        }

        if ($accountNumber === null || $direction === null || $rawAmount === null || $rawAmount <= 0) {
            return null;
        }

        // 3. Jalali Date & Time (e.g. 1405/6/21-12:56)
        $jalaliDateStr = null;
        $timeStr = null;
        $transactionDate = JalaliHelper::today();

        if (preg_match('/((?:13|14)\d{2}\/\d{1,2}\/\d{1,2})\s*[-–\s]+\s*(\d{1,2}:\d{2}(?::\d{2})?)/', $cleaned, $m) === 1) {
            $jalaliDateStr = $m[1];
            $timeStr = $m[2];
            $parsedDate = JalaliHelper::parseDate($jalaliDateStr);
            if ($parsedDate instanceof Carbon) {
                $transactionDate = $parsedDate;
            }
        }

        // 4. Balance (مانده:35,300,000)
        $rawBalance = null;
        if (preg_match('/(?:مانده|موجودی)\s*[:：]?\s*([\d,]+)/u', $cleaned, $m) === 1) {
            $rawBalance = (int) str_replace(',', '', $m[1]);
        }

        $jalaliDateTime = $jalaliDateStr
            ? ($jalaliDateStr . ($timeStr ? " {$timeStr}" : ''))
            : JalaliHelper::toJalaliDateTime(JalaliHelper::now());

        $hashInput = implode('|', [
            strtoupper(trim($sender)),
            $accountNumber,
            $direction,
            (string) $rawAmount,
            $jalaliDateTime,
            (string) ($rawBalance ?? ''),
        ]);

        return [
            'account_number' => $accountNumber,
            'direction' => $direction,
            'raw_amount' => $rawAmount,
            'raw_balance' => $rawBalance,
            'jalali_date' => $jalaliDateStr ?? JalaliHelper::toJalaliDate($transactionDate),
            'time' => $timeStr ?? JalaliHelper::now()->format('H:i'),
            'jalali_datetime' => $jalaliDateTime,
            'transaction_date' => $transactionDate->toDateString(),
            'sms_hash' => hash('sha256', $hashInput),
        ];
    }

    private function normalizeText(string $text): string
    {
        // Strip invisible Unicode direction/join characters (ZWNJ, LRM, RLM, BOM, etc.)
        $cleaned = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{FEFF}\x{00A0}]/u', '', $text) ?? $text;
        // Normalize Persian/Arabic minus signs
        $cleaned = str_replace(['−', '–', '—'], '-', $cleaned);

        return JalaliHelper::toEnglishDigits($cleaned);
    }
}
