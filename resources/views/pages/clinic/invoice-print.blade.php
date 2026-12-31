@php
    $da = config('clinic.currency');
    $clinic = config('clinic.name', 'Dental Clinic');
    $contact = array_filter([config('clinic.address'), config('clinic.phone')]);
    $patient = $invoice->patient;
    $dentists = $invoice->treatments->map(fn ($t) => $t->dentist?->name)->filter()->unique();
    $paid = $invoice->payments->sum('amount');
    $money = fn ($v) => number_format((float) $v, 2, ',', ' ').' '.$da;
    $number = str_pad($invoice->id, 5, '0', STR_PAD_LEFT);
@endphp
    <!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $number }} - {{ $patient->full_name }}</title>
    <style>
        :root { --ink: #17252b; --teal: #0d5c63; --mist: #e8f1f1; --line: #c5d6d7; --grey: #5d6f75; }
        * { box-sizing: border-box; margin: 0; }
        body { background: #d9dfe0; color: var(--ink); font: 10.5pt/1.5 "Segoe UI", "Helvetica Neue", Arial, sans-serif; }
        h1, .clinic, .rx { font-family: Georgia, "Times New Roman", serif; font-weight: normal; }
        .toolbar { display: flex; gap: 16px; justify-content: center; align-items: center; padding: 14px; }
        .toolbar button { background: var(--teal); color: #fff; border: 0; border-radius: 6px; padding: 9px 20px; font: inherit; cursor: pointer; }
        .sheet { position: relative; width: 210mm; min-height: 296mm; margin: 0 auto 20px; padding: 16mm 16mm 14mm; background: #fff; display: flex; flex-direction: column; }
        header { display: flex; justify-content: space-between; align-items: flex-end; gap: 20px; padding-bottom: 6mm; border-bottom: 3px solid var(--teal); }
        .clinic { font-size: 22pt; color: var(--teal); line-height: 1.2; }
        header p, .muted { color: var(--grey); }
        h1 { font-size: 20pt; text-align: right; }
        header div:last-child { text-align: right; }
        .parties { display: flex; justify-content: space-between; gap: 20px; margin: 8mm 0; }
        .parties strong { display: block; font-size: 12pt; }
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--mist); color: var(--teal); text-align: left; padding: 8px 10px; }
        td { padding: 9px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
        .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .totals { width: 80mm; margin: 6mm 0 0 auto; }
        .totals td { border: 0; padding: 4px 10px; }
        .totals .due td { background: var(--teal); color: #fff; font-size: 13pt; padding: 9px 10px; }
        h2 { font-size: 11pt; color: var(--teal); margin: 8mm 0 2mm; }
        footer { margin-top: auto; padding-top: 5mm; border-top: 1px solid var(--line); display: flex; justify-content: space-between; gap: 20px; color: var(--grey); }
        .void { position: absolute; top: 40%; left: 0; right: 0; text-align: center; font-size: 100pt; color: rgb(180 30 30 / .18); transform: rotate(-25deg); }
        .fields { display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 6mm; margin-top: 8mm; }
        .fields div { border-bottom: 1px solid var(--line); padding-bottom: 2px; }
        .fields span { display: block; color: var(--grey); font-size: 9pt; }
        .rx { font-size: 44pt; font-style: italic; color: var(--teal); margin: 6mm 0 2mm; line-height: 1; }
        .writing { flex: 1; min-height: 150mm; }
        .sign { width: 75mm; margin: 0 0 8mm auto; height: 28mm; border-bottom: 1px solid var(--ink); color: var(--grey); }
        @page { size: A4; margin: 0; }
        @media print {
            body { background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .toolbar { display: none; }
            .sheet { margin: 0; break-after: page; }
            .sheet:last-of-type { break-after: auto; }
            body.no-rx .prescription { display: none; }
            body.no-rx .invoice { break-after: auto; }
        }
        body.no-rx .prescription { display: none; }
    </style>
</head>
<body>
<div class="toolbar">
    <label><input type="checkbox" checked onchange="document.body.classList.toggle('no-rx', !this.checked)"> Include prescription page</label>
    <button type="button" onclick="window.print()">Print</button>
</div>

<section class="sheet invoice">
    @if ($invoice->status === 'void') <div class="void">VOID</div> @endif
    <header>
        <div>
            <div class="clinic">{{ $clinic }}</div>
            <p>{{ implode(', ', $contact) }}</p>
        </div>
        <div>
            <h1>Invoice {{ $number }}</h1>
            <p>{{ $invoice->issued_at?->format('d/m/Y') }}</p>
        </div>
    </header>

    <div class="parties">
        <div><span class="muted">Billed to</span><strong>{{ $patient->full_name }}</strong>{{ $patient->phone_number }}</div>
        @if ($dentists->isNotEmpty())
            <div style="text-align:right"><span class="muted">Treated by</span><strong>{{ $dentists->join(', ') }}</strong></div>
        @endif
    </div>

    <table>
        <thead><tr><th>Treatment</th><th>Date</th><th class="num">Price</th></tr></thead>
        <tbody>
        @forelse ($invoice->treatments as $treatment)
            <tr>
                <td>{{ $treatment->service?->name ?? 'Treatment' }}</td>
                <td>{{ $treatment->preformed_at ? \Illuminate\Support\Carbon::parse($treatment->preformed_at)->format('d/m/Y') : '' }}</td>
                <td class="num">{{ $money($treatment->price) }}</td>
            </tr>
        @empty
            <tr><td colspan="3" class="muted">The treatments of a voided invoice are released for new billing.</td></tr>
        @endforelse
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Total</td><td class="num">{{ $money($invoice->total) }}</td></tr>
        <tr><td>Paid</td><td class="num">{{ $money($paid) }}</td></tr>
        @if ($invoice->status !== 'void')
            <tr class="due"><td>Left to pay</td><td class="num">{{ $money($invoice->balance) }}</td></tr>
        @endif
    </table>

    @if ($invoice->payments->isNotEmpty())
        <h2>Payments received</h2>
        <table>
            @foreach ($invoice->payments as $payment)
                <tr>
                    <td>{{ $payment->paid_at ? \Illuminate\Support\Carbon::parse($payment->paid_at)->format('d/m/Y') : '' }}</td>
                    <td>{{ ucfirst($payment->method) }}</td>
                    <td class="num">{{ $money($payment->amount) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <footer><span>Thank you for your visit.</span><span>Invoice {{ $number }}</span></footer>
</section>

<section class="sheet prescription">
    <header>
        <div>
            <div class="clinic">{{ $clinic }}</div>
            <p>{{ implode(', ', $contact) }}</p>
        </div>
        <div>
            <h1>Prescription</h1>
            <p>{{ $dentists->join(', ') }}</p>
        </div>
    </header>

    <div class="fields">
        <div><span>Patient</span>{{ $patient->full_name }}</div>
        <div><span>Age</span>{{ $patient->birth_date?->age ?? '' }}&nbsp;</div>
        <div><span>Date</span>&nbsp;</div>
    </div>

    <div class="rx">&#8478;</div>
    <div class="writing"></div>
    <div class="sign">Signature and stamp</div>

    <footer><span>{{ $clinic }}</span><span>{{ config('clinic.phone') }}</span></footer>
</section>
</body>
</html>
