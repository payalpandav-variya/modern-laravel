<?php

namespace App\Enums;

/**
 * Enum representing reusable validation patterns used across the application.
 *
 * These patterns define allowed formats for specific fields and are part of
 * the domain validation rules.
 */
enum ValidationPatterns: string
{
    /**
     * Allowed characters for name-like fields (e.g., first name, last name,
     * business name, merchant name, customer name, etc.).
     *
     * Permits letters, numbers, spaces, hyphens, underscores, and hashes.
     */
    case ALLOWED_CHARACTERS_FOR_NAME = '/^[\w\s\-_#]+$/';
}
