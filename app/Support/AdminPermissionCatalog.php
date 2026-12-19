<?php

namespace App\\Support;

/**
 * Source de vérité du catalogue des permissions administratives.
 *
 * Ce catalogue ne remplace pas les affectations en base : il définit les
 * permissions connues et celles qui peuvent être attribuées par l'interface.
 */
final class AdminPermissionCatalog
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return (array) config('admin_permissions.permissions', []);
    }

    public static function contains(string $name): bool
    {
        return array_key_exists($name, self::all());
    }

    /**
     * @param array<int, string> $names
     */
    public static function containsAll(array $names): bool
    {
        $known = self::all();

        foreach ($names as $name) {
            if (!is_string($name) || !array_key_exists($name, $known)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function assignable(): array
    {
        return array_filter(
            self::all(),
            static fn (array $definition): bool => ($definition['assignable'] ?? false) === true,
        );
    }

    /**
     * @return array<int, string>
     */
    public static function assignableNames(): array
    {
        return array_keys(self::assignable());
    }
}
