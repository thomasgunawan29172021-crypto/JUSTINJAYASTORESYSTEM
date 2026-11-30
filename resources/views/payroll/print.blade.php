<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $type === 'summary' ? 'Rangkuman' : 'Nota' }} Payroll {{ $period->period }}</title>
<style>
*{box-sizing:border-box}body{font-family:Arial,sans-serif;color:#17211d;margin:0;background:#e9ece7}.tools{position:sticky;top:0;background:#163f32;color:white;padding:10px;text-align:center}.tools button{padding:9px 18px;border:0;border-radius:8px;font-weight:700;cursor:pointer}.page{width:210mm;min-height:297mm;margin:14px auto;background:#fff;padding:12mm;box-shadow:0 4px 18px #0002}.head{border-bottom:3px solid #174f3e;padding-bottom:10px;margin-bottom:12px;display:flex;justify-content:space-between}.head h1{font-size:20px;margin:0}.head p{margin:3px 0;font-size:12px}.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin:12px 0}.kpi{border:1px solid #b9c5bd;border-radius:8px;padding:9px}.kpi small{font-size:10px;color:#59655d}.kpi b{display:block;margin-top:3px;font-size:13px}table{width:100%;border-collapse:collapse;font-size:10px}th,td{border:1px solid #9ca8a0;padding:5px;text-align:right}th{background:#e8f0ec}th:first-child,td:first-child{text-align:left}.total{font-weight:800;background:#edf4f0}.slip{border:2px solid #617168;border-radius:9px;margin:0 0 10px;padding:10px;break-inside:avoid}.slip h2{font-size:14px;margin:0 0 7px}.row{display:flex;justify-content:space-between;font-size:11px;padding:3px 0;border-bottom:1px dotted #ccd3cf}.row.net{border-top:2px solid #174f3e;border-bottom:0;margin-top:5px;padding-top:7px;font-size:14px;font-weight:800}.sign{margin-top:35px;display:flex;justify-content:flex-end;text-align:center;font-size:11px}.sign div{width:180px}.line{margin-top:45px;border-top:1px solid #333;padding-top:4px}@page{size:A4 portrait;margin:0}@media print{body{background:white}.tools{display:none}.page{margin:0;box-shadow:none;width:auto;min-height:auto;padding:12mm}}
@if($type === 'slips' && $period->paper_size === 'nota')
@page{size:104mm 164mm;margin:0}.page{width:104mm;min-height:164mm;padding:7mm}.slip{break-after:page}.sign{display:none}
@endif
</style>
</head>
<body>
<div class="tools"><button onclick="window.print()">Cetak / Simpan PDF</button></div>
@php
$rp = fn($v) => 'Rp '.number_format((int)$v,0,',','.');
$label = \Illuminate\Support\Carbon::createFromFormat('Y-m',$period->period)->locale('id')->translatedFormat('F Y');
$totalPayable=$rows->sum(fn($r)=>$r['calculation']['payable']);$totalNet=$rows->sum(fn($r)=>$r['calculation']['net']);$totalDebt=$rows->sum(fn($r)=>$r['calculation']['debt_after']);
@endphp
<div class="page">
<div class="head"><div><h1>{{ $period->store_name }}</h1><p>{{ $type === 'summary' ? 'RANGKUMAN GAJI BULANAN' : 'DAFTAR NOTA GAJI KARYAWAN' }}</p></div><div style="text-align:right"><b>{{ $label }}</b><p>Dicetak {{ now()->format('d/m/Y H:i') }}</p></div></div>
@if($type === 'summary')
<div class="grid"><div class="kpi"><small>Karyawan</small><b>{{ $rows->count() }} orang</b></div><div class="kpi"><small>Harus dibayar</small><b>{{ $rp($totalPayable) }}</b></div><div class="kpi"><small>Gaji bersih</small><b>{{ $rp($totalNet) }}</b></div><div class="kpi"><small>Sisa utang</small><b>{{ $rp($totalDebt) }}</b></div></div>
<table><thead><tr><th>Nama</th><th>Pokok</th><th>Kerajinan</th><th>Lembur</th><th>Insentif</th><th>Pot. Off</th><th>Pot. Lain</th><th>Kasbon</th><th>Bersih</th></tr></thead><tbody>@foreach($rows as $row)@php($e=$row['entry'])@php($c=$row['calculation'])<tr><td>{{ $e->payroll_name }}</td><td>{{ number_format($e->base_salary,0,',','.') }}</td><td>{{ number_format($c['diligence_received'],0,',','.') }}</td><td>{{ number_format($e->overtime_pay,0,',','.') }}</td><td>{{ number_format($e->incentive_pay,0,',','.') }}</td><td>{{ number_format($c['off_deduction'],0,',','.') }}</td><td>{{ number_format($c['other_deductions'],0,',','.') }}</td><td>{{ number_format($c['debt_deduction'],0,',','.') }}</td><td><b>{{ number_format($c['net'],0,',','.') }}</b></td></tr>@endforeach<tr class="total"><td colspan="8">TOTAL GAJI BERSIH</td><td>{{ number_format($totalNet,0,',','.') }}</td></tr></tbody></table>
@else
@foreach($rows as $number=>$row)@php($e=$row['entry'])@php($c=$row['calculation'])<div class="slip"><h2>{{ $number+1 }}. {{ $e->payroll_name }}</h2><div class="row"><span>Gaji pokok</span><b>{{ $rp($e->base_salary) }}</b></div><div class="row"><span>Kerajinan{{ $c['diligence_forfeited']?' (hangus)':'' }}</span><b>+ {{ $rp($c['diligence_received']) }}</b></div>@if($e->overtime_pay)<div class="row"><span>Lembur</span><b>+ {{ $rp($e->overtime_pay) }}</b></div>@endif @if($e->incentive_pay)<div class="row"><span>Insentif</span><b>+ {{ $rp($e->incentive_pay) }}</b></div>@endif<div class="row"><span>Potongan off ({{ $c['off_excess'] }} × {{ $rp($c['off_rate']) }})</span><b>− {{ $rp($c['off_deduction']) }}</b></div><div class="row"><span>Gaji yang harus dibayar</span><b>{{ $rp($c['payable']) }}</b></div>@foreach($e->other_deductions??[] as $d)<div class="row"><span>{{ $d['label'] }}</span><b>− {{ $rp($d['amount']) }}</b></div>@endforeach<div class="row"><span>Potongan kasbon</span><b>− {{ $rp($c['debt_deduction']) }}</b></div><div class="row net"><span>GAJI BERSIH DITERIMA</span><b>{{ $rp($c['net']) }}</b></div>@if($c['total_debt']>0)<div class="row"><span>Sisa utang setelah gajian</span><b>{{ $rp($c['debt_after']) }}</b></div>@endif</div>@endforeach
@endif
<div class="sign"><div>Palembang, __________<br>Pemilik<div class="line">( ________________ )</div></div></div>
</div></body></html>
