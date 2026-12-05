<?php

namespace Tests\Unit;

use App\Models\CashTransaction;
use App\Services\CashBookService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CashTransactionSoftDeleteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number');
            $table->unsignedBigInteger('category_id');
            $table->string('transaction_type');
            $table->string('source_type');
            $table->unsignedBigInteger('settlement_id')->nullable();
            $table->unsignedBigInteger('reversal_of_transaction_id')->nullable();
            $table->date('transaction_date');
            $table->decimal('amount', 15, 2);
            $table->string('title');
            $table->string('status');
            $table->string('voided_reason')->nullable();
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('cash_transactions');

        parent::tearDown();
    }

    public function test_trashed_transaction_is_excluded_from_balance_and_can_be_restored(): void
    {
        $transaction = CashTransaction::create([
            'reference_number' => 'KAS/IN/TEST-001',
            'category_id' => 1,
            'transaction_type' => 'income',
            'source_type' => 'manual_income',
            'transaction_date' => '2026-12-01',
            'amount' => 500000,
            'title' => 'Donasi warga',
            'status' => 'posted',
        ]);
        $cashBook = new CashBookService;

        $this->assertSame(500000.0, $cashBook->getBalanceSummary()['current_balance']);

        $transaction->delete();

        $this->assertNull(CashTransaction::find($transaction->id));
        $this->assertTrue(CashTransaction::withTrashed()->findOrFail($transaction->id)->trashed());
        $this->assertSame(0.0, $cashBook->getBalanceSummary()['current_balance']);

        $transaction->restore();

        $this->assertSame(500000.0, $cashBook->getBalanceSummary()['current_balance']);
    }

    public function test_trashed_transaction_can_be_voided_and_restored_without_affecting_balance(): void
    {
        $transaction = CashTransaction::create([
            'reference_number' => 'KAS/IN/TEST-002',
            'category_id' => 1,
            'transaction_type' => 'income',
            'source_type' => 'manual_income',
            'transaction_date' => '2026-12-01',
            'amount' => 250000,
            'title' => 'Sumbangan salah input',
            'status' => 'posted',
        ]);
        $cashBook = new CashBookService;
        $transaction->delete();

        $trashedTransaction = CashTransaction::onlyTrashed()->findOrFail($transaction->id);
        $trashedTransaction->update([
            'status' => 'voided',
            'voided_reason' => 'Nominal transaksi salah',
            'voided_at' => now(),
        ]);

        $this->assertTrue($trashedTransaction->trashed());
        $this->assertSame(0.0, $cashBook->getBalanceSummary()['current_balance']);

        $trashedTransaction->restore();

        $this->assertSame('voided', $trashedTransaction->fresh()->status);
        $this->assertSame(0.0, $cashBook->getBalanceSummary()['current_balance']);
    }
}
