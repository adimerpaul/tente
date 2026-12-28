<?php

namespace App\Models;

use App\Http\Controllers\MovimientoController;
use App\Support\Carrito as Acceso;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * Turno de caja de un usuario en un carrito: cada quien abre y cierra la suya, sin tocar las demás.
 * Con carrito null es una caja anterior, compartida por todo el local.
 */
class Caja extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'numero', 'carrito', 'carrito_nombre', 'estado', 'abierta', 'user_apertura_id', 'usuario_apertura', 'fecha_apertura', 'monto_apertura', 'observacion_apertura',
        'user_cierre_id', 'usuario_cierre', 'fecha_cierre', 'ventas_cantidad', 'ventas_total', 'ventas_efectivo', 'ventas_qr',
        'ingresos', 'ingresos_efectivo', 'egresos', 'egresos_efectivo', 'monto_esperado', 'monto_cierre', 'diferencia', 'observacion_cierre',
    ];

    protected $hidden = ['abierta'];

    protected $casts = [
        'carrito' => 'integer', 'user_apertura_id' => 'integer',
        'fecha_apertura' => 'datetime', 'fecha_cierre' => 'datetime', 'ventas_cantidad' => 'integer',
        'monto_apertura' => 'decimal:2', 'ventas_total' => 'decimal:2', 'ventas_efectivo' => 'decimal:2', 'ventas_qr' => 'decimal:2',
        'ingresos' => 'decimal:2', 'ingresos_efectivo' => 'decimal:2', 'egresos' => 'decimal:2', 'egresos_efectivo' => 'decimal:2',
        'monto_esperado' => 'decimal:2', 'monto_cierre' => 'decimal:2', 'diferencia' => 'decimal:2',
    ];

    /**
     * La caja abierta de ese usuario en ese carrito, o null. Mientras siga abierta una caja anterior de
     * todo el local (carrito null), vale para todos.
     * Con $lock (dentro de una transacción) una venta y el cierre no se cruzan.
     */
    public static function actual(int $userId, ?int $carrito, bool $lock = false): ?self
    {
        $caja = self::where('abierta', 1)
            ->where(fn ($q) => $q->whereNull('carrito')->orWhere(fn ($q) => $q->where('carrito', $carrito)->where('user_apertura_id', $userId)))
            ->orderByDesc('carrito')->first();

        // Se bloquea por id para no frenar las cajas de los demás; pudo cerrarse mientras se esperaba.
        return $caja && $lock ? self::whereKey($caja->id)->where('abierta', 1)->lockForUpdate()->first() : $caja;
    }

    /** Quien ve los cierres supervisa las cajas de todos (en sus carritos); los demás, sólo la suya. */
    public static function supervisa(Request $request): bool
    {
        return $request->user()->hasPermissionTo('Ver Cierres de Caja');
    }

    /** Cajas abiertas que forman el turno de quien consulta, respetando ?carrito. */
    public function scopeDelTurno($query, Request $request)
    {
        return $query->where('abierta', 1)->where(fn ($q) => $q->whereNull('carrito')->orWhere(fn ($q) => Acceso::aplicar($q->whereNotNull('carrito'), $request)
            ->when(! self::supervisa($request), fn ($q) => $q->where('user_apertura_id', $request->user()->id))));
    }

    /**
     * Siguiente número de pedido del carrito. Lo comparten las cajas de ese carrito que coinciden en el tiempo
     * (dos vendedores no repiten número en cocina) y vuelve a 1 cuando se cerraron todas. Llamar con el carrito bloqueado.
     */
    public static function siguienteTicket(int $carrito): int
    {
        $delCarrito = fn () => self::where(fn ($q) => $q->where('carrito', $carrito)->orWhereNull('carrito'));
        $inicio = $delCarrito()->where('abierta', 1)->min('fecha_apertura');
        $cajas = $delCarrito()->where(fn ($q) => $q->where('abierta', 1)->orWhere('fecha_cierre', '>', $inicio))->pluck('id');

        return (int) Venta::whereIn('caja_id', $cajas)->where('carrito', $carrito)->lockForUpdate()->max('ticket') + 1;
    }

    public function ventas()
    {
        return $this->hasMany(Venta::class);
    }

    public function movimientos()
    {
        return $this->hasMany(Movimiento::class);
    }

    /** Totales calculados ahora mismo; al cerrar se guardan en la fila y ya no cambian. */
    public function calcularTotales(): array
    {
        $ventas = fn () => $this->ventas()->where('estado', 'COMPLETADA');
        $mov = MovimientoController::totales(fn () => $this->movimientos());
        unset($mov['movimientos_cantidad']);
        $efectivo = (float) $ventas()->sum('monto_efectivo');

        return [
            'ventas_cantidad' => $ventas()->count(),
            'ventas_total' => (float) $ventas()->sum('total'),
            'ventas_efectivo' => $efectivo,
            'ventas_qr' => (float) $ventas()->sum('monto_qr'),
            ...$mov,
            'monto_esperado' => round((float) $this->monto_apertura + $efectivo + $mov['ingresos_efectivo'] - $mov['egresos_efectivo'], 2),
        ];
    }

    /** Si sigue abierta, completa los totales en memoria (no los guarda). */
    public function conTotales(): self
    {
        return $this->estado === 'ABIERTA' ? $this->fill($this->calcularTotales()) : $this;
    }
}
