<?php

namespace App\Support;

use App\Models\User;

/**
 * El plazo de crédito de un cliente existente solo lo cambian las personas con
 * este permiso (asignado directo al usuario, no por rol). Se revisa con
 * hasPermissionTo para que el bypass de super-admin (Gate::before) no aplique.
 * Al crear el cliente el campo sigue libre.
 */
final class ClientCreditTermPermission
{
    public const EDIT = 'client credit_term edit';

    /** Usuarios a los que la migración les da el permiso. */
    public const USERS = [
        'coordinadora.comercial@finearom.com',
        'monica.castano@finearom.com',
    ];

    public static function allows(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->hasPermissionTo(self::EDIT);
        } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist) {
            return false;
        }
    }
}
