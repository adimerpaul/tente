<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Carritos (puestos de venta) 1..10. En users: null = todos los carritos;
     * con número, el usuario sólo vende y ve lo de ese carrito.
     * En ventas y movimientos: el carrito en que se registró (null = sin carrito).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('carrito')->nullable()->after('avatar');
        });
        Schema::table('ventas', function (Blueprint $table) {
            $table->unsignedTinyInteger('carrito')->nullable()->after('ticket');
            $table->index(['carrito', 'fecha']);
        });
        Schema::table('movimientos', function (Blueprint $table) {
            $table->unsignedTinyInteger('carrito')->nullable()->after('numero');
            $table->index(['carrito', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::table('movimientos', function (Blueprint $table) {
            $table->dropIndex(['carrito', 'fecha']);
            $table->dropColumn('carrito');
        });
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropIndex(['carrito', 'fecha']);
            $table->dropColumn('carrito');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('carrito');
        });
    }
};
