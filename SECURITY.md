# Security policy

## Reporting a vulnerability

Please do not open a public issue for a security problem. Use the private vulnerability reporting feature of the repository on GitHub. Describe what you found and how to reproduce it. You will get an answer as soon as the maintainer can read it, and a fix and an advisory once the problem is confirmed.

## What to know when you use Milepost

* The JSON API is off by default. When you turn it on, only the owner of a run can read it unless you set your own rule with `Milepost::authorizeUsing()`.
* A signed URL gives read access to one run to anyone who holds it, until it expires. It cannot be revoked early. Keep `signed_ttl` short for sensitive runs.
* Error messages of failed runs are hidden from the JSON API and from notifications unless you turn on `expose_errors` or `include_error`, because they can contain internal details.
* Private broadcast channels need an authorization rule in `routes/channels.php`. See the documentation for the one line version.
