<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La caja deja de ser una sola para todo el local: cada usuario abre y cierra la suya en cada carrito,
     * así cerrar Tenté no cierra Ricoza.
     * Las cajas anteriores quedan con carrito null (= de todo el local). Si una está abierta al migrar se
     * sigue usando como antes hasta que se cierre; desde ahí cada quien abre la suya.
     */
    public function up(): void
    {
        Schema::table('cajas', function (Blueprint $table) {
            $table->unsignedBigInteger('carrito')->nullable()->after('numero');
            $table->string('carrito_nombre', 80)->nullable()->after('carrito');
            $table->dropUnique(['abierta']);
            // `abierta` es 1 o NULL: impide que un usuario tenga dos cajas abiertas en el mismo carrito.
            $table->unique(['carrito', 'user_apertura_id', 'abierta'], 'cajas_abierta_por_usuario_unique');
        });
    }

    /** Sólo se puede revertir si no queda más de una caja abierta. */
    public function down(): void
    {
        Schema::table('cajas', function (Blueprint $table) {
            $table->dropUnique('cajas_abierta_por_usuario_unique');
            $table->unique('abierta');
            $table->dropColumn(['carrito', 'carrito_nombre']);
        });
    }
};
