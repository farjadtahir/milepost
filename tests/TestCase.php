<?php

namespace Milepost\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Milepost\MilepostServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [MilepostServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        $app['config']->set('queue.default', 'sync');
        $app['config']->set('queue.failed.database', 'testing');
        $app['config']->set('queue.batching.database', 'testing');
        $app['config']->set('milepost.stop_check_interval', 0);
    }

    protected function defineDatabaseMigrations(): void
    {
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
}
