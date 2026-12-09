<?php

namespace App\Enums;

enum UserRole: string
{
    case ADMIN = 'admin';
    case MANAGER = 'manager';
    case TECHNICIAN = 'technician';
    case CLIENT = 'client';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'Administrateur',
            self::MANAGER => 'Responsable support',
            self::TECHNICIAN => 'Technicien',
            self::CLIENT => 'Client',
        };
    }
}