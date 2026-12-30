<?php

namespace App\Services;

use App\Helpers\Helper;
use App\Models\TestType;
use Carbon\CarbonInterface;

/**
 * Says briefly what happened to a device after a check was answered.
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
     * Why a step has to be checked again. The day is enough here: the time is in
     * the history of the components.
     */
    public function forCheck(WorkflowCheckChange $change, TestType $item, bool $componentIsMissing): string
    {
        return $this->reason('component_check', ' ', $change, $item, $componentIsMissing);
    }

    /**
     * The same behind the name of the step, in so few words that it fits on one
     * line of a phone.
     */
    public function forCheckedStep(WorkflowCheckChange $change, TestType $item, bool $componentIsMissing): string
    {
        return $item->name . ': '
            . $this->reason('component_check_step', ', ', $change, $item, $componentIsMissing);
    }

    private function reason(
        string $texts,
        string $separator,
        WorkflowCheckChange $change,
        TestType $item,
        bool $componentIsMissing
    ): string {
        if ($change->isValueChange()) {
            return trans("tests.{$texts}_value", $this->values($change, $item));
        }

        $placedAt = $this->validity->placedAt($change->componentIds);
        $removedAt = $this->validity->removedAt($change->componentIds);
        $unlinked = $this->validity->namesOfUnlinked($item, $change->componentIds);
        $text = match (true) {
            $componentIsMissing => trans("tests.{$texts}_missing", [
                'date' => $this->date($this->validity->missingSince($change->componentIds, $item), 'date'),
            ]),
            $unlinked !== [] && $removedAt !== null => trans("tests.{$texts}_maybe_replaced", [
                'date' => $this->date($removedAt, 'date'),
                'names' => implode(', ', $unlinked),
            ]),
            $placedAt && $removedAt => trans("tests.{$texts}_replaced", [
                'date' => $this->date($placedAt->max($removedAt), 'date'),
            ]),
            $placedAt !== null => trans("tests.{$texts}_placed", ['date' => $this->date($placedAt, 'date')]),
            default => trans("tests.{$texts}_removed", ['date' => $this->date($removedAt, 'date')]),
        };

        return $change->before !== null && !$componentIsMissing
            ? $text . $separator . trans("tests.{$texts}_value", $this->values($change, $item))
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

    private function date(?CarbonInterface $date, string $type = 'datetime'): string
    {
        return (string) ($date ? Helper::getFormattedDateObject($date, $type, false) : trans('general.unknown'));
    }
}
