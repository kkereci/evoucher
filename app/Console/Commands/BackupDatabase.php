<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class BackupDatabase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:backup 
                            {--path= : Custom backup path (default: storage/backups)}
                            {--filename= : Custom filename (default: auto-generated)}
                            {--compress : Compress the backup file with gzip}
                            {--tables= : Comma-separated list of specific tables to backup}
                            {--exclude= : Comma-separated list of tables to exclude}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a complete database backup as SQL file';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $startTime = microtime(true);
        
        try {
            // Get database configuration
            $config = config('database.connections.' . config('database.default'));
            
            if (!$config) {
                $this->error('Database configuration not found');
                return 1;
            }

            // Validate database connection
            try {
                DB::connection()->getPdo();
                $this->info('Database connection verified.');
            } catch (\Exception $e) {
                $this->error('Database connection failed: ' . $e->getMessage());
                return 1;
            }

            // Prepare backup parameters
            $backupPath = $this->option('path') ?: storage_path('backups');
            $filename = $this->option('filename') ?: $this->generateFilename();
            $compress = $this->option('compress');
            $specificTables = $this->option('tables') ? explode(',', $this->option('tables')) : null;
            $excludeTables = $this->option('exclude') ? explode(',', $this->option('exclude')) : [];

            // Ensure backup directory exists
            if (!is_dir($backupPath)) {
                mkdir($backupPath, 0755, true);
                $this->info("Created backup directory: {$backupPath}");
            }

            $fullPath = $backupPath . '/' . $filename;
            
            $this->info("Starting database backup...");
            $this->info("- Database: {$config['database']}");
            $this->info("- Host: {$config['host']}");
            $this->info("- Backup path: {$fullPath}");
            $this->info("- Compress: " . ($compress ? 'Yes' : 'No'));
            
            if ($specificTables) {
                $this->info("- Tables: " . implode(', ', $specificTables));
            } elseif (!empty($excludeTables)) {
                $this->info("- Excluding tables: " . implode(', ', $excludeTables));
            }
            
            $this->newLine();

            // Build mysqldump command
            $command = $this->buildMysqldumpCommand($config, $fullPath, $specificTables, $excludeTables, $compress);
            
            $this->info("Executing backup...");
            
            // Execute the backup
            $output = [];
            $returnCode = null;
            exec($command, $output, $returnCode);

            if ($returnCode !== 0) {
                $this->error('Backup failed with return code: ' . $returnCode);
                $this->error('Error output: ' . implode("\n", $output));
                return 1;
            }

            // Verify backup file was created
            $finalPath = $compress ? $fullPath . '.gz' : $fullPath;
            
            if (!file_exists($finalPath)) {
                $this->error('Backup file was not created: ' . $finalPath);
                return 1;
            }

            $fileSize = $this->formatBytes(filesize($finalPath));
            $duration = round(microtime(true) - $startTime, 2);

            $this->info("✅ Backup completed successfully!");
            $this->info("- File: {$finalPath}");
            $this->info("- Size: {$fileSize}");
            $this->info("- Duration: {$duration} seconds");

            // Log the backup
            Log::info('Database backup completed', [
                'file' => $finalPath,
                'size' => filesize($finalPath),
                'duration' => $duration,
                'tables_count' => $this->getTableCount($specificTables, $excludeTables),
                'compressed' => $compress
            ]);

            // Clean up old backups (keep last 5)
            $this->cleanupOldBackups($backupPath);

            return 0;

        } catch (\Exception $e) {
            $this->error('Backup failed: ' . $e->getMessage());
            Log::error('Database backup failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return 1;
        }
    }

    /**
     * Build mysqldump command
     */
    private function buildMysqldumpCommand($config, $filePath, $specificTables, $excludeTables, $compress)
    {
        $command = 'mysqldump';
        
        // Connection parameters
        $command .= " --host={$config['host']}";
        $command .= " --port=" . ($config['port'] ?? 3306);
        $command .= " --user={$config['username']}";
        
        if (!empty($config['password'])) {
            $command .= " --password=" . escapeshellarg($config['password']);
        }

        // Dump options
        $command .= " --single-transaction";  // For InnoDB consistency
        $command .= " --routines";            // Include stored procedures
        $command .= " --triggers";            // Include triggers
        $command .= " --lock-tables=false";   // Don't lock tables
        $command .= " --add-drop-table";      // Add DROP TABLE statements
        $command .= " --disable-keys";        // Disable keys for faster import
        $command .= " --extended-insert";     // Use extended INSERT syntax

        // Database name
        $command .= " {$config['database']}";

        // Specific tables or exclude tables
        if ($specificTables) {
            $command .= " " . implode(' ', array_map('escapeshellarg', $specificTables));
        } elseif (!empty($excludeTables)) {
            foreach ($excludeTables as $table) {
                $command .= " --ignore-table={$config['database']}.{$table}";
            }
        }

        // Output redirection
        if ($compress) {
            $command .= " | gzip > " . escapeshellarg($filePath . '.gz');
        } else {
            $command .= " > " . escapeshellarg($filePath);
        }

        // Redirect stderr to stdout for error capture
        $command .= " 2>&1";

        return $command;
    }

    /**
     * Generate backup filename
     */
    private function generateFilename()
    {
        $dbName = config('database.connections.' . config('database.default'))['database'];
        $timestamp = Carbon::now()->format('Y-m-d_H-i-s');
        return "{$dbName}_backup_{$timestamp}.sql";
    }

    /**
     * Get count of tables that will be backed up
     */
    private function getTableCount($specificTables, $excludeTables)
    {
        if ($specificTables) {
            return count($specificTables);
        }
        
        $allTables = DB::select('SHOW TABLES');
        $totalTables = count($allTables);
        
        return $totalTables - count($excludeTables);
    }

    /**
     * Format bytes to human readable format
     */
    private function formatBytes($bytes, $precision = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, $precision) . ' ' . $units[$i];
    }

    /**
     * Clean up old backup files (keep last 5)
     */
    private function cleanupOldBackups($backupPath)
    {
        $files = glob($backupPath . '/*.sql*');
        
        if (count($files) <= 5) {
            return; // Keep all if 5 or fewer
        }

        // Sort by modification time (newest first)
        usort($files, function($a, $b) {
            return filemtime($b) - filemtime($a);
        });

        // Delete files beyond the first 5
        $filesToDelete = array_slice($files, 5);
        
        foreach ($filesToDelete as $file) {
            if (unlink($file)) {
                $this->line("Cleaned up old backup: " . basename($file));
            }
        }
    }
}