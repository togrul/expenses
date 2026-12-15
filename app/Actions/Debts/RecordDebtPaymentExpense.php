<?php

namespace App\Actions\Debts;

use App\Actions\Categories\CreateDefaultCategories;
use App\Models\Category;
use App\Models\Debt;
use App\Models\DebtPayment;
use Illuminate\Support\Facades\DB;

class RecordDebtPaymentExpense
{
    /**
     * Write a paid installment into the ledger (dated on its payment date):
     * an expense when I repay, income when someone repays me.
     * Does nothing when it is unpaid or already recorded.
     */
    public function handle(DebtPayment $payment): bool
    {
        if (! $payment->isPaid() || $payment->transaction_id !== null) {
            return false;
        }

        $debt = $payment->debt;

        DB::transaction(function () use ($payment, $debt): void {
            $transaction = $debt->user->transactions()->create([
                'type' => $debt->direction->repaymentType(),
                'amount' => (int) $payment->paid_amount,
                'currency' => $debt->currency,
                'category_id' => CreateDefaultCategories::systemCategory($debt->user, $debt->isReceivable() ? Category::DebtCollectionKey : Category::DebtPaymentKey)->id,
                'occurred_on' => $payment->paid_at,
                'note' => match (true) {
                    $debt->isLoan() => __(':name — kredit ödənişi', ['name' => $debt->counterparty]),
                    $debt->isReceivable() => __(':name — borc qaytarıldı', ['name' => $debt->counterparty]),
                    default => __(':name — borc ödənişi', ['name' => $debt->counterparty]),
                },
                'source_type' => $payment->getMorphClass(),
                'source_id' => $payment->id,
            ]);

            $payment->forceFill(['transaction_id' => $transaction->id])->save();
        });

        return true;
    }

    /**
     * Record every paid-but-unrecorded installment of the given debts.
     *
     * @param  iterable<Debt>  $debts
     * @return int number of transactions created
     */
    public function forDebts(iterable $debts): int
    {
        $created = 0;

        foreach ($debts as $debt) {
            $debt->payments()
                ->whereNotNull('paid_at')
                ->whereNull('transaction_id')
                ->orderBy('paid_at')
                ->get()
                ->each(function (DebtPayment $payment) use ($debt, &$created): void {
                    $payment->setRelation('debt', $debt);
                    $created += (int) $this->handle($payment);
                });
        }

        return $created;
    }
}
