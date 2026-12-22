<?php

declare(strict_types=1);

namespace App\Domain\Money\Import;

use Illuminate\Support\Carbon;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;

/**
 * Parses Google Pay PDF, Paytm PDF, and CSV bank/UPI statements into normalized
 * transaction candidate rows using integer paise (no floating-point math).
 */
final class StatementParser
{
    /**
     * Parse raw PDF binary content strictly in memory.
     *
     * Uses two extraction strategies because table-based PDFs behave differently
     * under smalot/pdfparser:
     * - Plain `getText()` preserves line breaks well for Paytm statements.
     * - Token-joined `getDataTm()` preserves exact word/number boundaries for
     *   Google Pay statements (where `getText()` strips spaces and can fuse an
     *   amount directly into the next row's date digits).
     *
     * @return array{source_app: string, rows: list<array<string, mixed>>, page_count: int, has_text: bool}
     */
    public function parsePdf(string $binaryPdf): array
    {
        $parser = new Parser;
        $pdf = $parser->parseContent($binaryPdf);
        $pages = $pdf->getPages();

        $plainPages = [];
        $tokenPages = [];

        foreach ($pages as $page) {
            $plainPages[] = $page->getText();
            $tokenPages[] = $this->extractTokenText($page);
        }

        $plainText = implode("\n", $plainPages);
        $tokenText = implode("\n", $tokenPages);
        $hasText = trim($plainText) !== '' || trim($tokenText) !== '';

        // Check Paytm markers first because Paytm rows can mention "Other UPI App - Google Pay".
        if ($this->isPaytmText($plainText)) {
            return [
                'source_app' => 'paytm',
                'rows' => $this->parsePaytmText($plainText),
                'page_count' => count($pages),
                'has_text' => $hasText,
            ];
        }

        if ($this->isPaytmText($tokenText)) {
            return [
                'source_app' => 'paytm',
                'rows' => $this->parsePaytmText($tokenText),
                'page_count' => count($pages),
                'has_text' => $hasText,
            ];
        }

        // Prefer token-joined text for Google Pay so amounts and dates never fuse together.
        $gpayCandidate = trim($tokenText) !== '' ? $tokenText : $plainText;
        if ($this->isGpayText($gpayCandidate)) {
            return [
                'source_app' => 'gpay',
                'rows' => $this->parseGpayText($gpayCandidate),
                'page_count' => count($pages),
                'has_text' => $hasText,
            ];
        }

        if ($this->isGpayText($plainText)) {
            return [
                'source_app' => 'gpay',
                'rows' => $this->parseGpayText($plainText),
                'page_count' => count($pages),
                'has_text' => $hasText,
            ];
        }

        return [
            'source_app' => 'unknown',
            'rows' => [],
            'page_count' => count($pages),
            'has_text' => $hasText,
        ];
    }

    /**
     * Detect statement format (Google Pay vs Paytm) and extract rows from extracted text.
     *
     * @return array{source_app: string, rows: list<array<string, mixed>>}
     */
    public function parseText(string $text): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);

        if ($this->isPaytmText($normalized)) {
            return [
                'source_app' => 'paytm',
                'rows' => $this->parsePaytmText($normalized),
            ];
        }

        if ($this->isGpayText($normalized)) {
            return [
                'source_app' => 'gpay',
                'rows' => $this->parseGpayText($normalized),
            ];
        }

        return [
            'source_app' => 'unknown',
            'rows' => [],
        ];
    }

    /**
     * Extract space-separated text tokens from a PDF page via its text matrix stream.
     */
    private function extractTokenText(Page $page): string
    {
        try {
            $dataTm = $page->getDataTm();
        } catch (\Throwable) {
            return '';
        }

        $tokens = [];
        foreach ($dataTm as $item) {
            if (! is_array($item) || ! isset($item[1]) || ! is_string($item[1])) {
                continue;
            }
            $token = trim($item[1]);
            if ($token !== '') {
                $tokens[] = $token;
            }
        }

        return implode(' ', $tokens);
    }

    private function isPaytmText(string $text): bool
    {
        return preg_match('/\bUPI\s+Ref\s+No\s*:/i', $text) === 1
            || preg_match('/\bPaytm\s+Statement\b/i', $text) === 1;
    }

    private function isGpayText(string $text): bool
    {
        return preg_match('/\bUPI\s+reference\s+number\s*:/i', $text) === 1
            || preg_match('/\bGoogle\s+Pay\b/i', $text) === 1;
    }

    /**
     * Parse CSV statement rows with flexible header matching.
     *
     * @return array{source_app: string, rows: list<array<string, mixed>>}
     */
    public function parseCsv(string $csvContent): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($csvContent));
        if ($lines === false || count($lines) < 2) {
            return ['source_app' => 'csv', 'rows' => []];
        }

        $headers = array_map(
            fn (string $h): string => strtolower(trim($h)),
            str_getcsv(array_shift($lines)),
        );

        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            $cols = str_getcsv($line);
            $assoc = [];
            foreach ($headers as $idx => $header) {
                $assoc[$header] = trim((string) ($cols[$idx] ?? ''));
            }

            $dateRaw = $assoc['date'] ?? $assoc['occurred_on'] ?? $assoc['txn date'] ?? '';
            $desc = $assoc['description'] ?? $assoc['merchant'] ?? $assoc['narration'] ?? $assoc['details'] ?? '';
            $ref = $assoc['reference'] ?? $assoc['reference_id'] ?? $assoc['utr'] ?? $assoc['ref no'] ?? '';
            $amountRaw = $assoc['amount'] ?? '';
            $debitRaw = $assoc['debit'] ?? $assoc['withdrawal'] ?? '';
            $creditRaw = $assoc['credit'] ?? $assoc['deposit'] ?? '';

            $type = 'expense';
            $paise = 0;

            if ($amountRaw !== '') {
                $parsed = $this->parsePaise($amountRaw);
                if ($parsed < 0) {
                    $type = 'expense';
                    $paise = abs($parsed);
                } else {
                    $type = strtolower($assoc['type'] ?? '') === 'income' ? 'income' : 'expense';
                    $paise = $parsed;
                }
            } elseif ($debitRaw !== '' && $this->parsePaise($debitRaw) > 0) {
                $type = 'expense';
                $paise = $this->parsePaise($debitRaw);
            } elseif ($creditRaw !== '' && $this->parsePaise($creditRaw) > 0) {
                $type = 'income';
                $paise = $this->parsePaise($creditRaw);
            }

            $date = $this->normalizeDate($dateRaw);
            if ($date === null || $paise <= 0) {
                continue;
            }

            $rows[] = [
                'occurred_on' => $date,
                'type' => $type,
                'amount' => $paise,
                'merchant' => $desc !== '' ? substr($desc, 0, 120) : null,
                'reference_id' => $ref !== '' ? substr($ref, 0, 100) : null,
                'account_hint' => null,
                'payment_method' => str_contains(strtolower($desc), 'upi') ? 'upi' : null,
                'upi_app' => null,
                'tag' => null,
            ];
        }

        return ['source_app' => 'csv', 'rows' => $rows];
    }

    /**
     * Parse Google Pay PDF extracted text.
     *
     * Pattern per entry:
     *   01 Nov, 2026
     *   07:57 AM
     *   Received from / Paid to / Self transfer to <COUNTERPARTY>
     *   UPI reference number: <DIGITS>
     *   Paid by / Paid to <BANK> <LAST4>
     *   ₹1,234.50
     *
     * @return list<array<string, mixed>>
     */
    private function parseGpayText(string $text): array
    {
        // Collapse newlines, tabs, and non-breaking spaces so both multiline text
        // and token-joined `getDataTm()` output share one predictable structure.
        $cleaned = str_replace(["\u{00A0}", "\u{200B}"], ' ', $text);
        $cleaned = preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned;

        // Split strictly at each transaction date boundary to prevent cross-row bleed.
        $chunks = preg_split(
            '/(?=\b\d{1,2}\s+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec),?\s+\d{4}\b)/i',
            $cleaned,
        );
        if ($chunks === false) {
            return [];
        }

        $rows = [];
        foreach ($chunks as $chunk) {
            $chunk = trim($chunk);
            if (! preg_match('/^(\d{1,2})\s+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec),?\s+(\d{4})\b/i', $chunk, $dateMatch)) {
                continue;
            }

            if (preg_match('/UPI\s+reference\s+number:\s*(\d{8,})/i', $chunk, $refMatch, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }

            $refText = $refMatch[0][0];
            $refOffset = $refMatch[0][1];
            $refId = trim($refMatch[1][0]);

            $beforeRef = trim(substr($chunk, strlen($dateMatch[0]), $refOffset - strlen($dateMatch[0])));
            $afterRef = trim(substr($chunk, $refOffset + strlen($refText)));

            // Strip optional leading transaction time (e.g. "07:57 AM ").
            $beforeRef = preg_replace('/^\d{1,2}:\d{2}\s*(?:AM|PM)\s*/i', '', $beforeRef) ?? $beforeRef;
            $beforeRef = trim($beforeRef);

            if (preg_match('/(?:₹|Rs\.?|INR|\x{20B9})\s*([0-9][0-9,]*(?:\.\d{1,2})?)/u', $afterRef, $amountMatch, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }

            $amountRaw = $amountMatch[1][0];
            $amountOffset = $amountMatch[0][1];

            $occurredOn = $this->normalizeDate($dateMatch[1].' '.$dateMatch[2].', '.$dateMatch[3]);
            $paise = $this->parsePaise($amountRaw);

            if ($occurredOn === null || $paise <= 0) {
                continue;
            }

            $type = 'expense';
            $merchant = $beforeRef !== '' ? $beforeRef : null;

            if (preg_match('/^Received\s+from\s+(.+)$/i', $beforeRef, $dirMatch)) {
                $type = 'income';
                $merchant = trim($dirMatch[1]);
            } elseif (preg_match('/^Self\s+transfer\s+to\s+(.+)$/i', $beforeRef, $dirMatch)) {
                $type = 'transfer';
                $merchant = 'Self transfer to '.trim($dirMatch[1]);
            } elseif (preg_match('/^Paid\s+to\s+(.+)$/i', $beforeRef, $dirMatch)) {
                $type = 'expense';
                $merchant = trim($dirMatch[1]);
            }

            $bankSection = trim(substr($afterRef, 0, $amountOffset));
            $accountHint = null;
            if (preg_match('/Paid\s+(?:by|to)\s+(.+?\b\d{4})/i', $bankSection, $bankMatch)) {
                $accountHint = trim($bankMatch[1]);
            }

            $rows[] = [
                'occurred_on' => $occurredOn,
                'type' => $type,
                'amount' => $paise,
                'merchant' => $merchant !== null ? substr($merchant, 0, 120) : null,
                'reference_id' => $refId,
                'account_hint' => $accountHint,
                'payment_method' => 'upi',
                'upi_app' => 'gpay',
                'tag' => null,
            ];
        }

        return $rows;
    }

    /**
     * Parse Paytm PDF extracted text.
     *
     * Header range: "Paytm Statement for 20 NOV'26 - 19 DEC'26"
     * Entry markers:
     *   19 Dec
     *   <Merchant / Paid to ... / Received from ...>
     *   UPI Ref No: <DIGITS>
     *   Tag: # <Tag>
     *   + Rs.500 / - Rs.176.50
     *
     * @return list<array<string, mixed>>
     */
    private function parsePaytmText(string $text): array
    {
        $endYear = (int) now()->format('Y');
        $endMonth = (int) now()->format('m');

        if (preg_match('/Paytm Statement for\s+\d{1,2}\s+[A-Za-z]{3}\'(\d{2})\s*-\s*\d{1,2}\s+([A-Za-z]{3})\'(\d{2})/i', $text, $rangeMatch)) {
            $endYear = 2000 + (int) $rangeMatch[3];
            $parsedMonth = Carbon::createFromFormat('M', ucfirst(strtolower($rangeMatch[2])));
            if ($parsedMonth instanceof Carbon) {
                $endMonth = $parsedMonth->month;
            }
        }

        $chunks = preg_split('/(?=\b\d{1,2}\s+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\b(?!\s*,))/i', $text);
        if ($chunks === false) {
            return [];
        }

        $rows = [];
        foreach ($chunks as $chunk) {
            if (! preg_match('/^(\d{1,2}\s+[A-Za-z]{3})\b/i', trim($chunk), $dateMatch)) {
                continue;
            }

            if (! preg_match('/UPI\s+Ref\s+No:\s*(\d+)/i', $chunk, $refMatch)) {
                continue;
            }

            if (! preg_match('/([+-])\s*Rs\.?\s*([0-9,]+(?:\.\d{1,2})?)/i', $chunk, $amountMatch)) {
                continue;
            }

            $paise = $this->parsePaise($amountMatch[2]);
            if ($paise <= 0) {
                continue;
            }

            $type = $amountMatch[1] === '+' ? 'income' : 'expense';
            $occurredOn = $this->resolveDayMonthDate($dateMatch[1], $endYear, $endMonth);
            if ($occurredOn === null) {
                continue;
            }

            $merchant = null;
            if (preg_match('/(?:Paid to|Received from)\s+([^\n]+)/i', $chunk, $mMatch)) {
                $merchant = trim($mMatch[1]);
            } else {
                $lines = array_values(array_filter(array_map('trim', explode("\n", $chunk))));
                foreach ($lines as $line) {
                    if (
                        preg_match('/^\d{1,2}\s+[A-Za-z]{3}$/i', $line) ||
                        preg_match('/^\d{1,2}:\d{2}\s*(?:AM|PM)$/i', $line) ||
                        str_starts_with($line, 'UPI ') ||
                        str_starts_with($line, 'Tag:') ||
                        str_starts_with($line, '#') ||
                        str_starts_with($line, 'Note:')
                    ) {
                        continue;
                    }
                    $merchant = $line;
                    break;
                }
            }

            $tag = null;
            if (preg_match('/#\s*([^\n]+)/', $chunk, $tagMatch)) {
                $tag = trim($tagMatch[1]);
            }

            $collapsedChunk = preg_replace('/\s+/', ' ', $chunk) ?? $chunk;
            $accountHint = null;
            if (preg_match('/((?:IDFC|Union|HDFC|ICICI|SBI|Axis|Kotak)[^\n]*\d{2,4})/i', $chunk, $acctMatch)) {
                $accountHint = trim(preg_replace('/\s+/', ' ', $acctMatch[1]) ?? $acctMatch[1]);
            } elseif (preg_match('/((?:IDFC|Union|HDFC|ICICI|SBI|Axis|Kotak)\b[^+\-]{0,30}?\d{2,4})/i', $collapsedChunk, $acctMatch)) {
                $accountHint = trim($acctMatch[1]);
            } elseif (preg_match('/Other\s+UPI/i', $collapsedChunk) === 1) {
                $accountHint = 'Other UPI App';
            }

            $rows[] = [
                'occurred_on' => $occurredOn,
                'type' => $type,
                'amount' => $paise,
                'merchant' => $merchant !== null ? substr($merchant, 0, 120) : null,
                'reference_id' => trim($refMatch[1]),
                'account_hint' => $accountHint,
                'payment_method' => 'upi',
                'upi_app' => preg_match('/Google\s+Pay/i', $collapsedChunk) === 1 ? 'gpay' : 'paytm',
                'tag' => $tag,
            ];
        }

        return $rows;
    }

    /**
     * Pure string-based parser turning "1,234.50" into integer paise (123450).
     */
    public function parsePaise(string $raw): int
    {
        $cleaned = trim(str_replace([',', '₹', 'Rs.', 'Rs', ' '], '', $raw));
        if ($cleaned === '') {
            return 0;
        }

        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $cleaned, $m)) {
            return 0;
        }

        $sign = $m[1] === '-' ? -1 : 1;
        $rupees = (int) $m[2];
        $fraction = (int) str_pad($m[3] ?? '', 2, '0');

        return $sign * ($rupees * 100 + $fraction);
    }

    private function normalizeDate(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        foreach (['d M, Y', 'd M Y', 'Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $raw);
                if ($parsed instanceof Carbon) {
                    return $parsed->format('Y-m-d');
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    private function resolveDayMonthDate(string $dayMonth, int $endYear, int $endMonth): ?string
    {
        try {
            $parsed = Carbon::createFromFormat('d M Y', trim($dayMonth).' '.$endYear);
            if (! $parsed instanceof Carbon) {
                return null;
            }

            if ($parsed->month > $endMonth) {
                $parsed->subYear();
            }

            return $parsed->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
