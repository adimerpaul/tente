<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\Carrito;
use App\Models\Cliente;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TenteTest extends TestCase
{
    use RefreshDatabase;

    /** Sin caja abierta no se vende: los tests arrancan con una de todo el local, salvo los que prueban la caja. */
    protected function setUp(): void
    {
        parent::setUp();
        Caja::create(['numero' => 'C-TEST', 'estado' => 'ABIERTA', 'abierta' => 1, 'usuario_apertura' => 'TEST', 'fecha_apertura' => now(), 'monto_apertura' => 0]);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function producto(string $codigo): Producto
    {
        return Producto::where('codigo', $codigo)->firstOrFail();
    }

    private function vender(array $extra = []): TestResponse
    {
        return $this->postJson('/api/ventas', array_merge([
            'tipo_pago' => 'EFECTIVO',
            'detalles' => [
                ['producto_id' => $this->producto('TEN-004')->id, 'cantidad' => 2, 'observacion' => 'sin cebolla'],
                ['producto_id' => $this->producto('TEN-001')->id, 'cantidad' => 1],
            ],
        ], $extra));
    }

    /** Plato de Ricoza (carrito 2) a Bs 60, para vender lo mismo que `vender()` en otro carrito. */
    private function venderRicoza(array $extra = []): TestResponse
    {
        $plato = Producto::firstOrCreate(['codigo' => 'RIC-900'], ['carrito' => 2, 'nombre' => 'POLLO RICOZA', 'precio_venta' => 60, 'disponible' => true]);

        return $this->vender(['detalles' => [['producto_id' => $plato->id, 'cantidad' => 1]], ...$extra]);
    }

    public function test_initial_users_login_with_their_roles(): void
    {
        foreach (['admin' => 'Administrador', 'vendedor' => 'Vendedor', 'cocinero' => 'Cocinero'] as $username => $rol) {
            $response = $this->postJson('/api/login', ['username' => $username, 'password' => $username])->assertOk();
            $this->assertSame($rol, $response->json('user.rol'));
            $this->assertNotEmpty($response->json('user.permissions'));
        }

        $this->assertTrue($this->user('admin')->hasPermissionTo('Gestionar Roles'));
        $this->assertTrue($this->user('vendedor')->hasPermissionTo('Crear Ventas'));
        $this->assertFalse($this->user('vendedor')->hasPermissionTo('Actualizar Pedidos'));
        $this->assertTrue($this->user('cocinero')->hasPermissionTo('Actualizar Pedidos'));
        $this->assertFalse($this->user('cocinero')->hasPermissionTo('Crear Ventas'));
    }

    public function test_menu_is_loaded_with_photos(): void
    {
        $this->assertSame(10, Producto::where('carrito', 1)->count());
        $this->assertEquals(30, $this->producto('TEN-001')->precio_venta);
        $this->assertEquals(15, $this->producto('TEN-002')->precio_venta);
        $this->assertEquals(20, $this->producto('TEN-003')->precio_venta);
        foreach (Producto::pluck('foto') as $foto) {
            $this->assertFileExists(public_path('images/'.$foto));
        }
    }

    public function test_ticket_follows_the_caja_not_the_calendar_day(): void
    {
        Caja::query()->forceDelete();
        Sanctum::actingAs($this->user('admin'));
        $this->travelTo('2026-11-05 23:50:00');
        $id = $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 0])->assertCreated()->json('id');
        $this->assertSame(1, $this->vender()->assertCreated()->json('ticket'));
        $this->travelTo('2026-11-06 00:10:00');
        $this->assertSame(2, $this->vender()->assertCreated()->json('ticket'));

        $this->putJson("/api/cajas/{$id}/cerrar", ['monto_cierre' => 120])->assertOk();
        $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 0])->assertCreated();
        $this->assertSame(1, $this->vender()->assertCreated()->json('ticket'));
    }

    public function test_closing_one_carrito_leaves_the_other_open(): void
    {
        Caja::query()->forceDelete();
        $this->travelTo('2026-11-05 22:00:00');
        Sanctum::actingAs($this->user('admin'));
        $this->postJson('/api/cajas', ['monto_apertura' => 50])->assertStatus(422); // Falta decir el carrito.
        $tente = $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 50])->assertCreated()->assertJsonPath('carrito_nombre', 'Tenté')->json('id');
        $this->venderRicoza()->assertStatus(422)->assertJsonPath('message', 'No tienes tu caja abierta en Ricoza. Ábrela para poder vender');
        $ricoza = $this->postJson('/api/cajas', ['carrito' => 2, 'monto_apertura' => 30])->assertCreated()->json('id');
        $this->vender()->assertCreated()->assertJsonPath('caja_id', $tente);
        $this->venderRicoza()->assertCreated()->assertJsonPath('caja_id', $ricoza);
        $gasto = ['tipo' => 'EGRESO', 'concepto' => 'gas', 'monto' => 10, 'tipo_pago' => 'EFECTIVO'];
        $this->postJson('/api/movimientos', [...$gasto, 'carrito' => 2])->assertCreated()->assertJsonPath('caja_id', $ricoza);
        $this->postJson('/api/movimientos', $gasto)->assertCreated()->assertJsonPath('caja_id', null); // De todo el local: en ningún cierre.

        $this->getJson('/api/caja')->assertJsonPath('turno', [$tente, $ricoza]);
        $this->assertEquals(190, $this->getJson('/api/ventas-resumen?turno=1')->json('caja_efectivo'));          // 50 + 60 + 30 + 60 - 10
        $this->assertEquals(80, $this->getJson('/api/ventas-resumen?turno=1&carrito=2')->json('caja_efectivo')); // 30 + 60 - 10

        $this->travelTo('2026-11-06 01:00:00');
        $this->putJson("/api/cajas/{$tente}/cerrar", ['monto_cierre' => 110])->assertOk()->assertJsonPath('diferencia', '0.00')->assertJsonPath('ventas_cantidad', 1);
        $this->getJson('/api/caja?carrito=1')->assertJsonPath('caja', null)->assertJsonPath('ultima.id', $tente);
        $this->getJson('/api/caja?carrito=2')->assertJsonPath('caja.id', $ricoza)->assertJsonPath('caja.estado', 'ABIERTA')->assertJsonPath('ultima', null);
        $this->vender()->assertStatus(422);
        $this->assertSame(2, $this->venderRicoza()->assertCreated()->json('ticket'));
        $this->getJson('/api/cajas?mes=2026-11&carrito=2')->assertJsonCount(1, 'cajas')->assertJsonPath('cajas.0.id', $ricoza);
        $this->getJson('/api/cajas?mes=2026-11')->assertJsonCount(2, 'cajas');
    }

    public function test_each_user_has_their_own_caja(): void
    {
        Caja::query()->forceDelete();
        $this->travelTo('2026-11-05 22:00:00');
        $ana = $this->user('vendedor');
        $luis = User::create(['name' => 'LUIS', 'username' => 'luis', 'password' => 'luis'])->assignRole('Vendedor');
        Sanctum::actingAs($ana);
        $deAna = $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 10])->assertCreated()->json('id');
        $this->vender()->assertCreated()->assertJsonPath('ticket', 1);

        Sanctum::actingAs($luis);
        $this->vender()->assertStatus(422); // La caja de Ana no le sirve.
        $this->travel(1)->hours();
        $deLuis = $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 20])->assertCreated()->json('id');
        // El número de pedido es uno solo por carrito, para no repetirlo en cocina.
        $this->vender()->assertCreated()->assertJsonPath('ticket', 2)->assertJsonPath('caja_id', $deLuis);
        $this->getJson('/api/caja?carrito=1')->assertJsonPath('caja.id', $deLuis)->assertJsonPath('turno', [$deLuis]);
        $this->getJson('/api/ventas?turno=1')->assertJsonPath('total', 1);
        $this->putJson("/api/cajas/{$deAna}/cerrar", ['monto_cierre' => 70])->assertForbidden();

        Sanctum::actingAs($ana);
        $this->travel(1)->hours();
        $this->vender()->assertCreated()->assertJsonPath('ticket', 3);
        $this->putJson("/api/cajas/{$deAna}/cerrar", ['monto_cierre' => 130])->assertOk()->assertJsonPath('diferencia', '0.00')->assertJsonPath('ventas_cantidad', 2);
        Sanctum::actingAs($luis);
        $this->vender()->assertCreated()->assertJsonPath('ticket', 4); // Sigue la numeración, no repite.

        // Quien ve los cierres mira y puede cerrar la caja de otro.
        Sanctum::actingAs($this->user('admin'));
        $this->getJson('/api/caja?carrito=1')->assertJsonPath('caja', null)->assertJsonPath('turno', [$deLuis]);
        $this->assertEquals(140, $this->getJson('/api/ventas-resumen?turno=1')->json('caja_efectivo'));
        $this->putJson("/api/cajas/{$deLuis}/cerrar", ['monto_cierre' => 140])->assertOk()->assertJsonPath('usuario_apertura', 'LUIS')->assertJsonPath('diferencia', '0.00');

        Sanctum::actingAs($ana);
        $this->travel(1)->hours();
        $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 0])->assertCreated();
        $this->vender()->assertCreated()->assertJsonPath('ticket', 1); // Cerradas todas, vuelve a empezar.
        $ana->carritos()->sync([2]);
        Sanctum::actingAs($ana->fresh());
        $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 0])->assertForbidden();
        $this->postJson('/api/cajas', ['monto_apertura' => 0])->assertCreated()->assertJsonPath('carrito', 2); // Con uno solo no hace falta decirlo.
    }

    /** La caja que estaba abierta al actualizar el sistema: compartida por todos hasta que se cierra. */
    public function test_previous_shared_caja_works_until_closed(): void
    {
        Caja::query()->forceDelete();
        $this->travelTo('2026-11-05 23:00:00');
        Sanctum::actingAs($this->user('admin'));
        $id = Caja::create(['numero' => 'C-OLD', 'estado' => 'ABIERTA', 'abierta' => 1, 'usuario_apertura' => 'ANTES', 'fecha_apertura' => now(), 'monto_apertura' => 100])->id;
        $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 0])->assertStatus(422);
        // Cada carrito lleva su numeración dentro de la misma caja.
        $this->assertSame(1, $this->vender(['carrito' => 1])->assertCreated()->json('ticket'));
        $this->assertSame(1, $this->venderRicoza(['carrito' => 2])->assertCreated()->json('ticket'));
        $this->travelTo('2026-11-06 00:30:00');
        $this->assertSame(2, $this->venderRicoza(['carrito' => 2])->assertCreated()->json('ticket'));
        $this->postJson('/api/movimientos', ['tipo' => 'EGRESO', 'concepto' => 'gas', 'monto' => 20, 'tipo_pago' => 'EFECTIVO', 'carrito' => 2])
            ->assertCreated()->assertJsonPath('caja_id', $id)->assertJsonPath('carrito', 2);

        // El turno se puede mirar por carrito; el monto inicial es de todo el local y sólo cuenta en el total.
        $this->assertEquals(260, $this->getJson("/api/ventas-resumen?caja_id={$id}")->json('caja_efectivo'));           // 100 + 180 - 20
        $this->assertEquals(100, $this->getJson("/api/ventas-resumen?caja_id={$id}&carrito=2")->json('caja_efectivo')); // 120 - 20
        $this->getJson('/api/cocina?carrito=2')->assertJsonCount(2, 'pedidos');
        $this->putJson("/api/cajas/{$id}/cerrar", ['monto_cierre' => 260])->assertOk()->assertJsonPath('diferencia', '0.00')->assertJsonPath('ventas_cantidad', 3);
        $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 0])->assertCreated();
    }

    public function test_sale_with_default_client_name_uses_generic_client(): void
    {
        Sanctum::actingAs($this->user('vendedor'));

        $this->vender(['cliente_nombre' => 'SIN NOMBRE'])->assertCreated()
            ->assertJsonPath('cliente_id', Cliente::SIN_NOMBRE)->assertJsonPath('cliente_nombre', 'SIN NOMBRE');
        $this->assertSame(1, Cliente::where('nombre', 'SIN NOMBRE')->count());
    }

    public function test_sale_stores_snapshots_and_daily_ticket(): void
    {
        $vendedor = $this->user('vendedor');
        Sanctum::actingAs($vendedor);

        $first = $this->vender(['cliente_nombre' => 'juan', 'tipo_consumo' => 'LLEVAR'])->assertCreated();
        $this->assertSame(1, $first->json('ticket'));
        $this->assertSame('VENDEDOR TENTÉ', $first->json('usuario_nombre'));
        $this->assertSame('JUAN', $first->json('cliente_nombre'));
        // El nombre escrito registra al cliente; con el mismo nombre se reutiliza, no se duplica.
        $juan = Cliente::where('nombre', 'JUAN')->sole();
        $this->assertSame($juan->id, $first->json('cliente_id'));
        $this->assertSame($juan->id, $this->vender(['cliente_nombre' => ' Juan '])->assertCreated()->json('cliente_id'));
        $this->assertSame(Cliente::SIN_NOMBRE, $this->vender()->assertCreated()->json('cliente_id'));
        $mesa = $this->vender(['tipo_consumo' => 'MESA'])->assertCreated()->assertJsonPath('tipo_consumo', 'MESA');
        $this->assertSame('LLEVAR', $this->vender()->json('tipo_consumo'));
        // Se puede cambiar sólo el tipo de consumo, sin tocar montos.
        $this->putJson("/api/ventas/{$mesa->json('id')}/consumo", ['tipo_consumo' => 'LLEVAR'])->assertOk()
            ->assertJsonPath('tipo_consumo', 'LLEVAR')->assertJsonPath('total', $mesa->json('total'));
        $this->putJson("/api/ventas/{$mesa->json('id')}/consumo", ['tipo_consumo' => 'OTRO'])->assertUnprocessable();
        $this->assertEquals(60, $first->json('total'));
        $this->assertSame('PENDIENTE', $first->json('estado_cocina'));
        $this->assertSame('HAMBURGUESA SIMPLE', $first->json('detalles.0.nombre'));
        $this->assertSame('SIN CEBOLLA', $first->json('detalles.0.observacion'));

        $cliente = Cliente::create(['nombre' => 'MARÍA PÉREZ', 'documento' => '123456']);
        $second = $this->vender(['cliente_id' => $cliente->id, 'descuento' => 10])->assertCreated();
        $this->assertSame(6, $second->json('ticket'));
        $this->assertSame('MARÍA PÉREZ', $second->json('cliente_nombre'));
        $this->assertEquals(50, $second->json('total'));
        $this->assertEquals(10, collect($second->json('detalles'))->sum('descuento'));

        // Renombrar el producto no cambia lo vendido.
        $this->producto('TEN-004')->update(['nombre' => 'OTRO NOMBRE']);
        $this->assertSame('HAMBURGUESA SIMPLE', Venta::find($first->json('id'))->detalles()->first()->nombre);
    }

    public function test_unavailable_product_and_price_mismatch_are_rejected(): void
    {
        Sanctum::actingAs($this->user('vendedor'));
        $this->producto('TEN-001')->update(['disponible' => false]);
        $this->vender()->assertStatus(422);

        $this->producto('TEN-001')->update(['disponible' => true]);
        $this->vender(['tipo_pago' => 'COMBINADO', 'monto_efectivo' => 10, 'monto_qr' => 10])->assertStatus(422);
        $this->vender(['tipo_pago' => 'COMBINADO', 'monto_efectivo' => 40, 'monto_qr' => 20])->assertCreated();
    }

    public function test_kitchen_flow_and_permissions(): void
    {
        Sanctum::actingAs($this->user('vendedor'));
        $id = $this->vender()->json('id');
        $this->getJson('/api/cocina')->assertOk()->assertJsonCount(1, 'pedidos');
        $this->putJson("/api/ventas/{$id}/cocina", ['estado_cocina' => 'LISTO'])->assertForbidden();

        Sanctum::actingAs($this->user('cocinero'));
        $this->postJson('/api/ventas', [])->assertForbidden();
        $this->putJson("/api/ventas/{$id}/cocina", ['estado_cocina' => 'PREPARANDO'])->assertOk();
        $this->putJson("/api/ventas/{$id}/cocina", ['estado_cocina' => 'ENTREGADO'])->assertOk();
        $this->getJson('/api/cocina')->assertOk()->assertJsonCount(0, 'pedidos')->assertJsonCount(1, 'entregados');
        $this->getJson('/api/ventas')->assertForbidden();
    }

    public function test_kitchen_events_are_sent_to_shared_socket(): void
    {
        config(['services.socket.url' => 'https://socket.test']);
        Http::fake();
        $this->withoutDefer();

        Sanctum::actingAs($this->user('admin'));
        $id = $this->vender()->json('id');
        $this->putJson("/api/ventas/{$id}/cocina", ['estado_cocina' => 'PREPARANDO'])->assertOk();
        $this->putJson("/api/ventas/{$id}/cocina", ['estado_cocina' => 'LISTO'])->assertOk();
        $this->putJson("/api/ventas/{$id}/anular")->assertOk();

        $sent = Http::recorded()->map(fn ($pair) => $pair[0]);
        $this->assertSame(['NUEVO', 'PREPARANDO', 'LISTO', 'ANULADO'], $sent->map(fn ($r) => $r['data']['tipo'])->all());
        $sent->each(function ($r) {
            $this->assertSame('https://socket.test/notify', $r->url());
            $this->assertSame('tente-cocina', $r['event']);
        });
        $this->assertStringContainsString('2 HAMBURGUESA SIMPLE SIN CEBOLLA', $sent[0]['data']['mensaje']);
        $this->assertStringContainsString('listo para entregar', $sent[2]['data']['mensaje']);
    }

    public function test_cancelled_sale_leaves_kitchen_and_reports(): void
    {
        Sanctum::actingAs($this->user('admin'));
        $id = $this->vender()->json('id');
        $this->vender();
        $this->putJson("/api/ventas/{$id}/anular")->assertOk();
        $this->getJson('/api/cocina')->assertJsonCount(1, 'pedidos');

        $report = $this->getJson('/api/reportes')->assertOk();
        $this->assertEquals(60, $report->json('resumen.total'));
        $this->assertSame(1, $report->json('resumen.anuladas'));
        $this->assertSame(3, $report->json('resumen.platos'));
        $this->assertSame('HAMBURGUESA SIMPLE', $report->json('por_producto.0.nombre'));

        $this->getJson('/api/dashboard?periodo=hoy')->assertOk()->assertJsonPath('indicadores.cantidad_ventas', 1);
        $this->get('/api/reportes-exportar/excel')->assertOk();
        $this->get('/api/reportes-exportar/pdf')->assertOk();
    }

    public function test_movimientos_ingreso_egreso_suman_en_caja_y_reportes(): void
    {
        Sanctum::actingAs($this->user('vendedor'));
        $this->vender()->assertCreated(); // 60 en efectivo
        $this->postJson('/api/movimientos', ['tipo' => 'EGRESO', 'concepto' => 'aceite', 'categoria' => 'insumos', 'monto' => 25, 'tipo_pago' => 'EFECTIVO'])
            ->assertCreated()->assertJsonPath('concepto', 'ACEITE')->assertJsonPath('categoria', 'INSUMOS');
        $this->postJson('/api/movimientos', ['tipo' => 'EGRESO', 'concepto' => 'periódicos', 'monto' => 5, 'tipo_pago' => 'QR'])->assertCreated();
        // Pago mixto: efectivo + QR debe dar el monto (23 sin decimales también vale).
        $this->postJson('/api/movimientos', ['tipo' => 'EGRESO', 'concepto' => 'gas', 'monto' => 23, 'tipo_pago' => 'COMBINADO', 'monto_efectivo' => 20, 'monto_qr' => 2])->assertStatus(422);
        $this->postJson('/api/movimientos', ['tipo' => 'EGRESO', 'concepto' => 'gas', 'monto' => 23, 'tipo_pago' => 'COMBINADO', 'monto_efectivo' => 20, 'monto_qr' => 3])
            ->assertCreated()->assertJsonPath('monto_efectivo', '20.00')->assertJsonPath('monto_qr', '3.00');
        $ingreso = $this->postJson('/api/movimientos', ['tipo' => 'INGRESO', 'concepto' => 'venta de aceite usado', 'monto' => 10, 'tipo_pago' => 'EFECTIVO'])
            ->assertCreated()->json();
        $this->assertStringStartsWith('I-', $ingreso['numero']);
        $this->postJson('/api/movimientos', ['tipo' => 'OTRO', 'concepto' => 'x', 'monto' => 1, 'tipo_pago' => 'EFECTIVO'])->assertStatus(422);
        $this->putJson("/api/movimientos/{$ingreso['id']}/anular")->assertForbidden();

        $hoy = today()->toDateString();
        $resumen = $this->getJson("/api/ventas-resumen?desde={$hoy}&hasta={$hoy}")->assertOk();
        $this->assertEquals(10, $resumen->json('ingresos'));
        $this->assertEquals(53, $resumen->json('egresos'));       // 25 + 5 + 23
        $this->assertEquals(17, $resumen->json('neto'));          // 60 + 10 - 53
        $this->assertEquals(25, $resumen->json('caja_efectivo')); // 60 + 10 - (25 + 20 del mixto)
        $this->assertSame(4, $this->getJson("/api/movimientos?desde={$hoy}")->assertOk()->json('total'));
        $this->assertContains('VENTA DE ACEITE', $this->getJson('/api/movimientos-catalogos')->json('categorias.INGRESO'));

        Sanctum::actingAs($this->user('admin'));
        $this->putJson("/api/movimientos/{$ingreso['id']}/anular")->assertOk()->assertJsonPath('estado', 'ANULADO');
        $report = $this->getJson('/api/reportes')->assertOk();
        $this->assertEquals(0, $report->json('resumen.ingresos'));
        $this->assertEquals(7, $report->json('resumen.neto'));
        $this->assertEquals(8, $report->json('resumen.egresos_qr')); // 5 por QR + 3 del mixto
        $this->assertEquals(53, $report->json('por_dia.0.egresos'));
        $this->assertCount(4, $report->json('movimientos'));
        $this->get('/api/reportes-exportar/excel')->assertOk();
        $this->get('/api/reportes-exportar/pdf')->assertOk();
    }

    public function test_caja_se_abre_se_vende_y_se_cierra_cruzando_la_medianoche(): void
    {
        Caja::query()->forceDelete();
        $this->travelTo('2026-11-30 22:00:00');
        Sanctum::actingAs($this->user('vendedor'));

        $this->getJson('/api/caja')->assertOk()->assertJsonPath('caja', null);
        $this->vender()->assertStatus(422)->assertJsonPath('message', 'No tienes tu caja abierta en Tenté. Ábrela para poder vender');
        $this->postJson('/api/movimientos', ['tipo' => 'EGRESO', 'concepto' => 'gas de día', 'monto' => 7, 'tipo_pago' => 'EFECTIVO'])
            ->assertCreated()->assertJsonPath('caja_id', null);
        $this->postJson('/api/cajas', [])->assertStatus(422);
        $id = $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 100])->assertCreated()->assertJsonPath('estado', 'ABIERTA')->json('id');
        $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 5])->assertStatus(422)->assertJsonPath('message', 'Ya tienes tu caja abierta en Tenté');

        $this->assertSame(1, $this->vender()->assertCreated()->json('ticket')); // 60 efectivo
        $this->travelTo('2026-12-01 01:00:00');
        // Pasada la medianoche sigue el mismo turno: ni el número de pedido ni la cocina se reinician.
        $this->assertSame(2, $this->vender(['tipo_pago' => 'QR'])->assertCreated()->json('ticket'));
        $this->getJson('/api/cocina')->assertJsonCount(2, 'pedidos');
        $this->postJson('/api/movimientos', ['tipo' => 'EGRESO', 'concepto' => 'gas', 'monto' => 20, 'tipo_pago' => 'EFECTIVO', 'carrito' => 1])->assertCreated()->assertJsonPath('caja_id', $id);
        $this->assertEquals(140, $this->getJson('/api/caja?carrito=1')->json('caja.monto_esperado')); // 100 + 60 - 20
        $resumen = $this->getJson("/api/ventas-resumen?caja_id={$id}")->assertOk();
        $this->assertEquals(120, $resumen->json('total'));
        $this->assertEquals(140, $resumen->json('caja_efectivo'));

        $this->travelTo('2026-12-01 02:00:00');
        $this->putJson("/api/cajas/{$id}/cerrar", [])->assertStatus(422);
        $this->putJson("/api/cajas/{$id}/cerrar", ['monto_cierre' => 135, 'observacion' => 'faltó cambio'])->assertOk()
            ->assertJsonPath('estado', 'CERRADA')->assertJsonPath('diferencia', '-5.00')->assertJsonPath('usuario_cierre', 'VENDEDOR TENTÉ')
            ->assertJsonPath('por_producto.0.nombre', 'HAMBURGUESA SIMPLE')->assertJsonCount(1, 'movimientos');
        $this->putJson("/api/cajas/{$id}/cerrar", ['monto_cierre' => 1])->assertStatus(422);
        $this->vender()->assertStatus(422);
        $this->getJson('/api/caja?carrito=1')->assertJsonPath('caja', null)->assertJsonPath('ultima.monto_cierre', '135.00');
        $this->getJson('/api/cajas')->assertForbidden();

        // El turno siguiente vuelve a empezar en el pedido 1, aunque sea el mismo día calendario.
        $this->travelTo('2026-12-01 22:00:00');
        $this->postJson('/api/cajas', ['carrito' => 1, 'monto_apertura' => 135])->assertCreated();
        $this->assertSame(1, $this->vender()->assertCreated()->json('ticket'));

        Sanctum::actingAs($this->user('admin'));
        // El turno es del mes en que se abrió; la caja abierta se lista pero no suma en el resumen.
        $nov = $this->getJson('/api/cajas?mes=2026-11')->assertOk()->assertJsonCount(1, 'cajas')->assertJsonPath('resumen.cierres', 1);
        $this->assertEquals(120, $nov->json('resumen.ventas_total'));
        $this->assertEquals(-5, $nov->json('resumen.faltantes'));
        $dic = $this->getJson('/api/cajas')->assertOk()->assertJsonCount(1, 'cajas')->assertJsonPath('resumen.cierres', 0);
        $this->assertEquals(60, $dic->json('cajas.0.ventas_total'));
        $this->getJson("/api/cajas/{$id}")->assertOk()->assertJsonPath('numero', $nov->json('cajas.0.numero'));
        $this->getJson('/api/cajas?mes=xx')->assertStatus(422);
        $this->get('/api/cajas-exportar/excel?mes=2026-11')->assertOk();
        $this->get('/api/cajas-exportar/pdf?mes=2026-11')->assertOk();

        Sanctum::actingAs($this->user('cocinero'));
        $this->postJson('/api/cajas', ['monto_apertura' => 1])->assertForbidden();
    }

    public function test_vendor_cannot_see_reports_or_users(): void
    {
        Sanctum::actingAs($this->user('vendedor'));
        $this->getJson('/api/reportes')->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();
        $this->getJson('/api/dashboard')->assertForbidden();
    }

    public function test_clients_crud(): void
    {
        Sanctum::actingAs($this->user('vendedor'));
        $id = $this->postJson('/api/clientes', ['nombre' => 'carlos', 'documento' => '777'])->assertCreated()->json('id');
        $this->postJson('/api/clientes', ['nombre' => 'otro', 'documento' => '777'])->assertStatus(422);
        $this->putJson("/api/clientes/{$id}", ['nombre' => 'carlos rojas', 'documento' => '777'])->assertOk()->assertJsonPath('nombre', 'CARLOS ROJAS');
        $this->deleteJson("/api/clientes/{$id}")->assertForbidden();

        Sanctum::actingAs($this->user('admin'));
        $this->deleteJson('/api/clientes/'.Cliente::SIN_NOMBRE)->assertStatus(422);
        $this->deleteJson("/api/clientes/{$id}")->assertOk();
    }

    public function test_roles_assign_permissions_to_users(): void
    {
        Sanctum::actingAs($this->user('admin'));
        $roles = collect($this->getJson('/api/roles')->assertOk()->json())->keyBy('name');
        $this->assertSame(['Administrador', 'Vendedor', 'Cocinero'], $roles->keys()->all());

        $verCocina = Permission::where('name', 'Ver Cocina')->value('id');
        $role = $this->postJson('/api/roles', ['name' => 'Mesero', 'permissions' => [$verCocina]])->assertCreated()->json('id');
        $userId = $this->postJson('/api/users', ['name' => 'pedro', 'username' => 'pedro', 'password' => '123456', 'rol' => 'Mesero'])
            ->assertCreated()->json('id');
        $this->assertTrue(User::find($userId)->hasPermissionTo('Ver Cocina'));
        $this->assertFalse(User::find($userId)->hasPermissionTo('Crear Ventas'));

        $this->deleteJson("/api/roles/{$role}")->assertStatus(422);
        $this->deleteJson('/api/roles/'.$roles['Administrador']['id'])->assertStatus(422);
    }

    public function test_carritos_separan_ventas_cocina_y_reportes(): void
    {
        Sanctum::actingAs($this->user('admin'));
        $vendedor = $this->user('vendedor');
        $cocinero = $this->user('cocinero');
        $this->putJson("/api/users/{$vendedor->id}", ['carritos' => [1]])->assertOk()->assertJsonPath('carritos', [1]);
        $this->putJson("/api/users/{$vendedor->id}", ['carritos' => [99]])->assertStatus(422);
        $this->putJson("/api/users/{$cocinero->id}", ['carritos' => [1]])->assertOk();

        // El admin (todos los carritos) vende en Ricoza; el carrito sale de los platos.
        $otro = $this->venderRicoza()->assertCreated()->assertJsonPath('carrito', 2)->assertJsonPath('carrito_nombre', 'Ricoza')->assertJsonPath('ticket', 1)->json('id');
        $this->postJson('/api/movimientos', ['tipo' => 'EGRESO', 'concepto' => 'gas', 'monto' => 10, 'tipo_pago' => 'EFECTIVO', 'carrito' => 2])->assertCreated()->assertJsonPath('carrito_nombre', 'Ricoza');

        // El vendedor de Tenté sólo vende y ve lo de Tenté.
        Sanctum::actingAs($vendedor->fresh());
        $propia = $this->vender()->assertCreated()->assertJsonPath('carrito', 1)->assertJsonPath('ticket', 1)->json('id');
        $this->venderRicoza()->assertForbidden();
        $this->assertSame(['Tenté'], collect($this->getJson('/api/carritos?todos=1')->assertOk()->json())->pluck('nombre')->all());
        $this->assertSame([1], collect($this->getJson('/api/productos?per_page=0&carrito=2')->json('data'))->pluck('carrito')->unique()->all());
        $this->assertSame([$propia], collect($this->getJson('/api/ventas')->assertOk()->json('data'))->pluck('id')->all());
        $this->getJson('/api/ventas?carrito=2')->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/api/ventas/{$otro}")->assertForbidden();
        $this->assertEquals(60, $this->getJson('/api/ventas-resumen')->json('total'));
        $this->assertEquals(0, $this->getJson('/api/ventas-resumen')->json('egresos'));

        // La cocina de Tenté sólo ve y mueve sus pedidos.
        Sanctum::actingAs($cocinero->fresh());
        $this->assertSame([$propia], collect($this->getJson('/api/cocina')->json('pedidos'))->pluck('id')->all());
        $this->putJson("/api/ventas/{$otro}/cocina", ['estado_cocina' => 'LISTO'])->assertForbidden();
        $this->putJson("/api/ventas/{$propia}/cocina", ['estado_cocina' => 'LISTO'])->assertOk();

        // El admin ve todo y puede filtrar por carrito.
        Sanctum::actingAs($this->user('admin'));
        $this->getJson('/api/cocina')->assertJsonCount(2, 'pedidos');
        $this->getJson('/api/ventas?carrito=2')->assertJsonPath('total', 1);
        $report = $this->getJson('/api/reportes')->assertOk();
        $this->assertEquals(120, $report->json('resumen.total'));
        $this->assertSame(['Tenté', 'Ricoza'], collect($report->json('por_carrito'))->pluck('nombre')->all());
        $this->assertEquals(60, $this->getJson('/api/reportes?carrito=2')->json('resumen.total'));
        $this->assertEquals(10, $this->getJson('/api/reportes?carrito=2')->json('resumen.egresos'));
        $this->get('/api/reportes-exportar/excel?carrito=2')->assertOk();
        $this->get('/api/reportes-exportar/pdf?carrito=2')->assertOk();
    }

    public function test_a_sale_cannot_mix_or_mistake_carritos(): void
    {
        Sanctum::actingAs($this->user('admin'));
        $ricoza = $this->venderRicoza()->json('detalles.0.producto_id');
        $mixto = [['producto_id' => $ricoza, 'cantidad' => 1], ['producto_id' => $this->producto('TEN-001')->id, 'cantidad' => 1]];
        $this->vender(['detalles' => $mixto])->assertStatus(422);
        $this->vender(['carrito' => 2])->assertStatus(422); // Platos de Tenté con la pantalla de Ricoza.
        $this->assertSame(1, Venta::count());

        // Sin decir el carrito (app móvil) llega un solo menú, no los platos repetidos.
        $app = fn () => collect($this->getJson('/api/productos?per_page=500&disponibles=1')->json('data'))->pluck('carrito')->unique()->values()->all();
        $this->assertSame([1], $app());
        $this->user('vendedor')->carritos()->sync([2]);
        Sanctum::actingAs($this->user('vendedor'));
        $this->assertSame([2], $app());
        Sanctum::actingAs($this->user('admin'));

        // Desactivado, su menú deja de ofrecerse y no se puede vender.
        Carrito::find(2)->update(['activo' => false]);
        $this->venderRicoza()->assertStatus(422);
        $this->getJson('/api/productos?per_page=0&disponibles=1&carrito=2')->assertJsonPath('total', 0);
    }

    public function test_user_with_several_carritos(): void
    {
        $tercero = Carrito::create(['nombre' => 'Otro']);
        $vendedor = $this->user('vendedor');
        $vendedor->givePermissionTo('Registrar Movimientos');
        $vendedor->carritos()->sync([1, 2]);
        Sanctum::actingAs($vendedor);
        $this->vender()->assertCreated();
        $this->venderRicoza()->assertCreated();
        $this->getJson('/api/ventas')->assertJsonPath('total', 2);
        $this->getJson('/api/ventas?carrito=2')->assertJsonPath('total', 1);
        $this->getJson("/api/ventas?carrito={$tercero->id}")->assertJsonPath('total', 2); // No es suyo: se ignora.
        $this->getJson('/api/carritos')->assertJsonCount(2);
        $gasto = ['tipo' => 'EGRESO', 'concepto' => 'gas', 'monto' => 5, 'tipo_pago' => 'EFECTIVO'];
        $this->postJson('/api/movimientos', $gasto)->assertStatus(422);
        $this->postJson('/api/movimientos', [...$gasto, 'carrito' => $tercero->id])->assertForbidden();
        $this->postJson('/api/movimientos', [...$gasto, 'carrito' => 2])->assertCreated();
    }

    public function test_carritos_admin(): void
    {
        Sanctum::actingAs($this->user('vendedor'));
        $datos = ['nombre' => 'Postres', 'color' => '#112233', 'color_secundario' => '#445566'];
        $this->postJson('/api/carritos', $datos)->assertForbidden();

        Sanctum::actingAs($this->user('admin'));
        $id = $this->postJson('/api/carritos', $datos)->assertCreated()->assertJsonPath('activo', true)->json('id');
        $this->postJson('/api/carritos', $datos)->assertStatus(422);
        $this->putJson("/api/carritos/{$id}", [...$datos, 'color' => 'rojo'])->assertStatus(422);
        $this->putJson("/api/carritos/{$id}", [...$datos, 'activo' => false])->assertOk()->assertJsonPath('activo', false);

        $logo = $this->post("/api/carritos/{$id}/logo", ['logo' => UploadedFile::fake()->image('logo.png', 900, 300)])->assertOk()->json('logo');
        $this->assertFileExists(public_path('images/'.$logo));
        unlink(public_path('images/'.$logo));

        // Nace con el menú de Tenté, como platos propios.
        $menu = fn (int $c) => Producto::where('carrito', $c)->orderBy('orden')->get()->map->only(['nombre', 'categoria', 'precio_venta', 'foto'])->all();
        $this->assertCount(10, $menu($id));
        $this->assertSame($menu(1), $menu($id));
        $this->assertSame($menu(1), $menu(2)); // Ricoza lo recibe por migración.
        $this->producto('POS-001')->update(['precio_venta' => 99]);
        $this->assertEquals(30, $this->producto('TEN-001')->precio_venta);

        // Cambiar la foto de la copia no borra el archivo que sigue usando el original.
        $foto = 'productos/producto_test_compartida.webp';
        file_put_contents(public_path('images/'.$foto), 'x');
        Producto::whereIn('codigo', ['TEN-001', 'POS-001'])->update(['foto' => $foto]);
        $nueva = $this->post('/api/productos/'.$this->producto('POS-001')->id.'/foto', ['foto' => UploadedFile::fake()->image('a.png')])->assertOk()->json('foto');
        $this->assertFileExists(public_path('images/'.$foto));
        unlink(public_path('images/'.$foto));
        unlink(public_path('images/'.$nueva));

        $plato = $this->postJson('/api/productos', ['carrito' => $id, 'codigo' => 'pos-900', 'nombre' => 'flan', 'precio_venta' => 8])->assertCreated()->assertJsonPath('carrito', $id)->json('id');
        $this->deleteJson("/api/productos/{$plato}")->assertOk();
        // Con un usuario asignado tampoco: se quedaría sin restricción.
        $this->user('cocinero')->carritos()->sync([$id]);
        $this->deleteJson("/api/carritos/{$id}")->assertStatus(422);
        $this->user('cocinero')->carritos()->sync([]);
        $this->deleteJson("/api/carritos/{$id}")->assertOk();
        $this->assertCount(0, $menu($id));
        $this->deleteJson('/api/carritos/1')->assertStatus(422);

        // Sin indicar carrito, el plato es de Tenté.
        $this->postJson('/api/productos', ['codigo' => 'x-1', 'nombre' => 'x', 'precio_venta' => 8])->assertCreated()->assertJsonPath('carrito', 1);
    }
}
