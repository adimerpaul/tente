<?php

namespace App\Http\Controllers;

use App\Exports\CierresCajaExport;
use App\Exports\Comun\ContextoReporte;
use App\Models\Caja;
use App\Models\Configuracion;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Apertura y cierre de la única caja del local, y el historial mensual de cierres.
 * Un turno pertenece al mes en que se abrió, aunque se cierre pasada la medianoche.
 */
class CajaController extends Controller
{
    /** Estado para las pantallas de venta: la caja abierta (o null) y el último cierre. */
    public function actual(Request $request)
    {
        $this->authorizeAction($request, ['Crear Ventas', 'Ver Ventas', 'Abrir Caja', 'Cerrar Caja', 'Ver Cierres de Caja']);

        return response()->json([
            'caja' => Caja::actual()?->conTotales(),
            'ultima' => Caja::where('estado', 'CERRADA')->latest('fecha_cierre')->latest('id')
                ->first(['id', 'numero', 'estado', 'usuario_cierre', 'fecha_apertura', 'fecha_cierre', 'monto_cierre']),
        ]);
    }

    public function abrir(Request $request)
    {
        $this->authorizeAction($request, 'Abrir Caja');
        $data = $request->validate([
            'monto_apertura' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'observacion' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $caja = DB::transaction(function () use ($request, $data) {
                $caja = Caja::create([
                    'estado' => 'ABIERTA',
                    'abierta' => 1,
                    'user_apertura_id' => $request->user()->id,
                    'usuario_apertura' => $request->user()->name,
                    'fecha_apertura' => now(),
                    'monto_apertura' => round((float) $data['monto_apertura'], 2),
                    'observacion_apertura' => $data['observacion'] ?? null,
                ]);
                $caja->update(['numero' => 'C-'.str_pad((string) $caja->id, 6, '0', STR_PAD_LEFT)]);

                return $caja;
            });
        } catch (UniqueConstraintViolationException) {
            abort(422, 'Ya hay una caja abierta por '.(Caja::actual()?->usuario_apertura ?? 'otro usuario'));
        }

        return response()->json($caja->conTotales(), 201);
    }

    public function cerrar(Request $request, Caja $caja)
    {
        $this->authorizeAction($request, 'Cerrar Caja');
        $data = $request->validate([
            'monto_cierre' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'observacion' => ['nullable', 'string', 'max:500'],
        ]);

        $cerrada = DB::transaction(function () use ($request, $caja, $data) {
            $abierta = Caja::actual(lock: true);
            abort_unless($abierta && $abierta->id === $caja->id, 422, 'Esta caja ya está cerrada');
            $totales = $abierta->calcularTotales();
            $monto = round((float) $data['monto_cierre'], 2);
            $abierta->update([
                ...$totales,
                'estado' => 'CERRADA',
                'abierta' => null,
                'user_cierre_id' => $request->user()->id,
                'usuario_cierre' => $request->user()->name,
                'fecha_cierre' => now(),
                'monto_cierre' => $monto,
                'diferencia' => round($monto - $totales['monto_esperado'], 2),
                'observacion_cierre' => $data['observacion'] ?? null,
            ]);

            return $abierta;
        });

        return response()->json($this->detalle($cerrada));
    }

    public function index(Request $request)
    {
        $this->authorizeAction($request, 'Ver Cierres de Caja');

        return response()->json($this->datos($request));
    }

    public function show(Request $request, Caja $caja)
    {
        $this->authorizeAction($request, 'Ver Cierres de Caja');

        return response()->json($this->detalle($caja));
    }

    public function exportExcel(Request $request)
    {
        $this->authorizeAction($request, 'Ver Cierres de Caja');
        $datos = $this->datos($request);

        return Excel::download(new CierresCajaExport($this->contexto($request), $datos), "cierres_caja_{$datos['mes']}.xlsx");
    }

    public function exportPdf(Request $request)
    {
        $this->authorizeAction($request, 'Ver Cierres de Caja');
        $datos = $this->datos($request);

        return Pdf::loadView('cajas.reporte', ['datos' => $datos, 'contexto' => $this->contexto($request), 'logoData' => Configuracion::first()?->logoPng()])
            ->setPaper('letter', 'landscape')->download("cierres_caja_{$datos['mes']}.pdf");
    }

    /** Cajas del mes elegido (?mes=YYYY-MM, por defecto el actual); el resumen sólo suma las cerradas. */
    private function datos(Request $request): array
    {
        $desde = $this->mes($request);
        $cajas = Caja::whereBetween('fecha_apertura', [$desde, $desde->copy()->endOfMonth()])->latest('fecha_apertura')->latest('id')->get()->each->conTotales();
        $cerradas = $cajas->where('estado', 'CERRADA');
        $suma = fn (string $columna) => round((float) $cerradas->sum(fn ($c) => (float) $c->{$columna}), 2);

        return [
            'mes' => $desde->format('Y-m'),
            'cajas' => $cajas,
            'resumen' => [
                'cierres' => $cerradas->count(),
                'ventas_cantidad' => (int) $cerradas->sum('ventas_cantidad'),
                'ventas_total' => $suma('ventas_total'),
                'ventas_efectivo' => $suma('ventas_efectivo'),
                'ventas_qr' => $suma('ventas_qr'),
                'ingresos' => $suma('ingresos'),
                'egresos' => $suma('egresos'),
                'neto' => round($suma('ventas_total') + $suma('ingresos') - $suma('egresos'), 2),
                'monto_esperado' => $suma('monto_esperado'),
                'monto_cierre' => $suma('monto_cierre'),
                'faltantes' => round((float) $cerradas->sum(fn ($c) => min((float) $c->diferencia, 0)), 2),
                'sobrantes' => round((float) $cerradas->sum(fn ($c) => max((float) $c->diferencia, 0)), 2),
                'promedio' => $cerradas->count() ? round($suma('ventas_total') / $cerradas->count(), 2) : 0,
            ],
        ];
    }

    private function detalle(Caja $caja): array
    {
        return [
            ...$caja->conTotales()->toArray(),
            'por_producto' => DB::table('venta_detalles as d')->join('ventas as v', 'v.id', '=', 'd.venta_id')
                ->whereNull('v.deleted_at')->whereNull('d.deleted_at')->where('v.estado', 'COMPLETADA')->where('v.caja_id', $caja->id)
                ->selectRaw('d.nombre, SUM(d.cantidad) as cantidad, SUM(d.total) as total')
                ->groupBy('d.nombre')->orderByDesc('cantidad')->get(),
            'movimientos' => $caja->movimientos()->where('estado', 'REGISTRADO')->orderBy('fecha')
                ->get(['id', 'numero', 'fecha', 'usuario_nombre', 'tipo', 'concepto', 'tipo_pago', 'monto', 'monto_efectivo']),
        ];
    }

    private function mes(Request $request): Carbon
    {
        $request->validate(['mes' => ['nullable', 'date_format:Y-m']]);

        return $request->filled('mes') ? Carbon::parse($request->input('mes').'-01')->startOfMonth() : now()->startOfMonth();
    }

    private function contexto(Request $request): ContextoReporte
    {
        $desde = $this->mes($request);
        $empresa = Configuracion::first();

        return new ContextoReporte(
            empresa: $empresa?->nombre_empresa ?: 'Tenté',
            nit: $empresa?->nit,
            usuario: $request->user()->name,
            generado: now(),
            desde: $desde,
            hasta: $desde->copy()->endOfMonth(),
        );
    }

    /** Con varios permisos basta tener cualquiera de ellos. */
    private function authorizeAction(Request $request, string|array $permission): void
    {
        abort_unless($request->user()?->hasAnyPermission((array) $permission), 403, 'No tiene permiso para realizar esta acción');
    }
}
