PRISM — PUP San Juan Campus (Property & Supply Office)
============================================================
@if (! empty($headline))

{{ strtoupper($headline) }}
@endif

@if (! empty($greeting))
{{ $greeting }}

@endif
@foreach (($introLines ?? []) as $line)
{{ $line }}

@endforeach
@if (! empty($details))
{{ strtoupper($detailsHeading ?? 'Details') }}:
@foreach ($details as $label => $value)
@continue($value === null || $value === '')
- {{ $label }}: {{ $value }}
@endforeach

@endif
@if (! empty($table) && ! empty($table['rows']))
@foreach ($table['rows'] as $row)
- {{ implode(' | ', $row) }}
@endforeach
@if (! empty($table['footnote']))
{{ $table['footnote'] }}
@endif

@endif
@if (! empty($digestItems))
@foreach ($digestItems as $item)
- {{ $item['title'] }}{{ ! empty($item['body']) ? ': '.$item['body'] : '' }}{{ ! empty($item['url']) ? ' ('.$item['url'].')' : '' }}
@endforeach

@endif
@if (! empty($notice))
@if (! empty($noticeTitle))
{{ strtoupper($noticeTitle) }}:
@endif
{{ $notice }}

@endif
@if (! empty($actionUrl) && ! empty($actionText))
{{ $actionText }}: {{ $actionUrl }}

@endif
@foreach (($outroLines ?? []) as $line)
{{ $line }}

@endforeach
{{ $salutation ?? 'Sincerely,' }}
{{ $signatureName ?? 'Property & Supply Office' }}
Polytechnic University of the Philippines — San Juan Campus
@if (! empty($preferencesUrl))

Manage notification preferences: {{ $preferencesUrl }}
@endif
