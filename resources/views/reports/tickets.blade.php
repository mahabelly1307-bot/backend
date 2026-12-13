<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Rapport des tickets SupportDesk</title>
    <style>
        @page { margin: 28px; }
        body { color: #142238; font-family: DejaVu Sans, sans-serif; font-size: 9px; }
        h1 { font-size: 20px; margin: 0 0 13px; color: #153d83; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        th, td { padding: 6px 5px; border-bottom: 1px solid #d9e2ef; text-align: left; word-wrap: break-word; }
        th { background: #eff4fc; }
        tr { page-break-inside: avoid; }
        th:first-child { width: 17%; }
        th:nth-child(2) { width: 24%; }
    </style>
</head>
<body>
<h1>Rapport des tickets SupportDesk</h1>
<table>
    <thead><tr>@foreach ($headers as $header)<th>{{ $header }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($rows as $row)
        <tr>@foreach ($row as $value)<td>{{ $value }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($headers) }}">Aucun ticket pour cette période.</td></tr>
    @endforelse
    </tbody>
</table>
</body>
</html>
