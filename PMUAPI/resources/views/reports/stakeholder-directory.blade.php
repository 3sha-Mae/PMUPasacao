<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Stakeholder Directory</title>
    <style>
        @font-face {
            font-family: Poppins;
            src: url('{{ str_replace('\\', '/', resource_path('fonts/poppins/Poppins-Regular.ttf')) }}') format('truetype');
            font-weight: 400;
        }
        @font-face {
            font-family: Poppins;
            src: url('{{ str_replace('\\', '/', resource_path('fonts/poppins/Poppins-Bold.ttf')) }}') format('truetype');
            font-weight: 700;
        }
        @page { margin: 36pt 34pt 50pt; }
        body { margin: 0; font: 10pt Poppins, "DejaVu Sans", sans-serif; color: #152640; }
        .organization { margin: 0 0 5pt; color: #17395c; font-size: 11pt; font-weight: 700; }
        h1 { margin: 0 0 6pt; color: #17395c; font-size: 26pt; line-height: 1.15; }
        .details { margin: 0 0 13pt; color: #46576a; line-height: 1.6; overflow-wrap: break-word; }
        table { width: 100%; table-layout: fixed; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { border: 0.5pt solid #c4d0dd; padding: 7pt 9pt; text-align: left; overflow-wrap: break-word; }
        th { background-color: #17395c; color: white; font-weight: 700; }
        tbody tr:nth-child(even) { background-color: #eef3f8; }
        .number { text-align: center; }
        .empty { color: #46576a; padding: 14pt 9pt; }
    </style>
</head>
<body>
    <p class="organization">PMU Pasacao · Fish Port Operations</p>
    <h1>Stakeholder Directory</h1>
    <p class="details">
        Exported {{ $exportedAt->format('F j, Y') }} · {{ number_format($stakeholders->count()) }}
        {{ $stakeholders->count() === 1 ? 'record' : 'records' }}<br>
        Filters: {{ $typeLabel }}@if ($search !== '') · Search: {{ $search }}@endif
    </p>
    <table>
        <thead>
            <tr>
                <th class="number" style="width: 7%">#</th>
                <th style="width: 42%">Stakeholder name</th>
                <th style="width: 31%">Stakeholder type</th>
                <th style="width: 20%">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($stakeholders as $stakeholder)
                <tr>
                    <td class="number">{{ $loop->iteration }}</td>
                    <td>{{ $stakeholder->name }}</td>
                    <td>{{ $stakeholder->stakeholderType?->name ?? 'Unspecified' }}</td>
                    <td>{{ $stakeholder->status ? ucfirst($stakeholder->status) : 'Unspecified' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="empty">No stakeholders match the selected filters.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
