<?php

namespace Database\Seeders;

use App\Enums\Gender;
use App\Enums\UserRole;
use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Models\Profile;
use App\Models\School;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Development-only accounts for exercising discovery, chat, Crush, transfer
 * and moderation flows. Running it again updates the same 100 accounts rather
 * than creating duplicates, so it is safe to repeat.
 *
 * Sign in with any of:
 *   test001@barnee.test … test100@barnee.test / Password123!
 * Every account has PIN 4821.
 */
class TestUsersSeeder extends Seeder
{
    private const COUNT = 100;

    private const PASSWORD = 'Password123!';

    private const PIN = '4821';

    /**
     * Approximate city and coordinates for each school state, so distance
     * filters have something realistic to work with.
     *
     * @var array<string, array{city: string, lat: float, lng: float}>
     */
    private const LOCATIONS = [
        'lagos' => ['city' => 'Yaba', 'lat' => 6.5244, 'lng' => 3.3792],
        'oyo' => ['city' => 'Ibadan', 'lat' => 7.3775, 'lng' => 3.9470],
        'osun' => ['city' => 'Ile-Ife', 'lat' => 7.4905, 'lng' => 4.5521],
        'enugu' => ['city' => 'Nsukka', 'lat' => 6.8567, 'lng' => 7.3958],
        'kaduna' => ['city' => 'Zaria', 'lat' => 11.0855, 'lng' => 7.7199],
        'edo' => ['city' => 'Benin City', 'lat' => 6.3350, 'lng' => 5.6037],
        'rivers' => ['city' => 'Port Harcourt', 'lat' => 4.8156, 'lng' => 7.0498],
        'ogun' => ['city' => 'Abeokuta', 'lat' => 7.1475, 'lng' => 3.3619],
        'kwara' => ['city' => 'Ilorin', 'lat' => 8.4966, 'lng' => 4.5421],
        'ondo' => ['city' => 'Akure', 'lat' => 7.2571, 'lng' => 5.2058],
        'anambra' => ['city' => 'Awka', 'lat' => 6.2109, 'lng' => 7.0740],
        'cross river' => ['city' => 'Calabar', 'lat' => 4.9757, 'lng' => 8.3417],
        'kano' => ['city' => 'Kano', 'lat' => 12.0022, 'lng' => 8.5920],
        'niger' => ['city' => 'Minna', 'lat' => 9.5836, 'lng' => 6.5463],
        'plateau' => ['city' => 'Jos', 'lat' => 9.8965, 'lng' => 8.8583],
        'delta' => ['city' => 'Asaba', 'lat' => 6.1980, 'lng' => 6.7280],
        'ekiti' => ['city' => 'Ado-Ekiti', 'lat' => 7.6211, 'lng' => 5.2214],
    ];

    /**
     * @var array<int, string>
     */
    private const MALE_NAMES = [
        'Chidi', 'Emeka', 'Tunde', 'Femi', 'Ibrahim', 'Musa', 'Adewale', 'Kunle', 'Segun', 'Uche',
        'Nnamdi', 'Bola', 'Dayo', 'Lanre', 'Sadiq', 'Kelechi', 'Obinna', 'Ifeanyi', 'Gbenga', 'Yakubu',
        'Suleiman', 'Chinedu', 'Rotimi', 'Ayo', 'Bashir',
    ];

    /**
     * @var array<int, string>
     */
    private const FEMALE_NAMES = [
        'Amaka', 'Ngozi', 'Funke', 'Tolu', 'Aisha', 'Zainab', 'Yetunde', 'Bisi', 'Chioma', 'Adaeze',
        'Halima', 'Kemi', 'Nike', 'Sade', 'Ifeoma', 'Teniola', 'Damilola', 'Fatima', 'Chiamaka', 'Yemi',
        'Amina', 'Oluwaseun', 'Rita', 'Hauwa', 'Bimpe',
    ];

    /**
     * @var array<int, string>
     */
    private const LAST_NAMES = [
        'Okeke', 'Adeyemi', 'Balogun', 'Eze', 'Ibrahim', 'Okafor', 'Bello', 'Ogunleye', 'Nwosu', 'Abubakar',
        'Adebayo', 'Chukwu', 'Mohammed', 'Olawale', 'Umeh', 'Danjuma', 'Ojo', 'Ishola', 'Nwachukwu', 'Salami',
    ];

    /**
     * @var array<int, string>
     */
    private const BIOS = [
        'Final year student. Jollof, Afrobeats and long walks on the beach.',
        'Here for good conversation and better vibes.',
        'Engineering by day, playlist curator by night.',
        'Campus food critic. Ask me where to eat.',
        'Quiet until you get me talking about films.',
        'Keeping it simple: God, books and good company.',
        'Looking for someone to explore the city with.',
        'Part-time trader, full-time overthinker.',
        'Actually touches grass. Occasionally.',
        'New here, so be nice.',
    ];

    /**
     * @var array<int, string>
     */
    private const DEPARTMENTS = [
        'Computer Science', 'Law', 'Medicine', 'Economics', 'Mass Communication',
        'Accounting', 'Engineering', 'Psychology', 'Political Science', 'Biochemistry',
    ];

    /**
     * @var array<int, string>
     */
    private const LEVELS = ['100', '200', '300', '400', '500'];

    /**
     * @var array<int, string>
     */
    private const GOALS = ['Long-term', 'Something casual', 'Friends first', 'Not sure yet'];

    /**
     * @var array<int, string>
     */
    private const INTERESTS = [
        'Music', 'Food', 'Travel', 'Movies', 'Sports', 'Reading', 'Gaming', 'Fashion',
        'Photography', 'Art', 'Cooking', 'Dancing',
    ];

    /**
     * @var array<int, string>
     */
    private const TRAITS = ['Ambitious', 'Funny', 'Calm', 'Adventurous', 'Kind', 'Shy', 'Outgoing', 'Loyal'];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('TestUsersSeeder is development-only and was skipped in production.');

            return;
        }

        if (School::query()->doesntExist()) {
            $this->call(SchoolsSeeder::class);
        }

        /*
         * Curated schools carry a positive sort_order. Factory-generated ones
         * default to 0 and would otherwise sort first and win the round-robin,
         * so prefer the curated list and only fall back to every active school.
         *
         * @var array<int, School> $schools
         */
        $schools = School::query()
            ->where('is_active', true)
            ->where('sort_order', '>', 0)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'state'])
            ->all();

        if ($schools === []) {
            $schools = School::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'name', 'state'])
                ->all();
        }

        if ($schools === []) {
            $this->command?->error('No active schools found. Seed the schools table first.');

            return;
        }

        $wallets = app(WalletService::class);
        $wallets->platformWallet();

        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($schools, $wallets, &$created, &$updated): void {
            foreach (range(1, self::COUNT) as $index) {
                $username = 'test'.str_pad((string) $index, 3, '0', STR_PAD_LEFT);
                $email = $username.'@barnee.test';
                $gender = $index % 2 === 0 ? Gender::Female : Gender::Male;
                $name = $this->nameFor($index, $gender);

                /** @var School $school */
                $school = $schools[($index - 1) % count($schools)];
                $location = self::LOCATIONS[mb_strtolower((string) $school->state)] ?? self::LOCATIONS['lagos'];

                $subscribed = $index <= 80;
                $verified = $index <= 60;

                $user = User::query()->firstOrNew(['email' => $email]);

                $user->forceFill([
                    'name' => $name,
                    'username' => $username,
                    'role' => UserRole::User,
                    'email_verified_at' => now(),
                    'last_active_at' => now()->subMinutes(($index * 17) % 1440),
                    'has_subscribed_at' => $subscribed ? now()->subDays(($index % 20) + 1) : null,
                    'pin_failed_attempts' => 0,
                    'pin_locked_until' => null,
                    'school_email' => $verified ? $username.'@student.barnee.test' : null,
                    'school_verified_at' => $verified ? now()->subDays(($index % 20) + 1) : null,
                    'terms_accepted_at' => now(),
                    'privacy_accepted_at' => now(),
                    'consent_version' => config('legal.version'),
                    'warned_at' => null,
                    'suspended_at' => null,
                    'banned_at' => null,
                ]);

                if (! $user->exists) {
                    $user->password = self::PASSWORD;
                    $user->pin_hash = self::PIN;
                } elseif (blank($user->pin_hash)) {
                    $user->pin_hash = self::PIN;
                }

                $existed = $user->exists;

                $user->save();

                $existed ? $updated++ : $created++;

                Profile::query()->updateOrCreate(
                    ['user_id' => $user->getKey()],
                    [
                        'school_id' => $school->getKey(),
                        'avatar_id' => null,
                        'is_incognito' => $index % 5 === 0,
                        'gender' => $gender,
                        'interested_in' => $gender === Gender::Male ? Gender::Female : Gender::Male,
                        'date_of_birth' => now()
                            ->subYears(18 + ($index % 10))
                            ->subDays(($index * 11) % 300)
                            ->toDateString(),
                        'bio' => self::BIOS[($index - 1) % count(self::BIOS)],
                        'department' => self::DEPARTMENTS[($index - 1) % count(self::DEPARTMENTS)],
                        'level' => self::LEVELS[($index - 1) % count(self::LEVELS)],
                        'work' => 'Student',
                        'lat' => $location['lat'] + ((($index % 21) - 10) / 1000),
                        'lng' => $location['lng'] + ((($index % 21) - 10) / 1000),
                        'city' => $location['city'],
                        'state' => $school->state,
                        'details' => $this->detailsFor($index),
                        'onboarded_at' => now()->subDays($index % 30),
                    ],
                );

                if (! $subscribed) {
                    continue;
                }

                $wallet = $wallets->walletFor($user);

                $wallets->credit(
                    $wallet,
                    WalletBucket::Purchased,
                    200 + (($index * 37) % 600),
                    WalletEntryType::Adjustment,
                    'seed:'.$username.':purchased',
                    meta: ['seed' => true, 'reason' => 'Test account top-up'],
                );

                $wallets->credit(
                    $wallet,
                    WalletBucket::Earned,
                    100 + (($index * 53) % 400),
                    WalletEntryType::Adjustment,
                    'seed:'.$username.':earned',
                    meta: ['seed' => true, 'reason' => 'Test account earnings'],
                );
            }
        });

        $this->command?->info(sprintf(
            'Seeded %d test accounts (%d new, %d updated). Sign in as test001@barnee.test … test100@barnee.test / %s. PIN: %s.',
            self::COUNT,
            $created,
            $updated,
            self::PASSWORD,
            self::PIN,
        ));
    }

    private function nameFor(int $index, Gender $gender): string
    {
        $first = $gender === Gender::Female
            ? self::FEMALE_NAMES[($index - 1) % count(self::FEMALE_NAMES)]
            : self::MALE_NAMES[($index - 1) % count(self::MALE_NAMES)];

        $last = self::LAST_NAMES[($index - 1) % count(self::LAST_NAMES)];

        return $first.' '.$last;
    }

    /**
     * @return array<string, mixed>
     */
    private function detailsFor(int $index): array
    {
        $interestStart = $index % count(self::INTERESTS);
        $traitStart = $index % count(self::TRAITS);

        return [
            'relationship_goal' => self::GOALS[($index - 1) % count(self::GOALS)],
            'height_cm' => 155 + (($index * 7) % 41),
            'religion' => ['Christian', 'Muslim', 'Other', null][$index % 4],
            'smoking' => $index % 3 === 0 ? 'Occasionally' : 'Never',
            'drinking' => ['Never', 'Socially', 'Occasionally'][$index % 3],
            'interests' => [
                self::INTERESTS[$interestStart],
                self::INTERESTS[($interestStart + 3) % count(self::INTERESTS)],
                self::INTERESTS[($interestStart + 6) % count(self::INTERESTS)],
            ],
            'traits' => [
                self::TRAITS[$traitStart],
                self::TRAITS[($traitStart + 2) % count(self::TRAITS)],
            ],
            'languages' => ['English', 'Pidgin'],
        ];
    }
}
