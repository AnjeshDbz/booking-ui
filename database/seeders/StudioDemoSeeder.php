<?php

namespace Database\Seeders;

use App\Models\Studio;
use App\Models\StudioBooking;
use App\Models\StudioHour;
use App\Support\StudioAvailability;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Demo data for your single studio ("Studio A") + sample studio bookings so the Studio Booking module can be tried out.
 * Every demo booking has admin_notes = "DEMO DATA" and an @example.com email.
 *
 *   php artisan studio:demo            add (safe to run again: studios are updated, demo bookings replaced)
 *   php artisan studio:demo --remove   remove demo bookings and the demo studios
 */
class StudioDemoSeeder extends Seeder
{
    public const MARK = 'DEMO DATA';

    public const STUDIOS = [
        'Studio A' => [
            'description' => 'Our flagship podcast room: acoustically treated, set up for up to four people on mic with 3-camera 4K video and a live switcher. Ideal for interviews and video podcasts.',
            'facilities' => ['Acoustically treated room', 'Up to 4 Shure SM7B microphones', '3-camera 4K video', 'Live switcher & monitors', 'Engineer on request', 'Green room & coffee'],
            'hourly_rate' => 2500, 'durations' => [60, 120, 180, 240, 480], 'buffer_minutes' => 15, 'sort' => 1,
            'hours' => [1 => ['09:00', '21:00'], 2 => ['09:00', '21:00'], 3 => ['09:00', '21:00'], 4 => ['09:00', '21:00'], 5 => ['09:00', '21:00'], 6 => ['10:00', '18:00']],
        ],
    ];

    public function run(): void
    {
        $studios = [];
        foreach (self::STUDIOS as $name => $d) {
            $studio = Studio::firstOrNew(['name' => $name]);
            $studio->fill([
                'description' => $d['description'], 'facilities' => $d['facilities'], 'hourly_rate' => $d['hourly_rate'],
                'durations' => $d['durations'], 'buffer_minutes' => $d['buffer_minutes'], 'slot_interval' => 30,
                'min_notice_hours' => 2, 'max_days_ahead' => 90, 'is_active' => true, 'sort' => $d['sort'],
            ])->save();
            StudioHour::where('studio_id', $studio->id)->delete();
            foreach ($d['hours'] as $day => [$o, $c]) {
                StudioHour::create(['studio_id' => $studio->id, 'weekday' => $day, 'opens_at' => $o, 'closes_at' => $c]);
            }
            $studios[$name] = $studio;
        }

        // Replace earlier demo bookings.
        StudioBooking::where('admin_notes', self::MARK)->delete();

        $tz = StudioAvailability::tz();
        $next = fn (int $weekday, int $weeks = 0) => Carbon::now($tz)->addDays(2)->next($weekday)->addWeeks($weeks)->toDateString();
        $samples = [
            ['Studio A', $next(Carbon::TUESDAY), '10:00', 120, 'confirmed', 'paid', 'Raviraj Paradkar', 'Swank Media', 'Video podcast, 3 people on mic', '3 cameras, lapel mics'],
            ['Studio A', $next(Carbon::WEDNESDAY), '14:00', 240, 'pending', 'unpaid', 'Preeti Verma', 'Verma Productions', 'Interview series, 2 episodes back to back', 'Teleprompter'],
            ['Studio A', $next(Carbon::THURSDAY), '11:00', 60, 'confirmed', 'unpaid', 'Deepak Kalra', null, 'Solo audio episode', null],
            ['Studio A', $next(Carbon::FRIDAY), '16:00', 240, 'pending', 'unpaid', 'Saurabh Naik', 'NewsNow Live', 'Panel discussion, 4 guests on mic', '3 cameras, extra lighting'],
            ['Studio A', $next(Carbon::MONDAY, 1), '15:00', 120, 'confirmed', 'paid', 'Meera Joshi', 'Joshi & Co', 'Solo episode recording', null],
            ['Studio A', Carbon::now($tz)->subDays(5)->toDateString(), '11:00', 120, 'completed', 'paid', 'Anil Desai', 'Desai Talks', 'Two-person video podcast', null],
            ['Studio A', $next(Carbon::SATURDAY), '12:00', 120, 'cancelled', 'unpaid', 'Kavita Rao', null, 'Launch event recording', null],
        ];

        foreach ($samples as [$studioName, $date, $time, $mins, $status, $paid, $name, $company, $rec, $equip]) {
            $studio = $studios[$studioName];
            $start = StudioAvailability::toUtc($date, $time);
            $b = new StudioBooking([
                'studio_id' => $studio->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes($mins), 'duration_minutes' => $mins,
                'customer_name' => $name, 'customer_email' => strtolower(explode(' ', $name)[0]) . '.demo@example.com', 'customer_phone' => '+91 98200 ' . random_int(10000, 99999),
                'company' => $company, 'recording_requirements' => $rec, 'equipment_requirements' => $equip,
                'hourly_rate' => $studio->hourly_rate, 'total_price' => $studio->priceFor($mins),
                'status' => $status, 'payment_status' => $paid, 'admin_notes' => self::MARK,
            ]);
            $b->save();
        }
    }

    /** Remove demo bookings, and demo studios that have no other bookings. */
    public static function remove(): array
    {
        $bookings = StudioBooking::where('admin_notes', self::MARK)->delete();
        $studios = 0;
        // "Studio A" is your studio, so it is kept. Earlier demo versions also added these two:
        foreach (['The Booth', 'Live Room'] as $name) {
            $s = Studio::where('name', $name)->first();
            if ($s && !$s->bookings()->exists()) {
                $s->delete();
                $studios++;
            }
        }

        return [$bookings, $studios];
    }
}
