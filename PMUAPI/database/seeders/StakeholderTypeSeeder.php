<?php

namespace Database\Seeders;

use App\Models\Stakeholder;
use App\Models\StakeholderType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class StakeholderTypeSeeder extends Seeder
{
    public function run(): void
    {
        $buyer = StakeholderType::firstOrCreate(['name' => 'Buyer'], ['description' => 'Purchases fish and seafood']);
        $broker = StakeholderType::firstOrCreate(['name' => 'Broker'], ['description' => 'Facilitates transactions']);
        $renter = StakeholderType::firstOrCreate(['name' => 'Renter'], ['description' => 'Rents port facilities']);

        if (! Schema::hasColumn('stakeholders', 'type')) {
            return;
        }

        Stakeholder::where('type', 'buyer')->update(['stakeholder_type_id' => $buyer->id]);
        Stakeholder::where('type', 'broker')->update(['stakeholder_type_id' => $broker->id]);
        Stakeholder::where('type', 'renter')->update(['stakeholder_type_id' => $renter->id]);
    }
}
