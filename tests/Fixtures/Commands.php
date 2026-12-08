<?php

namespace Milepost\Tests\Fixtures;

use Illuminate\Console\Command;
use Milepost\Concerns\TracksCommandRun;
use RuntimeException;

class TrackedCommand extends Command
{
    use TracksCommandRun;

    protected $signature = 'milepost:test-tracked';

    protected $description = 'Fixture command that succeeds';

    public function runTotal(): ?int
    {
        return 3;
    }

    public function handle(): int
    {
        foreach (range(1, 3) as $ignored) {
            $this->commandRun()->advance();
        }

        return self::SUCCESS;
    }
}

class FailingTrackedCommand extends Command
{
    use TracksCommandRun;

    protected $signature = 'milepost:test-failing';

    protected $description = 'Fixture command that exits with an error code';

    public function handle(): int
    {
        $this->commandRun()->advance();

        return self::FAILURE;
    }
}

class ThrowingTrackedCommand extends Command
{
    use TracksCommandRun;

    protected $signature = 'milepost:test-throwing';

    protected $description = 'Fixture command that throws';

    public function handle(): int
    {
        throw new RuntimeException('Command exploded');
    }
}
