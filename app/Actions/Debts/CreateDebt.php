<?php

namespace App\Actions\Debts;

use App\Enums\DebtDirection;
use App\Models\Debt;
use App\Models\User;
use App\Support\Preferences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateDebt
{
    public function __construct(public RecordDebtDisbursement $recordDebtDisbursement) {}

    /**
     * Create a personal debt. With record_disbursement the money that changed hands
     * is written into the balance right away (income when borrowed, expense when lent).
     *
     * @param  array{counterparty: string, title?: string|null, total_amount: int, started_on?: string|null, due_on?: string|null, note?: string|null, direction?: string, record_disbursement?: bool}  $data
     */
    public function handle(User $user, array $data): Debt
    {
        return DB::transaction(function () use ($user, $data): Debt {
            $debt = $user->debts()->create([
                'direction' => DebtDirection::IOwe->value,
                ...Arr::except($data, ['record_disbursement']),
                'currency' => Preferences::currency($user),
            ]);

            if ($data['record_disbursement'] ?? false) {
                $this->recordDebtDisbursement->handle(
                    $debt,
                    $debt->total_amount,
                    CarbonImmutable::parse($data['started_on'] ?? today()),
                );
            }

            return $debt;
        });
    }
}
