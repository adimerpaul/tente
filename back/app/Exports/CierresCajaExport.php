<?php

namespace App\Exports;

use App\Exports\Comun\ContextoReporte;
use App\Exports\Comun\HojaTabla;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/** Cierres de caja del mes: una hoja con cada turno y otra con el resumen. Sólo suma las cajas cerradas. */
class CierresCajaExport implements WithMultipleSheets
{
    public function __construct(private readonly ContextoReporte $contexto, private readonly array $datos) {}

    public function sheets(): array
    {
        $moneda = fn (string $titulo, int $ancho = 13) => ['titulo' => $titulo, 'ancho' => $ancho, 'formato' => 'moneda', 'total' => true];
        $texto = fn (string $titulo, int $ancho = 22) => ['titulo' => $titulo, 'ancho' => $ancho, 'formato' => 'texto'];
        $fecha = fn (string $titulo) => ['titulo' => $titulo, 'ancho' => 17, 'formato' => 'fechahora'];
        $r = $this->datos['resumen'];

        return [
            new HojaTabla($this->contexto, 'Cierres', 'CIERRES DE CAJA', [
                $texto('Nº caja', 12), $texto('Carrito', 16), $fecha('Apertura'), $texto('Abrió'), $fecha('Cierre'), $texto('Cerró'),
                $moneda('Monto inicial'), ['titulo' => 'Pedidos', 'ancho' => 10, 'formato' => 'entero', 'total' => true],
                $moneda('Vendido'), $moneda('Efectivo'), $moneda('QR'), $moneda('Ingresos ef.'), $moneda('Gastos ef.'),
                $moneda('Esperado'), $moneda('Entregado'), $moneda('Diferencia'), $texto('Estado', 12), $texto('Observación', 32),
            ], $this->datos['cajas']->map(fn ($c) => [
                $c->numero, $c->carrito_nombre ?? 'Todo el local', ExcelDate::PHPToExcel($c->fecha_apertura), $c->usuario_apertura,
                $c->fecha_cierre ? ExcelDate::PHPToExcel($c->fecha_cierre) : null, $c->usuario_cierre,
                (float) $c->monto_apertura, $c->ventas_cantidad, (float) $c->ventas_total, (float) $c->ventas_efectivo, (float) $c->ventas_qr,
                (float) $c->ingresos_efectivo, (float) $c->egresos_efectivo, (float) $c->monto_esperado,
                $c->monto_cierre === null ? null : (float) $c->monto_cierre, $c->diferencia === null ? null : (float) $c->diferencia,
                $c->estado, implode(' / ', array_filter([$c->observacion_apertura, $c->observacion_cierre])),
            ])->values()->all(), 16, 'CERRADA'),

            // Sin columna de totales: cada fila ya es un total.
            new HojaTabla($this->contexto, 'Resumen', 'RESUMEN DE CIERRES ('.$r['cierres'].' TURNOS)', [
                $texto('Concepto', 40), ['titulo' => 'Monto', 'ancho' => 18, 'formato' => 'moneda'],
            ], [
                ['(+) Total vendido', $r['ventas_total']],
                ['     Efectivo', $r['ventas_efectivo']],
                ['     QR', $r['ventas_qr']],
                ['(+) Otros ingresos', $r['ingresos']],
                ['(-) Gastos / egresos', $r['egresos']],
                ['(=) Neto', $r['neto']],
                ['Promedio vendido por turno', $r['promedio']],
                ['Efectivo esperado', $r['monto_esperado']],
                ['Efectivo entregado', $r['monto_cierre']],
                ['Faltantes', $r['faltantes']],
                ['Sobrantes', $r['sobrantes']],
            ]),
        ];
    }
}
