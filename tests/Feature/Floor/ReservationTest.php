<?php

use App\Actions\BookTable;
use App\Actions\ChangeReservation;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\DiningTable;
use App\Models\HolidayClosure;
use App\Models\OpeningHour;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Models\User;
use App\Services\TableAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

// Monday 28 December 2026, 2 pm in Karachi. Open every day from 1 pm to 1 am.
beforeEach(function () {
    RestaurantSettings::factory()->create(['timezone' => 'Asia/Karachi']);
    OpeningHour::factory()->count(7)->sequence(fn ($sequence) => ['weekday' => $sequence->index])->create(['starts_at' => '13:00', 'ends_at' => '01:00']);
    $this->travelTo(CarbonImmutable::parse('2026-12-28 14:00', 'Asia/Karachi'));
    $this->table = DiningTable::factory()->create(['name' => 'Table 1', 'seats' => 4]);
});

function at(string $time): CarbonImmutable
{
    return CarbonImmutable::parse($time, 'Asia/Karachi');
}

function book(string $time, int $people = 2, ?User $staff = null): Reservation
{
    return app(BookTable::class)->handle(
        ['name' => 'Sana', 'phone' => '0300 0000000', 'party_size' => $people, 'note' => null],
        at($time)->startOfDay(), at($time)->getTimestamp(), $staff,
    );
}

test('a guest asks for a table, which is kept until staff answer', function () {
    Livewire::test('pages::reserve')
        ->set('date', '2026-12-29')->set('party_size', '3')->set('time', (string) at('2026-12-29 20:00')->getTimestamp())
        ->set('name', ' Sana ')->set('phone', '0300 0000000')
        ->call('book')->assertHasNoErrors()->assertSee('We have your request')->assertSee('3 people, Tuesday 29 December, 8 pm');

    $reservation = Reservation::query()->sole();
    expect($reservation)->status->toBe(ReservationStatus::Pending)->name->toBe('Sana')->dining_table_id->toBe($this->table->id)
        ->and($reservation->starts_at->format('Y-m-d H:i'))->toBe('2026-12-29 15:00')
        ->and($reservation->ends_at->format('H:i'))->toBe('16:30');
    expect(fn () => book('2026-12-29 20:30'))->toThrow(ValidationException::class, 'no longer free');
});

test('the form checks the details', function () {
    Livewire::test('pages::reserve')->set('phone', 'call me')->call('book')
        ->assertHasErrors(['time' => 'required', 'name' => 'required', 'phone' => 'regex']);
    expect(Reservation::count())->toBe(0);
});

test('the offered times end before closing and follow closures', function () {
    HolidayClosure::factory()->create(['starts_on' => '2026-12-30', 'ends_on' => '2026-12-30']);
    $times = fn (string $date, int $people = 2) => array_map(fn (CarbonImmutable $time) => $time->format('H:i'), array_values(app(TableAvailability::class)->times(at($date), $people)));

    expect($times('2026-12-28')[0])->toBe('14:30')
        ->and($times('2026-12-29')[0])->toBe('13:00')
        ->and(array_slice($times('2026-12-29'), -1))->toBe(['23:30'])
        ->and($times('2026-12-30'))->toBe([])
        ->and($times('2026-12-27'))->toBe([])
        ->and($times('2027-03-30'))->toBe([])
        ->and($times('2026-12-29', 5))->toBe([]);
});

test('a longer visit has earlier last times, also after midnight', function () {
    RestaurantSettings::query()->update(['reservation_minutes' => 30]);
    app()->forgetScopedInstances();

    $times = app(TableAvailability::class)->times(at('2026-12-28'), 2);

    expect(end($times)->format('D H:i'))->toBe('Tue 00:30');
    $reservation = app(BookTable::class)->handle(['name' => 'Sana', 'phone' => '0300 0000000', 'party_size' => 2, 'note' => null], at('2026-12-28'), array_key_last($times));
    expect($reservation->starts_at->format('Y-m-d H:i'))->toBe('2026-12-28 19:30');
});

test('a time that is not offered is refused', function (string $time) {
    expect(fn () => book($time))->toThrow(ValidationException::class, 'no longer free');
    expect(Reservation::count())->toBe(0);
})->with(['too soon' => '2026-12-28 14:00', 'before opening' => '2026-12-29 10:00', 'between times' => '2026-12-29 20:10', 'too close to closing' => '2026-12-29 23:59', 'too far ahead' => '2027-03-30 20:00']);

test('a party gets the smallest free table, and a party that is too large is refused', function () {
    $large = DiningTable::factory()->create(['seats' => 8]);
    DiningTable::factory()->create(['seats' => 20, 'is_active' => false]);

    expect(book('2026-12-29 20:00')->dining_table_id)->toBe($this->table->id)
        ->and(book('2026-12-29 20:00')->dining_table_id)->toBe($large->id);
    expect(fn () => book('2026-12-29 20:00'))->toThrow('no longer free');
    expect(fn () => book('2026-12-29 20:00', 9))->toThrow('Our largest table has 8 seats');
});

test('visits that only touch do not conflict', function () {
    expect(book('2026-12-29 18:30')->dining_table_id)->toBe(book('2026-12-29 20:00')->dining_table_id);
});

test('a rejected or cancelled reservation frees its table', function (ReservationStatus $status) {
    $first = book('2026-12-29 20:00');
    app(ChangeReservation::class)->status($first, $status);

    expect(book('2026-12-29 20:00')->dining_table_id)->toBe($first->dining_table_id);
})->with([ReservationStatus::Rejected, ReservationStatus::Cancelled]);

test('the database refuses two reservations of one table at the same moment', function () {
    $start = at('2026-12-29 20:00');
    Reservation::factory()->for($this->table, 'table')->at($start)->create();

    Reservation::factory()->for($this->table, 'table')->at($start->addMinutes(89))->status(ReservationStatus::Confirmed)->create();
})->throws(QueryException::class, 'reservations_no_overlap');

test('a second booking waits for the first and then sees the table as taken', function () {
    // Another connection holds the table while it books, as a simultaneous request would.
    config(['database.connections.rival' => config('database.connections.pgsql')]);
    $rival = DB::connection('rival');
    $tableId = null;

    try {
        $tableId = $rival->table('dining_tables')->insertGetId(['name' => 'Rival table', 'seats' => 50, 'created_at' => now(), 'updated_at' => now()]);
        $rival->beginTransaction();
        $rival->table('dining_tables')->where('id', $tableId)->lockForUpdate()->first();

        DB::statement("SET LOCAL lock_timeout = '200ms'");
        expect(fn () => DB::transaction(fn () => book('2026-12-29 20:00', 50)))->toThrow(QueryException::class, 'lock timeout');
    } finally {
        $rival->rollBack();
        $rival->table('dining_tables')->where('id', $tableId)->delete();
        DB::disconnect('rival');
    }
});

test('only the allowed steps are accepted', function () {
    $allowed = [
        'pending' => ['confirmed', 'rejected', 'cancelled'], 'confirmed' => ['arrived', 'cancelled'], 'arrived' => ['completed'],
        'completed' => [], 'rejected' => [], 'cancelled' => [],
    ];

    foreach (ReservationStatus::cases() as $from) {
        foreach (ReservationStatus::cases() as $to) {
            $reservation = Reservation::factory()->status($from)->create();
            $accepted = rescue(fn () => (bool) app(ChangeReservation::class)->status($reservation, $to), false, report: false);

            expect($accepted)->toBe(in_array($to->value, $allowed[$from->value], true), "{$from->value} to {$to->value}");
        }
    }
});

test('staff book, confirm, move and seat a party', function () {
    $this->actingAs($staff = User::factory()->create(['role' => Role::FrontDesk]));
    $request = book('2026-12-29 20:00');
    $other = DiningTable::factory()->create(['name' => 'Table 2', 'seats' => 4]);
    $small = DiningTable::factory()->create(['seats' => 1]);

    $page = Livewire::test('pages::admin.reservations')->assertSee('Sana')
        ->call('change', $request->id, 'confirmed')->assertHasNoErrors()
        ->call('moveToTable', $request->id, $small->id)->assertHasErrors('reservation')
        ->call('moveToTable', $request->id, $other->id)->assertHasNoErrors()
        ->call('change', $request->id, 'completed')->assertHasErrors('reservation')
        ->call('change', $request->id, 'arrived')->assertHasNoErrors();
    expect($request->fresh())->status->toBe(ReservationStatus::Arrived)->dining_table_id->toBe($other->id);

    $page->call('create')->set('date', '2026-12-29')->set('time', (string) at('2026-12-29 20:00')->getTimestamp())
        ->set('name', 'Omar')->set('phone', '0300 1111111')->call('save')->assertHasNoErrors();
    expect(Reservation::query()->where('name', 'Omar')->sole())
        ->status->toBe(ReservationStatus::Confirmed)->created_by_id->toBe($staff->id)->dining_table_id->toBe($this->table->id);

    $page->call('moveToTable', $request->id, $this->table->id)->assertHasErrors('reservation');
});

test('too many requests from one connection are stopped', function () {
    $page = Livewire::test('pages::reserve')->set('date', '2026-12-29')->set('time', '1')->set('name', 'Sana')->set('phone', '0300 0000000');

    foreach (range(1, 10) as $ignored) {
        $page->call('book')->assertSee('no longer free');
    }

    $page->set('time', (string) at('2026-12-29 20:00')->getTimestamp())->call('book')->assertSee('Too many requests');
    expect(Reservation::count())->toBe(0);
});
