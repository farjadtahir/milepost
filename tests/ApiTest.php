<?php

use Milepost\Facades\Milepost;
use Milepost\Models\Run;

beforeEach(function () {
    config()->set('milepost.api.enabled', true);
});

it('answers 404 while the API is disabled', function () {
    config()->set('milepost.api.enabled', false);

    $run = Run::start('Import', owner: member());

    $this->actingAs(member('other@example.com'))->getJson("/milepost/runs/{$run->id}")->assertNotFound();
    $this->postJson("/milepost/runs/{$run->id}/cancel")->assertNotFound();
});

it('lets the owner read the progress of a run', function () {
    $owner = member();
    $run = Run::start('Import', total: 10, owner: $owner);
    $run->advance(by: 5);

    $response = $this->actingAs($owner)->getJson("/milepost/runs/{$run->id}")->assertOk();

    $data = $response->json('data');

    expect($data['id'])->toBe($run->id)
        ->and($data['name'])->toBe('Import')
        ->and($data['status'])->toBe('running')
        ->and($data['finished'])->toBeFalse()
        ->and($data['processed'])->toBe(5)
        ->and($data['total'])->toBe(10)
        ->and($data['percentage'])->toEqual(50)
        ->and($data)->not->toHaveKey('rollup')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('refuses users who do not own the run, and guests', function () {
    $run = Run::start('Import', owner: member());

    $this->actingAs(member('other@example.com'))->getJson("/milepost/runs/{$run->id}")->assertForbidden();

    auth()->forgetGuards();

    $this->getJson("/milepost/runs/{$run->id}")->assertForbidden();
});

it('refuses everyone by default when the run has no owner', function () {
    $run = Run::start('Import');

    $this->actingAs(member())->getJson("/milepost/runs/{$run->id}")->assertForbidden();
});

it('answers 404 for a run that does not exist', function () {
    $this->actingAs(member())->getJson('/milepost/runs/missing')->assertNotFound();
});

it('uses your own authorization callback', function () {
    $run = Run::start('Import');

    Milepost::authorizeUsing(fn ($user, Run $run, string $ability) => $ability === 'view');

    $this->getJson("/milepost/runs/{$run->id}")->assertOk();
    $this->postJson("/milepost/runs/{$run->id}/cancel")->assertForbidden();
});

it('checks authorization through the manager for channel authorization', function () {
    $owner = member();
    $run = Run::start('Import', owner: $owner);

    expect(Milepost::authorizes($owner, $run))->toBeTrue()
        ->and(Milepost::authorizes($owner, $run->id, 'cancel'))->toBeTrue()
        ->and(Milepost::authorizes(member('other@example.com'), $run))->toBeFalse()
        ->and(Milepost::authorizes(null, $run))->toBeFalse()
        ->and(Milepost::authorizes($owner, 'missing'))->toBeFalse();
});

it('lets the owner ask a run to cancel', function () {
    $owner = member();
    $run = Run::start('Import', total: 10, owner: $owner);

    $response = $this->actingAs($owner)->postJson("/milepost/runs/{$run->id}/cancel")->assertStatus(202);

    expect($run->fresh()->cancel_requested_at)->not->toBeNull()
        ->and($response->json('data.id'))->toBe($run->id);
});

it('does not let another user cancel the run', function () {
    $run = Run::start('Import', owner: member());

    $this->actingAs(member('other@example.com'))->postJson("/milepost/runs/{$run->id}/cancel")->assertForbidden();

    expect($run->fresh()->cancel_requested_at)->toBeNull();
});

it('hides the error message unless asked to expose it', function () {
    $owner = member();
    $run = Run::start('Import', owner: $owner)->fail('connection to db.internal refused');

    expect($this->actingAs($owner)->getJson("/milepost/runs/{$run->id}")->json('data.error'))->toBeNull();

    config()->set('milepost.api.expose_errors', true);

    expect($this->actingAs($owner)->getJson("/milepost/runs/{$run->id}")->json('data.error'))
        ->toBe('connection to db.internal refused');
});

it('includes the rollup for a run with children', function () {
    $owner = member();
    $parent = Run::start('Parent', total: 2, owner: $owner);
    $child = Run::start('Child', total: 4, parent: $parent);
    $child->advance(by: 2);

    $data = $this->actingAs($owner)->getJson("/milepost/runs/{$parent->id}")->assertOk()->json('data');

    expect($data['rollup']['total'])->toBe(4)
        ->and($data['rollup']['processed'])->toBe(2)
        ->and($data['rollup']['percentage'])->toEqual(50)
        ->and($data['rollup']['finished'])->toBeFalse();
});

it('serves progress behind a signed URL without a login', function () {
    $run = Run::start('Export', total: 4);
    $run->advance();

    $url = $run->progressUrl();

    expect($url)->toContain('/milepost/signed/runs/'.$run->id);

    $this->getJson($url)->assertOk()->assertJsonPath('data.id', $run->id);
});

it('refuses the signed route without a valid signature', function () {
    $run = Run::start('Export');

    $this->getJson("/milepost/signed/runs/{$run->id}")->assertForbidden();
    $this->getJson($run->progressUrl().'0')->assertForbidden();
});

it('refuses an expired signed URL', function () {
    $run = Run::start('Export');

    $this->getJson($run->progressUrl(-10))->assertForbidden();
});

it('has no signed URL while the API is disabled', function () {
    config()->set('milepost.api.enabled', false);

    expect(Run::start('Export')->progressUrl())->toBeNull();
});

it('presents a run as an array', function () {
    $run = Run::start('Export', total: 4);
    $run->advance();
    $run->skip();

    expect($run->toProgressArray())
        ->toMatchArray([
            'name' => 'Export',
            'status' => 'running',
            'processed' => 1,
            'skipped' => 1,
            'pending' => 2,
            'percentage' => 50.0,
        ]);
});
