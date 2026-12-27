<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\BookingRequest;
use App\Models\Dentist;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing;
use Illuminate\Database\Seeder;

/** Test data. All accounts use the password "password". */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('email', 'reception1@clinic.test')->exists()) {
            return; // already seeded
        }

        $account = function (string $first, string $last, string $email, string $role): User {
            $user = User::factory()->make(['first_name' => $first, 'last_name' => $last, 'email' => $email]);
            $user->role = $role;
            $user->save();

            return $user;
        };

        $desk = $account('Amel', 'Saidi', 'reception1@clinic.test', 'receptionist');
        $account('Nadia', 'Ferhat', 'reception2@clinic.test', 'receptionist');

        $team = [
            ['Karim', 'Benali', 'General_dentistry', 'Blue'],
            ['Sara', 'Mansouri', 'Orthodontics', 'Green'],
            ['Yacine', 'Haddad', 'Endodontics', 'Red'],
            ['Lina', 'Cherif', 'Pediatric dentistry', 'Yellow'],
            ['Mourad', 'Belkacem', 'Periodontics', 'Brown'],
        ];
        $days = config('clinic.open_days');
        $dentists = collect($team)->map(function ($d, $i) use ($account, $days) {
            $user = $account($d[0], $d[1], 'dentist'.($i + 1).'@clinic.test', 'dentist');
            $dentist = Dentist::create(['user_id' => $user->id, 'specialty' => $d[2], 'color' => $d[3]]);
            foreach (array_slice($days, 0, $i < 3 ? 5 : 4) as $day) {
                $dentist->workingHours()->create(['weekday' => $day, 'start_time' => '08:30', 'end_time' => '12:00']);
                $dentist->workingHours()->create(['weekday' => $day, 'start_time' => '13:00', 'end_time' => '16:30']);
            }

            return $dentist;
        });
        $dentists[1]->timeOff()->create(['starts_at' => today()->addDays(3), 'ends_at' => today()->addDays(5), 'reason' => 'Conference']);
        $dentists[3]->timeOff()->create(['starts_at' => today()->addDays(10), 'ends_at' => today()->addDays(12), 'reason' => 'Holiday']);

        $services = collect([
            ['Consultation', 'Examination and advice', 30, 1500], ['Cleaning', 'Scaling and polishing', 30, 3000],
            ['Filling', 'Composite filling', 45, 5000], ['Root canal', 'Treatment of an infected tooth', 60, 12000],
            ['Extraction', 'Tooth removal', 30, 4000], ['Crown', 'Ceramic crown', 60, 18000],
            ['Whitening', 'Teeth whitening', 45, 9000], ['Braces check', 'Orthodontic follow-up', 30, 2500],
        ])->map(fn ($s) => Service::create(['name' => $s[0], 'description' => $s[1], 'duration' => $s[2], 'price' => $s[3], 'is_active' => true]));

        $patients = collect(range(1, 30))->map(function () {
            $user = User::factory()->make();
            $user->role = 'patient';
            $user->save();

            return Patient::create([
                'user_id' => $user->id, 'first_name' => $user->first_name, 'last_name' => $user->last_name,
                'email' => $user->email, 'phone_number' => $user->phone_number,
                'birth_date' => fake()->dateTimeBetween('-70 years', '-6 years'),
                'gender' => fake()->randomElement(['Male', 'Female']), 'address' => 'Alger',
                'allergies' => fake()->randomElement(['', '', 'Penicillin', 'Latex']), 'medical_notes' => '',
            ]);
        });

        // 3 visits per dentist per open day, from 3 weeks ago to 1 week ahead, until about 60
        $billing = app(Billing::class);
        $n = 0;
        for ($offset = -14; $offset <= 7 && $n < 60; $offset++) {
            $date = today()->addDays($offset);
            if (! in_array(strtolower($date->englishDayOfWeek), $days)) {
                continue;
            }
            foreach ([0, 1, 2] as $slot) {
                $dentist = $dentists[($n + $slot) % 3];
                $service = $services->random();
                $patient = $patients[$n % 30];
                $start = $date->copy()->setTime([9, 10, 14][$slot], 0);
                $status = match (true) {
                    $offset > 0 => 'confirmed',
                    $offset === 0 => ['checked_in', 'confirmed', 'confirmed'][$slot],
                    default => $n % 9 === 0 ? 'no_show' : ($n % 13 === 0 ? 'cancelled' : 'completed'),
                };
                $visit = Appointment::create([
                    'patient_id' => $patient->id, 'dentist_id' => $dentist->id, 'service_id' => $service->id,
                    'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes($service->duration),
                    'status' => $status, 'source' => 'desk', 'created_by' => $desk->id,
                ]);
                $n++;

                if ($status !== 'completed') {
                    continue;
                }
                $treatment = $patient->treatments()->create([
                    'dentist_id' => $dentist->id, 'appointment_id' => $visit->id, 'service_id' => $service->id,
                    'price' => $service->price, 'preformed_at' => $start, 'status' => 'done',
                ]);
                $treatment->visits()->attach($visit);

                if ($n % 3) { // leave some unbilled
                    $invoice = $billing->createInvoice($patient, [$treatment->id]);
                    if ($n % 3 === 1) {
                        $billing->pay($invoice, $n % 2 ? $service->price : $service->price / 2, 'cash', $desk->id);
                    }
                }
            }
        }

        foreach (range(1, 4) as $i) {
            BookingRequest::create([
                'first_name' => fake()->firstName(), 'last_name' => fake()->lastName(),
                'phone_number' => '055500000'.$i, 'service_id' => $services->random()->id,
                'requested_dentist_id' => $i % 2 ? $dentists->random()->id : null,
                'preferred_date' => today()->addDays($i + 1),
            ]);
        }
    }
}
