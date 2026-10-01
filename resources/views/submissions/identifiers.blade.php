<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Card identifiers · Submission #{{ $submission->id }}</title>
    <style>
        * { box-sizing: border-box; }
        @page { margin: 0.4in; size: letter; }
        body {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            color: #111;
            margin: 0;
            padding: 0;
        }
        .banner {
            font-size: 9px;
            letter-spacing: 0.2px;
            color: #374151;
            margin: 0 0 8px;
        }
        table.sheet {
            width: 100%;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 0.14in 0.12in;
        }
        tr { page-break-inside: avoid; }
        td.sticker, td.spacer {
            width: 33.33%;
            height: 1.28in;
            vertical-align: middle;
        }
        td.sticker {
            border: 1.1pt dashed #222;
            padding: 5px 6px;
        }
        table.label { width: 100%; border-collapse: collapse; }
        td.qr { width: 62px; vertical-align: middle; }
        td.qr img { width: 58px; height: 58px; }
        td.copy { vertical-align: middle; padding-left: 6px; }
        .id {
            font-size: 15px;
            font-weight: bold;
            line-height: 1.1;
        }
        .name {
            font-size: 9.5px;
            font-weight: bold;
            line-height: 1.15;
            margin-top: 2px;
            max-height: 33px;
            overflow: hidden;
        }
        .client {
            font-size: 9px;
            line-height: 1.2;
            color: #374151;
            margin-top: 2px;
            max-height: 22px;
            overflow: hidden;
        }
        .empty {
            font-size: 12px;
            color: #374151;
            margin-top: 24px;
        }
    </style>
</head>
<body>
    <div class="banner">
        Submission #{{ $submission->id }}
        · {{ $customerName }}
        · {{ $cards->count() }} {{ $cards->count() === 1 ? 'card' : 'cards' }}
        · Cut on the dashed lines
    </div>

    @if ($cards->isEmpty())
        <p class="empty">No cards on this submission.</p>
    @else
        <table class="sheet">
            @foreach ($cards->chunk(3) as $row)
                <tr>
                    @foreach ($row as $card)
                        <td class="sticker">
                            <table class="label">
                                <tr>
                                    <td class="qr">
                                        <img src="{{ $qrDataUri }}" alt="{{ $submissionUrl }}" width="58" height="58">
                                    </td>
                                    <td class="copy">
                                        <div class="id">#{{ $card->id }}</div>
                                        <div class="name">{{ $card->name }}</div>
                                        <div class="client">{{ $customerName }}</div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    @endforeach
                    @for ($blank = $row->count(); $blank < 3; $blank++)
                        <td class="spacer"></td>
                    @endfor
                </tr>
            @endforeach
        </table>
    @endif
</body>
</html>
