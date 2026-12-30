<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} — PRISM</title>
    <style>
        @page {
            margin: 15mm 13mm 18mm 13mm;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9px;
            line-height: 1.4;
            color: #1c1716;
            margin: 0;
            padding: 0;
        }

        .running-footer {
            position: fixed;
            bottom: -11mm;
            left: 0;
            right: 0;
            border-top: 1px solid #ddd4c7;
            padding-top: 4px;
            font-size: 7.5px;
            color: #5f5550;
        }

        .running-footer table {
            width: 100%;
            border-collapse: collapse;
        }

        .running-footer td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }

        .page-number:after {
            content: "Page " counter(page);
        }

        .top-rule {
            height: 4px;
            background-color: #6f142f;
            margin-bottom: 10px;
        }

        .masthead {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            border-bottom: 1.5px solid #865913;
            padding-bottom: 8px;
        }

        .masthead td {
            border: none;
            padding: 0 0 8px 0;
            vertical-align: middle;
        }

        .emblem-cell {
            width: 44px;
            padding-right: 10px !important;
        }

        .emblem-img {
            width: 38px;
            height: 38px;
            display: block;
        }

        .org-kicker {
            font-size: 7.5px;
            font-weight: 700;
            letter-spacing: 0.9px;
            text-transform: uppercase;
            color: #865913;
            margin: 0 0 2px 0;
        }

        .org-title {
            font-size: 11px;
            font-weight: 700;
            color: #1c1716;
            margin: 0;
        }

        .org-sub {
            font-size: 8.5px;
            color: #5f5550;
            margin: 1px 0 0 0;
        }

        .doc-badge-cell {
            text-align: right;
            width: 34%;
        }

        .doc-badge {
            display: inline-block;
            border: 1px solid #d6b166;
            background-color: #fbf9f5;
            color: #6f142f;
            font-size: 7.5px;
            font-weight: 700;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            padding: 3px 7px;
        }

        .doc-timestamp {
            font-size: 8px;
            color: #5f5550;
            margin-top: 4px;
        }

        .report-title-block {
            margin: 8px 0 10px 0;
        }

        .report-title {
            font-size: 16px;
            font-weight: 700;
            color: #6f142f;
            margin: 0 0 3px 0;
        }

        .report-summary-line {
            font-size: 8.5px;
            color: #5f5550;
            margin: 0;
        }

        .meta-card {
            width: 100%;
            border-collapse: collapse;
            background-color: #fbf9f5;
            border: 1px solid #ddd4c7;
            margin-bottom: 12px;
        }

        .meta-card td {
            border: none;
            padding: 6px 9px;
            vertical-align: top;
            font-size: 8.5px;
        }

        .meta-label {
            font-size: 7px;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            color: #865913;
            display: block;
            margin-bottom: 2px;
        }

        .meta-value {
            color: #1c1716;
            font-weight: 600;
        }

        .meta-divider {
            border-left: 1px solid #ddd4c7 !important;
        }

        .filters-row td {
            border-top: 1px solid #e6dfd4 !important;
            background-color: #f4efe8;
            padding: 5px 9px;
            font-size: 8px;
            color: #3d3531;
        }

        .filter-pill {
            display: inline-block;
            margin-right: 10px;
        }

        .filter-pill strong {
            color: #6f142f;
        }

        table.data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        table.data-table thead {
            display: table-header-group;
        }

        table.data-table tr {
            page-break-inside: avoid;
        }

        table.data-table th {
            background-color: #f4efe8;
            color: #1c1716;
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.35px;
            text-align: left;
            padding: 6px 6px;
            border-top: 1px solid #ddd4c7;
            border-bottom: 2px solid #6f142f;
            border-left: 1px solid #e6dfd4;
            border-right: 1px solid #e6dfd4;
            word-wrap: break-word;
        }

        table.data-table td {
            padding: 5px 6px;
            border: 1px solid #e6dfd4;
            vertical-align: top;
            font-size: 8.5px;
            color: #1c1716;
            word-wrap: break-word;
            overflow-wrap: break-word;
            white-space: pre-wrap;
        }

        table.data-table tbody tr:nth-child(even) td {
            background-color: #fbf9f5;
        }

        table.data-table th.num,
        table.data-table td.num {
            text-align: right;
            white-space: nowrap;
        }

        .empty-state {
            text-align: center;
            padding: 18px 12px !important;
            color: #5f5550;
            font-style: italic;
            background-color: #fbf9f5 !important;
        }

        .report-footnote {
            margin-top: 10px;
            padding-top: 6px;
            border-top: 1px solid #ddd4c7;
            font-size: 7.5px;
            color: #5f5550;
        }
    </style>
</head>
<body>
    @php
        $columnKeys = array_keys($columns);
        $numericKeys = [];
        foreach ($columnKeys as $colKey) {
            if (preg_match('/(qty|count|price|subtotal|value|point|consumption|days|stock|eoq|confidence|delta|threshold|ordered|received|requested|issued|remaining|_id$|^id$)/i', (string) $colKey)) {
                $numericKeys[$colKey] = true;
            }
        }
        $rowCount = count($rows);
    @endphp

    <div class="running-footer">
        <table>
            <tr>
                <td>PRISM · Polytechnic University of the Philippines — San Juan Campus · Property &amp; Supply Office</td>
                <td style="text-align: right;"><span class="page-number"></span></td>
            </tr>
        </table>
    </div>

    <div class="top-rule"></div>

    <table class="masthead">
        <tr>
            @if (! empty($emblemDataUri))
                <td class="emblem-cell">
                    <img src="{{ $emblemDataUri }}" alt="PRISM Emblem" class="emblem-img">
                </td>
            @endif
            <td>
                <div class="org-kicker">Polytechnic University of the Philippines</div>
                <div class="org-title">San Juan Campus — Property &amp; Supply Office</div>
                <div class="org-sub">PRISM · Property, Resource, Inventory, and Supply Management</div>
            </td>
            <td class="doc-badge-cell">
                <div class="doc-badge">Official System Report</div>
                <div class="doc-timestamp">Generated {{ $generatedAt->format('M d, Y · g:i A T') }}</div>
            </td>
        </tr>
    </table>

    <div class="report-title-block">
        <h1 class="report-title">{{ $title }}</h1>
        <p class="report-summary-line">
            Live snapshot generated directly from current PRISM records ({{ number_format($rowCount) }} {{ $rowCount === 1 ? 'record' : 'records' }}).
        </p>
    </div>

    <table class="meta-card">
        <tr>
            <td style="width: 36%;">
                <span class="meta-label">Prepared By</span>
                <span class="meta-value">{{ $generatedBy }}</span>
            </td>
            <td class="meta-divider" style="width: 34%;">
                <span class="meta-label">Date &amp; Time Generated</span>
                <span class="meta-value">{{ $generatedAt->format('Y-m-d H:i:s T') }}</span>
            </td>
            <td class="meta-divider" style="width: 30%;">
                <span class="meta-label">Total Records</span>
                <span class="meta-value">{{ number_format($rowCount) }} {{ $rowCount === 1 ? 'row' : 'rows' }}</span>
            </td>
        </tr>
        @if (! empty($filters))
            <tr class="filters-row">
                <td colspan="3">
                    <span class="meta-label" style="display: inline; margin-right: 8px;">Filters Applied:</span>
                    @foreach ($filters as $label => $value)
                        <span class="filter-pill"><strong>{{ $label }}:</strong> {{ $value }}</span>
                    @endforeach
                </td>
            </tr>
        @endif
    </table>

    <table class="data-table">
        <thead>
            <tr>
                @foreach ($columns as $key => $label)
                    <th class="{{ isset($numericKeys[$key]) ? 'num' : '' }}">{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($columnKeys as $key)
                        <td class="{{ isset($numericKeys[$key]) ? 'num' : '' }}">{{ $row[$key] ?? '' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}" class="empty-state">
                        No matching records found for the selected report criteria.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="report-footnote">
        End of report · {{ $title }} · Generated via PRISM on {{ $generatedAt->format('F j, Y \a\t g:i A T') }}. All currency figures are stated in Philippine Pesos (₱).
    </div>
</body>
</html>
