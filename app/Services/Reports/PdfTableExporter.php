<?php

namespace App\Services\Reports;

use App\Services\Reports\Support\TableReport;
use App\Support\ExportFilename;
use Dompdf\Cpdf;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class PdfTableExporter
{
    /** @var array{0: float, 1: float, 2: float} */
    private const COLOR_OXBLOOD = [0.435, 0.078, 0.184];      // #6f142f

    /** @var array{0: float, 1: float, 2: float} */
    private const COLOR_BRASS = [0.525, 0.349, 0.075];        // #865913

    /** @var array{0: float, 1: float, 2: float} */
    private const COLOR_GOLD_BORDER = [0.839, 0.694, 0.400];  // #d6b166

    /** @var array{0: float, 1: float, 2: float} */
    private const COLOR_INK = [0.110, 0.090, 0.086];          // #1c1716

    /** @var array{0: float, 1: float, 2: float} */
    private const COLOR_MUTED = [0.373, 0.333, 0.314];        // #5f5550

    /** @var array{0: float, 1: float, 2: float} */
    private const COLOR_IVORY = [0.984, 0.976, 0.961];        // #fbf9f5

    /** @var array{0: float, 1: float, 2: float} */
    private const COLOR_STONE = [0.957, 0.937, 0.910];        // #f4efe8

    /** @var array{0: float, 1: float, 2: float} */
    private const COLOR_BORDER = [0.867, 0.831, 0.780];       // #ddd4c7

    /** @var array{0: float, 1: float, 2: float} */
    private const COLOR_CELL_BORDER = [0.902, 0.875, 0.831];  // #e6dfd4

    /** @var array<string, array<string, float>> */
    private array $charWidths = [];

    private string $activeFontKey = '';

    public function filename(TableReport $report): string
    {
        return ExportFilename::make(
            documentName: $report->title,
            extension: 'pdf',
            timestamp: $report->generatedAt,
        );
    }

    public function download(TableReport $report): Response
    {
        $filename = $this->filename($report);
        $binary = $this->render($report, enforceRowLimit: true);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($binary),
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => (new ResponseHeaderBag)->makeDisposition(
                ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                $filename,
            ),
        ]);
    }

    public function render(TableReport $report, bool $enforceRowLimit = true): string
    {
        $this->charWidths = [];
        $this->activeFontKey = '';
        $rows = $report->rowsForPdf(enforceLimit: $enforceRowLimit);

        // A4 in points (1pt = 1/72 in): 595.28 x 841.89
        $pageWidth = $report->landscape ? 841.89 : 595.28;
        $pageHeight = $report->landscape ? 595.28 : 841.89;
        $marginX = 36.0;
        $marginTop = 36.0;
        $footerY = 26.0;
        $bottomLimit = 46.0;
        $contentWidth = $pageWidth - ($marginX * 2);

        $fontDir = base_path('vendor/dompdf/dompdf/lib/fonts');
        $fontRegular = $fontDir.'/DejaVuSans';
        $fontBold = $fontDir.'/DejaVuSans-Bold';

        $cpdf = new Cpdf([0, 0, $pageWidth, $pageHeight], true, $fontDir, sys_get_temp_dir());
        $cpdf->addInfo('Title', $report->title.' — PRISM');
        $cpdf->addInfo('Creator', 'PUP San Juan Campus — PRISM');
        $cpdf->selectFont($fontRegular, '', true, true);
        $cpdf->selectFont($fontBold, '', false, true);
        $this->activeFontKey = 'R';

        /** @var list<int> $pageContentIds */
        $pageContentIds = [(int) $cpdf->currentContents];

        $y = $pageHeight - $marginTop;
        $y = $this->drawHeaderBlock($cpdf, $report, count($rows), $marginX, $y, $contentWidth, $fontRegular, $fontBold);

        $columnKeys = array_keys($report->columns);
        $columnLabels = array_values($report->columns);
        $numericKeys = $this->detectNumericColumns($columnKeys);
        $colWidths = $this->computeColumnWidths($columnKeys, $report->columns, $rows, $contentWidth);

        $isWideTable = count($columnKeys) >= 10;
        $headerFontSize = $isWideTable ? 6.4 : 7.0;
        $cellFontSize = $isWideTable ? 7.0 : 7.5;
        $lineHeight = $isWideTable ? 9.2 : 10.0;
        $padX = $isWideTable ? 3.5 : 4.5;
        $padY = 3.8;

        $headerHeight = $this->measureHeaderHeight($cpdf, $columnLabels, $colWidths, $fontBold, $headerFontSize, $padX);
        $y = $this->drawTableHeader($cpdf, $columnLabels, $columnKeys, $numericKeys, $colWidths, $marginX, $y, $headerHeight, $fontBold, $headerFontSize, $padX);

        if ($rows === []) {
            $emptyHeight = 28.0;
            $cpdf->setColor(self::COLOR_IVORY);
            $cpdf->filledRectangle($marginX, $y - $emptyHeight, $contentWidth, $emptyHeight);
            $cpdf->setStrokeColor(self::COLOR_CELL_BORDER);
            $cpdf->setLineStyle(0.5);
            $cpdf->rectangle($marginX, $y - $emptyHeight, $contentWidth, $emptyHeight);

            $cpdf->selectFont($fontRegular, '', true, true);
            $cpdf->setColor(self::COLOR_MUTED);
            $emptyMessage = 'No records matched the selected filters for this report.';
            $textW = $cpdf->getTextWidth(8.5, $emptyMessage);
            $cpdf->addText($marginX + max(0.0, ($contentWidth - $textW) / 2), $y - 17.0, 8.5, $emptyMessage);
            $y -= $emptyHeight;
        } else {
            $this->useFont($cpdf, $fontRegular, 'R');
            $pageBodyTopY = $y;

            foreach ($rows as $rowIndex => $row) {
                $wrappedCells = [];
                $maxLines = 1;

                foreach ($columnKeys as $colIdx => $key) {
                    $raw = isset($row[$key]) ? trim((string) $row[$key]) : '';
                    $availWidth = max(12.0, $colWidths[$colIdx] - ($padX * 2));
                    $lines = $this->wrapText($cpdf, $raw, $cellFontSize, $availWidth);
                    $wrappedCells[$colIdx] = $lines;

                    if (count($lines) > $maxLines) {
                        $maxLines = count($lines);
                    }
                }

                $rowHeight = ($maxLines * $lineHeight) + ($padY * 2);

                if ($y - $rowHeight < $bottomLimit) {
                    $this->drawVerticalBorders($cpdf, $colWidths, $marginX, $pageBodyTopY, $y);
                    $cpdf->newPage();
                    $pageContentIds[] = (int) $cpdf->currentContents;
                    $y = $pageHeight - $marginTop;
                    $y = $this->drawContinuationBanner($cpdf, $report, $marginX, $y, $contentWidth, $fontRegular, $fontBold);
                    $y = $this->drawTableHeader($cpdf, $columnLabels, $columnKeys, $numericKeys, $colWidths, $marginX, $y, $headerHeight, $fontBold, $headerFontSize, $padX);
                    $pageBodyTopY = $y;
                    $this->useFont($cpdf, $fontRegular, 'R');
                }

                $rowBottom = $y - $rowHeight;

                if ($rowIndex % 2 === 1) {
                    $cpdf->setColor(self::COLOR_IVORY);
                    $cpdf->filledRectangle($marginX, $rowBottom, $contentWidth, $rowHeight);
                }

                // Draw horizontal row bottom border once; vertical borders are drawn once per page.
                $cpdf->setStrokeColor(self::COLOR_CELL_BORDER);
                $cpdf->setLineStyle(0.45);
                $cpdf->line($marginX, $rowBottom, $marginX + $contentWidth, $rowBottom);

                $x = $marginX;
                $cpdf->setColor(self::COLOR_INK);

                foreach ($columnKeys as $colIdx => $key) {
                    $colW = $colWidths[$colIdx];
                    $isNumeric = isset($numericKeys[$key]);
                    $lines = $wrappedCells[$colIdx];
                    $textY = $y - $padY - $cellFontSize;

                    foreach ($lines as $lineText) {
                        if ($lineText !== '') {
                            if ($isNumeric) {
                                $tw = $this->measureWidth($cpdf, $cellFontSize, $lineText);
                                $drawX = max($x + $padX, $x + $colW - $padX - $tw);
                            } else {
                                $drawX = $x + $padX;
                            }

                            $cpdf->addText($drawX, $textY, $cellFontSize, $lineText);
                        }

                        $textY -= $lineHeight;
                    }

                    $x += $colW;
                }

                $y = $rowBottom;
            }

            $this->drawVerticalBorders($cpdf, $colWidths, $marginX, $pageBodyTopY, $y);
        }

        // End-of-report footnote
        $footnoteHeight = 22.0;

        if ($y - $footnoteHeight < $bottomLimit) {
            $cpdf->newPage();
            $pageContentIds[] = (int) $cpdf->currentContents;
            $y = $pageHeight - $marginTop;
        }

        $y -= 8.0;
        $cpdf->setStrokeColor(self::COLOR_BORDER);
        $cpdf->setLineStyle(0.6);
        $cpdf->line($marginX, $y, $marginX + $contentWidth, $y);
        $y -= 10.0;

        $cpdf->selectFont($fontRegular, '', true, true);
        $cpdf->setColor(self::COLOR_MUTED);
        $footnote = sprintf(
            'End of report · %s · Prepared through PRISM on %s. All amounts are stated in Philippine Pesos (₱).',
            $report->title,
            $report->generatedAt->format('F j, Y \a\t g:i A'),
        );
        $cpdf->addText($marginX, $y, 7.0, $footnote);

        // Stamp running footer with exact "Page X of Y" on every page.
        $totalPages = count($pageContentIds);
        $footerLeft = 'PRISM · Polytechnic University of the Philippines — San Juan Campus · Property & Supply Office';

        foreach ($pageContentIds as $index => $contentId) {
            $cpdf->reopenObject($contentId);
            $cpdf->setStrokeColor(self::COLOR_BORDER);
            $cpdf->setLineStyle(0.6);
            $cpdf->line($marginX, $footerY + 10.0, $marginX + $contentWidth, $footerY + 10.0);

            $cpdf->selectFont($fontRegular, '', true, true);
            $cpdf->setColor(self::COLOR_MUTED);
            $cpdf->addText($marginX, $footerY, 7.0, $footerLeft);

            $pageLabel = sprintf('Page %d of %d', $index + 1, $totalPages);
            $pageLabelWidth = $cpdf->getTextWidth(7.0, $pageLabel);
            $cpdf->addText($marginX + $contentWidth - $pageLabelWidth, $footerY, 7.0, $pageLabel);
            $cpdf->closeObject();
        }

        $binary = (string) $cpdf->output();
        $this->charWidths = [];

        return $binary;
    }

    private function drawHeaderBlock(
        Cpdf $cpdf,
        TableReport $report,
        int $rowCount,
        float $marginX,
        float $y,
        float $contentWidth,
        string $fontRegular,
        string $fontBold,
    ): float {
        // Oxblood top rule
        $cpdf->setColor(self::COLOR_OXBLOOD);
        $cpdf->filledRectangle($marginX, $y - 3.5, $contentWidth, 3.5);
        $y -= 12.0;

        // Masthead: emblem + PUP San Juan titles + Official System Report badge
        $emblemPath = public_path('Icons/prism-print.png');
        $textLeftX = $marginX;

        if (is_file($emblemPath)) {
            $cpdf->addPngFromFile($emblemPath, $marginX, $y - 34.0, 34, 34);
            $textLeftX += 42.0;
        }

        $cpdf->selectFont($fontBold, '', true, true);
        $cpdf->setColor(self::COLOR_BRASS);
        $cpdf->addText($textLeftX, $y - 8.0, 7.0, 'POLYTECHNIC UNIVERSITY OF THE PHILIPPINES');

        $cpdf->setColor(self::COLOR_INK);
        $cpdf->addText($textLeftX, $y - 20.0, 10.5, 'San Juan Campus — Property & Supply Office');

        $cpdf->selectFont($fontRegular, '', true, true);
        $cpdf->setColor(self::COLOR_MUTED);
        $cpdf->addText($textLeftX, $y - 31.0, 8.0, 'PRISM · Property, Resource, Inventory, and Supply Management');

        // Right-aligned badge + timestamp
        $badgeText = 'OFFICIAL REPORT';
        $cpdf->selectFont($fontBold, '', true, true);
        $badgeTextW = $cpdf->getTextWidth(7.0, $badgeText);
        $badgeW = $badgeTextW + 14.0;
        $badgeH = 15.0;
        $badgeX = $marginX + $contentWidth - $badgeW;
        $badgeY = $y - 16.0;

        $cpdf->setColor(self::COLOR_IVORY);
        $cpdf->filledRectangle($badgeX, $badgeY, $badgeW, $badgeH);
        $cpdf->setStrokeColor(self::COLOR_GOLD_BORDER);
        $cpdf->setLineStyle(0.75);
        $cpdf->rectangle($badgeX, $badgeY, $badgeW, $badgeH);
        $cpdf->setColor(self::COLOR_OXBLOOD);
        $cpdf->addText($badgeX + 7.0, $badgeY + 4.8, 7.0, $badgeText);

        $cpdf->selectFont($fontRegular, '', true, true);
        $cpdf->setColor(self::COLOR_MUTED);
        $timestampLine = 'Prepared '.$report->generatedAt->format('M d, Y · g:i A');
        $tsW = $cpdf->getTextWidth(7.5, $timestampLine);
        $cpdf->addText($marginX + $contentWidth - $tsW, $y - 30.0, 7.5, $timestampLine);

        // Antique brass masthead divider
        $y -= 41.0;
        $cpdf->setStrokeColor(self::COLOR_BRASS);
        $cpdf->setLineStyle(1.2);
        $cpdf->line($marginX, $y, $marginX + $contentWidth, $y);
        $y -= 18.0;

        // Report Title & summary line
        $cpdf->selectFont($fontBold, '', true, true);
        $cpdf->setColor(self::COLOR_OXBLOOD);
        $cpdf->addText($marginX, $y, 14.5, $report->title);
        $y -= 12.5;

        $cpdf->selectFont($fontRegular, '', true, true);
        $cpdf->setColor(self::COLOR_MUTED);
        $summaryLine = sprintf(
            'Up-to-date summary prepared from current PRISM records (%s %s).',
            number_format($rowCount),
            $rowCount === 1 ? 'item' : 'items',
        );
        $cpdf->addText($marginX, $y, 8.0, $summaryLine);
        $y -= 10.0;

        // Metadata & Filters card
        $metaRowH = 26.0;
        $hasFilters = $report->filters !== [];
        $filterLines = [];

        if ($hasFilters) {
            if (count($report->filters) === 1 && ($report->filters['Filters'] ?? null) === 'None') {
                $filterText = 'APPLIED FILTERS: None (all records included)';
            } else {
                $filterParts = [];

                foreach ($report->filters as $label => $value) {
                    $filterParts[] = "{$label}: {$value}";
                }

                $filterText = 'APPLIED FILTERS: '.implode('   ·   ', $filterParts);
            }

            $cpdf->selectFont($fontRegular, '', true, true);
            $filterLines = $this->wrapText($cpdf, $filterText, 7.5, $contentWidth - 16.0);
        }

        $filterRowH = $hasFilters ? (count($filterLines) * 10.0) + 10.0 : 0.0;
        $cardHeight = $metaRowH + $filterRowH;
        $cardBottom = $y - $cardHeight;

        $cpdf->setColor(self::COLOR_IVORY);
        $cpdf->filledRectangle($marginX, $y - $metaRowH, $contentWidth, $metaRowH);

        if ($hasFilters) {
            $cpdf->setColor(self::COLOR_STONE);
            $cpdf->filledRectangle($marginX, $cardBottom, $contentWidth, $filterRowH);
        }

        $cpdf->setStrokeColor(self::COLOR_BORDER);
        $cpdf->setLineStyle(0.7);
        $cpdf->rectangle($marginX, $cardBottom, $contentWidth, $cardHeight);

        $col1W = $contentWidth * 0.36;
        $col2W = $contentWidth * 0.34;
        $cpdf->line($marginX + $col1W, $y, $marginX + $col1W, $y - $metaRowH);
        $cpdf->line($marginX + $col1W + $col2W, $y, $marginX + $col1W + $col2W, $y - $metaRowH);

        if ($hasFilters) {
            $cpdf->line($marginX, $y - $metaRowH, $marginX + $contentWidth, $y - $metaRowH);
        }

        // Metadata values
        $metaColumns = [
            [$marginX + 8.0, 'PREPARED BY', $report->generatedBy],
            [$marginX + $col1W + 8.0, 'DATE & TIME PREPARED', $report->generatedAt->format('M d, Y · g:i A')],
            [$marginX + $col1W + $col2W + 8.0, 'TOTAL ITEMS', number_format($rowCount).' '.($rowCount === 1 ? 'item' : 'items')],
        ];

        foreach ($metaColumns as [$cx, $label, $val]) {
            $cpdf->selectFont($fontBold, '', true, true);
            $cpdf->setColor(self::COLOR_BRASS);
            $cpdf->addText($cx, $y - 10.0, 6.5, $label);

            $cpdf->selectFont($fontBold, '', true, true);
            $cpdf->setColor(self::COLOR_INK);
            $cpdf->addText($cx, $y - 20.5, 8.0, $val);
        }

        if ($hasFilters) {
            $cpdf->selectFont($fontRegular, '', true, true);
            $cpdf->setColor(self::COLOR_INK);
            $fy = $y - $metaRowH - 11.5;

            foreach ($filterLines as $line) {
                $cpdf->addText($marginX + 8.0, $fy, 7.5, $line);
                $fy -= 10.0;
            }
        }

        return $cardBottom - 10.0;
    }

    private function drawContinuationBanner(
        Cpdf $cpdf,
        TableReport $report,
        float $marginX,
        float $y,
        float $contentWidth,
        string $fontRegular,
        string $fontBold,
    ): float {
        $cpdf->setColor(self::COLOR_OXBLOOD);
        $cpdf->filledRectangle($marginX, $y - 2.5, $contentWidth, 2.5);
        $y -= 13.0;

        $cpdf->selectFont($fontBold, '', true, true);
        $cpdf->setColor(self::COLOR_OXBLOOD);
        $cpdf->addText($marginX, $y, 9.0, $report->title.' (Continued)');

        $cpdf->selectFont($fontRegular, '', true, true);
        $cpdf->setColor(self::COLOR_MUTED);
        $rightText = 'PUP San Juan Campus · '.$report->generatedAt->format('M d, Y');
        $rightW = $cpdf->getTextWidth(7.5, $rightText);
        $cpdf->addText($marginX + $contentWidth - $rightW, $y, 7.5, $rightText);

        return $y - 8.0;
    }

    /**
     * @param  list<string>  $columnLabels
     * @param  list<float>  $colWidths
     */
    private function measureHeaderHeight(Cpdf $cpdf, array $columnLabels, array $colWidths, string $fontBold, float $headerFontSize, float $padX): float
    {
        $this->useFont($cpdf, $fontBold, 'B');
        $maxLines = 1;

        foreach ($columnLabels as $idx => $label) {
            $lines = $this->wrapText($cpdf, strtoupper($label), $headerFontSize, max(12.0, $colWidths[$idx] - ($padX * 2)));

            if (count($lines) > $maxLines) {
                $maxLines = count($lines);
            }
        }

        return ($maxLines * ($headerFontSize + 2.5)) + 9.0;
    }

    /**
     * @param  list<string>  $columnLabels
     * @param  list<string>  $columnKeys
     * @param  array<string, true>  $numericKeys
     * @param  list<float>  $colWidths
     */
    private function drawTableHeader(
        Cpdf $cpdf,
        array $columnLabels,
        array $columnKeys,
        array $numericKeys,
        array $colWidths,
        float $marginX,
        float $y,
        float $headerHeight,
        string $fontBold,
        float $headerFontSize,
        float $padX,
    ): float {
        $totalWidth = array_sum($colWidths);
        $bottom = $y - $headerHeight;

        $cpdf->setColor(self::COLOR_STONE);
        $cpdf->filledRectangle($marginX, $bottom, $totalWidth, $headerHeight);

        // Top & vertical borders
        $cpdf->setStrokeColor(self::COLOR_BORDER);
        $cpdf->setLineStyle(0.6);
        $cpdf->line($marginX, $y, $marginX + $totalWidth, $y);

        $cpdf->setStrokeColor(self::COLOR_CELL_BORDER);
        $cpdf->setLineStyle(0.5);
        $x = $marginX;
        $cpdf->line($x, $y, $x, $bottom);

        $this->useFont($cpdf, $fontBold, 'B');
        $cpdf->setColor(self::COLOR_INK);

        foreach ($columnLabels as $idx => $label) {
            $colW = $colWidths[$idx];
            $isNumeric = isset($numericKeys[$columnKeys[$idx]]);
            $lines = $this->wrapText($cpdf, strtoupper($label), $headerFontSize, max(12.0, $colW - ($padX * 2)));
            $ty = $y - 10.5;

            foreach ($lines as $line) {
                if ($isNumeric) {
                    $tw = $this->measureWidth($cpdf, $headerFontSize, $line);
                    $drawX = max($x + $padX, $x + $colW - $padX - $tw);
                } else {
                    $drawX = $x + $padX;
                }

                $cpdf->addText($drawX, $ty, $headerFontSize, $line);
                $ty -= ($headerFontSize + 2.5);
            }

            $x += $colW;
            $cpdf->line($x, $y, $x, $bottom);
        }

        // Oxblood 1.6pt header underline
        $cpdf->setStrokeColor(self::COLOR_OXBLOOD);
        $cpdf->setLineStyle(1.6);
        $cpdf->line($marginX, $bottom, $marginX + $totalWidth, $bottom);

        return $bottom;
    }

    /**
     * @param  list<string>  $columnKeys
     * @return array<string, true>
     */
    private function detectNumericColumns(array $columnKeys): array
    {
        $numericKeys = [];

        foreach ($columnKeys as $colKey) {
            if (preg_match('/(_at$|date|period|schedule)/i', $colKey) === 1) {
                continue;
            }

            if (preg_match('/(qty|_count$|^count$|price|subtotal|value|point|consumption|days|stock|eoq|confidence|delta|threshold|ordered|received|requested|issued|remaining|_id$|^id$)/i', $colKey) === 1) {
                $numericKeys[$colKey] = true;
            }
        }

        return $numericKeys;
    }

    /**
     * Allocate proportional column widths so wide text columns get room while compact numeric/status columns stay tight.
     *
     * @param  list<string>  $columnKeys
     * @param  array<string, string>  $columns
     * @param  array<int, array<string, scalar|null>>  $rows
     * @return list<float>
     */
    private function computeColumnWidths(array $columnKeys, array $columns, array $rows, float $totalWidth): array
    {
        $count = count($columnKeys);

        if ($count === 0) {
            return [];
        }

        $sample = array_slice($rows, 0, 40);
        $weights = [];

        foreach ($columnKeys as $key) {
            $headerLabel = $columns[$key] ?? $key;
            $longestHeaderWord = 0;

            foreach (preg_split('/\s+/u', trim($headerLabel)) ?: [$headerLabel] as $word) {
                $longestHeaderWord = max($longestHeaderWord, mb_strlen($word));
            }

            $maxLen = mb_strlen($headerLabel);

            foreach ($sample as $row) {
                $len = mb_strlen(trim((string) ($row[$key] ?? '')));

                if ($len > $maxLen) {
                    $maxLen = $len;
                }
            }

            $minWordWeight = max(9, $longestHeaderWord + 2);

            $baseWeight = match (true) {
                preg_match('/(name|product|supplier|notes|position|description|reason|location|department)/i', $key) === 1 => max(16, min(32, $maxLen)),
                preg_match('/(date|_at$|period|schedule|expires)/i', $key) === 1 => max(13, min(19, $maxLen)),
                preg_match('/(qty|count|days|id$|^id$)/i', $key) === 1 => max($minWordWeight, min(13, $maxLen)),
                preg_match('/(price|subtotal|value|status|sku|code|tag|reference)/i', $key) === 1 => max($minWordWeight + 2, min(18, $maxLen)),
                default => max($minWordWeight, min(22, $maxLen)),
            };

            $weights[] = (float) $baseWeight;
        }

        $sum = array_sum($weights);
        $minCol = min(44.0, $totalWidth / $count);
        $widths = [];

        foreach ($weights as $weight) {
            $widths[] = max($minCol, ($weight / $sum) * $totalWidth);
        }

        // Normalize so total matches $totalWidth exactly.
        $actualSum = array_sum($widths);
        $scale = $totalWidth / $actualSum;

        return array_map(static fn (float $w): float => $w * $scale, $widths);
    }

    /**
     * Draw all vertical table borders for the current page in one pass instead of per row.
     *
     * @param  list<float>  $colWidths
     */
    private function drawVerticalBorders(Cpdf $cpdf, array $colWidths, float $marginX, float $topY, float $bottomY): void
    {
        if ($bottomY >= $topY) {
            return;
        }

        $cpdf->setStrokeColor(self::COLOR_CELL_BORDER);
        $cpdf->setLineStyle(0.45);
        $x = $marginX;
        $cpdf->line($x, $topY, $x, $bottomY);

        foreach ($colWidths as $colW) {
            $x += $colW;
            $cpdf->line($x, $topY, $x, $bottomY);
        }
    }

    private function useFont(Cpdf $cpdf, string $fontPath, string $key): void
    {
        $cpdf->selectFont($fontPath, '', true, true);
        $this->activeFontKey = $key;
    }

    /**
     * Fast per-character cached text width lookup — measures each distinct glyph once (~95 glyphs total)
     * instead of running UTF-16 conversion in Cpdf::getTextWidth() on every unique string.
     */
    private function measureWidth(Cpdf $cpdf, float $fontSize, string $text): float
    {
        if ($text === '') {
            return 0.0;
        }

        $fontKey = $this->activeFontKey;

        if (! isset($this->charWidths[$fontKey])) {
            $this->charWidths[$fontKey] = [];
        }

        $unitTotal = 0.0;
        $len = strlen($text);
        $i = 0;

        while ($i < $len) {
            $byte = ord($text[$i]);

            if ($byte < 0x80) {
                $char = $text[$i];
                $i++;
            } else {
                $charLen = match (true) {
                    ($byte & 0xE0) === 0xC0 => 2,
                    ($byte & 0xF0) === 0xE0 => 3,
                    ($byte & 0xF8) === 0xF0 => 4,
                    default => 1,
                };
                $char = substr($text, $i, $charLen);
                $i += $charLen;
            }

            if (! isset($this->charWidths[$fontKey][$char])) {
                $this->charWidths[$fontKey][$char] = $cpdf->getTextWidth(1.0, $char);
            }

            $unitTotal += $this->charWidths[$fontKey][$char];
        }

        return $unitTotal * $fontSize;
    }

    /**
     * Wrap UTF-8 text cleanly into lines that fit within $maxWidth points using O(N) additive widths.
     *
     * @return list<string>
     */
    private function wrapText(Cpdf $cpdf, string $text, float $fontSize, float $maxWidth): array
    {
        if ($text === '') {
            return [''];
        }

        // Fast path: short strings almost always fit on one line without measuring words individually.
        if (! str_contains($text, "\n") && $this->measureWidth($cpdf, $fontSize, $text) <= $maxWidth) {
            return [$text];
        }

        $spaceWidth = $this->measureWidth($cpdf, $fontSize, ' ');
        $result = [];
        $paragraphs = preg_split("/\r\n|\r|\n/", $text) ?: [$text];

        foreach ($paragraphs as $paragraph) {
            if ($paragraph === '') {
                $result[] = '';

                continue;
            }

            $words = preg_split('/\s+/u', trim($paragraph)) ?: [$paragraph];
            $current = '';
            $currentWidth = 0.0;

            foreach ($words as $word) {
                $wordWidth = $this->measureWidth($cpdf, $fontSize, $word);

                if ($current === '') {
                    if ($wordWidth <= $maxWidth) {
                        $current = $word;
                        $currentWidth = $wordWidth;

                        continue;
                    }
                } elseif ($currentWidth + $spaceWidth + $wordWidth <= $maxWidth) {
                    $current .= ' '.$word;
                    $currentWidth += $spaceWidth + $wordWidth;

                    continue;
                } else {
                    $result[] = $current;
                    $current = '';
                    $currentWidth = 0.0;

                    if ($wordWidth <= $maxWidth) {
                        $current = $word;
                        $currentWidth = $wordWidth;

                        continue;
                    }
                }

                // Break overlong unbroken tokens (e.g. long SKU/serial codes) cleanly by character.
                $chunk = '';
                $chunkWidth = 0.0;
                $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [$word];

                foreach ($chars as $char) {
                    $charWidth = $this->measureWidth($cpdf, $fontSize, $char);

                    if ($chunk !== '' && ($chunkWidth + $charWidth) > $maxWidth) {
                        $result[] = $chunk;
                        $chunk = $char;
                        $chunkWidth = $charWidth;
                    } else {
                        $chunk .= $char;
                        $chunkWidth += $charWidth;
                    }
                }

                $current = $chunk;
                $currentWidth = $chunkWidth;
            }

            if ($current !== '') {
                $result[] = $current;
            }
        }

        return $result !== [] ? $result : [''];
    }
}
