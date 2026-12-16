<?php

namespace App\Models;

use App\Http\Controllers\MovimientoController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** Turno de caja. Sólo puede haber una abierta en todo el local. */
class Caja extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'numero', 'estado', 'abierta', 'user_apertura_id', 'usuario_apertura', 'fecha_apertura', 'monto_apertura', 'observacion_apertura',
        'user_cierre_id', 'usuario_cierre', 'fecha_cierre', 'ventas_cantidad', 'ventas_total', 'ventas_efectivo', 'ventas_qr',
        'ingresos', 'ingresos_efectivo', 'egresos', 'egresos_efectivo', 'monto_esperado', 'monto_cierre', 'diferencia', 'observacion_cierre',
    ];

    protected $hidden = ['abierta'];

    protected $casts = [
        'fecha_apertura' => 'datetime', 'fecha_cierre' => 'datetime', 'ventas_cantidad' => 'integer',
        'monto_apertura' => 'decimal:2', 'ventas_total' => 'decimal:2', 'ventas_efectivo' => 'decimal:2', 'ventas_qr' => 'decimal:2',
        'ingresos' => 'decimal:2', 'ingresos_efectivo' => 'decimal:2', 'egresos' => 'decimal:2', 'egresos_efectivo' => 'decimal:2',
        'monto_esperado' => 'decimal:2', 'monto_cierre' => 'decimal:2', 'diferencia' => 'decimal:2',
    ];

    /** La caja abierta o null. Con $lock (dentro de una transacción) una venta y el cierre no se cruzan. */
    public static function actual(bool $lock = false): ?self
    {
        return self::where('abierta', 1)->when($lock, fn ($q) => $q->lockForUpdate())->first();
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
