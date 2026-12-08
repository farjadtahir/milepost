<?php

namespace Milepost\Contracts;

/**
 * Marker interface for queued jobs that report to a Milepost run.
 *
 * Optional methods the job may define:
 *
 *  - runName(): string
 *  - runTotal(): ?int
 *  - runOwner(): ?\Illuminate\Database\Eloquent\Model
 *  - runMetadata(): array
 */
interface TracksRun {}
