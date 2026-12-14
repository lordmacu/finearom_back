<?php

namespace Tests\Feature\Clients;

use App\Http\Requests\Client\ClientUpdateRequest;
use App\Models\User;
use App\Support\ClientCreditTermPermission;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Solo quien tiene `client credit_term edit` cambia el plazo de crédito de un
 * cliente existente. Esquema mínimo en sqlite en memoria (no hay .env.testing).
 */
class ClientCreditTermPermissionTest extends TestCase
{
    private User $user;
    private int $clientId;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        $this->buildSchema();

        $this->user = User::create(['name' => 'Tester', 'email' => 'tester@finearom.co', 'password' => bcrypt('x')]);
        $this->clientId = DB::table('clients')->insertGetId([
            'client_name' => 'Cliente', 'nit' => '900', 'email' => 'c@x.co', 'credit_term' => 30,
        ]);

        // Ruta de prueba que solo ejecuta la validación del Form Request real
        Route::put('/_test/clients/{clientId}', fn (ClientUpdateRequest $r) => response()->json(['ok' => true]))
            ->middleware('auth:sanctum');

        $this->actingAs($this->user, 'sanctum');
    }

    private function enviar(mixed $plazo)
    {
        return $this->putJson("/_test/clients/{$this->clientId}", ['client_name' => 'Cliente', 'credit_term' => $plazo]);
    }

    public function test_sin_permiso_no_puede_cambiar_el_plazo(): void
    {
        $this->enviar(60)->assertStatus(422)->assertJsonValidationErrors('credit_term');
    }

    public function test_sin_permiso_puede_guardar_el_cliente_con_el_mismo_plazo(): void
    {
        $this->enviar(30)->assertOk();
        $this->enviar('30')->assertOk();
    }

    public function test_con_permiso_puede_cambiar_el_plazo(): void
    {
        $this->user->givePermissionTo(Permission::firstOrCreate(['name' => ClientCreditTermPermission::EDIT, 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->enviar(60)->assertOk();
    }

    public function test_super_admin_sin_el_permiso_no_puede_cambiarlo(): void
    {
        Permission::firstOrCreate(['name' => ClientCreditTermPermission::EDIT, 'guard_name' => 'web']);
        $this->user->assignRole(Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->enviar(60)->assertStatus(422);
    }

    private function buildSchema(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->string('password');
            $t->rememberToken(); $t->timestamps();
        });
        Schema::create('clients', function (Blueprint $t) {
            $t->id(); $t->string('client_name'); $t->string('nit')->nullable(); $t->string('email')->nullable();
            $t->integer('credit_term')->nullable();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('guard_name'); $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('guard_name'); $t->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id');
        });
    }
}
