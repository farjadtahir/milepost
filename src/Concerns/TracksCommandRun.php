<?php

namespace Milepost\Concerns;

use Milepost\Exceptions\RunCancelledException;
use Milepost\Exceptions\RunNotBound;
use Milepost\Models\Run;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Use on an Artisan command to track each execution as a run.
 *
 * The run starts when the command executes and ends with it: completed on exit
 * code 0, failed on any other exit code or an exception. Record progress with
 * $this->commandRun()->advance() inside handle().
 *
 * Optional methods the command may define: runName(), runTotal(), runOwner()
 * and runMetadata(). Arguments and options are not stored.
 */
trait TracksCommandRun
{
    protected ?Run $milepostCommandRun = null;

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = method_exists($this, 'runName') ? $this->runName() : (string) $this->getName();

        $run = $this->milepostCommandRun = Run::start(
            name: $name !== '' ? $name : static::class,
            total: method_exists($this, 'runTotal') ? $this->runTotal() : null,
            owner: method_exists($this, 'runOwner') ? $this->runOwner() : null,
            metadata: method_exists($this, 'runMetadata') ? $this->runMetadata() : [],
            type: 'command',
        );

        try {
            $exitCode = parent::execute($input, $output);
        } catch (RunCancelledException) {
            $run->cancel();

            return self::FAILURE;
        } catch (Throwable $exception) {
            $run->fail($exception);

            throw $exception;
        }

        if ($exitCode === self::SUCCESS) {
            $run->complete();
        } else {
            $run->fail("The command exited with code {$exitCode}.");
        }

        return $exitCode;
    }

    /**
     * The run for this execution of the command.
     *
     * @throws RunNotBound
     */
    protected function commandRun(): Run
    {
        return $this->milepostCommandRun ?? throw RunNotBound::forCommand($this);
    }
}
