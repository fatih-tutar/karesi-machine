<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountingEntry;
use App\Models\Project;
use App\Services\TcmbExchangeRate;
use App\Support\ChartExpenseTotals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function __construct(private readonly TcmbExchangeRate $rates) {}

    public function index(): View
    {
        $sumFor = fn (int $type) => fn ($q) => $q->where('is_deleted', false)->where('type', $type);

        $projects = Project::active()
            ->withSum(['accountingEntries as incoming' => $sumFor(AccountingEntry::TYPE_INCOME)], 'amount_try')
            ->withSum(['accountingEntries as outgoing' => $sumFor(AccountingEntry::TYPE_EXPENSE)], 'amount_try')
            ->withSum(['accountingEntries as incoming_usd' => $sumFor(AccountingEntry::TYPE_INCOME)], 'amount_usd')
            ->withSum(['accountingEntries as outgoing_usd' => $sumFor(AccountingEntry::TYPE_EXPENSE)], 'amount_usd')
            ->orderByDesc('recorded_on')
            ->orderByDesc('id')
            ->get();

        $initialCosts = [];
        foreach (ChartExpenseTotals::countableExpenses($projects->pluck('id')->all()) as $entry) {
            $initialCosts[$entry->project_id] ??= ['try' => 0.0, 'usd' => 0.0];
            $initialCosts[$entry->project_id]['try'] += (float) $entry->amount_try;
            $initialCosts[$entry->project_id]['usd'] += (float) $entry->amount_usd;
        }

        $rows = $projects->map(function (Project $project) use ($initialCosts) {
            $incoming = (float) $project->incoming;
            $outgoing = (float) $project->outgoing;
            $incomingUsd = (float) $project->incoming_usd;
            $outgoingUsd = (float) $project->outgoing_usd;
            $initialTry = (float) ($initialCosts[$project->id]['try'] ?? 0);
            $initialUsd = (float) ($initialCosts[$project->id]['usd'] ?? 0);
            $sales = $project->salesForProfit($incoming);
            $salesUsd = $project->salesUsdForProfit($sales, $incomingUsd, $initialTry, $initialUsd, $incoming);
            $profit = $sales - $initialTry;
            $profitUsd = $salesUsd - $initialUsd;

            return (object) [
                'project' => $project,
                'incoming' => $incoming,
                'outgoing' => $outgoing,
                'incoming_usd' => $incomingUsd,
                'outgoing_usd' => $outgoingUsd,
                'initial_cost' => $initialTry,
                'initial_cost_usd' => $initialUsd,
                'sales' => $sales,
                'sales_usd' => $salesUsd,
                'profit' => $profit,
                'profit_usd' => $profitUsd,
                'profit_percent' => $initialTry > 0 ? ($profit / $initialTry) * 100 : null,
            ];
        });

        $chartRows = $rows
            ->filter(fn ($r) => $r->project->show_in_profit_chart && $r->initial_cost > 0 && $r->sales > 0)
            ->reverse()
            ->values();

        return view('admin.projects.index', [
            'rows' => $rows,
            'profitChartLabels' => $chartRows->map(fn ($r) => $r->project->name)->all(),
            'profitChartValues' => $chartRows->map(fn ($r) => round($r->profit_percent, 2))->all(),
            'profitChartOutgoing' => $chartRows->map(fn ($r) => round($r->initial_cost, 2))->all(),
            'profitChartIncoming' => $chartRows->map(fn ($r) => round($r->sales, 2))->all(),
        ]);
    }

    public function show(Project $project): View
    {
        abort_if($project->is_deleted, 404);

        $entries = AccountingEntry::active()
            ->where('project_id', $project->id)
            ->with(['material:id,name', 'company:id,name'])
            ->orderByDesc('recorded_on')
            ->orderByDesc('id')
            ->get();

        $outgoing = (float) $entries->where('type', AccountingEntry::TYPE_EXPENSE)->sum('amount_try');
        $outgoingUsd = (float) $entries->where('type', AccountingEntry::TYPE_EXPENSE)->sum('amount_usd');
        $incoming = (float) $entries->where('type', AccountingEntry::TYPE_INCOME)->sum('amount_try');
        $incomingUsd = (float) $entries->where('type', AccountingEntry::TYPE_INCOME)->sum('amount_usd');

        $initialTry = 0.0;
        $initialUsd = 0.0;
        foreach (ChartExpenseTotals::countableExpenses([$project->id]) as $entry) {
            $initialTry += (float) $entry->amount_try;
            $initialUsd += (float) $entry->amount_usd;
        }

        $sales = $project->salesForProfit($incoming);
        $salesUsd = $project->salesUsdForProfit($sales, $incomingUsd, $initialTry, $initialUsd, $incoming);
        $profit = $sales - $initialTry;

        $otherProjects = Project::active()
            ->where('id', '!=', $project->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin.projects.show', [
            'project' => $project,
            'entries' => $entries,
            'otherProjects' => $otherProjects,
            'outgoing' => $outgoing,
            'outgoingUsd' => $outgoingUsd,
            'incoming' => $incoming,
            'incomingUsd' => $incomingUsd,
            'initialCost' => $initialTry,
            'initialCostUsd' => $initialUsd,
            'sales' => $sales,
            'salesUsd' => $salesUsd,
            'profit' => $profit,
            'profitUsd' => $salesUsd - $initialUsd,
            'profitPercent' => $initialTry > 0 ? ($profit / $initialTry) * 100 : null,
            ...AccountingController::selectLists(),
        ]);
    }

    public function reassignEntries(Request $request, Project $project): RedirectResponse
    {
        abort_if($project->is_deleted, 404);

        $data = $request->validate([
            'entry_ids' => ['required', 'array', 'min:1'],
            'entry_ids.*' => ['integer', 'distinct'],
            'target_project_id' => [
                'required',
                'integer',
                'not_in:'.$project->id,
                'exists:projects,id',
            ],
        ]);

        $target = Project::query()->findOrFail($data['target_project_id']);
        abort_if($target->is_deleted, 422);

        $updated = AccountingEntry::active()
            ->where('project_id', $project->id)
            ->whereIn('id', $data['entry_ids'])
            ->update(['project_id' => $target->id]);

        return redirect()
            ->route('projects.show', $project)
            ->with('status', "{$updated} kayıt «{$target->name}» projesine taşındı.");
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        Project::create([
            'name' => $data['name'],
            'recorded_on' => now()->toDateString(),
            'is_deleted' => false,
        ]);

        return redirect()->route('projects.index')->with('status', 'Proje eklendi.');
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'recorded_on' => ['required', 'date'],
            'sale_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $saleAmount = $data['sale_amount'] !== null && $data['sale_amount'] !== ''
            ? $data['sale_amount']
            : null;
        $saleAmountUsd = null;

        if ($saleAmount !== null) {
            $rate = $this->rates->getUsdRate($data['recorded_on']);
            $saleAmountUsd = $rate ? round(((float) $saleAmount) / $rate, 2) : null;
        }

        $project->update([
            'name' => $data['name'],
            'recorded_on' => $data['recorded_on'],
            'sale_amount' => $saleAmount,
            'sale_amount_usd' => $saleAmountUsd,
            'include_in_reports' => $request->boolean('include_in_reports'),
            'show_in_profit_chart' => $request->boolean('show_in_profit_chart'),
            'is_sold' => $request->boolean('is_sold'),
        ]);

        return redirect()->route('projects.index')->with('status', 'Proje güncellendi.');
    }

    public function destroy(Project $project): RedirectResponse
    {
        $project->softDeleteFlag();

        return redirect()->route('projects.index')->with('status', 'Proje silindi.');
    }
}
