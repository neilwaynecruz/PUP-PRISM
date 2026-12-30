@php
    $brandName = config('app.name', 'PRISM');
    $emblemPath = is_file(public_path('favicon-96x96.png'))
        ? public_path('favicon-96x96.png')
        : public_path('Icons/prism-icon-192x192.png');

    if (isset($message) && method_exists($message, 'embed') && is_file($emblemPath)) {
        // Inline CID embedding renders in Gmail, Outlook, Apple Mail, SMTP, and Resend even when sent from localhost.
        $emblemUrl = $message->embed($emblemPath);
    } elseif (is_file($emblemPath)) {
        $emblemUrl = 'data:image/png;base64,'.base64_encode((string) file_get_contents($emblemPath));
    } else {
        $emblemUrl = null;
    }

    $tone = $tone ?? 'brand';
    $toneStyles = match ($tone) {
        'success' => ['bg' => '#eaf5ef', 'border' => '#b7dec9', 'text' => '#1f6b47'],
        'warning' => ['bg' => '#fdf6ea', 'border' => '#e8cf9d', 'text' => '#865913'],
        'danger' => ['bg' => '#fdf0ef', 'border' => '#ebbbb8', 'text' => '#a62621'],
        'info' => ['bg' => '#eef5fa', 'border' => '#bdd5e8', 'text' => '#1f5c87'],
        default => ['bg' => '#faf3f5', 'border' => '#e2c2cc', 'text' => '#6f142f'],
    };
    $resolvedActionUrl = $actionUrl ?? null;
    $resolvedActionText = $actionText ?? null;
@endphp
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $headline ?? $subject ?? $brandName }}</title>
    <style>
        @media only screen and (max-width: 620px) {
            .prism-shell {
                width: 100% !important;
            }
            .prism-pad {
                padding-left: 20px !important;
                padding-right: 20px !important;
            }
            .prism-stack {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
                text-align: left !important;
                padding-top: 8px !important;
            }
            .prism-detail-label {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
                padding: 8px 14px 2px 14px !important;
                border-bottom: 0 !important;
            }
            .prism-detail-value {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
                text-align: left !important;
                padding: 0 14px 9px 14px !important;
            }
            .prism-btn-table {
                width: 100% !important;
            }
            .prism-btn {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
                text-align: center !important;
            }
            .prism-items-table th,
            .prism-items-table td {
                padding: 7px 6px !important;
                font-size: 11.5px !important;
            }
        }
    </style>
</head>
<body style="margin: 0; padding: 0; background-color: #f4efe8; color: #1c1716; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing: antialiased; -webkit-text-size-adjust: 100%;">
    @if (! empty($preheader))
        <div style="display: none; max-height: 0; overflow: hidden; opacity: 0; mso-hide: all; font-size: 1px; line-height: 1px; color: #f4efe8;">
            {{ $preheader }}&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;
        </div>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f4efe8; width: 100%;">
        <tr>
            <td align="center" style="padding: 28px 14px 36px 14px;">
                <table role="presentation" class="prism-shell" width="600" cellpadding="0" cellspacing="0" border="0" style="width: 600px; max-width: 600px; background-color: #ffffff; border: 1px solid #ddd4c7; border-radius: 12px; overflow: hidden;">
                    {{-- Imperial Atelier Oxblood + Antique Brass Top Accent --}}
                    <tr>
                        <td style="background-color: #6f142f; height: 5px; font-size: 0; line-height: 0;">&nbsp;</td>
                    </tr>
                    <tr>
                        <td style="background-color: #d6b166; height: 1px; font-size: 0; line-height: 0;">&nbsp;</td>
                    </tr>

                    {{-- Brand Masthead --}}
                    <tr>
                        <td class="prism-pad" style="background-color: #fbf9f5; padding: 20px 32px; border-bottom: 1px solid #e6dfd4;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    @if (! empty($emblemUrl))
                                        <td valign="middle" style="width: 46px; padding-right: 12px;">
                                            <img src="{{ $emblemUrl }}" alt="{{ $brandName }}" width="40" height="40" style="display: block; width: 40px; height: 40px; border-radius: 8px; border: 0;">
                                        </td>
                                    @endif
                                    <td valign="middle">
                                        <div style="font-size: 14px; font-weight: 700; letter-spacing: 2.2px; text-transform: uppercase; color: #6f142f; line-height: 1.2;">
                                            {{ $brandName }}
                                        </div>
                                        <div style="font-size: 12px; color: #5f5550; line-height: 1.35; margin-top: 2px;">
                                            PUP San Juan Campus &middot; Property &amp; Supply Office
                                        </div>
                                    </td>
                                    @if (! empty($eyebrow))
                                        <td valign="middle" align="right" class="prism-stack">
                                            <span style="display: inline-block; background-color: {{ $toneStyles['bg'] }}; border: 1px solid {{ $toneStyles['border'] }}; color: {{ $toneStyles['text'] }}; font-size: 11px; font-weight: 700; letter-spacing: 0.6px; text-transform: uppercase; padding: 4px 10px; border-radius: 999px; white-space: nowrap;">
                                                {{ $eyebrow }}
                                            </span>
                                        </td>
                                    @endif
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Body Content --}}
                    <tr>
                        <td class="prism-pad" style="padding: 30px 32px 26px 32px; background-color: #ffffff;">
                            @if (! empty($headline))
                                <h1 style="margin: 0 0 16px 0; font-family: Georgia, 'Times New Roman', serif; font-size: 22px; font-weight: 700; line-height: 1.3; color: #1c1716; letter-spacing: -0.2px;">
                                    {{ $headline }}
                                </h1>
                            @endif

                            @if (! empty($greeting))
                                <p style="margin: 0 0 14px 0; font-size: 15px; line-height: 1.6; font-weight: 600; color: #1c1716;">
                                    {{ $greeting }}
                                </p>
                            @endif

                            @foreach (($introLines ?? []) as $line)
                                <p style="margin: 0 0 14px 0; font-size: 14.5px; line-height: 1.65; color: #2f2926;">
                                    {{ $line }}
                                </p>
                            @endforeach

                            {{-- Structured Key-Details Card --}}
                            @if (! empty($details))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 20px 0; background-color: #fbf9f5; border: 1px solid #e6dfd4; border-left: 3px solid #865913; border-radius: 8px;">
                                    @if (! empty($detailsHeading))
                                        <tr>
                                            <td colspan="2" style="padding: 11px 16px 8px 16px; border-bottom: 1px solid #ebe4d9; font-size: 11px; font-weight: 700; letter-spacing: 0.8px; text-transform: uppercase; color: #865913;">
                                                {{ $detailsHeading }}
                                            </td>
                                        </tr>
                                    @endif
                                    @foreach ($details as $label => $value)
                                        @continue($value === null || $value === '')
                                        <tr>
                                            <td class="prism-detail-label" valign="top" style="padding: 9px 12px 9px 16px; font-size: 12.5px; font-weight: 600; color: #5f5550; width: 38%; border-bottom: {{ $loop->last ? '0' : '1px solid #efe9df' }};">
                                                {{ $label }}
                                            </td>
                                            <td class="prism-detail-value" valign="top" align="right" style="padding: 9px 16px 9px 12px; font-size: 13.5px; font-weight: 600; color: #1c1716; border-bottom: {{ $loop->last ? '0' : '1px solid #efe9df' }};">
                                                {{ $value }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif

                            {{-- Optional Tabular Summary (e.g. Purchase Order or Requisition Lines) --}}
                            @if (! empty($table) && ! empty($table['rows']))
                                <table role="presentation" class="prism-items-table" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 20px 0; border-collapse: collapse; border: 1px solid #ddd4c7; border-radius: 8px; overflow: hidden;">
                                    <thead>
                                        <tr>
                                            @foreach ($table['headers'] as $index => $header)
                                                <th align="{{ ! empty($table['alignRight'][$index]) ? 'right' : 'left' }}" style="background-color: #f4efe8; padding: 9px 10px; font-size: 11px; font-weight: 700; letter-spacing: 0.5px; text-transform: uppercase; color: #6f142f; border-bottom: 2px solid #6f142f;">
                                                    {{ $header }}
                                                </th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($table['rows'] as $row)
                                            <tr>
                                                @foreach ($row as $index => $cell)
                                                    <td align="{{ ! empty($table['alignRight'][$index]) ? 'right' : 'left' }}" valign="top" style="padding: 9px 10px; font-size: 13px; color: #1c1716; border-bottom: {{ $loop->parent->last ? '0' : '1px solid #efe9df' }}; background-color: {{ $loop->parent->even ? '#fbf9f5' : '#ffffff' }};">
                                                        {{ $cell }}
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @if (! empty($table['footnote']))
                                    <p style="margin: -12px 0 18px 0; font-size: 12px; color: #5f5550;">
                                        {{ $table['footnote'] }}
                                    </p>
                                @endif
                            @endif

                            {{-- Optional Digest Items List --}}
                            @if (! empty($digestItems))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 18px 0;">
                                    @foreach ($digestItems as $item)
                                        @php
                                            $dotColor = match ($item['severity'] ?? 'info') {
                                                'danger' => '#a62621',
                                                'warning' => '#9a5b13',
                                                'success' => '#1f6b47',
                                                default => '#6f142f',
                                            };
                                        @endphp
                                        <tr>
                                            <td style="padding: 12px 14px; background-color: {{ $loop->even ? '#fbf9f5' : '#ffffff' }}; border: 1px solid #e6dfd4; border-left: 3px solid {{ $dotColor }}; border-radius: 8px;">
                                                <div style="font-size: 13.5px; font-weight: 700; color: #1c1716; line-height: 1.35;">
                                                    @if (! empty($item['url']))
                                                        <a href="{{ $item['url'] }}" style="color: #6f142f; text-decoration: none;">{{ $item['title'] }}</a>
                                                    @else
                                                        {{ $item['title'] }}
                                                    @endif
                                                </div>
                                                @if (! empty($item['body']))
                                                    <div style="font-size: 13px; color: #4a423e; line-height: 1.5; margin-top: 3px;">
                                                        {{ $item['body'] }}
                                                    </div>
                                                @endif
                                                @if (! empty($item['timestamp']))
                                                    <div style="font-size: 11.5px; color: #7a6f69; margin-top: 4px;">
                                                        {{ $item['timestamp'] }}
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                        @if (! $loop->last)
                                            <tr><td style="height: 8px; font-size: 0; line-height: 0;">&nbsp;</td></tr>
                                        @endif
                                    @endforeach
                                </table>
                            @endif

                            {{-- Optional Callout / Notice Box --}}
                            @if (! empty($notice))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 18px 0; background-color: {{ $toneStyles['bg'] }}; border: 1px solid {{ $toneStyles['border'] }}; border-radius: 8px;">
                                    <tr>
                                        <td style="padding: 13px 16px; font-size: 13px; line-height: 1.55; color: #2f2926;">
                                            @if (! empty($noticeTitle))
                                                <div style="font-size: 12px; font-weight: 700; letter-spacing: 0.4px; text-transform: uppercase; color: {{ $toneStyles['text'] }}; margin-bottom: 4px;">
                                                    {{ $noticeTitle }}
                                                </div>
                                            @endif
                                            {{ $notice }}
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            {{-- Primary CTA Button --}}
                            @if (! empty($resolvedActionUrl) && ! empty($resolvedActionText))
                                <table role="presentation" class="prism-btn-table" cellpadding="0" cellspacing="0" border="0" style="margin: 24px 0 22px 0;">
                                    <tr>
                                        <td align="center" bgcolor="#6f142f" style="background-color: #6f142f; border-radius: 8px;">
                                            <a href="{{ $resolvedActionUrl }}" class="prism-btn" target="_blank" rel="noopener" style="display: inline-block; padding: 13px 26px; font-size: 14px; font-weight: 600; color: #ffffff; text-decoration: none; border-radius: 8px; border: 1px solid #530d22; letter-spacing: 0.2px;">
                                                {{ $resolvedActionText }}
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            @foreach (($outroLines ?? []) as $line)
                                <p style="margin: 0 0 12px 0; font-size: 13.5px; line-height: 1.6; color: #5f5550;">
                                    {{ $line }}
                                </p>
                            @endforeach

                            <p style="margin: 20px 0 0 0; font-size: 14px; line-height: 1.6; color: #1c1716;">
                                {{ $salutation ?? 'Sincerely,' }}<br>
                                <strong style="color: #6f142f;">{{ $signatureName ?? 'Property & Supply Office' }}</strong><br>
                                <span style="font-size: 12.5px; color: #5f5550;">Polytechnic University of the Philippines &mdash; San Juan Campus</span>
                            </p>

                            {{-- Accessible Fallback URL --}}
                            @if (! empty($resolvedActionUrl) && ! empty($resolvedActionText))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top: 24px; border-top: 1px solid #efe9df;">
                                    <tr>
                                        <td style="padding-top: 14px; font-size: 12px; line-height: 1.55; color: #7a6f69;">
                                            If the &ldquo;{{ $resolvedActionText }}&rdquo; button does not open, copy and paste this link into your browser:<br>
                                            <a href="{{ $resolvedActionUrl }}" style="color: #6f142f; text-decoration: underline; word-break: break-all;">{{ $resolvedActionUrl }}</a>
                                        </td>
                                    </tr>
                                </table>
                            @endif
                        </td>
                    </tr>

                    {{-- Institutional Footer --}}
                    <tr>
                        <td class="prism-pad" style="background-color: #fbf9f5; padding: 18px 32px; border-top: 1px solid #e6dfd4;">
                            <p style="margin: 0 0 6px 0; font-size: 12px; line-height: 1.5; color: #5f5550;">
                                {{ $footerNote ?? 'This is an automated message from PRISM (Property, Resource, Inventory, and Supply Management). Please do not reply directly to this email.' }}
                            </p>
                            @if (! empty($preferencesUrl))
                                <p style="margin: 0 0 6px 0; font-size: 12px; line-height: 1.5; color: #5f5550;">
                                    <a href="{{ $preferencesUrl }}" style="color: #6f142f; text-decoration: underline;">Manage your notification preferences</a>
                                </p>
                            @endif
                            <p style="margin: 0; font-size: 11px; color: #8c817b;">
                                &copy; {{ now()->year }} Polytechnic University of the Philippines &mdash; San Juan Campus. All rights reserved.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
