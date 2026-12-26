# Publishing & reusing `ariya-tech/dynamic-ui`

This package currently lives **inside** the API repo at `packages/dynamic-ui/` and
is consumed by this app through a Composer **path repository** (a symlink into
`vendor/ariya-tech/dynamic-ui`). Everything below is how to lift it into its own
GitLab repo and reuse it from other projects — via the **VCS repository** method.

## 1. What's in the box

```
packages/dynamic-ui/
├── composer.json              # name: ariya-tech/dynamic-ui, PSR-4 AriyaTech\DynamicUI\ → src/
├── config/dynamic-ui.php      # publishable defaults (languages, default_language)
├── src/
│   ├── DynamicUIServiceProvider.php     # auto-discovered; binds LanguageResolver, publishes config
│   ├── Contracts/LanguageResolver.php   # the one host seam (enabled()/default())
│   ├── Support/ConfigLanguageResolver.php  # default resolver (reads config)
│   ├── Models/  Concerns/  enums/  Support/   # the toolkit
├── README.md  EXAMPLES.md  NUXT_INTEGRATION.md   # docs travel with the code
└── PACKAGING.md               # this file
```

The only coupling to a host app is `LanguageResolver`. The package ships a
config-backed default; a host that has its own enabled-languages store binds an
adapter (this API binds `App\Services\TranslationServicesLanguageResolver`).

## 2. Move it into its own GitLab repo (one time)

```bash
# from the API repo root
mkdir -p ~/Work/AriyaTech/DynamicUIPackage/Php
cp -r packages/dynamic-ui ~/Work/AriyaTech/DynamicUIPackage/Php && cd ~/Work/AriyaTech/DynamicUIPackage/Php
git init && git add . && git commit -m "chore: initial extract of DynamicUI toolkit"
git branch -M main
# create an EMPTY project "dynamic-ui" in GitLab first (login: ariya.tech.net@gmail.com), then:
git remote add origin https://github.com/Ariya-Tech-Net/DynamicUI-PHP.git
git push -u origin main
git tag v1.0.0 && git push --tags        # tags are what Composer resolves as versions
```

> Do **not** put a `"version"` field in `composer.json` — Composer derives versions
> from git tags. Bump with `git tag vX.Y.Z && git push --tags` (semver).

## 3. Consume it from another project (VCS method)

In that project's `composer.json`:

```jsonc
{
  "repositories": [
    { "type": "vcs", "url": "https://github.com/Ariya-Tech-Net/DynamicUI-PHP.git" }
  ],
  "require": {
    "ariya-tech/dynamic-ui": "^1.0"
  }
}
```

```bash
composer update ariya-tech/dynamic-ui
```

Auth uses your existing **git/SSH** access to GitLab — no tokens needed. The
service provider is auto-discovered; run
`php artisan vendor:publish --tag=dynamic-ui-config` if you want to edit the
languages config.

Then, per host app, provide the seams documented in
[EXAMPLES.md §9](EXAMPLES.md#9-using-dynamicui-as-a-package-in-another-project):
a `LanguageResolver` binding (only if you don't want the config default), your
`BaseRepository` / `jsonResponse()` conventions, and `maatwebsite/excel` if you
use table exports.

## 4. Switch this API from the path repo to the published repo (after step 2)

Once the GitLab repo exists and is tagged, change this repo's root `composer.json`:

```diff
  "repositories": [
-   { "type": "path", "url": "packages/dynamic-ui", "options": { "symlink": true } }
+   { "type": "vcs",  "url": "git@gitlab.com:<your-group>/dynamic-ui.git" }
  ],
  "require": {
-   "ariya-tech/dynamic-ui": "@dev",
+   "ariya-tech/dynamic-ui": "^1.0",
  }
```

```bash
composer update ariya-tech/dynamic-ui
rm -rf packages/dynamic-ui          # the source now lives in its own repo
```

Keeping the path repo (developing the package in-tree) is also fine — many teams
do that until a second consumer appears. Either way, **edit the source, never
`vendor/`.**

## 5. Later: GitLab Composer registry (optional)

When several projects consume the package and you want dist caching + token auth,
publish to GitLab's Composer registry (a CI job on tag) and swap consumers'
`repositories` entry to `{ "type": "composer", "url": ".../packages/composer/" }`
with an `auth.json` token. The package code doesn't change.
