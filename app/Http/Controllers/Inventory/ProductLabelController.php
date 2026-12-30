<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\ProductLabelRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Support\ExportFilename;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\ByteMatrix;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use Dompdf\Cpdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class ProductLabelController extends Controller
{
    private const MM_TO_PT = 2.83464567;

    public function show(Product $product): Response
    {
        $this->authorize('view', $product);

        $qrSvg = $this->makeQrSvg($product->sku, 256);

        return Inertia::render('inventory/labels/ProductLabel', [
            'product' => (new ProductResource($product))->resolve(),
            'qr_svg' => $qrSvg,
        ]);
    }

    public function sheet(ProductLabelRequest $request): Response
    {
        $this->authorize('viewAny', Product::class);

        $copies = min(50, max(1, $request->integer('copies', 1)));
        $paperSize = in_array($request->string('paper_size')->toString(), ['a4', 'letter'], true)
            ? $request->string('paper_size')->toString()
            : 'a4';
        $gridPreset = in_array(
            $request->string('grid_preset')->toString(),
            ['compact_30', 'standard_24', 'medium_18', 'large_12', 'single_1'],
            true
        ) ? $request->string('grid_preset')->toString() : 'standard_24';

        $showSku = $request->boolean('show_sku', true);
        $showName = $request->boolean('show_name', true);
        $showCategory = $request->boolean('show_category', false);

        $products = $this->resolveProducts($request, $copies);

        $labels = $products->map(function (Product $product) {
            return [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'type' => $product->type->value,
                'category' => $product->category?->name,
                'qr_svg' => $this->makeQrSvg($product->sku, 160),
            ];
        })->values();

        return Inertia::render('inventory/labels/BulkLabelSheet', [
            'labels' => $labels,
            'total_products' => $products->count(),
            'initial_config' => [
                'copies' => $copies,
                'paper_size' => $paperSize,
                'grid_preset' => $gridPreset,
                'layout' => $this->getGridPresetConfig($gridPreset, $paperSize),
                'show_sku' => $showSku,
                'show_name' => $showName,
                'show_category' => $showCategory,
            ],
            'filters' => [
                'search' => $request->string('search')->trim()->toString() ?: null,
                'category_id' => $request->integer('category_id') ?: null,
                'type' => $request->string('type')->trim()->toString() ?: null,
            ],
        ]);
    }

    public function pdf(ProductLabelRequest $request): SymfonyResponse
    {
        $this->authorize('viewAny', Product::class);

        $copies = min(50, max(1, $request->integer('copies', 1)));
        $paperSize = in_array($request->string('paper_size')->toString(), ['a4', 'letter'], true)
            ? $request->string('paper_size')->toString()
            : 'a4';
        $gridPreset = in_array(
            $request->string('grid_preset')->toString(),
            ['compact_30', 'standard_24', 'medium_18', 'large_12', 'single_1'],
            true
        ) ? $request->string('grid_preset')->toString() : 'standard_24';

        $showSku = $request->boolean('show_sku', true);
        $showName = $request->boolean('show_name', true);
        $showCategory = $request->boolean('show_category', false);

        $products = $this->resolveProducts($request, $copies);
        $layout = $this->getGridPresetConfig($gridPreset, $paperSize);

        // Cache QR matrices per unique SKU so multiple copies never re-encode the same QR code.
        /** @var array<string, ByteMatrix> $qrMatrices */
        $qrMatrices = [];
        $items = [];

        foreach ($products as $product) {
            if (! isset($qrMatrices[$product->sku])) {
                $qrMatrices[$product->sku] = Encoder::encode($product->sku, ErrorCorrectionLevel::L())->getMatrix();
            }

            $entry = [
                'sku' => $product->sku,
                'name' => Str::limit($product->name, 32),
                'category' => $product->category?->name,
                'matrix' => $qrMatrices[$product->sku],
            ];

            for ($i = 0; $i < $copies; $i++) {
                $items[] = $entry;
            }
        }

        $presetLabel = match ($gridPreset) {
            'compact_30' => '30-Per-Page',
            'medium_18' => '18-Per-Page',
            'large_12' => '12-Per-Page',
            'single_1' => '1-Per-Page',
            default => '24-Per-Page',
        };

        $filename = ExportFilename::make(
            documentName: 'Product QR Labels',
            extension: 'pdf',
            timestamp: CarbonImmutable::now(),
            contextSegments: [$presetLabel, strtoupper($paperSize)],
        );

        $binary = $this->renderLabelSheetPdf(
            items: $items,
            paperSize: $paperSize,
            layout: $layout,
            showSku: $showSku,
            showName: $showName,
            showCategory: $showCategory,
        );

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

    /**
     * Render product QR label pages directly via Cpdf vector commands for instant generation.
     *
     * @param  list<array{sku: string, name: string, category: string|null, matrix: ByteMatrix}>  $items
     * @param  array{cols: int, rows: int, margin_mm: int, gap_mm: int, cell_height_mm: int, qr_size_px: int}  $layout
     */
    private function renderLabelSheetPdf(
        array $items,
        string $paperSize,
        array $layout,
        bool $showSku,
        bool $showName,
        bool $showCategory,
    ): string {
        $pageWidth = $paperSize === 'letter' ? 612.0 : 595.28;
        $pageHeight = $paperSize === 'letter' ? 792.0 : 841.89;

        $margin = $layout['margin_mm'] * self::MM_TO_PT;
        $gap = $layout['gap_mm'] * self::MM_TO_PT;
        $cols = $layout['cols'];
        $rows = $layout['rows'];

        $cellWidth = ($pageWidth - ($margin * 2) - ($gap * max(0, $cols - 1))) / $cols;
        $cellHeight = min(
            $layout['cell_height_mm'] * self::MM_TO_PT,
            ($pageHeight - ($margin * 2) - ($gap * max(0, $rows - 1))) / $rows,
        );

        $fontDir = base_path('vendor/dompdf/dompdf/lib/fonts');
        $fontRegular = $fontDir.'/DejaVuSans';
        $fontBold = $fontDir.'/DejaVuSans-Bold';
        $fontMono = $fontDir.'/DejaVuSansMono';

        $cpdf = new Cpdf([0, 0, $pageWidth, $pageHeight], true, $fontDir, sys_get_temp_dir());
        $cpdf->addInfo('Title', 'PRISM — Product QR Labels');
        $cpdf->addInfo('Creator', 'PUP San Juan Campus — PRISM');
        $cpdf->selectFont($fontRegular, '', true, true);
        $cpdf->selectFont($fontBold, '', false, true);
        $cpdf->selectFont($fontMono, '', false, true);

        $itemsPerPage = $cols * $rows;
        $pages = array_chunk($items, $itemsPerPage);

        foreach ($pages as $pageIndex => $pageItems) {
            if ($pageIndex > 0) {
                $cpdf->newPage();
            }

            foreach ($pageItems as $slot => $item) {
                $rowIdx = intdiv($slot, $cols);
                $colIdx = $slot % $cols;

                $cellX = $margin + ($colIdx * ($cellWidth + $gap));
                $cellTop = $pageHeight - $margin - ($rowIdx * ($cellHeight + $gap));
                $cellBottom = $cellTop - $cellHeight;

                // Subtle dashed cut guide
                $cpdf->setStrokeColor([0.796, 0.835, 0.882]); // #cbd5e1
                $cpdf->setLineStyle(0.5, '', '', [2, 2]);
                $cpdf->rectangle($cellX, $cellBottom, $cellWidth, $cellHeight);

                // Compute available vertical budget for text lines & QR code
                $nameSize = $cols === 1 ? 12.0 : 7.0;
                $skuSize = $cols === 1 ? 10.0 : 6.2;
                $catSize = $cols === 1 ? 8.5 : 5.2;
                $brandSize = $cols === 1 ? 7.5 : 4.8;

                $topBlockH = $showName ? ($nameSize + 3.5) : 0.0;
                $bottomBlockH = ($brandSize + 3.0)
                    + ($showSku ? ($skuSize + 2.5) : 0.0)
                    + ($showCategory && filled($item['category']) ? ($catSize + 2.5) : 0.0);

                $maxQr = min(
                    $layout['qr_size_px'] * 0.75,
                    $cellWidth - 10.0,
                    max(20.0, $cellHeight - $topBlockH - $bottomBlockH - 8.0),
                );
                $totalContentH = $topBlockH + $maxQr + $bottomBlockH;
                $cursorY = $cellTop - max(3.0, ($cellHeight - $totalContentH) / 2);

                if ($showName) {
                    $cpdf->selectFont($fontBold, '', true, true);
                    $cpdf->setColor([0.059, 0.090, 0.165]); // #0f172a
                    $labelName = $this->fitSingleLine($cpdf, $item['name'], $nameSize, $cellWidth - 8.0);
                    $tw = $cpdf->getTextWidth($nameSize, $labelName);
                    $cpdf->addText($cellX + (($cellWidth - $tw) / 2), $cursorY - $nameSize, $nameSize, $labelName);
                    $cursorY -= $topBlockH;
                }

                // Draw native vector QR code
                $qrX = $cellX + (($cellWidth - $maxQr) / 2);
                $qrBottom = $cursorY - $maxQr;
                $this->drawQrMatrix($cpdf, $item['matrix'], $qrX, $qrBottom, $maxQr);
                $cursorY = $qrBottom - 2.0;

                if ($showSku) {
                    $cpdf->selectFont($fontMono, '', true, true);
                    $cpdf->setColor([0.110, 0.090, 0.086]); // #1c1716
                    $skuText = $this->fitSingleLine($cpdf, $item['sku'], $skuSize, $cellWidth - 8.0);
                    $tw = $cpdf->getTextWidth($skuSize, $skuText);
                    $cpdf->addText($cellX + (($cellWidth - $tw) / 2), $cursorY - $skuSize, $skuSize, $skuText);
                    $cursorY -= ($skuSize + 2.5);
                }

                if ($showCategory && filled($item['category'])) {
                    $cpdf->selectFont($fontRegular, '', true, true);
                    $cpdf->setColor([0.373, 0.333, 0.314]); // #5f5550
                    $catText = $this->fitSingleLine($cpdf, strtoupper((string) $item['category']), $catSize, $cellWidth - 8.0);
                    $tw = $cpdf->getTextWidth($catSize, $catText);
                    $cpdf->addText($cellX + (($cellWidth - $tw) / 2), $cursorY - $catSize, $catSize, $catText);
                    $cursorY -= ($catSize + 2.5);
                }

                // Brand footer
                $cpdf->selectFont($fontBold, '', true, true);
                $cpdf->setColor([0.435, 0.078, 0.184]); // #6f142f
                $brandText = 'PRISM · PUP SAN JUAN';
                $tw = $cpdf->getTextWidth($brandSize, $brandText);
                $cpdf->addText($cellX + (($cellWidth - $tw) / 2), $cursorY - $brandSize, $brandSize, $brandText);
            }
        }

        return (string) $cpdf->output();
    }

    /**
     * Draw horizontal runs of dark QR modules to minimize PDF vector commands while staying razor-sharp.
     */
    private function drawQrMatrix(Cpdf $cpdf, ByteMatrix $matrix, float $x, float $bottomY, float $size): void
    {
        $cols = $matrix->getWidth();
        $rows = $matrix->getHeight();

        if ($cols === 0 || $rows === 0) {
            return;
        }

        $quiet = 1;
        $module = $size / ($cols + ($quiet * 2));
        $cpdf->setColor([0.0, 0.0, 0.0]);

        for ($r = 0; $r < $rows; $r++) {
            $rectY = $bottomY + (($rows - 1 - $r + $quiet) * $module);
            $c = 0;

            while ($c < $cols) {
                if ($matrix->get($c, $r) !== 1) {
                    $c++;

                    continue;
                }

                $runStart = $c;

                while ($c < $cols && $matrix->get($c, $r) === 1) {
                    $c++;
                }

                $runWidth = ($c - $runStart) * $module;
                $cpdf->filledRectangle(
                    $x + (($runStart + $quiet) * $module),
                    $rectY,
                    $runWidth + 0.05,
                    $module + 0.05,
                );
            }
        }
    }

    private function fitSingleLine(Cpdf $cpdf, string $text, float $fontSize, float $maxWidth): string
    {
        if ($cpdf->getTextWidth($fontSize, $text) <= $maxWidth) {
            return $text;
        }

        $ellipsis = '…';
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $built = '';

        foreach ($chars as $char) {
            if ($cpdf->getTextWidth($fontSize, $built.$char.$ellipsis) > $maxWidth) {
                break;
            }

            $built .= $char;
        }

        return $built.$ellipsis;
    }

    /**
     * @return Collection<int, Product>
     */
    private function resolveProducts(ProductLabelRequest $request, int $copies): Collection
    {
        $productIds = $request->input('product_ids', []);
        $search = Str::squish($request->string('search')->toString());
        $type = $request->string('type')->trim()->toString();
        $categoryId = $request->integer('category_id') ?: null;
        $active = $request->has('active') ? $request->boolean('active') : true;

        $query = Product::query()
            ->with('category:id,name')
            ->when($productIds !== [], fn (Builder $q) => $q->whereIn('id', $productIds))
            ->when($productIds === [] && $search !== '', function (Builder $q) use ($search) {
                foreach (explode(' ', $search) as $term) {
                    $q->where(function (Builder $sub) use ($term) {
                        $sub->whereLike('sku', "%{$term}%")
                            ->orWhereLike('name', "%{$term}%");
                    });
                }
            })
            ->when($productIds === [] && $type !== '', fn (Builder $q) => $q->where('type', $type))
            ->when($productIds === [] && $categoryId !== null, fn (Builder $q) => $q->where('category_id', $categoryId))
            ->when($productIds === [], fn (Builder $q) => $q->where('is_active', $active));

        $productCount = (clone $query)->count();

        if ($productCount === 0) {
            throw ValidationException::withMessages([
                'product_ids' => 'No products match. Check your selection or filters and try again.',
            ]);
        }

        if ($productCount > ProductLabelRequest::MAX_PRODUCTS || $productCount * $copies > ProductLabelRequest::MAX_LABELS) {
            throw ValidationException::withMessages([
                'copies' => 'You can print up to 500 labels at a time. Narrow your filters or reduce the number of copies.',
            ]);
        }

        return $query->orderBy('name')->get();
    }

    private function makeQrSvg(string $value, int $size = 256): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size),
            new SvgImageBackEnd
        );

        $writer = new Writer($renderer);

        return $writer->writeString($value);
    }

    /**
     * @return array{cols: int, rows: int, margin_mm: int, gap_mm: int, cell_height_mm: int, qr_size_px: int}
     */
    private function getGridPresetConfig(string $preset, string $paperSize): array
    {
        $isLetter = $paperSize === 'letter';

        return match ($preset) {
            'compact_30' => [
                'cols' => 3,
                'rows' => 10,
                'margin_mm' => 6,
                'gap_mm' => 1,
                'cell_height_mm' => $isLetter ? 25 : 26,
                'qr_size_px' => 42,
            ],
            'medium_18' => [
                'cols' => 3,
                'rows' => 6,
                'margin_mm' => 8,
                'gap_mm' => 2,
                'cell_height_mm' => $isLetter ? 41 : 42,
                'qr_size_px' => 72,
            ],
            'large_12' => [
                'cols' => 2,
                'rows' => 6,
                'margin_mm' => 8,
                'gap_mm' => 2,
                'cell_height_mm' => $isLetter ? 41 : 42,
                'qr_size_px' => 80,
            ],
            'single_1' => [
                'cols' => 1,
                'rows' => 1,
                'margin_mm' => 20,
                'gap_mm' => 0,
                'cell_height_mm' => 220,
                'qr_size_px' => 200,
            ],
            default => [ // standard_24
                'cols' => 3,
                'rows' => 8,
                'margin_mm' => 8,
                'gap_mm' => 2,
                'cell_height_mm' => $isLetter ? 30 : 32,
                'qr_size_px' => 54,
            ],
        };
    }
}
