<?php

namespace App\Services;

/**
 * What changed on a device after a check was answered.
 */
final class WorkflowCheckChange
{
    /**
     * @param array<int, int> $componentIds Parts that were taken out or placed since the answer.
     * @param array<int, int> $standIns Parts that are inside now and that the step is about, although nothing links them to it.
     */
    public function __construct(
        public readonly string $reason,
        public readonly array $componentIds = [],
        public readonly ?string $before = null,
        public readonly ?string $after = null,
        public readonly array $standIns = []
    ) {
    }

    public function isComponentChange(): bool
    {
        return $this->reason === WorkflowCheckValidity::CHANGED_COMPONENT;
    }

    public function isValueChange(): bool
    {
        return $this->reason === WorkflowCheckValidity::CHANGED_VALUE;
    }

    /**
     * One step can be part of several finished workflows, each with its own
     * answer. Together they describe one change.
     */
    public function mergedWith(self $other): self
    {
        $main = $this->isComponentChange() || ! $other->isComponentChange() ? $this : $other;

        return new self(
            $main->reason,
            array_values(array_unique([...$this->componentIds, ...$other->componentIds])),
            $main->before,
            $main->after,
            array_values(array_unique([...$this->standIns, ...$other->standIns]))
        );
    }
}
