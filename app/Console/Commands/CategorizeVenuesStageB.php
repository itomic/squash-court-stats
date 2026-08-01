<?php

namespace App\Console\Commands;

use App\Models\Venue;
use App\Services\VenueCategorizer;
use App\Services\VenueCategoryUpdater;
use App\Services\NewCategoryDetector;
use App\Console\Traits\VenueReporting;
use Illuminate\Console\Command;

class CategorizeVenuesStageB extends Command
{
    use VenueReporting;

    protected $signature = 'venues:categorize-stage-b
                            {--batch=10 : Number of venues to process}
                            {--dry-run : Preview without updating database}
                            {--include-other : Also process "Other" category venues}
                            {--min-confidence=MEDIUM : Minimum confidence level to auto-update}
                            {--no-ai : Disable AI fallback}
                            {--id= : Process specific venue ID}';

    protected $description = 'Stage B: Categorize venues using Google Places and AI';

    protected VenueCategorizer $categorizer;
    protected VenueCategoryUpdater $updater;
    protected NewCategoryDetector $detector;

    public function __construct(
        VenueCategorizer $categorizer,
        VenueCategoryUpdater $updater,
        NewCategoryDetector $detector
    ) {
        parent::__construct();
        $this->categorizer = $categorizer;
        $this->updater = $updater;
        $this->detector = $detector;
    }

    public function handle(): int
    {
        $this->info('🏷️  Stage B: Venue Categorization');
        $this->newLine();

        $batchSize = (int) $this->option('batch');
        $dryRun = $this->option('dry-run');
        $includeOther = $this->option('include-other');
        $minConfidence = strtoupper($this->option('min-confidence'));
        $useAI = !$this->option('no-ai');
        $venueId = $this->option('id');

        if ($venueId) {
            $venues = Venue::where('id', $venueId)->get();
        } else {
            $query = Venue::where('status', '1')
                ->whereNotNull('g_place_id');

            if ($includeOther) {
                $query->whereIn('category_id', [1, 6]);
            } else {
                $query->where('category_id', 6);
            }

            $venues = $query->orderBy('updated_at', 'asc')
                ->limit($batchSize)
                ->get();
        }

        if ($venues->isEmpty()) {
            $this->warn('No venues found needing categorization.');
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->warn('🔍 DRY RUN MODE');
        } elseif (!$venueId && !$this->confirm("Categorize {$venues->count()} venues?")) {
            return self::SUCCESS;
        }

        $stats = ['updated' => 0, 'skipped' => 0, 'failed' => 0];
        $bar = $this->output->createProgressBar($venues->count());
        $bar->start();

        foreach ($venues as $venue) {
            // Get Google Data first
            $verifyResult = $this->categorizer->verifyVenue($venue);
            if ($verifyResult['error']) {
                $bar->advance();
                continue;
            }
            $googlePlacesData = $verifyResult['google_places_data'];

            // Determine Category
            $result = $this->categorizer->determineCategory($venue, $googlePlacesData, $useAI);
            
            // Merge IDs for the updater/output
            $result['venue_id'] = $venue->id;
            $result['venue_name'] = $venue->name;
            $result['venue_address'] = $venue->physical_address;
            $result['g_place_id'] = $venue->g_place_id;

            if ($result['recommended_category_id']) {
                if ($this->shouldUpdate($result['confidence'], $minConfidence)) {
                    if (!$dryRun) {
                        $updateResult = $this->updater->updateVenue(
                            $venue->id,
                            $result['recommended_category_id'],
                            $result
                        );
                        
                        if ($updateResult['success']) {
                            $stats['updated']++;
                            $this->newLine();
                            $this->info("   ✅ Updated #{$venue->id} to ID {$result['recommended_category_id']} ({$result['confidence']})");
                        } else {
                            $stats['failed']++;
                        }
                    } else {
                        $stats['updated']++; // Count as updated for dry run stats
                        $this->newLine();
                        $this->info("   [Dry Run] Would update #{$venue->id} to ID {$result['recommended_category_id']} ({$result['confidence']})");
                    }
                } else {
                    $stats['skipped']++;
                    $this->newLine();
                    $this->line("   ⏭️  Skipped #{$venue->id} - confidence {$result['confidence']} too low");
                }
            } else {
                $stats['skipped']++;
            }

            if (!$dryRun) {
                Venue::where('id', $venue->id)->update(['updated_at' => now()]);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        
        $this->info('📊 Summary:');
        $this->table(['Metric', 'Count'], [
            ['Updated', $stats['updated']],
            ['Skipped (Low Confidence)', $stats['skipped']],
            ['Failed', $stats['failed']],
        ]);

        return self::SUCCESS;
    }

    protected function shouldUpdate(string $confidence, string $minConfidence): bool
    {
        $levels = ['LOW' => 1, 'MEDIUM' => 2, 'HIGH' => 3];
        return $levels[$confidence] >= $levels[$minConfidence];
    }
}

