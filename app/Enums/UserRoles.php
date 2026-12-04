<?php

namespace App\Enums;

enum UserRoles: string
{
    // case NAMEINAPP = 'name-in-database';

    case SUPER = 'Superadmin';
    case ADMIN = 'Administrator';
    case EDITOR = 'Editor';
    case AGENT = 'State Agent';

    public function label(): string
    {
        return match ($this) {
            self::SUPER => 'Superadmins',
            self::ADMIN => 'Administrators',
            self::EDITOR => 'Editors',
            self::AGENT => 'State Agents',
        };
    }
}
