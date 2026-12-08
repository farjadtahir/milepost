# Comparison with DirectoryTree Progress

Progress is the package that inspired Milepost, and it is a good one. This page says where the two differ so you can choose with facts.

The Progress column comes from its public README. Where the README does not mention a feature I write "not described", which means I did not find it there, not that it is missing. Check its source before you rely on the difference.

| | Milepost | Progress |
| --- | --- | --- |
| Track a queued job with an interface and a trait | yes | yes |
| Track work by hand | yes | yes |
| Unknown totals | yes | yes |
| Final states cannot be overwritten | yes | yes, the first terminal state wins |
| Ledger of item outcomes | yes, keyed | yes, through `record()` |
| Repeating a key is ignored, so retries do not double count | yes | not described |
| Run reused across queue retries, matched by job uuid | yes | not described |
| Cooperative cancel, pause and checkpoints | yes | not described |
| Stalled run detection and repair | yes | not described |
| Buffered counter writes | yes | not described |
| Time remaining | yes | not described |
| Parent and child runs with a rollup | yes | not described |
| Job batches | parent run plus a child run per job | one run shared by the jobs |
| Artisan commands and scheduled tasks | yes | not described |
| JSON API, signed URLs | yes | not described |
| Blade progress bar | yes | not described |
| Broadcasting and notifications | yes | not described |
| Configuration file | yes | not described |
| Run created at dispatch time | no, at job start | yes, through `createRun()` |
| `RestartFailedRun` and `SkipIfRunFinished` middleware | no | yes |
| Testing helper for fake batches | no | yes, `withFakeBatch()` |
| Backed enum for the run type | free string | shown in the README |
| Age and use in production | new, unreleased | published |

## Where Progress is the better fit

* You want a run to exist the moment a job is dispatched, before any worker picks it up.
* You like its restart and skip middleware and its batch testing helper.
* You want a smaller package with fewer moving parts, and the work you track is simple.

## Where Milepost is the better fit

* Jobs retry and you need counts that stay correct.
* Runs can die silently and you want them flagged, and healed when the work reports again.
* You track long loops and want to write counters in batches.
* You need a progress bar, an endpoint for a front end, broadcasts or alerts without building them.
* The work has structure: batches, parents and children, commands and scheduled tasks.

## Speed

I have no measured numbers to show, and I will not invent any. The benchmarks page explains how to measure queries and time for the same loop on your own machine, with your own database.

[Back to the documentation index](README.md)
