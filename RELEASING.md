# Releasing

A checklist for tagging a version.

## Before 1.0

* [ ] Confirm the Composer name (`farjadtahir/milepost`), the author and the license holder in `composer.json` and `LICENSE`.
* [ ] The GitHub Actions jobs for MySQL, MariaDB and PostgreSQL are green. Before they existed the suite had only run on SQLite. The points to watch are the ULID and morph columns of the migration, the `incrementEach` call that also revives a stalled run with a `case` expression, and JSON columns.
* [ ] Install the package from a path repository into a clean Laravel application. Publish the migration, run a tracked job on a real queue worker, open the progress bar with the API on, and cancel the run from the JSON endpoint.
* [ ] Check the signed URL behind a proxy or load balancer, with your trusted proxy settings, because the signature depends on the URL the application sees.

## Every release

* [ ] `composer check` passes locally.
* [ ] The GitHub Actions matrix is green for every PHP and Laravel pair.
* [ ] `CHANGELOG.md`: rename Unreleased to the version and the date, and start a new Unreleased section.
* [ ] `UPGRADING.md` lists any step an upgrade needs.
* [ ] Tag and push: `git tag v1.0.0 && git push origin v1.0.0`.
* [ ] First release only: submit the repository on Packagist and enable the GitHub webhook so new tags appear on their own.
