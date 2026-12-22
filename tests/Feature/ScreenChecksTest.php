<?php

use App\Filament\Pages\Greens;
use App\Filament\Resources\Bookings\Pages\CreateBooking;
use App\Filament\Resources\Bookings\Pages\EditBooking;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Rinks\Pages\ListRinks;
use App\Models\Booking;
use App\Models\Rink;
use App\Models\User;
use App\Services\GreenService;
use Carbon\CarbonImmutable;
use Database\Seeders\ClubSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    config(['club.admin_password' => 'a-good-password']);
    Carbon::setTestNow('2026-10-05 10:00');
    $this->seed(ClubSeeder::class);
    $this->admin = User::query()->where('email', 'secretary@example.com')->firstOrFail();
    $this->anna = member();
    $this->ben = member();
});

/** The Secretary fills in a new booking for tomorrow at 12:00, with these changes. */
function newBooking(User $member, string $rink, array $changes = []): mixed
{
    return Livewire::test(CreateBooking::class)->fillForm([
        'uid' => $member->uid, 'sid' => rink($rink)->sid, 'date' => '2026-10-06', 'time_start' => '12:00', 'time_end' => '13:00',
        'quantity' => 1, 'status' => 'single', ...$changes,
    ])->call('create');
}

it('does not let the Secretary book a rink that is taken, closed or outside its slots', function () {
    $this->actingAs($this->admin);
    booked($this->anna, 'A-1', '2026-10-06 12:00');
    app(GreenService::class)->setClosed('B', CarbonImmutable::parse('2026-10-06'), true);
    blockedBy('A-2', '2026-10-06 12:00', '2026-10-06 13:00');

    newBooking($this->ben, 'A-1')->assertHasFormErrors(['sid']);
    newBooking($this->ben, 'A-2')->assertHasFormErrors(['sid']);
    newBooking($this->ben, 'B-1')->assertHasFormErrors(['date']);
    newBooking($this->ben, 'A-3', ['time_start' => '12:20', 'time_end' => '13:20'])->assertHasFormErrors(['time_start']);
    newBooking($this->ben, 'A-3', ['time_start' => '22:00', 'time_end' => '23:00'])->assertHasFormErrors(['time_start']);

    expect(Booking::query()->count())->toBe(1);
});

it('still lets the Secretary book several slots, a second rink that day and a past game', function () {
    $this->actingAs($this->admin);

    newBooking($this->anna, 'A-1', ['time_end' => '15:00'])->assertHasNoFormErrors();
    newBooking($this->anna, 'A-2')->assertHasNoFormErrors();
    newBooking($this->anna, 'A-3', ['date' => '2026-10-01'])->assertHasNoFormErrors();
    // A cancelled booking takes no rink
    newBooking($this->ben, 'A-1', ['status' => 'cancelled'])->assertHasNoFormErrors();

    expect(Booking::query()->count())->toBe(4);
});

it('checks an edited booking only when its rink, time, players or status change', function () {
    $this->actingAs($this->admin);
    $booking = booked($this->anna, 'A-1', '2026-10-06 12:00');
    booked($this->ben, 'A-2', '2026-10-06 12:00');
    $cancelled = booked($this->ben, 'A-1', '2026-10-06 12:00', status: 'cancelled');

    $edit = fn (Booking $record, array $changes) => Livewire::test(EditBooking::class, ['record' => $record->bid])->fillForm($changes)->call('save');

    $edit($booking, ['sid' => rink('A-2')->sid])->assertHasFormErrors(['sid']);
    $edit($cancelled, ['status' => 'single'])->assertHasFormErrors(['sid']);
    $edit($booking, ['quantity' => 2])->assertHasNoFormErrors();   // not in its own way

    app(GreenService::class)->setClosed('A', CarbonImmutable::parse('2026-10-06'), true);
    $edit($booking->fresh(), ['notes' => 'Phoned'])->assertHasNoFormErrors();
});

it('keeps the only admin', function () {
    $this->admin->update(['pw' => 'admin-password']);

    $this->actingAs($this->admin)->delete('/account', ['current_password' => 'admin-password'])
        ->assertSessionHasErrors('current_password', null, 'delete');

    Livewire::test(EditMember::class, ['record' => $this->admin->uid])
        ->assertActionHidden('delete')
        ->fillForm(['status' => 'enabled'])->call('save')->assertHasFormErrors(['status']);

    expect($this->admin->fresh()?->status)->toBe('admin');

    member('admin');
    $this->delete('/account', ['current_password' => 'admin-password'])->assertRedirect(route('home'));
    expect(User::query()->find($this->admin->uid))->toBeNull();
});

it('shows a wrong password at one form only', function () {
    $page = $this->actingAs($this->anna->fresh())->from('/account')->followingRedirects()
        ->put('/account/phone', ['phone' => '082 555 1234', 'current_password' => 'wrong'])
        ->assertOk();

    expect(substr_count($page->content(), 'class="error"'))->toBe(1);
});

it('offers only slots that can be booked', function () {
    Rink::query()->update(['range_book' => 7 * 86400]);

    $this->actingAs($this->anna)->get('/greens/A/2026-10-14')
        ->assertDontSee('class="slot-free"', false)
        ->assertSee('Booking for this day opens on Wed 7 Oct at 12:00.');

    Rink::query()->where('name', 'A-1')->update(['status' => 'readonly']);
    $page = $this->get('/greens/A/2026-10-06');
    expect(substr_count($page->content(), 'class="slot-free"'))->toBe(25);
    $this->get('/')->assertSee('25 of 30 free');

    $this->actingAs($this->admin)->get('/greens/A/2026-10-14')->assertSee('class="slot-free"', false);
});

it('tells members who already have a rink that day', function () {
    booked($this->anna, 'B-2', '2026-10-06 14:00');

    $this->actingAs($this->anna)->get('/greens/A/2026-10-06')
        ->assertSee('You have rink B-2 at 14:00 on this day')
        ->assertDontSee('class="slot-free"', false);
    $this->get('/greens/A/2026-10-07')->assertSee('class="slot-free"', false);
});

it('brings a visitor back to the slot, or the green, after logging in', function () {
    $this->anna->update(['phone' => '+27821234567', 'pw' => 'secret-123']);
    $slot = route('bookings.create', ['rink' => rink('A-1')->sid, 'start' => '2026-10-06 12:00']);

    $this->get('/greens/A/2026-10-06')->assertSee(e($slot), false);
    $this->get($slot)->assertRedirect('/login');
    $this->post('/login', ['login' => '0821234567', 'password' => 'secret-123'])->assertRedirect($slot);

    $this->post('/logout');
    $this->get('/greens/B/2026-10-07');
    $this->post('/login', ['login' => '0821234567', 'password' => 'secret-123'])->assertRedirect('/greens/B/2026-10-07');
});

it('lists my games to come soonest first and past ones apart, with the same few queries however many', function () {
    booked($this->anna, 'A-1', '2026-10-09 12:00');
    booked($this->anna, 'A-2', '2026-10-07 12:00');

    foreach (range(1, 12) as $day) {
        booked($this->anna, 'A-3', sprintf('2026-09-%02d 12:00', $day));
    }

    DB::enableQueryLog();
    $this->actingAs($this->anna)->get('/bookings')
        ->assertSeeInOrder(['Your next game', 'Wed 7 Oct 2026', 'Fri 9 Oct 2026', 'Past games', 'Sat 12 Sep 2026', 'Older games'])
        ->assertDontSee('Tue 1 Sep 2026');
    expect(count(DB::getQueryLog()))->toBeLessThan(15);

    $this->get('/bookings?page=2')->assertSee('Tue 1 Sep 2026');
});

it('sorts the Secretary\'s bookings and events by date in tabs', function () {
    $this->actingAs($this->admin);
    $later = booked($this->anna, 'A-1', '2026-10-09 12:00');
    $sooner = booked($this->anna, 'A-2', '2026-10-07 12:00');
    $past = booked($this->ben, 'A-2', '2026-10-01 12:00');
    $cancelled = booked($this->ben, 'A-3', '2026-10-07 12:00', status: 'cancelled');

    Livewire::test(ListBookings::class)
        ->assertCanSeeTableRecords([$sooner, $later], inOrder: true)->assertCanNotSeeTableRecords([$past, $cancelled])
        ->filterTable('date', ['date' => '2026-10-09'])->assertCanNotSeeTableRecords([$sooner])->resetTableFilters()
        ->set('activeTab', 'past')->assertCanSeeTableRecords([$past])->assertCanNotSeeTableRecords([$sooner])
        ->set('activeTab', 'cancelled')->assertCanSeeTableRecords([$cancelled]);

    $next = blockedBy(null, '2026-10-10 12:00', '2026-10-10 13:00');
    $over = blockedBy(null, '2026-09-10 12:00', '2026-09-10 13:00');
    Livewire::test(ListEvents::class)
        ->assertCanSeeTableRecords([$next])->assertCanNotSeeTableRecords([$over])
        ->set('activeTab', 'past')->assertCanSeeTableRecords([$over]);
});

it('offers a message to the member when the Secretary cancels or deletes a game to come', function () {
    $this->actingAs($this->admin);
    $this->anna->setMeta('firstname', 'Anna');
    $this->anna->setMeta('lastname', 'Botha');
    $first = booked($this->anna, 'A-1', '2026-10-09 12:00');
    $second = booked($this->anna, 'A-2', '2026-10-10 12:00');

    Livewire::test(ListBookings::class)->callTableAction('cancel', $first)->assertNotified('Let Anna Botha know');
    Livewire::test(ListBookings::class)->callTableAction('delete', $second)->assertNotified('Let Anna Botha know');

    expect($first->fresh()->status)->toBe('cancelled')->and($second->fresh())->toBeNull();
});

it('changes the playing times of several rinks at once', function () {
    $this->actingAs($this->admin);
    $times = ['time_start' => '09:00', 'time_end' => '12:00', 'slot_minutes' => 90, 'booking_range_days' => 7, 'cancel_range_hours' => 2];
    $rinks = Rink::query()->where('name', 'like', 'A-%')->get();

    Livewire::test(ListRinks::class)
        ->callTableBulkAction('times', $rinks, [...$times, 'time_end' => '08:00'])->assertHasTableBulkActionErrors(['time_end']);
    Livewire::test(ListRinks::class)
        ->callTableBulkAction('times', $rinks, $times)->assertHasNoTableBulkActionErrors();

    expect(Rink::query()->where('time_start', '09:00:00')->where('time_end', '12:00:00')->where('time_block', 5400)->where('range_book', 7 * 86400)->count())->toBe(6)
        ->and(rink('B-1')->time_start)->toBe('12:00:00');
});

it('shows its own page for an unknown address, still logged in', function () {
    $this->actingAs($this->anna)->get('/no-such-page')->assertNotFound()->assertSee('Page not found')->assertSee('Log out');
});

it('lists the greens for the Secretary', function () {
    $this->actingAs($this->admin);
    Livewire::test(Greens::class)->assertSee('Green A')->assertSee('Shown to members');
});
