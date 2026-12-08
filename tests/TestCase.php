<?php

namespace Milepost\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Milepost\MilepostServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RuntimeException;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [MilepostServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', $this->testConnection());

        $app['config']->set('queue.default', 'sync');
        $app['config']->set('queue.failed.database', 'testing');
        $app['config']->set('queue.batching.database', 'testing');
        $app['config']->set('milepost.stop_check_interval', 0);
    }

    /**
     * The database for the tests. SQLite in memory unless MILEPOST_TEST_DB is
     * mysql, mariadb or pgsql, in which case DB_HOST, DB_PORT, DB_DATABASE,
     * DB_USERNAME and DB_PASSWORD describe the server.
     *
     * @return array<string, mixed>
     */
    protected function testConnection(): array
    {
        $driver = (string) env('MILEPOST_TEST_DB', 'sqlite');

        $server = [
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT'),
            'database' => env('DB_DATABASE', 'milepost_test'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'prefix' => '',
            'prefix_indexes' => true,
        ];

        return match ($driver) {
            'mysql', 'mariadb' => [
                'driver' => $driver,
                ...$server,
                'port' => $server['port'] ?? 3306,
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'strict' => true,
            ],
            'pgsql' => [
                'driver' => 'pgsql',
                ...$server,
                'port' => $server['port'] ?? 5432,
                'charset' => 'utf8',
                'search_path' => 'public',
                'sslmode' => 'prefer',
            ],
            default => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        };
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->startFromAnEmptyDatabase();

        // Framework tables: jobs, failed_jobs and so on.
        $this->loadLaravelMigrations();

        if (! Schema::hasTable('job_batches')) {
            Schema::create('job_batches', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->string('name');
                $table->integer('total_jobs');
                $table->integer('pending_jobs');
                $table->integer('failed_jobs');
                $table->longText('failed_job_ids');
                $table->mediumText('options')->nullable();
                $table->integer('cancelled_at')->nullable();
                $table->integer('created_at');
                $table->integer('finished_at')->nullable();
            });
        }

        (include __DIR__.'/../database/migrations/create_milepost_tables.php.stub')->up();
    }

    /**
     * A real database server keeps its tables between tests, so every test
     * drops them all first. That is destructive, so it only runs against a
     * database whose name contains "test".
     */
    protected function startFromAnEmptyDatabase(): void
    {
        if (config('database.connections.testing.driver') === 'sqlite') {
            return;
        }

        $database = strtolower((string) config('database.connections.testing.database'));

        if (! str_contains($database, 'test')) {
            throw new RuntimeException("Refusing to drop every table in [{$database}]. Use a database whose name contains \"test\".");
        }

        Schema::dropAllTables();
    }
}
