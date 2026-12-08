@php
    $payload = $payload ?? $publication->payload;
    $periodValue = $periodValue ?? $publication->period;
    $employeeName = $employeeName ?? $publication->employee_name;
    $documentDate = $documentDate ?? $publication->published_at;
    $documentStatus = $documentStatus ?? ($publication->revision > 1 ? 'Revisi '.$publication->revision : 'Final');
    $entry = $payload['entry'] ?? [];
    $calc = $payload['calculation'] ?? [];
    $rp = fn ($value) => 'Rp '.number_format((int) $value, 0, ',', '.');
    $month = \Illuminate\Support\Carbon::createFromFormat('Y-m', $periodValue)->locale('id')->translatedFormat('F Y');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Slip Gaji {{ $periodValue }} · {{ $employeeName }}</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;background:#e8ece9;color:#15211b;font-family:Arial,sans-serif}
        .tools{position:sticky;z-index:2;top:0;padding:12px;text-align:center;background:#174c3b}
        .tools button{border:0;border-radius:9px;padding:10px 20px;font-weight:700;cursor:pointer}
        .page{width:min(104mm,calc(100vw - 24px));min-height:164mm;margin:15px auto;background:#fff;padding:8mm;box-shadow:0 5px 20px #0002}
        .head{border-bottom:3px solid #174c3b;padding-bottom:9px;margin-bottom:13px}
        .head h1{overflow-wrap:anywhere;font-size:18px;margin:0}
        .head p{font-size:11px;margin:4px 0 0}
        .meta{overflow-wrap:anywhere;font-size:10px;color:#607069;margin-bottom:12px}
        .row{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:start;gap:12px;padding:5px 0;border-bottom:1px dotted #cbd3ce;font-size:11px}
        .row span{min-width:0;overflow-wrap:anywhere}
        .row b{white-space:nowrap;text-align:right}
        .positive{color:#087b55}.negative{color:#b42318}
        .subtotal{border-top:1px dashed #78857e;margin-top:3px;font-weight:700}
        .net{border-top:2px solid #174c3b;border-bottom:0;margin-top:5px;padding-top:9px;font-size:14px;font-weight:800}
        .foot{margin-top:14px;text-align:right;font-size:9px;color:#607069}
        @media(max-width:390px){
            .tools{padding:9px}.tools button{width:100%;max-width:240px}
            .page{width:calc(100vw - 16px);min-height:0;margin:8px auto;padding:18px 14px}
            .row{gap:8px;font-size:10px}.net{font-size:12px}.head h1{font-size:16px}
        }
        @page{size:104mm 164mm;margin:0}
        @media print{
            body{background:#fff}.tools{display:none}.page{width:auto;min-height:auto;margin:0;padding:8mm;box-shadow:none}
        }
    </style>
</head>
<body>
    <div class="tools"><button onclick="window.print()">Cetak / Simpan PDF</button></div>
    <main class="page">
        <div class="head"><h1>{{ $payload['store_name'] ?? 'Justin Jaya Store' }}</h1><p>SLIP GAJI · {{ $month }}</p></div>
        <div class="meta"><b>{{ $employeeName }}</b><br>{{ $documentStatus === 'Pratinjau CEO' ? 'Dicetak' : 'Diterbitkan' }} {{ $documentDate->locale('id')->translatedFormat('d F Y, H:i') }} · {{ $documentStatus }}</div>
        <div class="row"><span>Gaji pokok</span><b>{{ $rp($entry['base_salary'] ?? 0) }}</b></div>
        <div class="row"><span>Kerajinan{{ ($calc['diligence_forfeited'] ?? false) ? ' (hangus)' : '' }}</span><b class="positive">+ {{ $rp($calc['diligence_received'] ?? 0) }}</b></div>
        <div class="row"><span>Uang lembur</span><b class="positive">+ {{ $rp($entry['overtime_pay'] ?? 0) }}</b></div>
        <div class="row"><span>Insentif / bonus</span><b class="positive">+ {{ $rp($entry['incentive_pay'] ?? 0) }}</b></div>
        <div class="row"><span>Potongan off ({{ $calc['off_excess'] ?? 0 }} × {{ $rp($calc['off_rate'] ?? 0) }})</span><b class="negative">− {{ $rp($calc['off_deduction'] ?? 0) }}</b></div>
        <div class="row subtotal"><span>Gaji yang harus dibayar</span><b>{{ $rp($calc['payable'] ?? 0) }}</b></div>
        @foreach($entry['other_deductions'] ?? [] as $deduction)
            <div class="row"><span>{{ $deduction['label'] ?: 'Potongan lain' }}</span><b class="negative">− {{ $rp($deduction['amount'] ?? 0) }}</b></div>
        @endforeach
        <div class="row"><span>Potongan kasbon</span><b class="negative">− {{ $rp($calc['debt_deduction'] ?? 0) }}</b></div>
        <div class="row net"><span>GAJI BERSIH DITERIMA</span><b class="{{ ($calc['net'] ?? 0) < 0 ? 'negative' : 'positive' }}">{{ $rp($calc['net'] ?? 0) }}</b></div>
        <div class="foot">Sisa utang setelah gajian: <b>{{ $rp($calc['debt_after'] ?? 0) }}</b></div>
        @include('my-salary.partials.salary-notes', ['salaryNotes' => $entry['notes'] ?? null])
    </main>
</body>
</html>
