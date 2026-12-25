<?php

namespace App\Concerns;

/**
 * Buttons for list fields in a Livewire form. The order of the list becomes the saved order.
 */
trait EditsLists
{
    public function removeRow(string $list, int $index): void
    {
        $this->changeList($list, function (array $rows) use ($index): array {
            unset($rows[$index]);

            return $rows;
        });
    }

    public function moveRowUp(string $list, int $index): void
    {
        $this->changeList($list, function (array $rows) use ($index): array {
            if (isset($rows[$index], $rows[$index - 1])) {
                [$rows[$index - 1], $rows[$index]] = [$rows[$index], $rows[$index - 1]];
            }

            return $rows;
        });
    }

    /**
     * @param  callable(array<int, mixed>): array<int, mixed>  $change
     */
    private function changeList(string $list, callable $change): void
    {
        abort_unless(in_array($list, ['rows', 'windows', 'groupIds'], true) && property_exists($this, $list), 404);

        $this->{$list} = array_values($change($this->{$list}));

        // Errors are stored by row number, so they would point at the wrong row now.
        $this->resetErrorBag();
    }
}
