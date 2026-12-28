<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>{{ $document->title }}</title>
  <style>
    @page {
      margin: 56px 64px 64px;
    }

    body {
      font-family: 'DejaVu Sans', sans-serif;
      font-size: 11pt;
      line-height: 1.45;
      color: #1f2937;
    }

    .header {
      width: 100%;
      margin-bottom: 20px;
      border-bottom: 1px solid #d1d5db;
    }

    .header td {
      padding: 0 0 12px;
      vertical-align: middle;
    }

    .header .logo {
      width: 64px;
    }

    .header img {
      width: 50px;
    }

    .organization,
    .updated {
      font-size: 8pt;
      color: #6b7280;
    }

    h1,
    h2,
    h3,
    h4 {
      line-height: 1.25;
      color: #172b52;
      page-break-after: avoid;
    }

    h1 {
      margin: 2px 0;
      font-size: 18pt;
    }

    h2 {
      margin: 18px 0 8px;
      font-size: 15pt;
    }

    h3 {
      margin: 16px 0 6px;
      font-size: 13pt;
    }

    h4 {
      margin: 14px 0 6px;
      font-size: 11pt;
    }

    p {
      margin: 0 0 8px;
    }

    ul,
    ol {
      margin: 0 0 8px;
      padding-left: 24px;
    }

    li p {
      margin: 0 0 3px;
    }

    blockquote {
      margin: 0 0 8px;
      padding-left: 12px;
      border-left: 3px solid #d1d5db;
      color: #4b5563;
    }

    hr {
      margin: 14px 0;
      border: 0;
      border-top: 1px solid #9ca3af;
    }

    a {
      color: #1d4ed8;
    }

    .page-break {
      page-break-after: always;
    }

    .grid {
      width: 100%;
      margin: 0 0 10px;
      border-collapse: collapse;
    }

    .grid td,
    .grid th {
      padding: 5px 7px;
      border: 1px solid #9ca3af;
      text-align: left;
      vertical-align: top;
      word-wrap: break-word;
    }

    .grid th {
      background-color: #f3f4f6;
    }

    .grid p {
      margin: 0;
    }
  </style>
</head>
<body>
  <table class="header">
    <tr>
      @if ($logo)
        <td class="logo"><img src="{{ $logo }}" alt=""></td>
      @endif
      <td>
        <div class="organization">Chorale Francophone de Faravohitra</div>
        <h1>{{ $document->title }}</h1>
        <div class="updated">Mis à jour le {{ $updatedAt->format('d/m/Y') }}</div>
      </td>
    </tr>
  </table>

  {{-- HTML construit et échappé par DocumentHtml --}}
  {!! $body !!}
</body>
</html>
