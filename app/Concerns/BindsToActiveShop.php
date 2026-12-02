<?php

namespace App\Concerns;

trait BindsToActiveShop
{
    /**
     * Standalone customer links must stop resolving when their shop is deleted.
     */
    public function resolveRouteBinding(mixed $value, mixed $field = null): ?static
    {
        return $this->newQuery()
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->has('team')
            ->first();
    }
}
