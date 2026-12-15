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

    public function accountingEntries(): HasMany
    {
        return $this->hasMany(AccountingEntry::class);
    }
}
