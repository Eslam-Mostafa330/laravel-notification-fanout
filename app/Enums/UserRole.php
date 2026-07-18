<?php

namespace App\Enums;

enum UserRole: int
{
    case ADMIN = 1;
    case STUDENT = 2;

    /**
     * Get the default user role (STUDENT)
     */
    public static function default(): self
    {
        return self::STUDENT;
    }

    /**
     * Get all the possible values as an array
     */
    public static function values(): array
    {
        return [
            self::ADMIN->value,
            self::STUDENT->value,
        ];
    }
}