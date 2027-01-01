<?php

namespace App\Console\Commands\Concerns;

trait GuardsE2eExecution
{
    /**
     * Ensure destructive or test-only E2E commands never execute against production or non-E2E databases.
     */
    protected function ensureSafeE2eExecution(): bool
    {
        if (app()->isProduction()) {
            $this->components->error('The E2E helper command cannot run in production.');

            return false;
        }

        $connection = (string) config('database.default');
        $database = realpath((string) config("database.connections.{$connection}.database"));
        $name = app()->environment('e2e') && env('PRISM_E2E_REALTIME') === '1' ? 'e2e-realtime.sqlite' : 'e2e.sqlite';
        $e2eDatabase = realpath(database_path($name));

        if (
            $connection !== 'sqlite'
            || filled(config("database.connections.{$connection}.url"))
            || $database === false
            || $e2eDatabase === false
            || $database !== $e2eDatabase
        ) {
            $this->components->error("This E2E helper command requires the dedicated database/{$name} connection.");

            return false;
        }

        return true;
    }
}
