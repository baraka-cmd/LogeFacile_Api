<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Rapport LogeFacile</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0f172a; font-size: 11px; }
        h1 { color: #0f766e; font-size: 20px; }
        .meta { color: #475569; margin-bottom: 18px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 7px; text-align: left; }
        th { background: #e2e8f0; }
    </style>
</head>
<body>
    <h1>LogeFacile — Rapport {{ $domainLabel }}</h1>
    <p class="meta">Période : {{ $period['from'] }} — {{ $period['to_exclusive'] }} (borne de fin exclue)<br>
        Fuseau : {{ $period['timezone'] }} · Généré le {{ $generatedAt }}</p>
    <table>
        <thead><tr><th>Type</th><th>Indicateur</th><th>Valeur</th></tr></thead>
        <tbody>
        @foreach ($rows as $row)
            <tr><td>{{ $row[0] }}</td><td>{{ $row[1] }}</td><td>{{ $row[2] }}</td></tr>
        @endforeach
        </tbody>
    </table>
</body>
</html>
