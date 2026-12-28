<?php

namespace App\Http\Controllers;

use App\Models\Caja;
use App\Models\Carrito as CarritoModel;
use App\Models\Cliente;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\Venta;
use App\Support\Carrito;
use App\Support\CocinaSocket;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class VentaController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAction($request, 'Ver Ventas');
        $query = $this->filteredQuery($request)
            // Resumen corto de productos para la columna del listado: sólo lo que se pinta.
            ->with(['detalles' => fn ($q) => $q->select('id', 'venta_id', 'nombre', 'cantidad', 'observacion')])
            ->latest('fecha');

        $perPage = (int) $request->input('per_page', 50);

        return response()->json($query->paginate($perPage === 0 ? 500 : min(max($perPage, 1), 500)));
    }

    public function summary(Request $request)
    {
        $this->authorizeAction($request, 'Ver Ventas');
        $query = $this->filteredQuery($request)->where('estado', 'COMPLETADA');
        // Ingresos y egresos del mismo rango y usuario: cierre = ventas + ingresos - egresos.
        $mov = MovimientoController::totales(fn () => MovimientoController::filtered(Movimiento::query(), $request));
        $efectivo = (float) (clone $query)->sum('monto_efectivo');
        $total = (float) (clone $query)->sum('total');
        // Al mirar un turno, el efectivo en caja incluye el monto con que se abrió cada caja que se está viendo.
        // El de una caja anterior de todo el local no es de un carrito: viendo uno solo no se suma.
        $apertura = $request->boolean('turno') || $request->integer('caja_id')
            ? (float) Carrito::aplicar(Caja::query(), $request)
                ->when($request->boolean('turno'), fn ($q) => $q->delTurno($request))
                ->when($request->integer('caja_id'), fn ($q, $id) => $q->whereKey($id))
                ->when($request->integer('user_id'), fn ($q, $id) => $q->where('user_apertura_id', $id))
                ->sum('monto_apertura')
            : 0.0;

        return response()->json([
            'efectivo' => $efectivo,
            'qr' => (float) (clone $query)->sum('monto_qr'),
            'total' => $total,
            'descuento' => (float) (clone $query)->sum('descuento'),
            'cantidad' => (clone $query)->count(),
            ...$mov,
            'neto' => round($total + $mov['ingresos'] - $mov['egresos'], 2),
            'caja_efectivo' => round($apertura + $efectivo + $mov['ingresos_efectivo'] - $mov['egresos_efectivo'], 2),
            'usuarios' => Carrito::usuarios($request),
        ]);
    }

    public function show(Request $request, Venta $venta)
    {
        $this->authorizeAction($request, ['Ver Ventas', 'Crear Ventas', 'Ver Cocina']);
        Carrito::autorizar($request, $venta);

        return response()->json($venta->load('detalles'));
    }

    public function store(Request $request)
    {
        $this->authorizeAction($request, 'Crear Ventas');
        $data = $request->validate([
            'cliente_id' => ['nullable', 'integer', Rule::exists('clientes', 'id')->whereNull('deleted_at')],
            'cliente_nombre' => ['nullable', 'string', 'max:255'],
            'tipo_consumo' => ['nullable', 'in:MESA,LLEVAR'], // Para llevar (por defecto) o para comer en el local.
            'descuento' => ['nullable', 'numeric', 'min:0'],
            'tipo_pago' => ['required', 'in:EFECTIVO,QR,COMBINADO'],
            'monto_efectivo' => ['nullable', 'numeric', 'min:0'],
            'monto_qr' => ['nullable', 'numeric', 'min:0'],
            'observacion' => ['nullable', 'string', 'max:1000'],
            'carrito' => ['nullable', 'integer'], // Carrito que se ve en la pantalla: debe ser el de los platos.
            'detalles' => ['required', 'array', 'min:1'],
            'detalles.*.producto_id' => ['required', 'integer', 'exists:productos,id'],
            'detalles.*.cantidad' => ['required', 'integer', 'min:1', 'max:999'],
            'detalles.*.observacion' => ['nullable', 'string', 'max:255'],
        ]);

        $venta = DB::transaction(function () use ($request, $data) {
            $items = [];
            $subtotal = 0;
            $carritoId = null;
            foreach ($data['detalles'] as $detail) {
                $product = Producto::findOrFail($detail['producto_id']);
                // La venta es del carrito de sus platos: no se mezclan negocios en un mismo pedido.
                abort_if($carritoId !== null && $product->carrito !== $carritoId, 422, 'No se pueden vender platos de carritos distintos en un mismo pedido');
                $carritoId = $product->carrito;
                abort_unless($product->disponible, 422, "{$product->nombre} no está disponible");
                $quantity = (int) $detail['cantidad'];
                // El precio siempre es el del menú: no se envía desde la pantalla.
                $lineSubtotal = round((float) $product->precio_venta * $quantity, 2);
                $subtotal += $lineSubtotal;
                $items[] = [$product, $quantity, $lineSubtotal, $detail['observacion'] ?? null];
            }

            abort_unless(Carrito::permitido($request, $carritoId), 403, 'No puede vender en este carrito');
            // Bloqueado: dos vendedores del mismo carrito no sacan el mismo número de pedido.
            $carrito = CarritoModel::lockForUpdate()->findOrFail($carritoId);
            abort_unless($carrito->activo, 422, "{$carrito->nombre} está desactivado");
            abort_if(! empty($data['carrito']) && (int) $data['carrito'] !== $carrito->id, 422, "Los platos son de {$carrito->nombre}, no del carrito en el que está vendiendo");
            $caja = Caja::actual($request->user()->id, $carrito->id, lock: true);
            abort_unless((bool) $caja, 422, "No tienes tu caja abierta en {$carrito->nombre}. Ábrela para poder vender");

            $discount = round((float) ($data['descuento'] ?? 0), 2);
            abort_if($discount > $subtotal, 422, 'El descuento no puede superar el subtotal');
            $total = round($subtotal - $discount, 2);
            $cash = $data['tipo_pago'] === 'EFECTIVO' ? $total : round((float) ($data['monto_efectivo'] ?? 0), 2);
            $qr = $data['tipo_pago'] === 'QR' ? $total : round((float) ($data['monto_qr'] ?? 0), 2);
            abort_if(abs(($cash + $qr) - $total) > 0.009, 422, 'Los montos de efectivo y QR deben sumar el total de la venta');

            // Con cliente elegido se copia su nombre. Si sólo se escribió un nombre, se busca un cliente
            // con ese nombre y, si no existe, se registra en el momento. Sin nombre: cliente genérico.
            $nombreLibre = mb_strtoupper(trim((string) ($data['cliente_nombre'] ?? '')));
            if (! empty($data['cliente_id'])) {
                $cliente = Cliente::find($data['cliente_id']);
            } elseif ($nombreLibre !== '' && $nombreLibre !== 'SIN NOMBRE') {
                $cliente = Cliente::where('nombre', $nombreLibre)->where('id', '!=', Cliente::SIN_NOMBRE)->orderBy('id')->first()
                    ?? Cliente::create(['nombre' => $nombreLibre]);
            } else {
                $cliente = Cliente::find(Cliente::SIN_NOMBRE);
            }
            $esGenerico = ! $cliente || $cliente->id === Cliente::SIN_NOMBRE;

            // Número de pedido del turno por carrito: el cocinero y el cliente se guían por él. No se reinicia a medianoche.
            $ticket = Caja::siguienteTicket($carrito->id);

            $sale = Venta::create([
                'caja_id' => $caja->id,
                'ticket' => $ticket,
                'carrito' => $carrito->id,
                'carrito_nombre' => $carrito->nombre,
                'user_id' => $request->user()->id,
                'usuario_nombre' => $request->user()->name,
                'cliente_id' => $cliente?->id,
                'cliente_nombre' => $esGenerico ? ($nombreLibre ?: 'SIN NOMBRE') : $cliente->nombre,
                'cliente_documento' => $esGenerico ? null : $cliente->documento,
                'tipo_consumo' => $data['tipo_consumo'] ?? 'LLEVAR',
                'subtotal' => $subtotal,
                'descuento' => $discount,
                'total' => $total,
                'tipo_pago' => $data['tipo_pago'],
                'monto_efectivo' => $cash,
                'monto_qr' => $qr,
                'estado' => 'COMPLETADA',
                'estado_cocina' => 'PENDIENTE',
                'cocina_actualizado_at' => now(),
                'observacion' => $data['observacion'] ?? null,
                'fecha' => now(),
            ]);
            $sale->update(['numero' => 'V-'.str_pad((string) $sale->id, 8, '0', STR_PAD_LEFT)]);

            // El descuento de cabecera se prorratea por línea; la última se lleva el redondeo.
            $allocated = 0;
            foreach ($items as $index => [$product, $quantity, $lineSubtotal, $observacion]) {
                $lineDiscount = $index === array_key_last($items)
                    ? round($discount - $allocated, 2)
                    : ($subtotal > 0 ? round($discount * ($lineSubtotal / $subtotal), 2) : 0);
                $allocated += $lineDiscount;
                $sale->detalles()->create([
                    'producto_id' => $product->id,
                    'codigo' => $product->codigo,
                    'nombre' => $product->nombre,
                    'categoria' => $product->categoria,
                    'unidad' => $product->unidad,
                    'foto' => $product->foto,
                    'precio_venta' => $product->precio_venta,
                    'cantidad' => $quantity,
                    'subtotal' => $lineSubtotal,
                    'descuento' => $lineDiscount,
                    'total' => $lineSubtotal - $lineDiscount,
                    'observacion' => $observacion ? mb_strtoupper(trim($observacion)) : null,
                ]);
            }

            return $sale;
        });

        $venta->load('detalles');
        CocinaSocket::emit('NUEVO', $venta);

        return response()->json($venta, 201);
    }

    public function cancel(Request $request, Venta $venta)
    {
        $this->authorizeAction($request, 'Anular Ventas');
        Carrito::autorizar($request, $venta);
        abort_if($venta->estado === 'ANULADA', 422, 'La venta ya está anulada');
        $venta->update(['estado' => 'ANULADA', 'cocina_actualizado_at' => now()]);
        CocinaSocket::emit('ANULADO', $venta);

        return response()->json($venta->fresh());
    }

    /** Cambia sólo si el pedido es para llevar o para comer en el local; no toca montos ni detalle. */
    public function updateConsumo(Request $request, Venta $venta)
    {
        $this->authorizeAction($request, ['Crear Ventas', 'Actualizar Pedidos']);
        Carrito::autorizar($request, $venta);
        $data = $request->validate(['tipo_consumo' => ['required', 'in:MESA,LLEVAR']]);
        abort_if($venta->estado === 'ANULADA', 422, 'La venta está anulada');
        if ($venta->tipo_consumo !== $data['tipo_consumo']) {
            $venta->update(['tipo_consumo' => $data['tipo_consumo']]);
            CocinaSocket::emit('CONSUMO', $venta);
        }

        return response()->json($venta->fresh('detalles'));
    }

    // ── Cocina ───────────────────────────────────────────────

    /**
     * Pedidos para la pantalla de cocina: los de hoy y los de las cajas abiertas (aunque se hayan
     * abierto antes de medianoche) que todavía no se entregaron,
     * más los últimos entregados para poder deshacer un toque equivocado.
     */
    public function cocina(Request $request)
    {
        $this->authorizeAction($request, 'Ver Cocina');
        $cajas = Caja::where('abierta', 1)->pluck('id');
        $base = fn () => Venta::with('detalles:id,venta_id,nombre,cantidad,observacion')
            ->where('estado', 'COMPLETADA')
            ->where(fn ($q) => $q->whereDate('fecha', today())->orWhereIn('caja_id', $cajas))
            ->when(Carrito::filtro($request), fn ($q, $ids) => $q->whereIn('carrito', $ids));

        return response()->json([
            'pedidos' => $base()->whereIn('estado_cocina', ['PENDIENTE', 'PREPARANDO', 'LISTO'])->orderBy('fecha')->get(),
            'entregados' => $base()->where('estado_cocina', 'ENTREGADO')->latest('cocina_actualizado_at')->limit(10)->get(),
            'hora' => now()->toDateTimeString(),
        ]);
    }

    public function updateCocina(Request $request, Venta $venta)
    {
        $this->authorizeAction($request, 'Actualizar Pedidos');
        Carrito::autorizar($request, $venta);
        $data = $request->validate(['estado_cocina' => ['required', Rule::in(Venta::ESTADOS_COCINA)]]);
        abort_if($venta->estado === 'ANULADA', 422, 'El pedido fue anulado');
        $venta->update(['estado_cocina' => $data['estado_cocina'], 'cocina_actualizado_at' => now()]);
        CocinaSocket::emit($data['estado_cocina'], $venta);

        return response()->json($venta->fresh('detalles'));
    }

    // ── Panel de inicio ──────────────────────────────────────

    /**
     * El rango se elige con ?periodo=hoy|ayer|semana|mes|anio|rango (por defecto hoy)
     * y todos los indicadores se calculan dentro de ese rango.
     * Con periodo=rango manda el usuario las fechas: ?desde=YYYY-MM-DD&hasta=YYYY-MM-DD.
     */
    public function dashboard(Request $request)
    {
        $this->authorizeAction($request, 'Ver Estadísticas');
        [$period, $from, $to, $granularity] = $this->dashboardRange((string) $request->query('periodo', 'hoy'), $request);

        $carrito = Carrito::filtro($request);
        $sales = fn () => Venta::where('estado', 'COMPLETADA')->whereBetween('fecha', [$from, $to])
            ->when($carrito, fn ($q, $ids) => $q->whereIn('carrito', $ids));
        $details = fn () => DB::table('venta_detalles')
            ->join('ventas', 'ventas.id', '=', 'venta_detalles.venta_id')
            ->where('ventas.estado', 'COMPLETADA')
            ->whereBetween('ventas.fecha', [$from, $to])
            ->whereNull('ventas.deleted_at')->whereNull('venta_detalles.deleted_at')
            ->when($carrito, fn ($q, $ids) => $q->whereIn('ventas.carrito', $ids));

        $total = (float) $sales()->sum('total');
        $count = (int) $sales()->count();
        $items = (float) $details()->sum('venta_detalles.cantidad');

        $bucket = $this->periodBucket($granularity);
        $rows = $sales()->selectRaw("$bucket as periodo, SUM(total) as total, COUNT(*) as cantidad")
            ->groupBy('periodo')->get()->keyBy('periodo');
        $serie = $this->dashboardSeries($from, $to, $granularity, $rows);

        $byUser = $sales()->selectRaw('usuario_nombre as nombre, SUM(total) as total')
            ->groupBy('usuario_nombre')->orderByDesc('total')->limit(8)->get();
        $payments = $sales()->selectRaw('tipo_pago as nombre, SUM(total) as total')
            ->groupBy('tipo_pago')->get();
        $consumo = $sales()->selectRaw('tipo_consumo as nombre, COUNT(*) as cantidad, SUM(total) as total')
            ->groupBy('tipo_consumo')->get();
        $topProducts = $details()
            ->selectRaw('venta_detalles.producto_id, venta_detalles.nombre, MAX(venta_detalles.foto) as foto, SUM(venta_detalles.cantidad) as cantidad, SUM(venta_detalles.total) as total')
            ->groupBy('venta_detalles.producto_id', 'venta_detalles.nombre')
            ->orderByDesc('cantidad')->limit(8)->get();
        $topCategories = $details()
            ->selectRaw("COALESCE(venta_detalles.categoria, 'SIN CATEGORÍA') as nombre, SUM(venta_detalles.cantidad) as cantidad, SUM(venta_detalles.total) as total")
            ->groupBy('venta_detalles.categoria')
            ->orderByDesc('cantidad')->limit(8)->get();

        return response()->json([
            'periodo' => ['clave' => $period, 'titulo' => $this->periodTitle($period), 'desde' => $from->toDateTimeString(), 'hasta' => $to->toDateTimeString(), 'granularidad' => $granularity],
            'indicadores' => ['ventas' => $total, 'productos' => $items, 'cantidad_ventas' => $count, 'ticket_promedio' => $count ? $total / $count : 0],
            'diario' => $serie, 'usuarios' => $byUser, 'pagos' => $payments, 'consumo' => $consumo,
            'productos_top' => $topProducts, 'categorias_top' => $topCategories,
        ]);
    }

    /** Rango del panel: [clave, desde, hasta, granularidad de la serie]. */
    private function dashboardRange(string $period, ?Request $request = null): array
    {
        if ($period === 'rango') {
            return $this->customRange($request);
        }

        return match ($period) {
            'ayer' => ['ayer', now()->subDay()->startOfDay(), now()->subDay()->endOfDay(), 'hora'],
            'semana' => ['semana', now()->subDays(6)->startOfDay(), now()->endOfDay(), 'dia'],
            'mes' => ['mes', now()->subDays(29)->startOfDay(), now()->endOfDay(), 'dia'],
            'anio' => ['anio', now()->subMonths(11)->startOfMonth(), now()->endOfDay(), 'mes'],
            default => ['hoy', now()->startOfDay(), now()->endOfDay(), 'hora'],
        };
    }

    /**
     * Rango elegido a mano. Fechas inválidas o faltantes caen en hoy, se ordenan si vienen
     * al revés y la granularidad de la serie se decide por el largo del rango.
     */
    private function customRange(?Request $request): array
    {
        $parse = function ($value) {
            try {
                return $value ? Carbon::parse((string) $value) : null;
            } catch (\Exception) {
                return null;
            }
        };

        $from = $parse($request?->query('desde')) ?? now();
        $to = $parse($request?->query('hasta')) ?? $from->copy();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $from = $from->startOfDay();
        $to = $to->endOfDay();

        $days = $from->diffInDays($to) + 1;
        $granularity = $days <= 2 ? 'hora' : ($days <= 92 ? 'dia' : 'mes');

        return ['rango', $from, $to, $granularity];
    }

    private function periodTitle(string $period): string
    {
        return ['ayer' => 'Ayer', 'semana' => 'Últimos 7 días', 'mes' => 'Últimos 30 días', 'anio' => 'Últimos 12 meses', 'rango' => 'Rango elegido'][$period] ?? 'Hoy';
    }

    /** Agrupación por hora/día/mes; MySQL y el SQLite de los tests usan los mismos tokens de formato. */
    private function periodBucket(string $granularity): string
    {
        $format = ['hora' => '%Y-%m-%d %H', 'mes' => '%Y-%m'][$granularity] ?? '%Y-%m-%d';

        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('$format', fecha)"
            : "DATE_FORMAT(fecha, '$format')";
    }

    /** Rellena los huecos del rango para que la serie no salte periodos sin ventas. */
    private function dashboardSeries($from, $to, string $granularity, $rows)
    {
        $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $serie = [];
        $cursor = $from->copy();
        while ($cursor <= $to) {
            if ($granularity === 'hora') {
                $key = $cursor->format('Y-m-d H');
                $label = $cursor->format('H').':00';
                $cursor->addHour();
            } elseif ($granularity === 'mes') {
                $key = $cursor->format('Y-m');
                $label = $months[$cursor->month - 1];
                $cursor->addMonth();
            } else {
                $key = $cursor->format('Y-m-d');
                $label = $cursor->format('d/m');
                $cursor->addDay();
            }
            $row = $rows[$key] ?? null;
            $serie[] = ['label' => $label, 'total' => (float) ($row->total ?? 0), 'cantidad' => (int) ($row->cantidad ?? 0)];
        }

        return $serie;
    }

    // ── Filtros ──────────────────────────────────────────────

    private function filteredQuery(Request $request)
    {
        // Un usuario de carrito sólo ve los suyos; quien tiene varios puede filtrar con ?carrito.
        $query = Carrito::aplicar(Venta::query(), $request);
        if ($search = trim((string) $request->input('q'))) {
            $query->where(fn ($q) => $q->where('numero', 'like', "%{$search}%")
                ->orWhere('usuario_nombre', 'like', "%{$search}%")
                ->orWhere('cliente_nombre', 'like', "%{$search}%")
                ->orWhere('cliente_documento', 'like', "%{$search}%")
                ->orWhere('estado', 'like', "%{$search}%"));
        }
        if ($from = $request->date('desde')) {
            $query->whereDate('fecha', '>=', $from);
        }
        if ($to = $request->date('hasta')) {
            $query->whereDate('fecha', '<=', $to);
        }
        if ($userId = $request->integer('user_id')) {
            $query->where('user_id', $userId);
        }
        if ($cajaId = $request->integer('caja_id')) {
            $query->where('caja_id', $cajaId);
        }
        if ($request->boolean('turno')) {
            $query->whereIn('caja_id', Caja::delTurno($request)->pluck('id'));
        }
        if ($clienteId = $request->integer('cliente_id')) {
            $query->where('cliente_id', $clienteId);
        }
        if (in_array($request->input('tipo_pago'), ['EFECTIVO', 'QR', 'COMBINADO'], true)) {
            $query->where('tipo_pago', $request->input('tipo_pago'));
        }

        return $query;
    }

    /** Con varios permisos basta tener cualquiera de ellos. */
    private function authorizeAction(Request $request, string|array $permission): void
    {
        abort_unless($request->user()?->hasAnyPermission((array) $permission), 403, 'No tiene permiso para realizar esta acción');
    }
}
