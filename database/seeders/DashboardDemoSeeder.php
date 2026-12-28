<?php

namespace Database\Seeders;

use App\Models\User;
use App\Repositories\Directory;
use App\Repositories\Trips;
use App\Services\ReportService;
use App\Services\TripService;
use App\Services\Workflow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DashboardDemoSeeder extends Seeder
{
    private const LABEL = 'SiMobi dashboard demo';

    private const ROUTES = [
        'PerDin' => 'Jakarta',
        'Visitor' => 'Makassar',
        'Cuti/Onsite' => 'Surabaya',
        'Onboarding' => 'Kendari',
        'Mutasi' => 'Balikpapan',
        'Terminate' => 'Manado',
    ];

    public function run(Directory $directory, ReportService $reports, TripService $trips, Workflow $workflow): void
    {
        if (! app()->environment(['local', 'testing']) || ! in_array(config('mail.default'), ['log', 'array'], true)) {
            throw new RuntimeException('Dashboard data requires a local demo with log or array mail.');
        }

        $this->call(SiMobiDemoSeeder::class);
        $users = User::whereIn('email', ['admin@simobi.example.invalid', 'creator@simobi.example.invalid', 'reviewer@simobi.example.invalid', 'operations@simobi.example.invalid'])
            ->get()->keyBy('email');
        $companies = DB::table('companies')->whereIn('code', ['MLP', 'EMAS'])->where('status', 'active')->orderBy('code')->get();
        if ($users->count() !== 4 || $companies->count() !== 2) {
            throw new RuntimeException('Use a separate demo database with the SiMobi demo accounts.');
        }

        $admin = $users['admin@simobi.example.invalid'];
        $creator = $users['creator@simobi.example.invalid'];
        $reviewer = $users['reviewer@simobi.example.invalid'];
        $operations = $users['operations@simobi.example.invalid'];
        DB::transaction(function () use ($directory, $reports, $trips, $workflow, $companies, $admin, $creator, $reviewer, $operations): void {
            foreach ($companies as $company) {
                $directory->company($company->id);
                $year = now($company->timezone)->year;
                $seeded = DB::table('budgets')->where('company_id', $company->id)->where('reason', self::LABEL)->where('period', 'like', "$year-%")->exists();
                $upcoming = DB::table('trips')->where('company_id', $company->id)->where('user_id', $admin->id)
                    ->where('payload->purpose', self::LABEL.' · Onsite')->exists();
                if ($seeded && $upcoming) {
                    continue;
                }
                $employees = $this->employees($directory, $company);
                $attachment = $this->attachment($company);
                foreach ($seeded ? [] : range(1, 12) as $month) {
                    $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, $company->timezone);
                    $this->roster($directory, $company, $employees, $start);
                    foreach (self::ROUTES as $category => $destination) {
                        $index = array_search($category, array_keys(self::ROUTES), true);
                        $date = $start->addDays($index * 3);
                        $employee = $employees[($month + $index) % count($employees)];
                        $scale = $company->code === 'MLP' ? 2 : 1;
                        $count = 1 + ($month * ($index + 2) + $scale + intdiv($month, 3)) % (2 + $scale);
                        $price = 850000 + (($month * 7 + $index * 3 + $scale) % 19) * 50000;
                        $reports->budget($creator, $company->id, [
                            'period' => $start->format('Y-m'), 'category' => $category, 'count' => $count,
                            'amount' => $count * ($price + 250000), 'reason' => self::LABEL,
                        ]);
                        $id = $this->submit($trips, $creator, $company, $employee, $date, $category, $destination, $count, $price, $attachment);
                        if ($date->addDay()->isPast()) {
                            $this->complete($workflow, $reviewer, $operations, $id, $attachment);
                        }
                    }
                }
                $this->archiveHistory($company);
                if (! $upcoming) {
                    $date = CarbonImmutable::now($company->timezone)->addDays(5);
                    $this->submit($trips, $admin, $company, $employees[0], $date, 'Onsite', 'Makassar', 1, 1200000, $attachment);
                    $booking = $this->submit($trips, $creator, $company, $employees[1], $date, 'Onsite', 'Jakarta', 1, 1450000, $attachment);
                    $flight = app(Trips::class)->documents($booking)->first();
                    $workflow->decide($reviewer, $flight->id, ['decision' => 'approve', 'revision' => $flight->revision]);
                }
            }
        });
    }

    private function archiveHistory(object $company): void
    {
        $trips = DB::table('trips')->where('company_id', $company->id)
            ->where('payload->purpose', 'like', self::LABEL.' · %')
            ->where('departure', '<', now($company->timezone)->subDay()->toDateString())
            ->pluck('id');
        $documents = DB::table('documents')->whereIn('trip_id', $trips)->pluck('id');
        $history = $trips->merge($documents)->flip();
        $notices = DB::table('travel_notices')->where('company_id', $company->id)->whereNull('closed_at')
            ->get(['id', 'payload'])->filter(function (object $notice) use ($history): bool {
                $payload = decrypt($notice->payload);

                return in_array($payload['route'], ['tasks.show', 'trips.show'], true) && $history->has($payload['parameters'][0]);
            });
        DB::table('travel_notices')->whereIn('id', $notices->pluck('id'))->update([
            'read_at' => now(), 'closed_at' => now(), 'state' => 'skipped',
        ]);
    }

    private function employees(Directory $directory, object $company): array
    {
        $names = ['Rizky Pratama', 'Ayu Lestari', 'Dimas Putra', 'Nurul Azizah', 'Rina Maharani', 'Fajar Ramadhan', 'Siti Ananda', 'Bima Saputra'];
        $branches = $company->code === 'MLP' ? ['Kendari', 'Lasolo', 'Lasolo', 'Jakarta'] : ['Kendari', 'Kolaka', 'Kolaka', 'Kolaka'];
        $employees = [];
        $existing = DB::table('employees')->where('company_id', $company->id)->where('nik', 'like', 'DASH%')->get()->keyBy('nik');
        foreach ($names as $index => $name) {
            $nik = sprintf('DASH%04d', $index + 1);
            $employee = [
                'company_id' => $company->id, 'nik' => $nik, 'name' => $name, 'branch' => $branches[$index % 4],
                'position' => 'Staff', 'organization' => 'Operations', 'grade' => 'DEMO', 'phone' => '+62800000001'.$index,
                'poh' => 'Kendari', 'accommodation' => 'Plane',
            ];
            if (! $existing->has($nik)) {
                $directory->save('employees', $employee);
            }
            $employees[] = $existing->has($nik) ? (array) $existing[$nik] : $employee;
        }

        return $employees;
    }

    private function roster(Directory $directory, object $company, array $employees, CarbonImmutable $month): void
    {
        foreach (array_slice($employees, 0, 4) as $index => $employee) {
            $start = $month->addDays(2 + $index * 5)->toDateString();
            $end = $month->addDays(5 + $index * 5)->toDateString();
            $directory->save('roster_plans', [
                'company_id' => $company->id, 'nik' => $employee['nik'], 'name' => $employee['name'], 'branch' => $employee['branch'],
                'period' => $month->format('Y-m'), 'start_date' => $start, 'end_date' => $end, 'total' => 250000,
                'source' => json_encode([$employee['nik'], $employee['name'], 'Operations', 'Staff', 'Kendari', $start, $end, 250000]),
                'fingerprint' => hash('sha256', json_encode([$employee['nik'], $start, $end])),
            ]);
        }
    }

    private function submit(TripService $trips, User $creator, object $company, array $employee, CarbonImmutable $date, string $category, string $destination, int $count, int $price, UploadedFile $attachment): string
    {
        $reason = match ($category) {
            'Visitor' => 'PerDin',
            'Cuti/Onsite' => 'Onsite',
            default => $category,
        };
        $id = $trips->create($creator, $company->id, $reason);
        $start = $date->toDateString();
        $end = $date->addDay()->toDateString();
        $person = ['id' => (string) Str::uuid(), 'type' => 'Employee', 'nik' => $employee['nik'], 'legs' => []];
        if ($category === 'Visitor' || $category === 'Onboarding') {
            $person = [
                'id' => $person['id'], 'type' => $category === 'Visitor' ? 'Guest' : 'Onboarding', 'name' => 'Demo '.$category,
                'organization' => 'Demo', 'phone' => $employee['phone'], 'grade' => 'DEMO', 'sponsor' => $employee['nik'], 'legs' => [],
            ];
        }
        if ($category === 'PerDin') {
            $person += ['pocket' => true, 'meals' => 2, 'lodging' => 'Hotel', 'hotel' => 'Demo Hotel', 'checkin' => $start, 'checkout' => $end, 'hotel_price' => 450000 + $date->month * 35000];
        }
        $modes = array_fill(0, $count, 'Flight');
        if ($category === 'PerDin' || ($category === 'Mutasi' && $date->month % 3 === 0)) {
            $modes[] = 'Rail';
        }
        foreach ($modes as $index => $mode) {
            $leg = (string) Str::uuid();
            $time = $date->setTime(7 + $index * 2, 0);
            $person['legs'][] = [
                'id' => $leg, 'type' => $mode, 'origin' => $index % 2 ? $destination : 'Kendari',
                'destination' => $index % 2 ? 'Kendari' : $destination, 'carrier' => $mode === 'Flight' ? 'Demo Air' : 'Demo Rail',
                'depart' => $time->format('Y-m-d\TH:i'), 'arrive' => $time->addHour()->format('Y-m-d\TH:i'),
                'quote' => $mode === 'Flight' ? $price : 300000, 'service' => 'Direct', 'gender' => 'Female',
                'zone' => $company->timezone, 'arrival_zone' => $company->timezone,
                'proof' => $trips->upload($creator, $id, $leg, $attachment),
            ];
        }
        $payload = compact('reason', 'destination', 'start', 'end') + ['purpose' => self::LABEL.' · '.$category, 'people' => [$person]];
        $revision = $trips->save($creator, $id, ['revision' => 0, 'payload' => $payload]);
        $preview = $trips->submit($creator, $id, $revision);
        $trips->submit($creator, $id, $revision + ['confirmation' => $preview['confirmation']]);

        return $id;
    }

    private function complete(Workflow $workflow, User $reviewer, User $operations, string $trip, UploadedFile $attachment): void
    {
        foreach (app(Trips::class)->documents($trip) as $document) {
            $approved = $workflow->decide($reviewer, $document->id, ['decision' => 'approve', 'revision' => $document->revision]);
            $snapshot = json_decode($document->snapshot, true);
            if ($document->type === 'FPD') {
                $hotel = $snapshot['person']['hotel_price'] ?? 0;
                $workflow->actual($operations, $document->id, $snapshot['trip'] + [
                    'revision' => $approved['revision'], 'hotel' => (int) ($hotel * 0.95), 'hotel_name' => $snapshot['person']['hotel'] ?? null,
                    'checkin' => $snapshot['person']['checkin'] ?? null, 'checkout' => $snapshot['person']['checkout'] ?? null,
                    'transport' => 0, 'pocket' => $snapshot['person']['costs']['pocket'], 'meals' => $snapshot['person']['costs']['meals'],
                    'reimbursement' => 0, 'entertainment' => 0, 'remarks' => self::LABEL,
                ]);
            }
            if ($approved['status'] === 'awaiting_ticket') {
                $issued = $workflow->decide($operations, $document->id, ['decision' => 'issue', 'revision' => $approved['revision'], 'ticket' => $attachment]);
                $leg = $snapshot['leg'];
                $workflow->decide($operations, $document->id, [
                    'decision' => 'actual', 'revision' => $issued['revision'], 'price' => (int) ($document->amount * (90 + (int) substr($document->departure, 5, 2)) / 100),
                    'depart' => $leg['depart'], 'arrive' => $leg['arrive'], 'origin' => $leg['origin'], 'destination' => $leg['destination'],
                    'carrier' => $leg['carrier'], 'condition' => 'Used',
                ]);
            }
        }
    }

    private function attachment(object $company): UploadedFile
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory('demo');
        $path = $disk->path("demo/$company->code.png");
        $image = imagecreatetruecolor(480, 100);
        imagefill($image, 0, 0, imagecolorallocate($image, 248, 250, 249));
        imagestring($image, 5, 24, 24, "SiMobi - $company->code", imagecolorallocate($image, 23, 104, 68));
        imagestring($image, 4, 24, 56, 'DEMO ONLY - Sample travel attachment', imagecolorallocate($image, 30, 40, 34));
        if (! imagepng($image, $path)) {
            throw new RuntimeException('Could not save the demo travel attachment.');
        }

        return new UploadedFile($path, 'demo.png', 'image/png', null, true);
    }
}
