<?php

namespace App\Console\Traits;

use App\Models\Venue;
use Illuminate\Support\Facades\DB;

trait VenueReporting
{
    /**
     * Show all venues currently flagged for deletion in the database.
     */
    protected function showAllFlaggedVenues(): void
    {
        $flaggedVenues = Venue::where('status', '3') // FlaggedForDeletion
            ->orderBy('date_flagged_for_deletion', 'desc')
            ->get(['id', 'name', 'physical_address', 'suburb', 'state', 'country_id']);

        if ($flaggedVenues->isEmpty()) {
            return;
        }

        $this->newLine();
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->warn('🗑️  ALL Venues Currently Flagged for Deletion:');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->newLine();
        $this->line("Total: {$flaggedVenues->count()} venue(s)");
        $this->newLine();

        // Load country names for addresses
        $countryIds = $flaggedVenues->pluck('country_id')->unique()->filter();
        $countries = DB::connection('squash_remote')
            ->table('countries')
            ->whereIn('id', $countryIds)
            ->pluck('name', 'id');

        foreach ($flaggedVenues as $venue) {
            $fullAddress = $this->buildCleanAddress(
                $venue->physical_address,
                $venue->suburb,
                $venue->state,
                $countries[$venue->country_id] ?? null
            );
            
            $this->line("{$venue->name}, {$fullAddress}");
        }
        
        $this->newLine();
    }

    /**
     * Build a clean address string without duplicate parts.
     */
    protected function buildCleanAddress(?string $physicalAddress, ?string $suburb, ?string $state, ?string $country): string
    {
        $parts = [];
        
        // Start with physical address if it exists
        if (!empty($physicalAddress)) {
            $parts[] = trim($physicalAddress);
        }
        
        // Add suburb if it's not already in physical address
        if (!empty($suburb)) {
            $suburb = trim($suburb);
            if (!empty($parts)) {
                $lastPart = end($parts);
                if (stripos($lastPart, $suburb) === false) {
                    $parts[] = $suburb;
                }
            } else {
                $parts[] = $suburb;
            }
        }
        
        // Add state if it's not already in previous parts
        if (!empty($state)) {
            $state = trim($state);
            $combinedSoFar = implode(', ', $parts);
            if (stripos($combinedSoFar, $state) === false) {
                $parts[] = $state;
            }
        }
        
        // Add country if it's not already in previous parts
        if (!empty($country)) {
            $country = trim($country);
            $combinedSoFar = implode(', ', $parts);
            if (stripos($combinedSoFar, $country) === false) {
                $parts[] = $country;
            }
        }
        
        return implode(', ', $parts);
    }

    /**
     * Get category name by ID.
     */
    protected function getCategoryName(int $categoryId): string
    {
        $categories = [
            1 => 'Other',
            2 => 'Leisure centre',
            3 => 'School',
            4 => 'Gym or health & fitness centre',
            5 => 'Dedicated facility',
            6 => 'Don\'t know',
            7 => 'Hotel or resort',
            8 => 'College or university',
            9 => 'Military',
            10 => 'Shopping centre',
            11 => 'Community hall',
            12 => 'Private residence',
            13 => 'Business complex',
            14 => 'Private club',
            15 => 'Country club',
            16 => 'Industrial',
        ];

        return $categories[$categoryId] ?? "Unknown (ID: {$categoryId})";
    }
}
