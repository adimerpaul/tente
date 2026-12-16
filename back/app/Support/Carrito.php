<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Carritos (puestos de venta). Un usuario con `carrito` sólo vende, ve y atiende en cocina
 * lo de su carrito; con `carrito` null tiene todos y puede filtrar con ?carrito=N.
 */
class Carrito
{
    public const TOTAL = 10;

    /** Carrito al que está restringido el usuario de la petición (null = todos). */
    public static function asignado(Request $request): ?int
    {
        $carrito = $request->user()?->carrito;

        return $carrito ? (int) $carrito : null;
    }

    /** Carrito por el que hay que filtrar: el asignado o, si tiene todos, el elegido en ?carrito. */
    public static function filtro(Request $request): ?int
    {
        if ($asignado = self::asignado($request)) {
            return $asignado;
        }
        $elegido = $request->integer('carrito');

        return $elegido >= 1 && $elegido <= self::TOTAL ? $elegido : null;
    }

    /** Aplica el filtro a una consulta Eloquent o DB::table. */
    public static function aplicar($query, Request $request, string $columna = 'carrito')
    {
        return $query->when(self::filtro($request), fn ($q, $c) => $q->where($columna, $c));
    }

    /** Un usuario de un carrito no toca registros de otro carrito. */
    public static function autorizar(Request $request, $registro): void
    {
        $asignado = self::asignado($request);
        abort_if($asignado && (int) $registro->carrito !== $asignado, 403, 'Este registro es de otro carrito');
    }
}
