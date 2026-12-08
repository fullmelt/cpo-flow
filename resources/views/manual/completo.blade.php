<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Manual do CPO Flow</title>
    <style>
        @page { size: A4; margin: 18mm 16mm; }
        body { font-family: "Inter", "Segoe UI", Arial, sans-serif; color: #1F2830; font-size: 11pt; line-height: 1.55; margin: 0 auto; max-width: 52rem; }
        h1 { color: #00274A; font-size: 20pt; margin: 0 0 .75rem; page-break-before: always; }
        .capa h1 { page-break-before: avoid; font-size: 30pt; margin-top: 30vh; }
        .capa p { color: #4b5563; font-size: 13pt; }
        h2 { color: #0A5A7D; font-size: 14pt; margin: 1.5rem 0 .5rem; page-break-after: avoid; }
        h3 { font-size: 12pt; margin: 1.25rem 0 .25rem; page-break-after: avoid; }
        img { max-width: 100%; height: auto; border: 1px solid #d1d5db; border-radius: 6px; margin: .5rem 0; page-break-inside: avoid; }
        table { border-collapse: collapse; width: 100%; font-size: 10pt; page-break-inside: avoid; }
        th, td { border: 1px solid #d1d5db; padding: 4px 8px; text-align: left; vertical-align: top; }
        th { background: #EEF8FD; }
        blockquote { border-left: 4px solid #0A6F99; background: #EEF8FD; margin: .75rem 0; padding: .5rem .9rem; }
        code { background: #f3f4f6; padding: 0 3px; border-radius: 3px; font-size: 10pt; }
        a { color: #0A6F99; }
        .sumario ol { line-height: 1.9; }
    </style>
</head>
<body>
    <section class="capa">
        <h1>Manual do CPO Flow</h1>
        <p>Controle de despesas da Unicpo — versão de {{ now()->format('d/m/Y') }}</p>
    </section>

    <section class="sumario">
        <h1>Sumário</h1>
        <ol>
            @foreach ($capitulos as $capitulo)
                <li>{{ $capitulo['titulo'] }}</li>
            @endforeach
        </ol>
    </section>

    @foreach ($capitulos as $capitulo)
        <section>{!! \App\Manual\Manual::html($capitulo['markdown']) !!}</section>
    @endforeach
</body>
</html>
