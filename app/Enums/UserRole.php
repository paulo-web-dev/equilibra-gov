<?php

namespace App\Enums;

enum UserRole: string
{
    case User = 'usuario';

    /** Edits the global tax and municipal parameters. */
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::User => 'Usuário',
            self::Admin => 'Administrador',
        };
    }
}
