<?php

namespace Database\Seeders;

use App\Models\School;
use Illuminate\Database\Seeder;

class SchoolsSeeder extends Seeder
{
    /**
     * Seed a starter list of Nigerian universities. Admin can add or disable
     * more from the Schools page.
     */
    public function run(): void
    {
        if (School::query()->exists()) {
            return;
        }

        $schools = [
            ['name' => 'University of Lagos', 'state' => 'Lagos'],
            ['name' => 'University of Ibadan', 'state' => 'Oyo'],
            ['name' => 'Obafemi Awolowo University', 'state' => 'Osun'],
            ['name' => 'University of Nigeria, Nsukka', 'state' => 'Enugu'],
            ['name' => 'Ahmadu Bello University', 'state' => 'Kaduna'],
            ['name' => 'University of Benin', 'state' => 'Edo'],
            ['name' => 'University of Port Harcourt', 'state' => 'Rivers'],
            ['name' => 'Covenant University', 'state' => 'Ogun'],
            ['name' => 'Lagos State University', 'state' => 'Lagos'],
            ['name' => 'University of Ilorin', 'state' => 'Kwara'],
            ['name' => 'Federal University of Technology, Akure', 'state' => 'Ondo'],
            ['name' => 'Nnamdi Azikiwe University', 'state' => 'Anambra'],
            ['name' => 'University of Calabar', 'state' => 'Cross River'],
            ['name' => 'Bayero University Kano', 'state' => 'Kano'],
            ['name' => 'Babcock University', 'state' => 'Ogun'],
            ['name' => 'Federal University of Technology, Minna', 'state' => 'Niger'],
            ['name' => 'University of Jos', 'state' => 'Plateau'],
            ['name' => 'Delta State University', 'state' => 'Delta'],
            ['name' => 'Ekiti State University', 'state' => 'Ekiti'],
            ['name' => 'Rivers State University', 'state' => 'Rivers'],
        ];

        foreach ($schools as $index => $school) {
            School::create([
                ...$school,
                'is_active' => true,
                'sort_order' => $index + 1,
            ]);
        }
    }
}
