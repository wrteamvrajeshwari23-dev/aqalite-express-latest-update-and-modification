@extends('layouts.mail')
@section('content')
    @php
        $t = fn ($key, $fallback) => __($key) !== $key ? __($key) : $fallback;
        $reports = $reports ?? [$report];
        $label = $frequency === 'weekly' ? $t('weekly', 'Weekly') : ($frequency === 'daily' ? $t('daily', 'Daily') : $frequency);
    @endphp
    @foreach ($reports as $index => $item)
        <h2 style="margin:{{ $index ? '28px' : '0' }} 0 4px; font-size:20px; color:#1f2937;">{{ $item['title'] }}</h2>
        <p style="margin:0 0 18px; font-size:14px; color:#6b7280;">
            {{ $item['range'] }} &bull; {{ $label }}
        </p>
        <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse; border:1px solid #e5e7eb; font-size:14px;">
            @foreach ($item['summary'] as $row)
                <tr>
                    <td style="padding:9px 12px; border-bottom:1px solid #e5e7eb; color:#4b5563;">{{ $row['label'] }}</td>
                    <td style="padding:9px 12px; border-bottom:1px solid #e5e7eb; color:#111827; font-weight:700; text-align:right;">{{ $row['value'] }}</td>
                </tr>
            @endforeach
        </table>
        <p style="margin:12px 0 0; font-size:13px; color:#6b7280;">
            {{ $t('scheduled_report_attachment_note', 'The full report is attached as a CSV file') }} ({{ $item['filename'] }}, {{ $item['rows'] }} {{ $t('rows', 'rows') }}).
        </p>
    @endforeach
@endsection
