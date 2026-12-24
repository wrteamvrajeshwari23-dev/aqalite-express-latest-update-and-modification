<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: sans-serif; font-size: 9.5pt; color: #1f2937; }
        .head { border-bottom: 2px solid #f59e0b; padding-bottom: 6px; margin-bottom: 10px; }
        .app { font-size: 8.5pt; color: #6b7280; }
        h1 { font-size: 15pt; margin: 2px 0; }
        .range { font-size: 8.5pt; color: #6b7280; }
        table.kpis { width: 100%; border-collapse: separate; border-spacing: 4px; margin-bottom: 10px; }
        table.kpis td { background: #f9fafb; border: 1px solid #e5e7eb; padding: 6px 8px; width: 25%; vertical-align: top; }
        .kpi-label { font-size: 7.5pt; color: #6b7280; text-transform: uppercase; }
        .kpi-value { font-size: 11pt; font-weight: bold; }
        table.rows { width: 100%; border-collapse: collapse; }
        table.rows th { background: #111827; color: #fff; text-align: left; font-size: 8pt; padding: 5px 6px; }
        table.rows td { border-bottom: 1px solid #e5e7eb; padding: 4px 6px; font-size: 8.5pt; }
        table.rows tr:nth-child(even) td { background: #f9fafb; }
        .empty { color: #6b7280; padding: 12px 0; }
    </style>
</head>
<body>
    <div class="head">
        <div class="app">{{ $appName }}</div>
        <h1>{{ $title }}</h1>
        <div class="range">{{ $rangeText }} · {{ now()->format('Y-m-d H:i') }}</div>
    </div>

    @if (count($summary))
        <table class="kpis">
            @foreach (array_chunk($summary, 4) as $chunk)
                <tr>
                    @foreach ($chunk as $k)
                        <td><div class="kpi-label">{{ $k['label'] }}</div><div class="kpi-value">{{ $k['value'] }}</div></td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    @endif

    @if (count($rows))
        <table class="rows">
            <thead><tr>@foreach ($columns as $c)<th>{{ $c['label'] }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>@foreach ($row as $v)<td>{{ $v }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div class="empty">—</div>
    @endif
</body>
</html>
