<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoiceNumber }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 12px; color: #1a1a1a; margin: 0; padding: 32px; }
        h1 { font-size: 22px; margin: 0 0 4px; letter-spacing: 0.5px; }
        .muted { color: #6b7280; }
        .row { width: 100%; }
        .row td { vertical-align: top; }
        .header td { padding-bottom: 24px; }
        .meta { text-align: right; }
        .meta div { margin-bottom: 2px; }
        .parties td { width: 50%; padding: 12px 0 24px; }
        .label { font-size: 10px; text-transform: uppercase; letter-spacing: 1px; color: #6b7280; margin-bottom: 4px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.items th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: 1px; color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 6px 4px; }
        table.items td { padding: 8px 4px; border-bottom: 1px solid #f3f4f6; }
        table.items .num { text-align: right; white-space: nowrap; }
        table.totals { width: 45%; margin-left: 55%; margin-top: 12px; border-collapse: collapse; }
        table.totals td { padding: 4px; }
        table.totals .num { text-align: right; }
        table.totals .grand td { border-top: 2px solid #1a1a1a; font-weight: bold; font-size: 14px; padding-top: 8px; }
        .notes { margin-top: 32px; padding-top: 12px; border-top: 1px solid #e5e7eb; white-space: pre-wrap; }
        .footer { margin-top: 40px; font-size: 10px; color: #9ca3af; text-align: center; }
    </style>
</head>
<body>
    @php
        $money = fn (float $amount): string => $currency->symbol().number_format($amount, 2).' '.$currency->value;
    @endphp

    <table class="row header">
        <tr>
            <td>
                @if ($logo = $shop->invoiceLogoDataUri())
                    <img src="{{ $logo }}" style="max-width:120px; max-height:60px" alt="">
                @endif
                <h1>{{ $shopName }}</h1>
                @if ($shop->location_name || $shop->country)
                    <div class="muted">{{ collect([$shop->location_name, $shop->country])->filter()->join(', ') }}</div>
                @endif
                @if ($shop->contact_email)
                    <div class="muted">{{ $shop->contact_email }}</div>
                @endif
                @if ($shop->contact_phone)
                    <div class="muted">{{ $shop->contact_phone }}</div>
                @endif
            </td>
            <td class="meta">
                <div style="font-size: 18px; font-weight: bold;">INVOICE</div>
                <div><span class="muted">No.</span> {{ $invoiceNumber }}</div>
                <div><span class="muted">Issued</span> {{ $issuedAt->format('M j, Y') }}</div>
                @if ($dueAt)
                    <div><span class="muted">Due</span> {{ $dueAt->format('M j, Y') }}</div>
                @endif
                <div><span class="muted">Submission</span> #{{ $submission->team_number }}</div>
            </td>
        </tr>
    </table>

    <table class="row parties">
        <tr>
            <td>
                <div class="label">Bill to</div>
                <div style="font-weight: bold;">{{ $customer->name }}</div>
                @if ($customer->email)<div class="muted">{{ $customer->email }}</div>@endif
                @if ($customer->phone)<div class="muted">{{ $customer->phone }}</div>@endif
                @if ($customer->address_line)
                    <div class="muted">{{ $customer->address_line }}</div>
                    <div class="muted">{{ collect([$customer->address_city, $customer->address_region, $customer->address_postal_code])->filter()->join(', ') }}</div>
                    @if ($customer->address_country)<div class="muted">{{ $customer->address_country }}</div>@endif
                @endif
            </td>
            <td></td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Description</th>
                <th class="num">Qty</th>
                <th class="num">Unit price</th>
                <th class="num">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $item)
                <tr>
                    <td>{{ $item['description'] }}</td>
                    <td class="num">{{ rtrim(rtrim(number_format($item['quantity'], 2), '0'), '.') }}</td>
                    <td class="num">{{ $money($item['unit_price']) }}</td>
                    <td class="num">{{ $money($item['total']) }}</td>
                </tr>
            @endforeach
            @foreach ($extras as $name => $amount)
                <tr>
                    <td>{{ $name }}</td>
                    <td class="num">1</td>
                    <td class="num">{{ $money($amount) }}</td>
                    <td class="num">{{ $money($amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td class="muted">Subtotal</td>
            <td class="num">{{ $money($subtotal) }}</td>
        </tr>
        @if ($taxRate > 0)
            <tr>
                <td class="muted">Tax ({{ rtrim(rtrim(number_format($taxRate, 2), '0'), '.') }}%)</td>
                <td class="num">{{ $money($tax) }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td>Total</td>
            <td class="num">{{ $money($total) }}</td>
        </tr>
    </table>

    @if ($notes)
        <div class="notes">{{ $notes }}</div>
    @endif

    <div class="footer">Thank you for trusting {{ $shopName }} with your cards.</div>
</body>
</html>
