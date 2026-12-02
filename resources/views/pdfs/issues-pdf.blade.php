<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 9mm; }
        body { font: 9pt "DejaVu Sans", sans-serif; }
        h1 { margin: 0 0 2pt; font-size: 15pt; }
        .generated-at { margin: 0 0 7pt; color: #444; }
        table { width: 100%; table-layout: fixed; border-collapse: collapse; }
        thead { display: table-header-group; }
        th, td { border: 0.5pt solid #b5b5b5; padding: 3pt 4pt; text-align: left; vertical-align: top; overflow-wrap: break-word; }
        th { background: #ededed; }
        td { white-space: pre-line; }
        .row-number, .total { text-align: right; }
    </style>
</head>
<body>
<h1>{{ $title }}</h1>
<p class="generated-at">Vygenerováno {{ $generatedAt }}</p>
<table>
    <thead>
        <tr>
            <th class="row-number" style="width: 4%">Č.</th>
            <th style="width: 15%">Jméno a příjmení</th>
            <th style="width: 12%">Telefon</th>
            <th style="width: 18%">Adresa</th>
            <th style="width: 14%">Typ kotle</th>
            <th style="width: 29%">Zpráva</th>
            <th style="width: 8%">Záruka</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                <td class="row-number">{{ $loop->iteration }}</td>
                <td>{{ $row['name'] }}</td>
                <td>{{ $row['phone'] }}</td>
                <td>{{ $row['address'] }}</td>
                <td>{{ $row['boiler'] }}</td>
                <td>{{ $row['message'] }}</td>
                <td>{{ match ($row['warranty']) { true => 'Ano', false => 'Ne', null => '' } }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="7">Žádné případy.</td>
            </tr>
        @endforelse
        <tr>
            <th class="total" colspan="7">Celkem případů: {{ count($rows) }}</th>
        </tr>
    </tbody>
</table>
</body>
</html>
