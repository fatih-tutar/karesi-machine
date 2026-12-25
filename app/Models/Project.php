<?php

namespace App\Models;

use App\Models\Concerns\HasIsDeletedFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasIsDeletedFlag;

    protected $fillable = [
        'id',
        'name',
        'recorded_on',
        'include_in_reports',
        'show_in_profit_chart',
        'is_sold',
        'sale_amount',
        'sale_amount_usd',
        'is_deleted',
    ];

    protected function casts(): array
    {
        return [
            'recorded_on' => 'date',
            'include_in_reports' => 'boolean',
            'show_in_profit_chart' => 'boolean',
            'is_sold' => 'boolean',
            'sale_amount' => 'decimal:2',
            'sale_amount_usd' => 'decimal:2',
            'is_deleted' => 'boolean',
        ];
    }

    /**
     * Agreed sale price when set; otherwise sum of income entries.
     */
    public function salesForProfit(float $incomingPayments): float
    {
        return $this->sale_amount !== null
            ? (float) $this->sale_amount
            : $incomingPayments;
    }

    public function salesUsdForProfit(float $saleTry, float $incomingUsd, float $costTry, float $costUsd, float $incomingTry): float
    {
        if ($this->sale_amount === null) {
            return $incomingUsd;
        }

        if ($this->sale_amount_usd !== null) {
            return (float) $this->sale_amount_usd;
        }

        if ($costTry > 0 && $costUsd > 0) {
            return round($saleTry / ($costTry / $costUsd), 2);
        }

        if ($incomingTry > 0 && $incomingUsd > 0) {
            return round($saleTry / ($incomingTry / $incomingUsd), 2);
        }

        return 0.0;
    }

    public function accountingEntries(): HasMany
    {
        return $this->hasMany(AccountingEntry::class);
    }
}
