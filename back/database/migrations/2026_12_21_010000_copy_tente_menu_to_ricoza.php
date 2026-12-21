<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TENTE = 1;

    private const RICOZA = 2;

    /**
     * Ricoza empieza con el mismo menú que Tenté (el que haya en esta base, con sus precios y fotos).
     * Son platos aparte: se editan sin afectar a los de Tenté. Lo que Ricoza ya tenga con ese nombre no se repite.
     */
    public function up(): void
    {
        if (! DB::table('carritos')->where('id', self::RICOZA)->whereNull('deleted_at')->exists()) {
            return;
        }

        DB::transaction(function () {
            $nombres = DB::table('productos')->where('carrito', self::RICOZA)->whereNull('deleted_at')->pluck('nombre')->all();
            $codigos = DB::table('productos')->pluck('codigo')->flip()->all();
            $numero = 0;

            $platos = DB::table('productos')->where('carrito', self::TENTE)->whereNull('deleted_at')->orderBy('orden')->orderBy('id')->get();
            foreach ($platos as $plato) {
                if (in_array($plato->nombre, $nombres, true)) {
                    continue;
                }
                do {
                    $codigo = 'RIC-'.str_pad((string) ++$numero, 3, '0', STR_PAD_LEFT);
                } while (isset($codigos[$codigo]));

                $fila = (array) $plato;
                unset($fila['id']);
                DB::table('productos')->insert([...$fila, 'carrito' => self::RICOZA, 'codigo' => $codigo, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    /** Quita (soft delete, pueden tener ventas) los platos de Ricoza que también están en Tenté. */
    public function down(): void
    {
        $nombres = DB::table('productos')->where('carrito', self::TENTE)->whereNull('deleted_at')->pluck('nombre');
        DB::table('productos')->where('carrito', self::RICOZA)->whereNull('deleted_at')->whereIn('nombre', $nombres)->update(['deleted_at' => now()]);
    }
};
