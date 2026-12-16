<?php

namespace AtomFramework\Extensions;

use AtomFramework\Helpers\PathResolver;
use Illuminate\Database\Capsule\Manager as DB;

class MigrationHandler
{
    protected string $pluginsPath;

    public function __construct(?string $pluginsPath = null)
    {
        $this->pluginsPath = $pluginsPath ?? PathResolver::getPluginsDir();
    }

    /**
     * Check if extension has migrations
     */
    public function hasMigrations(string $machineName): bool
    {
        $migrationsPath = "{$this->pluginsPath}/{$machineName}/database/migrations";
        
        if (!is_dir($migrationsPath)) {
            return false;
        }

        $files = glob("{$migrationsPath}/*.php");
        return !empty($files);
    }

    /**
     * Check if extension has SQL file
     */
    public function hasSqlFile(string $machineName): bool
    {
        $sqlPath = "{$this->pluginsPath}/{$machineName}/database/install.sql";
        return file_exists($sqlPath);
    }

    /**
     * Get migration files for extension
     */
    public function getMigrationFiles(string $machineName): array
    {
        $migrationsPath = "{$this->pluginsPath}/{$machineName}/database/migrations";
        
        if (!is_dir($migrationsPath)) {
            return [];
        }

        $files = glob("{$migrationsPath}/*.php");
        sort($files);
        return $files;
    }

    /**
     * Run migrations for extension
     */
    public function runMigrations(string $machineName): array
    {
        $results = ['success' => [], 'failed' => [], 'skipped' => []];
        $files = $this->getMigrationFiles($machineName);

        foreach ($files as $file) {
            $className = $this->getClassNameFromFile($file);

            try {
                if ($className) {
                    require_once $file;

                    if (!class_exists($className)) {
                        $results['skipped'][] = basename($file) . " (class {$className} not found)";
                        continue;
                    }

                    $migration = new $className();
                } else {
                    // A migration written as "return new class { ... }" has no class
                    // name to find; the object is what the file returns.
                    $migration = require $file;
                }

                if (!is_object($migration)) {
                    $results['skipped'][] = basename($file) . ' (no migration found)';
                    continue;
                }
                
                if (method_exists($migration, 'up')) {
                    $migration->up();
                    $results['success'][] = basename($file);
                }
            } catch (\Exception $e) {
                // Check if it's a "table already exists" error
                if (strpos($e->getMessage(), 'already exists') !== false) {
                    $results['skipped'][] = basename($file) . ' (tables exist)';
                } else {
                    $results['failed'][] = basename($file) . ': ' . $e->getMessage();
                }
            }
        }

        return $results;
    }

    /**
     * Run SQL file for extension
     */
    public function runSqlFile(string $machineName): bool
    {
        $sqlPath = "{$this->pluginsPath}/{$machineName}/database/install.sql";
        
        if (!file_exists($sqlPath)) {
            return false;
        }

        $sql = file_get_contents($sqlPath);

        try {
            foreach ($this->splitDelimiterBlocks($sql) as $chunk) {
                DB::unprepared($chunk);
            }

            return true;
        } catch (\Exception $e) {
            throw new \RuntimeException("SQL execution failed: " . $e->getMessage());
        }
    }

    /**
     * Split SQL at DELIMITER directives, which only the mysql command-line client
     * understands. Text outside a DELIMITER block stays one multi-statement chunk,
     * as before; inside a block each statement ends at the custom delimiter and is
     * sent on its own. Without this, an install.sql holding a stored procedure
     * failed with error 1064 at the procedure and stopped there.
     *
     * @return string[]
     */
    public function splitDelimiterBlocks(string $sql): array
    {
        if (!preg_match('/^\s*DELIMITER\s+\S+/mi', $sql)) {
            return [$sql];
        }

        $chunks = [];
        $buffer = '';
        $delimiter = ';';

        foreach (preg_split('/\R/', $sql) as $line) {
            if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $m)) {
                if ('' !== trim($buffer)) {
                    $chunks[] = $buffer;
                }
                $buffer = '';
                $delimiter = $m[1];

                continue;
            }

            if (';' === $delimiter) {
                $buffer .= $line."\n";

                continue;
            }

            // Inside a block: a statement ends where the line ends with the delimiter.
            $trimmed = rtrim($line);
            if (str_ends_with($trimmed, $delimiter)) {
                $buffer .= substr($trimmed, 0, -strlen($delimiter))."\n";
                if ('' !== trim($buffer)) {
                    $chunks[] = $buffer;
                }
                $buffer = '';
            } else {
                $buffer .= $line."\n";
            }
        }

        if ('' !== trim($buffer)) {
            $chunks[] = $buffer;
        }

        // A chunk of comments only would be an empty query.
        return array_values(array_filter($chunks, function ($c) {
            return '' !== trim(preg_replace('/^\s*--.*$/m', '', $c));
        }));
    }

    /**
     * Get SQL file path for manual installation
     */
    public function getSqlFilePath(string $machineName): ?string
    {
        $sqlPath = "{$this->pluginsPath}/{$machineName}/database/install.sql";
        return file_exists($sqlPath) ? $sqlPath : null;
    }

    /**
     * Rollback migrations
     */
    public function rollbackMigrations(string $machineName): array
    {
        $results = ['success' => [], 'failed' => []];
        $files = array_reverse($this->getMigrationFiles($machineName));

        foreach ($files as $file) {
            $className = $this->getClassNameFromFile($file);
            
            if (!$className) {
                continue;
            }

            require_once $file;

            if (!class_exists($className)) {
                continue;
            }

            try {
                $migration = new $className();
                
                if (method_exists($migration, 'down')) {
                    $migration->down();
                    $results['success'][] = basename($file);
                }
            } catch (\Exception $e) {
                $results['failed'][] = basename($file) . ': ' . $e->getMessage();
            }
        }

        return $results;
    }

    /**
     * Extract class name from migration file
     */
    protected function getClassNameFromFile(string $file): ?string
    {
        $content = file_get_contents($file);
        
        if (preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+(\w+)/m', $content, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Check if required tables exist
     */
    public function tablesExist(array $tables): bool
    {
        foreach ($tables as $table) {
            try {
                $exists = DB::select("SHOW TABLES LIKE ?", [$table]);
                if (empty($exists)) {
                    return false;
                }
            } catch (\Exception $e) {
                return false;
            }
        }
        return true;
    }
}
