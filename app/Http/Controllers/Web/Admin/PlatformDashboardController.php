<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Platform\PlanUsage;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** ADM dashboard: clients by situation, subscriptions ending soon, AI use per client. */
class PlatformDashboardController extends Controller
{
    public function __invoke(PlanUsage $usage): View
    {
        $tenants = Tenant::query()->orderBy('legal_name')->get();
        $today = Carbon::today();
        $days = (int) config('equilibra.platform.expiring_days', 30);

        $byStatus = collect(SubscriptionStatus::cases())
            ->mapWithKeys(fn (SubscriptionStatus $s) => [$s->value => $tenants->filter(fn (Tenant $t) => $t->subscriptionStatus($today) === $s)->count()]);

        $expiring = $tenants
            ->filter(fn (Tenant $t) => ! $t->subscriptionStatus($today)->isReadOnly() && $t->subscription_ends_on !== null
                && $t->subscription_ends_on->between($today, $today->copy()->addDays($days)))
            ->sortBy(fn (Tenant $t) => $t->subscription_ends_on)
            ->values();

        $ids = $tenants->pluck('id')->all();
        $month = $usage->aiCosts($ids, $today->copy()->startOfMonth(), $today->copy()->endOfMonth()->endOfDay());
        $previous = $usage->aiCosts($ids, $today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->endOfDay());

        $ai = $tenants
            ->map(fn (Tenant $t) => ['tenant' => $t, 'month' => $month[$t->id] ?? '0.0000', 'previous' => $previous[$t->id] ?? '0.0000'])
            ->filter(fn ($row) => bccomp($row['month'], '0', 4) > 0 || bccomp($row['previous'], '0', 4) > 0)
            ->sort(fn ($a, $b) => bccomp($b['month'], $a['month'], 4))
            ->values();

        return view('web.admin.dashboard', [
            'total' => $tenants->count(),
            'byStatus' => $byStatus,
            'expiring' => $expiring,
            'expiringDays' => $days,
            'ai' => $ai,
            'aiMonthTotal' => array_reduce($month, fn ($c, $v) => bcadd($c, $v, 4), '0.0000'),
            'aiPreviousTotal' => array_reduce($previous, fn ($c, $v) => bcadd($c, $v, 4), '0.0000'),
            'monthLabel' => $today->locale('pt_BR')->translatedFormat('F/Y'),
            'previousLabel' => $today->copy()->subMonthNoOverflow()->locale('pt_BR')->translatedFormat('F/Y'),
        ]);
    }
}
