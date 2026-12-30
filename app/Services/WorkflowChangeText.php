<?php

namespace App\Services;

use App\Helpers\Helper;
use App\Models\TestType;
use Carbon\CarbonInterface;

/**
 * Says in one sentence what happened to a device after a check was answered.
 */
class WorkflowChangeText
{
    private readonly WorkflowCheckValidity $validity;

    /**
     * @param array<string, mixed> $definition
     */
    public function __construct(
        private readonly WorkflowRunDefinitionService $definitions,
        private readonly array $definition
    ) {
        $this->validity = $definition['validity'];
    }

    /**
     * Why a step has to be checked again.
     */
    public function forCheck(WorkflowCheckChange $change, TestType $item, bool $componentIsMissing): string
    {
        if ($change->isValueChange()) {
            return trans('tests.component_check_value', $this->values($change, $item));
        }

        $placedAt = $this->validity->placedAt($change->componentIds);
        $removedAt = $this->validity->removedAt($change->componentIds);
        $unlinked = $this->validity->namesOfUnlinked($item, $change->componentIds);
        $text = match (true) {
            $componentIsMissing => trans('tests.component_check_missing', [
                'date' => $this->date($this->validity->missingSince($change->componentIds, $item)),
            ]),
            $unlinked !== [] && $removedAt !== null => trans('tests.component_check_maybe_replaced', [
                'date' => $this->date($removedAt),
                'names' => implode(', ', $unlinked),
            ]),
            $placedAt && $removedAt => trans('tests.component_check_replaced', [
                'date' => $this->date($placedAt->max($removedAt)),
            ]),
            $placedAt !== null => trans('tests.component_check_placed', ['date' => $this->date($placedAt)]),
            default => trans('tests.component_check_removed', ['date' => $this->date($removedAt)]),
        };

        return $change->before !== null && !$componentIsMissing
            ? $text . ' ' . trans('tests.component_check_value', $this->values($change, $item))
            : $text;
    }

    /**
     * What the answer on a line that was already filled in is about.
     */
    public function forLine(WorkflowCheckChange $change, TestType $item): string
    {
        if ($change->isValueChange()) {
            return trans('tests.line_value_changed', $this->values($change, $item));
        }

        $removedAt = $this->validity->removedAt($change->componentIds);
        // Only what is known to belong to the step is called a replacement.
        $placedAt = $this->validity->placedAt($removedAt
            ? $this->validity->belongingTo($item, $change->componentIds)
            : $change->componentIds);

        return match (true) {
            $placedAt && $removedAt => trans('tests.line_component_replaced', [
                'date' => $this->date($this->validity->replacedAt($change->componentIds, $item)),
            ]),
            $placedAt !== null => trans('tests.line_component_placed', ['date' => $this->date($placedAt)]),
            default => trans('tests.line_component_removed', ['date' => $this->date($removedAt)]),
        };
    }

    /**
     * @return array{before: string, after: string}
     */
    private function values(WorkflowCheckChange $change, TestType $item): array
    {
        $attribute = $this->definitions->attributeFor($item, $this->definition);
        $format = fn (?string $value): string => (string) $value === ''
            ? trans('tests.value_empty')
            : (string) ($attribute?->formatted($value) ?? $value);

        return ['before' => $format($change->before), 'after' => $format($change->after)];
    }

    private function date(?CarbonInterface $date): string
    {
        return (string) ($date ? Helper::getFormattedDateObject($date, 'datetime', false) : trans('general.unknown'));
    }
}
