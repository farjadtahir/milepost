<?php

use Illuminate\Support\Facades\Blade;
use Milepost\Models\Run;

function renderProgress(string $attributes, Run|string $run): string
{
    return Blade::render("<x-milepost::progress {$attributes} />", ['run' => $run, 'id' => $run instanceof Run ? $run->id : $run]);
}

it('renders the name, the bar and the status line', function () {
    $run = Run::start('Import orders', total: 10);
    $run->advance(by: 5);

    $html = renderProgress(':run="$run"', $run);

    expect($html)
        ->toContain('Import orders')
        ->toContain('width: 50%')
        ->toContain('aria-valuenow="50"')
        ->toContain('Running: 5 of 10')
        ->toContain('data-status="running"')
        ->toContain('role="progressbar"');
});

it('accepts a run id', function () {
    $run = Run::start('Import orders', total: 10);

    expect(renderProgress(':run="$id"', $run))->toContain('Import orders');
});

it('escapes the name of the run', function () {
    $run = Run::start('<b>Import</b>', total: 10);

    $html = renderProgress(':run="$run"', $run);

    expect($html)->toContain('&lt;b&gt;Import&lt;/b&gt;')
        ->not->toContain('<b>Import</b>');
});

it('shows failed and skipped counts', function () {
    $run = Run::start('Import', total: 10);
    $run->advance(by: 3);
    $run->skip(by: 2);
    $run->missed('bad row');

    expect(renderProgress(':run="$run"', $run))->toContain('Running: 6 of 10, 1 failed, 2 skipped');
});

it('shows an indeterminate bar while the total is unknown', function () {
    $run = Run::start('Import');
    $run->advance(by: 4);

    $html = renderProgress(':run="$run"', $run);

    expect($html)->toContain('milepost-progress__bar is-indeterminate')
        ->toContain('Running: 4 handled')
        ->not->toContain('aria-valuenow="');
});

it('shows a finished run as complete', function () {
    $run = Run::start('Import', total: 2);
    $run->advance(by: 2);
    $run->complete();

    $html = renderProgress(':run="$run"', $run);

    expect($html)->toContain('width: 100%')
        ->toContain('data-status="completed"')
        ->not->toContain('data-url=');
});

it('polls the signed URL while the run is going', function () {
    config()->set('milepost.api.enabled', true);

    $run = Run::start('Import', total: 10);

    $html = renderProgress(':run="$run" :interval="3000"', $run);

    expect($html)->toContain('data-url="')
        ->toContain('/milepost/signed/runs/'.$run->id)
        ->toContain('data-interval="3000"');
});

it('does not poll when the API is off or polling is switched off', function () {
    $run = Run::start('Import', total: 10);

    expect(renderProgress(':run="$run"', $run))->not->toContain('data-url=');

    config()->set('milepost.api.enabled', true);

    expect(renderProgress(':run="$run" :poll="false"', $run))->not->toContain('data-url=');
});

it('listens on the private channel when asked to use Echo', function () {
    config()->set('milepost.api.enabled', true);
    config()->set('milepost.broadcasting.enabled', true);

    $run = Run::start('Import', total: 10);

    $html = renderProgress(':run="$run" :echo="true"', $run);

    expect($html)->toContain('data-channel="milepost.runs.'.$run->id.'"')
        ->not->toContain('data-url=');
});

it('can hide the status line', function () {
    $run = Run::start('Import', total: 10);

    expect(renderProgress(':run="$run" :meta="false"', $run))
        ->not->toContain('class="milepost-progress__meta"');
});

it('adds its script and styles only once per page', function () {
    $run = Run::start('Import', total: 10);

    $html = Blade::render('<x-milepost::progress :run="$run" /><x-milepost::progress :run="$run" />', ['run' => $run]);

    expect(substr_count($html, 'window.milepostScan = scan'))->toBe(1)
        ->and(substr_count($html, 'data-milepost-progress'))->toBeGreaterThanOrEqual(2);
});

it('passes extra attributes to the wrapper', function () {
    $run = Run::start('Import', total: 10);

    expect(renderProgress(':run="$run" class="my-bar" id="import-bar"', $run))
        ->toContain('milepost-progress my-bar')
        ->toContain('id="import-bar"');
});
