<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class Venta extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    public const ESTADOS_COCINA = ['PENDIENTE', 'PREPARANDO', 'LISTO', 'ENTREGADO'];

    protected $fillable = [
<<<<<<< HEAD
        'numero', 'ticket', 'carrito', 'user_id', 'usuario_nombre', 'cliente_id', 'cliente_nombre',
=======
        'caja_id', 'numero', 'ticket', 'user_id', 'usuario_nombre', 'cliente_id', 'cliente_nombre',
>>>>>>> c4e9c45bbc1233ef6e3992b63e77bec0b1532677
        'cliente_documento', 'tipo_consumo', 'subtotal', 'descuento', 'total',
        'tipo_pago', 'monto_efectivo', 'monto_qr', 'estado', 'estado_cocina',
        'cocina_actualizado_at', 'observacion', 'fecha',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2', 'descuento' => 'decimal:2',
        'total' => 'decimal:2', 'monto_efectivo' => 'decimal:2',
        'monto_qr' => 'decimal:2', 'fecha' => 'datetime',
        'cocina_actualizado_at' => 'datetime', 'ticket' => 'integer', 'carrito' => 'integer',
    ];

    public function detalles()
    {
        return $this->hasMany(VentaDetalle::class);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }
}
