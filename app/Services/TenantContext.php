<?php

namespace App\Services;

use App\Models\Business;

class TenantContext
{
    private ?int $businessId = null;

    private ?Business $business = null;

    /**
     * Set the current tenant business ID.
     */
    public function set(?int $id): void
    {
        if ($id === null) {
            $this->clear();

            return;
        }

        if ($this->businessId !== $id) {
            $this->businessId = $id;
            $this->business = null;
        }
    }

    /**
     * Get the current tenant business ID.
     */
    public function id(): ?int
    {
        return $this->businessId;
    }

    /**
     * Get the current tenant Business model if available.
     */
    public function business(): ?Business
    {
        if ($this->businessId === null) {
            return null;
        }

        if ($this->business === null || $this->business->id !== $this->businessId) {
            $this->business = Business::find($this->businessId);
        }

        return $this->business;
    }

    /**
     * Clear the current tenant context.
     */
    public function clear(): void
    {
        $this->businessId = null;
        $this->business = null;
    }
}
