<?php

namespace App\Actions;

use App\Models\CashSession;
use App\Models\RestaurantSettings;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens, changes and closes the till. Closing locks the session, and cash payments share that lock,
 * so a payment is either in the closing total or not in this session at all.
 */
class ManageCashSession
{
    public function __construct(private readonly RestaurantSettings $settings) {}

    /**
     * @throws ValidationException
     */
    public function open(int $float, User $user): CashSession
    {
        try {
            return DB::transaction(fn () => CashSession::query()->create([
                'opening_float' => $float, 'opened_by_id' => $user->id, 'opened_by_name' => $user->name, 'opened_at' => now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['till' => 'The till is already open.']);
        }
    }

    /**
     * Put cash in or take it out, for example to buy ice or to bring cash to the bank.
     *
     * @param  int  $amount  Negative when cash leaves
     *
     * @throws ValidationException
     */
    public function move(int $amount, string $reason, User $user): void
    {
        DB::transaction(function () use ($amount, $reason, $user): void {
            $session = $this->lockOpen();
            $balance = $session->balance();

            if ($balance + $amount < 0) {
                throw ValidationException::withMessages(['till' => "There is only {$this->settings->formatMoney($balance)} in the till."]);
            }

            $session->movements()->create(['amount' => $amount, 'reason' => $reason, 'user_id' => $user->id, 'user_name' => $user->name]);
        });
    }

    /**
     * @throws ValidationException
     */
    public function close(int $counted, ?string $note, User $user): CashSession
    {
        return DB::transaction(function () use ($counted, $note, $user): CashSession {
            $session = $this->lockOpen();
            $expected = $session->balance();

            if ($counted !== $expected && blank($note)) {
                throw ValidationException::withMessages(['note' => "The records say {$this->settings->formatMoney($expected)}. Count again, or explain the difference."]);
            }

            $session->update([
                'expected' => $expected, 'counted' => $counted, 'note' => $note,
                'closed_by_id' => $user->id, 'closed_by_name' => $user->name, 'closed_at' => now(),
            ]);

            return $session;
        });
    }

    private function lockOpen(): CashSession
    {
        return CashSession::query()->open()->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['till' => 'The till is not open.']);
    }
}
