<?php

namespace App\Console\Commands;

use App\Models\Venue;
use App\Services\VenueCategorizer;
use App\Console\Traits\VenueReporting;
use Illuminate\Console\Command;

class FindVenueCourts extends Command
{
    use VenueReporting;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'venues:find-courts
                            {--batch=10 : Number of venues to process}
                            {--dry-run : Preview without updating database}
                            {--id= : Process specific venue ID}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Stage C: Find court counts for venues using AI and Web Search';

    protected VenueCategorizer $categorizer;

    public function __construct(VenueCategorizer $categorizer)
    {
        parent::__construct();
        $this->categorizer = $categorizer;
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('🏸 Stage C: Find Venue Court Counts');
        $this->newLine();

        $batchSize = (int) $this->option('batch');
        $dryRun = $this->option('dry-run');
        $venueId = $this->option('id');

        if ($venueId) {
            $venues = Venue::where('id', $venueId)->get();
            $this->info("Processing single venue #{$venueId}");
        } else {
            // Target venues with no court count info
            $venues = Venue::where('status', '1')
                ->whereNotNull('g_place_id')
                ->where(function($q) {
                    $q->whereNull('no_of_courts')
                      ->orWhere('no_of_courts', 0);
                })
                ->orderBy('updated_at', 'asc')
                ->limit($batchSize)
                ->get();
            
            $this->info("Processing batch of {$venues->count()} venues without court counts...");
        }

        if ($venues->isEmpty()) {
            $this->warn('No venues found needing court counts.');
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->warn('🔍 DRY RUN MODE - No database changes will be made');
        } elseif (!$venueId && !$this->confirm("This will search for court counts for {$venues->count()} venues. Continue?", true)) {
            return self::SUCCESS;
        }

        $this->newLine();

        $stats = [
            'processed' => 0,
            'found_courts' => 0,
            'evidence_found_only' => 0,
            'no_evidence' => 0,
            'flagged_deletion' => 0,
            'manual_review' => 0,
        ];

        $bar = $this->output->createProgressBar($venues->count());
        $bar->start();

        foreach ($venues as $venue) {
            // We need google places data for the search
            // Ideally verifyVenue would return it, but we can't assume we have it cached.
            // We'll call verifyVenue first (Stage A is prerequisite) or just getPlaceDetails if we assume verified.
            // To be safe/robust, we'll call verifyVenue to get the data.
            
            $verifyResult = $this->categorizer->verifyVenue($venue);
            if ($verifyResult['error']) {
                $bar->advance();
                continue; // Skip if verification fails
            }

            $googlePlacesData = $verifyResult['google_places_data'];
            
            $result = $this->categorizer->findCourts($venue, $googlePlacesData);
            $stats['processed']++;

            if ($result['court_count_found'] !== null) {
                $stats['found_courts']++;
                if ($result['court_count_updated']) {
                     $this->newLine();
                     $this->info("   ✅ Found {$result['court_count_found']} courts for #{$venue->id} ({$result['court_count_confidence']})");
                }
            } elseif ($result['court_count_flagged_for_deletion']) {
                $stats['flagged_deletion']++;
                $this->newLine();
                $this->error("   🗑️  Flagged #{$venue->id} for deletion (No evidence)");
            } elseif ($result['manual_review_required']) {
                $stats['manual_review']++;
                $this->newLine();
                $this->warn("   ⚠️  Manual review required for #{$venue->id}");
            } else {
                // Evidence found but no count, or no evidence but deferred
                if (isset($result['verification_status']) && $result['verification_status'] === 'evidence_found') {
                    $stats['evidence_found_only']++;
                } else {
                    $stats['no_evidence']++;
                }
            }
            
            // Touch updated_at
            if (!$dryRun) {
                Venue::where('id', $venue->id)->update(['updated_at' => now()]);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->info('📊 Summary:');
        $this->table(['Metric', 'Count'], [
            ['Processed', $stats['processed']],
            ['Courts Found & Updated', $stats['found_courts']],
            ['Evidence Found (No Count)', $stats['evidence_found_only']],
            ['No Evidence (Deferred)', $stats['manual_review']], // Manual review often comes from deferral
            ['Flagged for Deletion', $stats['flagged_deletion']],
        ]);

        // Show all currently flagged venues
        $this->showAllFlaggedVenues();

        return self::SUCCESS;
    }
}

