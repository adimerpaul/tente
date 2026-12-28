<!doctype html><html lang="es"><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#2b2b2b}h2{margin:0;color:#9f2321}h3{margin:14px 0 4px;color:#e9682f;font-size:12px}
.head{width:100%;border-bottom:3px solid #e9682f;padding-bottom:6px}.head td{border:0;vertical-align:middle}.logo{height:52px}.meta{color:#666;font-size:9px}
table{width:100%;border-collapse:collapse}th{background:#9f2321;color:#fff;padding:5px 4px;text-align:left}td{padding:4px;border-bottom:1px solid #e5e5e5}tr{page-break-inside:avoid}.right{text-align:right}
.kpis td{border:1px solid #f3c9a8;background:#fdf3ea;padding:6px;text-align:center;width:25%}.kpis b{display:block;font-size:14px;color:#9f2321}
.tot td{background:#fdebdc;font-weight:bold;border-top:2px solid #e9682f}.neg{color:#c62828}.pos{color:#2e7d32}.firma{margin-top:50px}.firma td{border:0;text-align:center;width:50%}
</style></head><body>
@php($r = $datos['resumen'])
@php($m = fn ($v) => number_format((float) $v, 2))
<table class="head"><tr>
@if($logoData)<td style="width:120px"><img class="logo" src="{{ $logoData }}"></td>@endif
<td><h2>{{ $contexto->empresa }} — CIERRES DE CAJA</h2><div class="meta">{{ ucfirst($contexto->periodo()) }} · {{ $contexto->generadoPor() }}</div></td></tr></table>

<h3>Resumen del mes</h3>
<table class="kpis"><tr>
<td>Turnos cerrados<b>{{ $r['cierres'] }}</b></td>
<td>Total vendido ({{ $r['ventas_cantidad'] }} pedidos)<b>Bs {{ $m($r['ventas_total']) }}</b></td>
<td>Efectivo / QR<b>{{ $m($r['ventas_efectivo']) }} / {{ $m($r['ventas_qr']) }}</b></td>
<td>Neto (ventas + ingresos − gastos)<b>Bs {{ $m($r['neto']) }}</b></td>
</tr><tr>
<td>Efectivo esperado<b>Bs {{ $m($r['monto_esperado']) }}</b></td>
<td>Efectivo entregado<b>Bs {{ $m($r['monto_cierre']) }}</b></td>
<td>Faltantes<b>Bs {{ $m($r['faltantes']) }}</b></td>
<td>Sobrantes<b>Bs {{ $m($r['sobrantes']) }}</b></td>
</tr></table>

<h3>Detalle por turno</h3>
<table><thead><tr><th>Caja</th><th>Apertura</th><th>Cierre</th><th class="right">Inicial</th><th class="right">Pedidos</th><th class="right">Vendido</th><th class="right">Efectivo</th><th class="right">QR</th><th class="right">Ingr. ef.</th><th class="right">Gastos ef.</th><th class="right">Esperado</th><th class="right">Entregado</th><th class="right">Diferencia</th></tr></thead><tbody>
@forelse($datos['cajas'] as $c)<tr><td><b>{{ $c->numero }}</b><br><small>{{ $c->carrito_nombre ?? 'Todo el local' }}</small></td><td>{{ $c->fecha_apertura->format('d/m/Y H:i') }}<br><small>{{ $c->usuario_apertura }}</small></td><td>@if($c->fecha_cierre){{ $c->fecha_cierre->format('d/m/Y H:i') }}<br><small>{{ $c->usuario_cierre }}</small>@else<b class="pos">ABIERTA</b>@endif</td>
<td class="right">{{ $m($c->monto_apertura) }}</td><td class="right">{{ $c->ventas_cantidad }}</td><td class="right">{{ $m($c->ventas_total) }}</td><td class="right">{{ $m($c->ventas_efectivo) }}</td><td class="right">{{ $m($c->ventas_qr) }}</td><td class="right">{{ $m($c->ingresos_efectivo) }}</td><td class="right">{{ $m($c->egresos_efectivo) }}</td><td class="right">{{ $m($c->monto_esperado) }}</td>
<td class="right">{{ $c->monto_cierre === null ? '—' : $m($c->monto_cierre) }}</td><td class="right {{ $c->diferencia < 0 ? 'neg' : ($c->diferencia > 0 ? 'pos' : '') }}">{{ $c->diferencia === null ? '—' : $m($c->diferencia) }}</td></tr>
@empty<tr><td colspan="13">Sin cajas en el mes</td></tr>@endforelse
@if($r['cierres'])<tr class="tot"><td colspan="4">TOTAL CERRADAS</td><td class="right">{{ $r['ventas_cantidad'] }}</td><td class="right">{{ $m($r['ventas_total']) }}</td><td class="right">{{ $m($r['ventas_efectivo']) }}</td><td class="right">{{ $m($r['ventas_qr']) }}</td><td colspan="2"></td><td class="right">{{ $m($r['monto_esperado']) }}</td><td class="right">{{ $m($r['monto_cierre']) }}</td><td class="right">{{ $m($r['faltantes'] + $r['sobrantes']) }}</td></tr>@endif
</tbody></table>
<table class="firma"><tr><td>______________________________<br>Responsable de caja</td><td>______________________________<br>Administración</td></tr></table>
</body></html>
