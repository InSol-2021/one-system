<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RebuildIndexesCommand extends Command
{
    protected $signature = 'cas:rebuild-indexes {--force : Skip confirmation prompt}';
    protected $description = 'Rebuild database indexes for optimal performance';

    public function handle()
    {
        $this->info("CAS Index Rebuild Utility");
        $this->info("=" . str_repeat("=", 50));
        
        $force = $this->option('force');
        
        if (!$force) {
            $this->warn("This operation will rebuild all indexes and may take several minutes.");
            if (!$this->confirm('Continue with index rebuild?')) {
                $this->line('Operation cancelled.');
                return 0;
            }
        }
        
        try {
            // Get all indexes for CAS schemas
            $indexes = DB::select("
                SELECT 
                    schemaname,
                    tablename,
                    indexname,
                    indexdef
                FROM pg_indexes 
                WHERE schemaname IN ('cas_user', 'cas_admin', 'cas_audit')
                AND indexname NOT LIKE '%_pkey'  -- Skip primary keys
                ORDER BY schemaname, tablename, indexname
            ");
            
            $this->line("Found " . count($indexes) . " indexes to rebuild");
            $this->line("");
            
            // Show current index status
            $this->info("Current Index Statistics:");
            $indexStats = DB::select("
                SELECT 
                    schemaname,
                    relname AS tablename,
                    indexrelname AS indexname,
                    idx_scan,
                    idx_tup_read,
                    idx_tup_fetch
                FROM pg_stat_user_indexes 
                WHERE schemaname IN ('cas_user', 'cas_admin', 'cas_audit')
                ORDER BY idx_scan DESC
            ");
            
            foreach ($indexStats as $stat) {
                $usage = $stat->idx_scan > 0 ? "Used {$stat->idx_scan} times" : "Never used";
                $this->line("  {$stat->schemaname}.{$stat->indexname}: {$usage}");
            }
            
            $this->line("");
            
            // Rebuild indexes
            $this->info("Rebuilding Indexes:");
            $rebuiltCount = 0;
            $errors = [];
            
            foreach ($indexes as $index) {
                try {
                    $this->line("  Rebuilding {$index->schemaname}.{$index->indexname}...");
                    
                    // REINDEX command
                    DB::statement("REINDEX INDEX \"{$index->schemaname}\".\"{$index->indexname}\"");
                    
                    $rebuiltCount++;
                } catch (\Exception $e) {
                    $error = "Failed to rebuild {$index->schemaname}.{$index->indexname}: " . $e->getMessage();
                    $this->line("    ✗ {$error}");
                    $errors[] = $error;
                }
            }
            
            // Final statistics
            $this->line("");
            $this->info("Index Rebuild Summary:");
            $this->info("-" . str_repeat("-", 30));
            $this->line("Indexes rebuilt: {$rebuiltCount}");
            $this->line("Errors encountered: " . count($errors));
            
            if (!empty($errors)) {
                $this->line("");
                $this->warn("Errors:");
                foreach ($errors as $error) {
                    $this->line("  • {$error}");
                }
            }
            
            $this->line("");
            if (empty($errors)) {
                $this->info("✓ Index rebuild completed successfully!");
            } else {
                $this->warn("Index rebuild completed with " . count($errors) . " errors.");
            }
            
            return empty($errors) ? 0 : 1;
            
        } catch (\Exception $e) {
            $this->error("Index rebuild failed: " . $e->getMessage());
            return 1;
        }
    }
}