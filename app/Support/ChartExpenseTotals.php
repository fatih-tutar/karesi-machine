<?php

namespace App\Support;

use App\Models\AccountingEntry;
use Illuminate\Support\Collection;

class ChartExpenseTotals
{
    /**
     * Cost-chart expenses: keep the first purchase of each material in a project.
     * Later replacements of the same material in that project are ignored.
     * Expenses without a material are all kept.
     *
     * @param  list<int>|null  $projectIds
     * @return Collection<int, AccountingEntry>
     */
    public static function countableExpenses(?array $projectIds = null): Collection
    {
        $entries = AccountingEntry::active()
            ->where('type', AccountingEntry::TYPE_EXPENSE)
            ->when($projectIds !== null, fn ($q) => $q->whereIn('project_id', $projectIds))
            ->orderBy('recorded_on')
            ->orderBy('id')
            ->get(['id', 'project_id', 'material_id', 'amount_try', 'amount_usd', 'recorded_on']);

        $seen = [];
        $kept = collect();

        foreach ($entries as $entry) {
            if (! $entry->project_id) {
                continue;
            }

            if ($entry->material_id) {
                $key = $entry->project_id.':'.$entry->material_id;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
            }

            $kept->push($entry);
        }

        return $kept;
    }
}
