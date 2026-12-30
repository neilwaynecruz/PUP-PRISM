<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Property Handover Accountability Receipt #{{ $handover->id }} — PRISM</title>
    <style>
        @page {
            margin: 16mm 15mm 18mm 15mm;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9.5px;
            line-height: 1.45;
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

        .top-rule {
            height: 4px;
            background-color: #6f142f;
            margin-bottom: 12px;
        }

        .masthead {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1.5px solid #865913;
            margin-bottom: 14px;
        }

        .masthead td {
            border: none;
            padding: 0 0 10px 0;
            vertical-align: middle;
        }

        .emblem-cell {
            width: 48px;
            padding-right: 10px !important;
        }

        .emblem-img {
            width: 40px;
            height: 40px;
            display: block;
        }

        .org-kicker {
            font-size: 7.5px;
            font-weight: 700;
            letter-spacing: 0.9px;
            text-transform: uppercase;
            color: #865913;
            margin-bottom: 2px;
        }

        .org-title {
            font-size: 11.5px;
            font-weight: 700;
            color: #1c1716;
        }

        .org-sub {
            font-size: 8.5px;
            color: #5f5550;
        }

        .ref-cell {
            text-align: right;
            width: 34%;
        }

        .ref-badge {
            display: inline-block;
            border: 1px solid #d6b166;
            background-color: #fbf9f5;
            color: #6f142f;
            font-size: 8px;
            font-weight: 700;
            letter-spacing: 0.7px;
            text-transform: uppercase;
            padding: 4px 8px;
        }

        .doc-title {
            font-size: 16px;
            font-weight: 700;
            color: #6f142f;
            margin: 0 0 4px 0;
        }

        .doc-disclaimer {
            font-size: 8.5px;
            color: #5f5550;
            margin: 0 0 14px 0;
        }

        table.two-col {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-bottom: 12px;
        }

        table.two-col > tbody > tr > td {
            width: 49%;
            vertical-align: top;
            padding: 0;
        }

        table.two-col > tbody > tr > td.col-gap {
            width: 2%;
        }

        .card {
            border: 1px solid #ddd4c7;
            background-color: #ffffff;
            margin-bottom: 12px;
            page-break-inside: avoid;
        }

        .card-header {
            background-color: #f4efe8;
            border-bottom: 1px solid #ddd4c7;
            padding: 6px 10px;
            font-size: 7.5px;
            font-weight: 700;
            letter-spacing: 0.7px;
            text-transform: uppercase;
            color: #865913;
        }

        .card-body {
            padding: 9px 10px;
        }

        .field-label {
            font-size: 7.5px;
            color: #5f5550;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 1px;
        }

        .field-value {
            font-size: 9.5px;
            color: #1c1716;
            font-weight: 600;
            margin-bottom: 7px;
        }

        .field-value:last-child {
            margin-bottom: 0;
        }

        .field-subtle {
            font-size: 8.5px;
            color: #5f5550;
            margin-top: 2px;
        }

        .status-active {
            color: #1f6b47;
        }

        .status-returned {
            color: #6f142f;
        }

        .proof-note {
            border: 1px solid #e6dccf;
            background-color: #fbf9f5;
            padding: 8px 10px;
            font-size: 8.5px;
            color: #413835;
            margin: 6px 0 8px 0;
        }

        .sig-box {
            padding: 12px 14px;
            text-align: left;
        }

        .sig-image {
            max-width: 240px;
            max-height: 85px;
            display: block;
            margin: 6px 0 8px 0;
        }

        .sig-line {
            border-top: 1px solid #1c1716;
            width: 260px;
            padding-top: 5px;
            margin-top: 6px;
        }

        .sig-name {
            font-size: 10px;
            font-weight: 700;
            color: #1c1716;
        }

        .sig-role {
            font-size: 8px;
            color: #5f5550;
        }

        table.audit-grid {
            width: 100%;
            border-collapse: collapse;
        }

        table.audit-grid td {
            padding: 4px 0;
            font-size: 8.5px;
            border-bottom: 1px solid #efe9df;
        }

        table.audit-grid tr:last-child td {
            border-bottom: none;
        }

        table.audit-grid td.audit-label {
            width: 34%;
            color: #5f5550;
            font-weight: 600;
        }
    </style>
</head>
<body>
    @php
        $recipientName = $handover->recipientDisplayName();
        $recipientPosition = $handover->recipientDisplayPosition();
        $recipientDepartment = $handover->recipientDisplayDepartment();
        $recipientEmail = $handover->recipientDisplayEmail();
        $modeLabel = $handover->handover_mode === \App\Models\HandoverLog::MODE_DIRECT
            ? 'Direct Handover (Instant)'
            : 'Email Approval (Remote)';
    @endphp

    <div class="running-footer">
        PRISM · Polytechnic University of the Philippines — San Juan Campus · Internal Property Accountability Record · Handover #{{ $handover->id }}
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
            <td class="ref-cell">
                <div class="ref-badge">Handover #{{ $handover->id }}</div>
            </td>
        </tr>
    </table>

    <h1 class="doc-title">Internal Property Handover Accountability Receipt</h1>
    <p class="doc-disclaimer">
        For internal responsibility only. This receipt records internal property custody within PUP San Juan Campus and does not replace external legal contracts or notarized agreements.
    </p>

    <table class="two-col">
        <tbody>
            <tr>
                <td>
                    <div class="card" style="margin-bottom: 0;">
                        <div class="card-header">Asset Details</div>
                        <div class="card-body">
                            <div class="field-label">Item Name</div>
                            <div class="field-value">{{ $handover->asset?->product?->name ?? '—' }}</div>

                            <div class="field-label">Asset Tag</div>
                            <div class="field-value">{{ $handover->asset?->tag_code ?? '—' }}</div>

                            <div class="field-label">Product Code (SKU)</div>
                            <div class="field-value">{{ $handover->asset?->product?->sku ?? '—' }}</div>
                        </div>
                    </div>
                </td>
                <td class="col-gap"></td>
                <td>
                    <div class="card" style="margin-bottom: 0;">
                        <div class="card-header">Handover Timeline &amp; Method</div>
                        <div class="card-body">
                            <div class="field-label">Handover Method</div>
                            <div class="field-value">{{ $modeLabel }} · {{ $handover->proofLabel() }}</div>

                            <div class="field-label">Date &amp; Time Completed</div>
                            <div class="field-value">
                                {{ $handover->verified_at ? $handover->verified_at->format('M d, Y · g:i A T') : 'Pending' }}
                            </div>

                            <div class="field-label">Current Status</div>
                            @if ($handover->isReturned())
                                <div class="field-value status-returned">Returned to Property Office</div>
                            @else
                                <div class="field-value status-active">With Recipient (Verified &amp; Accepted)</div>
                            @endif
                        </div>
                    </div>
                </td>
            </tr>
        </tbody>
    </table>

    <table class="two-col">
        <tbody>
            <tr>
                <td>
                    <div class="card" style="margin-bottom: 0;">
                        <div class="card-header">Released By (Previous Custodian)</div>
                        <div class="card-body">
                            <div class="field-value" style="margin-bottom: 2px;">{{ $handover->fromUser?->name ?? '—' }}</div>
                            <div class="field-subtle">
                                {{ $handover->fromPosition?->title ?? 'Property & Supply Office' }}
                                @if ($handover->fromPosition?->department?->name)
                                    · {{ $handover->fromPosition->department->name }}
                                @endif
                            </div>
                        </div>
                    </div>
                </td>
                <td class="col-gap"></td>
                <td>
                    <div class="card" style="margin-bottom: 0;">
                        <div class="card-header">Received By (Accountable Recipient)</div>
                        <div class="card-body">
                            <div class="field-value" style="margin-bottom: 2px;">{{ $recipientName }}</div>
                            <div class="field-subtle">
                                @if ($recipientPosition || $recipientDepartment)
                                    {{ collect([$recipientPosition, $recipientDepartment])->filter()->implode(' · ') }}
                                @else
                                    {{ $handover->isManualRecipient() ? 'Recorded manually (no PRISM account)' : '—' }}
                                @endif
                            </div>
                            @if ($recipientEmail)
                                <div class="field-subtle">{{ $recipientEmail }}</div>
                            @endif
                        </div>
                    </div>
                </td>
            </tr>
        </tbody>
    </table>

    <div class="card">
        <div class="card-header">Handover Notes</div>
        <div class="card-body">
            {{ filled($handover->notes) ? $handover->notes : 'No additional remarks recorded for this handover.' }}
        </div>
    </div>

    <div class="card">
        <div class="card-header">Recipient Acknowledgement &amp; Proof of Receipt</div>
        <div class="sig-box">
            <div style="font-size: 8.5px; color: #5f5550; margin-bottom: 6px;">
                Proof of receipt recorded: <strong>{{ $handover->proofLabel() }}</strong>. The named recipient confirmed receipt of the item described above for internal PUP San Juan Campus custody.
            </div>
            @if ($handover->signature_png)
                <img src="{{ $handover->signature_png }}" alt="Recipient Signature" class="sig-image">
            @elseif ($handover->proof_type === \App\Models\HandoverLog::PROOF_PAPER_FORM)
                <div class="proof-note">
                    Signed physical PUP Property Acknowledgement Receipt (PAR) / paper handover form collected and filed by the Property &amp; Supply Office.
                </div>
            @else
                <div class="proof-note">
                    Completed via Direct Quick Record by the Property Custodian at the counter (no screen signature captured).
                </div>
            @endif
            <div class="sig-line">
                <div class="sig-name">{{ $recipientName }}</div>
                <div class="sig-role">
                    @if ($handover->signature_png)
                        Signature over printed name
                    @else
                        Printed name of accountable recipient
                    @endif
                    @if ($recipientPosition)
                        · {{ $recipientPosition }}
                    @endif
                    @if ($recipientDepartment)
                        · {{ $recipientDepartment }}
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if ($handover->isReturned())
        <div class="card">
            <div class="card-header">Return Confirmation Details</div>
            <div class="card-body">
                <table class="audit-grid">
                    <tr>
                        <td class="audit-label">Date &amp; Time Returned</td>
                        <td>{{ $handover->returned_at?->format('M d, Y · g:i A T') ?? '—' }}</td>
                    </tr>
                    <tr>
                        <td class="audit-label">Returned Condition</td>
                        <td>{{ $handover->returnConditionLabel() ?? '—' }}</td>
                    </tr>
                    <tr>
                        <td class="audit-label">Received Back By</td>
                        <td>{{ $handover->returnedBy?->name ?? '—' }}</td>
                    </tr>
                    <tr>
                        <td class="audit-label">Return Notes</td>
                        <td>{{ filled($handover->return_notes) ? $handover->return_notes : 'No return notes recorded.' }}</td>
                    </tr>
                </table>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header">Verification Audit Trail</div>
        <div class="card-body">
            <table class="audit-grid">
                <tr>
                    <td class="audit-label">Date &amp; Time Started</td>
                    <td>{{ $handover->initiated_at ? $handover->initiated_at->format('M d, Y · g:i A T') : '—' }}</td>
                </tr>
                <tr>
                    <td class="audit-label">Recorded / Verified By</td>
                    <td>{{ $handover->verifiedBy?->name ?? $recipientName }}</td>
                </tr>
                <tr>
                    <td class="audit-label">IP Address (Initiated)</td>
                    <td>{{ $handover->ip_address ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="audit-label">IP Address (Completed)</td>
                    <td>{{ $handover->verified_ip_address ?? '—' }}</td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>
