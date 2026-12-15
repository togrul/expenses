<?php

namespace App\Actions\Debts;

use App\Models\Debt;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class DeleteDebt
{
    /**
     * Soft delete the debt together with every transaction created from it:
     * the money received / lent and the repayments.
     */
    public function handle(Debt $debt): void
    {
        DB::transaction(function () use ($debt): void {
            Transaction::query()
                ->whereIn('id', $debt->payments()->whereNotNull('transaction_id')->select('transaction_id'))
                ->delete();

            $debt->disbursements()->delete();

            $debt->delete();
        });
    }
}
