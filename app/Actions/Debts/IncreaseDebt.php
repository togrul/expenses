<?php

namespace App\Actions\Debts;

use App\Models\Debt;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IncreaseDebt
{
    public function __construct(public RecordDebtDisbursement $recordDebtDisbursement) {}

    /**
     * Borrow (or lend) more on an existing personal debt: the total grows, the
     * debt reopens and the extra money is written into the balance.
     */
    public function handle(Debt $debt, int $amount, CarbonInterface $occurredOn, bool $recordTransaction = true, ?string $note = null): Debt
    {
        if ($debt->isLoan()) {
            throw ValidationException::withMessages(['amount' => __('Bank kreditinin məbləği artırıla bilməz.')]);
        }

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Məbləğ müsbət olmalıdır.')]);
        }

        return DB::transaction(function () use ($debt, $amount, $occurredOn, $recordTransaction, $note): Debt {
            $debt->total_amount += $amount;
            $debt->save();

            if ($recordTransaction) {
                $this->recordDebtDisbursement->handle($debt, $amount, $occurredOn, $note);
            }

            $debt->syncClosedState();

            return $debt;
        });
    }
}
