<?php

use App\Models\User;
use App\Support\ClientCreditTermPermission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Solo coordinadora comercial y Mónica Castaño pueden cambiar el plazo de
 * crédito de un cliente existente. El permiso va directo a sus usuarios.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::firstOrCreate(['name' => ClientCreditTermPermission::EDIT, 'guard_name' => 'web']);

        foreach (ClientCreditTermPermission::USERS as $email) {
            $user = User::where('email', $email)->first();
            if (! $user) {
                Log::warning("Permiso de plazo de crédito: no existe el usuario {$email}");
                continue;
            }
            $user->givePermissionTo($permission);
            Cache::forget("user.{$user->id}.permissions");
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::where('name', ClientCreditTermPermission::EDIT)->where('guard_name', 'web')->first();
        if ($permission) {
            foreach ($permission->users()->pluck('id') as $id) {
                Cache::forget("user.{$id}.permissions");
            }
            $permission->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
