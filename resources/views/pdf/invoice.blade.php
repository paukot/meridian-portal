@php
    use Illuminate\Support\Number;

    $money = fn (int $cents): string => (string) Number::currency($cents / 100, $invoice->currency);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->invoice_number }}</title>
    {{-- DomPDF supports tables, not flexbox or grid. DejaVu Sans has the Polish and EU letters. --}}
    <style>
        @page { margin: 18mm 16mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #0f172a; }
        h1 { margin: 0 0 6mm; font-size: 18pt; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 0; text-align: left; vertical-align: top; }
        .label { color: #475569; }
        .party { width: 50%; padding-bottom: 8mm; }
        .party strong { font-size: 11pt; }
        .facts { margin-bottom: 8mm; }
        .facts td { width: 25%; }
        .lines { table-layout: fixed; }
        .lines th { padding: 2mm 1mm; border-bottom: 1px solid #0f172a; }
        .lines td { padding: 2mm 1mm; border-bottom: 1px solid #cbd5e1; word-wrap: break-word; }
        .number, .lines .number { text-align: right; }
        .totals { width: 45%; margin: 5mm 0 0 55%; }
        .totals td { padding: 1mm; }
        .totals .total td { border-top: 1px solid #0f172a; font-size: 11pt; font-weight: bold; }
    </style>
</head>
<body>
    @if ($isFirst)
        <h1>Invoice {{ $invoice->invoice_number }}</h1>

        <table>
            <tr>
                @foreach (['From' => $invoice->vendor, 'Bill to' => $invoice->company] as $label => $party)
                    <td class="party">
                        <span class="label">{{ $label }}</span><br>
                        <strong>{{ $party->name }}</strong><br>
                        {{ $party->billing_address_json['street'] }}<br>
                        {{ $party->billing_address_json['postal_code'] }} {{ $party->billing_address_json['city'] }}, {{ $party->billing_address_json['country'] }}<br>
                        Tax ID: {{ $party->tax_id }}
                    </td>
                @endforeach
            </tr>
        </table>

        <table class="facts">
            <tr>
                <td><span class="label">Issued</span><br>{{ $invoice->issued_at?->format('j M Y') }}</td>
                <td><span class="label">Due</span><br>{{ $invoice->due_at?->format('j M Y') }}</td>
                <td><span class="label">Order</span><br>{{ $invoice->order->number }}</td>
                <td><span class="label">Currency</span><br>{{ $invoice->currency }}</td>
            </tr>
        </table>
    @endif

    <table class="lines">
        <thead>
            <tr>
                <th style="width: 22%">SKU</th>
                <th style="width: 34%">Product</th>
                <th style="width: 10%" class="number">Quantity</th>
                <th style="width: 17%" class="number">Unit price</th>
                <th style="width: 17%" class="number">Net amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $item)
                <tr>
                    <td>{{ $item->sku_snapshot }}</td>
                    <td>{{ $item->name_snapshot }}</td>
                    <td class="number">{{ $item->quantity }}</td>
                    <td class="number">{{ $money($item->unit_price_cents) }}</td>
                    <td class="number">{{ $money($item->line_total_cents) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($isLast)
        <table class="totals">
            <tr><td>Subtotal</td><td class="number">{{ $money($invoice->subtotal_cents) }}</td></tr>
            <tr><td>VAT {{ $invoice->tax_rate_bps / 100 }}%</td><td class="number">{{ $money($invoice->tax_cents) }}</td></tr>
            <tr class="total"><td>Total</td><td class="number">{{ $money($invoice->total_cents) }}</td></tr>
        </table>
    @endif
</body>
</html>
