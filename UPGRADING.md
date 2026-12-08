# Upgrading

Milepost follows semantic versioning. The public API is what the documentation describes: the methods of `Run` and `Milepost`, the traits, the contracts, the events, the config keys, the routes and the table columns. Protected methods, the internal classes under `Support`, and the markup details of the Blade component are not part of it and can change in a minor release.

A minor release never needs a new migration without saying so here. When a release does need steps, they are listed below under its version number.

## 1.0

This is the first release, so there is nothing to upgrade from. If you used a development build, republish and compare the migration and the config file, because the `api`, `notifications` and `broadcasting` sections were added late in development.
