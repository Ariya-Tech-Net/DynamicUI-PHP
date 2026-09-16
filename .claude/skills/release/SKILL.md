---
name: release
description: Cut a release of the ariya-tech/dynamic-ui Laravel package — update the changelog, commit, tag (v-PREFIXED), and push. Use when the user asks to "release", "publish", "bump the version", or "push v1.1.x".
---

# Release the Laravel package (`ariya-tech/dynamic-ui`)

This package releases in **LOCKSTEP** with the `nuxt/` layer — the version NUMBERS
always match. `composer.json` has **no
`version` field** — the **git tag is the version**, and tags are **`v`-PREFIXED**
(`v1.1.4`).

Only run this when the user explicitly asks to release.

## Steps

1. **Pick the version.** SemVer. Fixes → patch, new features → minor. Confirm the target
   (e.g. `v1.1.4`) with the user if not stated.

2. **Update `CHANGELOG.md`.** Add a new `## [v<version>] — <YYYY-MM-DD>` section at the top
   (just under the intro/`---`), newest first. Group under `### Added` / `### Fixed` /
   `### Changed`. Match the house voice: explain the *why*. If the release changes the shared
   payload shape, cross-reference the matching `nuxt/` release and update
   `NUXT_INTEGRATION.md`.

3. **Sanity check.**
   - `git status` shows only intended files.
   - `php -l` on every changed `.php` file (no `vendor/` here, so lint is the cheap gate).
   - Never put a secret in the publishable `config/dynamic-ui.php`; baked-in secrets belong
     in `config/dynamic-ui-secrets.php` (absent from `publishes()`).

4. **Commit.** Message `release: v<version>` with a short body. Trailer:
   `Co-Authored-By: Claude <model> <noreply@anthropic.com>` — name the model actually doing the work (today: `Claude Opus 5`), not a fixed version.

5. **Tag `v`-PREFIXED and push.**
   ```sh
   git tag v<version>           # e.g. v1.1.4  — WITH leading v
   git push origin main
   git push origin v<version>
   ```


## Release BOTH halves

The two repos ship as a pair: whatever number this half gets, the other half gets the
same one, with its own prefix (nuxt `1.8.2`, php `v1.8.2`). If the other half has no
code change, still bump/tag it and open its changelog entry with "no code changed;
version alignment" — an unexplained tag is worse than a duplicated one.

## Guardrails

- Tag prefix asymmetry is real: **php = `v1.1.4`**, **nuxt = `1.1.4`**. Keep the `v` here.
- Do not add a `version` to `composer.json`; the tag is the source of truth.
- Never commit or push unless the user asked.
