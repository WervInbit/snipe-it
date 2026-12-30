<?php

namespace App\Services\Components;

use App\Models\ComponentDefinition;
use App\Models\ComponentInstance;
use App\Models\ModelNumberComponentTemplate;
use Illuminate\Support\Collection;

class AssetComponentRosterRow
{
    public function __construct(
        public readonly string $classification,
        public readonly string $label,
        public readonly string $name,
        public readonly ?ModelNumberComponentTemplate $template = null,
        public readonly ?ComponentInstance $component = null,
        public readonly ?string $installedAs = null,
        public readonly bool $tracked = false,
        public readonly int $quantity = 1,
    ) {
    }

    public function isExpected(): bool
    {
        return in_array($this->classification, ['expected', 'expected_tracked'], true);
    }

    public function isTrackedExpected(): bool
    {
        return $this->classification === 'expected_tracked';
    }

    public function isExtra(): bool
    {
        return $this->classification === 'extra';
    }

    public function isCustom(): bool
    {
        return $this->classification === 'custom';
    }

    public function isRemoved(): bool
    {
        return $this->classification === 'removed';
    }

    /**
     * What this component is and what is still built into it.
     *
     * @return Collection<int, ComponentDefinition>
     */
    public function definitions(): Collection
    {
        $definition = $this->component?->componentDefinition ?? $this->template?->componentDefinition;

        return $definition?->withBuiltInParts($this->component?->expectedSubcomponentStates ?? collect())
            ?? collect();
    }

    public function displayName(): string
    {
        $quantity = max(1, $this->quantity);

        if ($quantity === 1) {
            return $this->name;
        }

        return $this->name . ' x' . $quantity;
    }
}
