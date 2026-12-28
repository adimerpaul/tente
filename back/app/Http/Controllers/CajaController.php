<?php

namespace App\Http\Controllers;

use App\Exports\CierresCajaExport;
use App\Exports\Comun\ContextoReporte;
use App\Models\Caja;
use App\Models\Carrito as CarritoModel;
use App\Models\Configuracion;
use App\Support\Carrito;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Apertura y cierre de la caja de cada usuario en cada carrito, y el historial mensual de cierres.
 * Un turno pertenece al mes en que se abrió, aunque se cierre pasada la medianoche.
 */
class CajaController extends Controller
{
    /**
     * Estado para las pantallas de venta en ?carrito: la caja abierta del usuario (o null), su último cierre
     * y `turno`, los ids de las cajas abiertas que puede ver (quien supervisa, las de todos).
     */
    public function actual(Request $request)
    {
        $this->authorizeAction($request, ['Crear Ventas', 'Ver Ventas', 'Abrir Caja', 'Cerrar Caja', 'Ver Cierres de Caja']);
        $carrito = $this->carrito($request);

        return response()->json([
            'caja' => Caja::actual($request->user()->id, $carrito)?->conTotales(),
            'ultima' => Caja::where('estado', 'CERRADA')->where('carrito', $carrito)->where('user_apertura_id', $request->user()->id)
                ->latest('fecha_cierre')->latest('id')
                ->first(['id', 'numero', 'estado', 'usuario_cierre', 'fecha_apertura', 'fecha_cierre', 'monto_cierre']),
            'turno' => Caja::delTurno($request)->orderBy('id')->pluck('id'),
        ]);
    }

    public function abrir(Request $request)
    {
        $this->authorizeAction($request, 'Abrir Caja');
        $data = $request->validate([
            'monto_apertura' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'observacion' => ['nullable', 'string', 'max:500'],
            'carrito' => ['nullable', 'integer', Rule::exists('carritos', 'id')->whereNull('deleted_at')],
        ]);
        $carritoId = $this->carrito($request);
        abort_unless($carritoId, 422, 'Elija el carrito de la caja');
        $carrito = CarritoModel::findOrFail($carritoId);
        abort_unless($carrito->activo, 422, "{$carrito->nombre} está desactivado");
        $anterior = Caja::where('abierta', 1)->whereNull('carrito')->first();
        abort_if((bool) $anterior, 422, "Primero cierra la caja {$anterior?->numero}, abierta por {$anterior?->usuario_apertura} para todo el local");

        try {
            $caja = DB::transaction(function () use ($request, $data, $carrito) {
                $caja = Caja::create([
                    'carrito' => $carrito->id,
                    'carrito_nombre' => $carrito->nombre,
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
            abort(422, "Ya tienes tu caja abierta en {$carrito->nombre}");
        }

        return response()->json($caja->conTotales(), 201);
    }

    /** Cierra sólo esa caja. Es del que la abrió; quien supervisa también puede cerrar la de otro. */
    public function cerrar(Request $request, Caja $caja)
    {
        $this->authorizeAction($request, 'Cerrar Caja');
        $deTodos = $caja->carrito === null;
        abort_unless($deTodos || $caja->user_apertura_id === $request->user()->id || (Caja::supervisa($request) && Carrito::permitido($request, $caja->carrito)),
            403, "Esta caja es de {$caja->usuario_apertura}");
        $data = $request->validate([
            'monto_cierre' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'observacion' => ['nullable', 'string', 'max:500'],
        ]);

        $cerrada = DB::transaction(function () use ($request, $caja, $data) {
            $abierta = Caja::whereKey($caja->id)->where('abierta', 1)->lockForUpdate()->first();
            abort_unless((bool) $abierta, 422, 'Esta caja ya está cerrada');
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
        Carrito::autorizar($request, $caja);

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

    /** Cajas del mes elegido (?mes=YYYY-MM, por defecto el actual) y de ?carrito; el resumen sólo suma las cerradas. */
    private function datos(Request $request): array
    {
        $desde = $this->mes($request);
        $cajas = Carrito::aplicar(Caja::query(), $request)->whereBetween('fecha_apertura', [$desde, $desde->copy()->endOfMonth()])->latest('fecha_apertura')->latest('id')->get()->each->conTotales();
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

    /** El carrito pedido (403 si no es suyo) o, si el usuario tiene uno solo, ese. */
    private function carrito(Request $request): ?int
    {
        $asignados = Carrito::asignados($request);
        $id = $request->integer('carrito') ?: ($asignados && count($asignados) === 1 ? $asignados[0] : null);
        abort_unless($id === null || Carrito::permitido($request, $id), 403, 'No tiene acceso a ese carrito');

        return $id;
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
