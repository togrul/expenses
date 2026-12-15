<?php

namespace App\Actions\Debts;

use App\Models\Debt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateDebt
{
    public function __construct(public RecordDebtDisbursement $recordDebtDisbursement) {}

    /**
     * @param  array{counterparty: string, title?: string|null, total_amount: int, started_on?: string|null, due_on?: string|null, note?: string|null}  $data
     */
    public function handle(Debt $debt, array $data): Debt
    {
        if ($data['total_amount'] < $debt->paidTotal()) {
            throw ValidationException::withMessages([
                'total_amount' => __('Ümumi məbləğ artıq ödənilmiş məbləğdən az ola bilməz.'),
            ]);
        }

        return DB::transaction(function () use ($debt, $data): Debt {
            $previousAmount = $debt->total_amount;

            $debt->update($data);
            $this->recordDebtDisbursement->sync($debt, $previousAmount);
            $debt->syncClosedState();

            return $debt;
        });
    }
}
