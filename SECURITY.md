# Security

QuickFinance holds people's financial records and passwords, so security reports are taken
seriously.

## Reporting a vulnerability

Please **do not open a public issue** for a security problem. Use GitHub's private
[vulnerability reporting](https://github.com/C-Edu-U/QuickFinance/security/advisories/new)
for this repository instead.

Include what you found, how to reproduce it, and what an attacker could do with it. You will
get an answer as soon as possible. Once a fix is released, you will be credited unless you
prefer not to be.

## Supported versions

Only the latest release on `main` receives fixes.

## If you host your own copy

- Keep `app/config.php` out of version control and use a long random `health_token`.
- Turn on HTTPS and `force_https` as soon as the certificate works (see [docs/DEPLOY.md](docs/DEPLOY.md)).
- Download backups regularly and store them like passwords: they contain every user's data
  and password hashes.
- Check `/health` after each upgrade, and look at the security events at the bottom of it from
  time to time.
