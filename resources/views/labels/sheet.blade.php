<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title ?? 'PRISM product labels' }}</title>
    <style>
        @page {
            margin: {{ $margin_mm ?? 8 }}mm;
            size: {{ $paper_size ?? 'a4' }} {{ $orientation ?? 'portrait' }};
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            color: #1c1716;
            background: #ffffff;
            font-size: 8pt;
            line-height: 1.15;
        }
        .page {
            width: 100%;
        }
        .page + .page {
            page-break-before: always;
        }
        table.grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: {{ $gap_mm ?? 2 }}mm;
            table-layout: fixed;
        }
        td.label-cell {
            vertical-align: middle;
            text-align: center;
            border: 0.5pt dashed #cbd5e1;
            padding: 0.25mm 1mm;
            border-radius: 2mm;
            overflow: hidden;
            background: #ffffff;
        }
        .product-name {
            font-size: 7.5pt;
            font-weight: bold;
            color: #0f172a;
            max-height: 14pt;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            margin-bottom: 0.5mm;
        }
        .qr-wrapper {
            margin: 0.5mm auto;
            text-align: center;
        }
        .qr-wrapper img {
            display: inline-block;
            vertical-align: middle;
        }
        .sku-code {
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 6.5pt;
            font-weight: 600;
            color: #1c1716;
            letter-spacing: 0.4pt;
            line-height: 1.1;
        }
        .category-name {
            font-size: 5.5pt;
            color: #5f5550;
            margin-top: 0.5mm;
            text-transform: uppercase;
            line-height: 1.1;
        }
        .brand-footer {
            font-size: 5pt;
            color: #000;
            font-weight: bold;
            letter-spacing: 0.8pt;
            margin-top: 0.5mm;
            text-transform: uppercase;
            line-height: 1.1;
        }
    </style>
</head>
<body>
    @foreach ($pages as $page)
        <div class="page">
            <table class="grid">
                @foreach ($page as $row)
                    <tr>
                        @foreach ($row as $cell)
                            @if ($cell)
                                <td class="label-cell" style="width: {{ $col_width_pct }}%; height: {{ $cell_height_mm }}mm;">
                                    @if ($show_name)
                                        <div class="product-name" title="{{ $cell['name'] }}">
                                            {{ \Illuminate\Support\Str::limit($cell['name'], 32) }}
                                        </div>
                                    @endif

                                    <div class="qr-wrapper">
                                        <img src="data:image/svg+xml;base64,{{ $cell['qr_base64'] }}"
                                             width="{{ $qr_size_px }}"
                                             height="{{ $qr_size_px }}"
                                             alt="QR code for {{ $cell['sku'] }}" />
                                    </div>

                                    @if ($show_sku)
                                        <div class="sku-code">{{ $cell['sku'] }}</div>
                                    @endif

                                    @if ($show_category && !empty($cell['category']))
                                        <div class="category-name">{{ $cell['category'] }}</div>
                                    @endif

                                    <div class="brand-footer">
                                        <img src="{{ public_path('Icons/prism-print.png') }}" alt="" style="width: 6pt; height: 6pt; vertical-align: middle;">
                                        PRISM · PUP SAN JUAN
                                    </div>
                                </td>
                            @else
                                <td class="label-cell" style="border: none; background: transparent; width: {{ $col_width_pct }}%;"></td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </table>
        </div>
    @endforeach
</body>
</html>
