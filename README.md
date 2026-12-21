# Omens MU plugins

Single-file must-use plugins for Omens-managed sites on Pressable. Most are installed account-wide (Account → MU Plugins) from their raw GitHub URL; the table says which are installed per site instead. Files here must stay public and self-contained.

| File | What it does |
|------|--------------|
| `omens-disable-jetpack-brute-force.php` | Keeps Jetpack's Brute Force Protection module (`protect`) off, so login pages never show the "Prove your humanity" math question. Pressable's platform bot protection and Jetpack Account Protection are unaffected. |
| `omens-security-alerts.php` | Emails web@omens.agency when an administrator is created or deleted, or when any user's role changes. **Per site, not account-wide:** copy the file from a merged commit into the site's `wp-content/mu-plugins/`. Set `OMENS_SECURITY_ALERTS_EMAIL` in `wp-config.php` to change the recipient, or to `''` to turn it off. Installed on: Payment Technologies Group (production and staging), VetTech Payments. |

## Updating a plugin

Pressable is pointed at a **commit-pinned** raw URL (`https://raw.githubusercontent.com/omens-agency/omens-wp-mu-plugins/<sha>/<file>.php`), never at `main`. A redeploy can only install the exact bytes that were reviewed at that commit.

1. Open a PR with the change and merge it to `main` (`main` is protected; no direct pushes).
2. In Pressable, edit the MU plugin's path to the new merge commit's SHA, then redeploy to existing sites.

Pushing to `main` alone changes nothing on any site.
