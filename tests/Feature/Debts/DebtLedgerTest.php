<?php

use App\Actions\Categories\CreateDefaultCategories;
use App\Actions\Debts\DeleteDebt;
use App\Actions\Debts\IncreaseDebt;
use App\Actions\Debts\PayDebtPayment;
use App\Actions\Debts\RecordDebtDisbursement;
use App\Enums\DebtDirection;
use App\Enums\TransactionType;
use App\Models\Category;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\Transaction;
use App\Models\User;
use App\Services\StatsService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('borrowing money writes it into the balance as debt income', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::debts.form')
        ->set('counterparty', 'Elvin')
        ->set('totalAmount', '500')
        ->set('startedOn', '2026-12-01')
        ->call('save')
        ->assertHasNoErrors();

    $debt = Debt::sole();
    $transaction = Transaction::sole();

    expect($debt->direction)->toBe(DebtDirection::IOwe)
        ->and($transaction)
        ->type->toBe(TransactionType::Income)
        ->amount->toBe(50000)
        ->occurred_on->toDateString()->toBe('2026-12-01')
        ->source_type->toBe('debt')
        ->source_id->toBe($debt->id)
        ->and($transaction->category->system_key)->toBe(Category::DebtReceivedKey)
        ->and($transaction->isDebtFlow())->toBeTrue();
});

test('lending money is an expense and its repayments come back as income', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::debts.form')
        ->set('direction', 'owed_to_me')
        ->set('counterparty', 'Rəşad')
        ->set('totalAmount', '300')
        ->call('save')
        ->assertHasNoErrors();

    $debt = Debt::sole();
    $lent = Transaction::sole();
    $payment = DebtPayment::factory()->for($debt)->create(['amount' => 30000]);

    app(PayDebtPayment::class)->handle($payment, 30000, CarbonImmutable::today());

    $repaid = Transaction::query()->where('source_type', 'debt_payment')->sole();

    expect($debt->direction)->toBe(DebtDirection::OwedToMe)
        ->and($lent->type)->toBe(TransactionType::Expense)
        ->and($lent->category->system_key)->toBe(Category::DebtLentKey)
        ->and($repaid->type)->toBe(TransactionType::Income)
        ->and($repaid->category->system_key)->toBe(Category::DebtCollectionKey)
        ->and($repaid->sourceLabel())->toBe('Borc qaytarıldı: Rəşad');
});

test('a debt can be added without touching the balance', function () {
    Livewire::actingAs(User::factory()->create())
        ->test('pages::debts.form')
        ->set('counterparty', 'Elvin')
        ->set('totalAmount', '500')
        ->set('recordDisbursement', false)
        ->call('save')
        ->assertHasNoErrors();

    expect(Debt::count())->toBe(1)
        ->and(Transaction::count())->toBe(0);
});

test('a new loan is not added to the balance unless asked', function () {
    $user = User::factory()->create();

    $component = Livewire::actingAs($user)->test('pages::debts.form', ['kind' => 'loan'])
        ->set('kind', 'loan')
        ->set('counterparty', 'Kapital Bank')
        ->set('totalAmount', '1000')
        ->set('interestRate', '12')
        ->set('termMonths', 6)
        ->set('firstDueOn', '2027-01-15');

    expect($component->get('recordDisbursement'))->toBeFalse();

    $component->set('recordDisbursement', true)->call('save')->assertHasNoErrors();

    expect(Transaction::sole())
        ->type->toBe(TransactionType::Income)
        ->amount->toBe(100000)
        ->source_type->toBe('debt');
});

test('borrowing more raises the total, reopens the debt and writes the extra income', function () {
    $debt = Debt::factory()->create(['total_amount' => 10000, 'closed_at' => now()]);

    app(IncreaseDebt::class)->handle($debt, 5000, CarbonImmutable::parse('2026-12-10'));

    expect($debt->fresh())
        ->total_amount->toBe(15000)
        ->closed_at->toBeNull()
        ->and(Transaction::sole())
        ->type->toBe(TransactionType::Income)
        ->amount->toBe(5000)
        ->occurred_on->toDateString()->toBe('2026-12-10');
});

test('a bank loan amount cannot be increased', function () {
    $loan = Debt::factory()->create(['kind' => 'loan']);

    app(IncreaseDebt::class)->handle($loan, 5000, CarbonImmutable::today());
})->throws(ValidationException::class);

test('editing the amount keeps the single untouched disbursement in step', function () {
    $user = User::factory()->create();
    $debt = Debt::factory()->for($user)->create(['total_amount' => 50000]);
    app(RecordDebtDisbursement::class)->handle($debt, 50000, CarbonImmutable::parse('2026-12-01'));

    Livewire::actingAs($user)
        ->test('pages::debts.form', ['debt' => $debt])
        ->set('totalAmount', '650')
        ->set('startedOn', '2026-12-05')
        ->call('save')
        ->assertHasNoErrors();

    expect(Transaction::sole())
        ->amount->toBe(65000)
        ->occurred_on->toDateString()->toBe('2026-12-05');
});

test('editing the amount leaves a disbursement the user changed alone', function () {
    $debt = Debt::factory()->create(['total_amount' => 50000]);
    app(RecordDebtDisbursement::class)->handle($debt, 40000, CarbonImmutable::today());

    app(RecordDebtDisbursement::class)->sync($debt->fill(['total_amount' => 65000]), 50000);

    expect(Transaction::sole()->amount)->toBe(40000);
});

test('an older debt can be written into the balance once', function () {
    $user = User::factory()->create();
    $debt = Debt::factory()->for($user)->create(['total_amount' => 20000, 'started_on' => '2026-11-03']);

    Livewire::actingAs($user)->test('pages::debts.show', ['debt' => $debt])->call('recordDisbursement');
    Livewire::actingAs($user)->test('pages::debts.show', ['debt' => $debt])->call('recordDisbursement');

    expect(Transaction::sole())
        ->amount->toBe(20000)
        ->occurred_on->toDateString()->toBe('2026-11-03');
});

test('deleting a debt removes the money it brought into the balance', function () {
    $debt = Debt::factory()->create(['total_amount' => 20000]);
    app(RecordDebtDisbursement::class)->handle($debt, 20000, CarbonImmutable::today());

    app(DeleteDebt::class)->handle($debt);

    expect(Transaction::count())->toBe(0);
});

test('an existing category with the same name is adopted as the system category', function () {
    $user = User::factory()->create();
    $user->categories()->where('system_key', Category::DebtCollectionKey)->update(['system_key' => null]);

    $category = CreateDefaultCategories::systemCategory($user, Category::DebtCollectionKey);

    expect($category)
        ->name->toBe('Borc qaytarılması')
        ->system_key->toBe(Category::DebtCollectionKey)
        ->and($user->categories()->where('name', 'Borc qaytarılması')->count())->toBe(1);
});

test('debt flow separates borrowed and repaid money from the month totals', function () {
    $user = User::factory()->create();
    $borrowed = Debt::factory()->for($user)->create(['total_amount' => 40000]);
    app(RecordDebtDisbursement::class)->handle($borrowed, 40000, CarbonImmutable::today());
    $payment = DebtPayment::factory()->for($borrowed)->create(['amount' => 10000]);
    app(PayDebtPayment::class)->handle($payment, 10000, CarbonImmutable::today());
    Transaction::factory()->for($user)->create(['type' => TransactionType::Income, 'amount' => 90000, 'occurred_on' => today()]);

    $flow = app(StatsService::class)->debtFlow($user, CarbonImmutable::today()->startOfMonth(), CarbonImmutable::today()->endOfMonth());

    expect($flow)->toBe(['in' => 40000, 'out' => 10000]);
});

test('the month overview matches the separate month totals and debt flow', function () {
    $this->travelTo('2026-12-15');
    $user = User::factory()->create();
    $debt = Debt::factory()->for($user)->create(['total_amount' => 40000]);
    app(RecordDebtDisbursement::class)->handle($debt, 40000, CarbonImmutable::parse('2026-12-02'));
    Transaction::factory()->for($user)->create(['type' => TransactionType::Expense, 'amount' => 7000, 'occurred_on' => '2026-12-31']);
    Transaction::factory()->for($user)->create(['type' => TransactionType::Income, 'amount' => 90000, 'occurred_on' => '2026-11-01']);
    Transaction::factory()->for($user)->create(['type' => TransactionType::Expense, 'amount' => 3000, 'occurred_on' => '2026-11-30']);
    Transaction::factory()->for($user)->create(['type' => TransactionType::Income, 'amount' => 11100, 'occurred_on' => '2026-10-31']);

    $stats = app(StatsService::class);
    $month = CarbonImmutable::today();

    expect($stats->monthOverview($user, $month))->toBe([
        'current' => $stats->monthTotals($user, $month),
        'previous' => $stats->monthTotals($user, $month->subMonthNoOverflow()),
        'flow' => $stats->debtFlow($user, $month->startOfMonth(), $month->endOfMonth()),
    ])->and($stats->monthTotals($user, $month))->toBe(['income' => 40000, 'expense' => 7000, 'net' => 33000]);
});

test('overdue money owed to me is not counted as an overdue payment', function () {
    $this->travelTo('2026-12-15');
    $user = User::factory()->create();
    $receivable = Debt::factory()->for($user)->receivable()->create(['total_amount' => 20000]);
    DebtPayment::factory()->for($receivable)->dueOn('2026-12-01')->create(['amount' => 20000]);

    expect(app(StatsService::class)->overdue($user))->toBe(['count' => 0, 'amount' => 0]);
});

test('the debts list filters by direction and shows the net position', function () {
    $user = User::factory()->create();
    Debt::factory()->for($user)->create(['counterparty' => 'Borc verən', 'total_amount' => 30000]);
    Debt::factory()->for($user)->receivable()->create(['counterparty' => 'Borclu dost', 'total_amount' => 50000]);

    Livewire::actingAs($user)
        ->test('pages::debts.index')
        ->assertSee(['Borc verən', 'Borclu dost', 'Xalis vəziyyət'])
        ->set('direction', 'owed_to_me')
        ->assertSee('Borclu dost')
        ->assertDontSee('Borc verən');
});
