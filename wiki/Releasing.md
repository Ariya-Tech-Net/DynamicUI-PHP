# Releasing

Two repos, versioned **independently**.

| Repo | Tag format | Must match |
|---|---|---|
| `dynamicui/nuxt` | `1.1.1` (**unprefixed**) | `package.json` → `version`, exactly |
| `dynamicui/php` | `v1.1.1` (**`v`-prefixed**) | nothing — composer reads the tag |

There is **no build step**. Nuxt compiles the layer's sources in place, so a fix ships as a
git tag, not a publish pipeline.

## Cut a release

```bash
# nuxt
# 1. bump "version" in package.json  (it MUST equal the tag)
# 2. add a CHANGELOG.md entry
git commit -am "release: 1.1.1"
git tag -a 1.1.1 -m "1.1.1"
git push origin main --tags

# php
# 1. add a CHANGELOG.md entry
git commit -am "release: v1.1.1"
git tag -a v1.1.1 -m "v1.1.1"
git push origin main --tags
```

## Upgrade a consumer

```bash
npm i "gitlab:ariya-projects/dynamicui/nuxt#1.1.1"
composer require ariya-tech/dynamic-ui:v1.1.1
npx nuxt prepare
```

## Never force-move a published tag

It is tempting during a beta. Don't — or if you must, understand the cost:

A moved tag serves **different code under a ref that lockfiles already pin**. npm and Vite
cache by ref, so `npm i` resolves the *old* commit on the machines that already fetched it
and the *new* one everywhere else. You get "works on my machine" with no diff to explain it.

Cut a `-beta.N+1` instead. It costs nothing.

If a tag *was* moved, consumers must clear caches:

```bash
rm -rf node_modules/.cache/vite
npm cache clean --force
composer clear-cache
```

## Before you tag

```bash
# core/ must never import a framework
grep -rE "from ['\"](#|nuxt/|vue-router|vue-i18n)" core/

# core/ must import the Vue APIs it uses — no reliance on host auto-imports
grep -rLE "from ['\"]vue['\"]" $(grep -rlE "\b(ref|computed|watch)\s*\(" core/)

# php
find src -name '*.php' -exec php -l {} \;
```

And **run the app**. Neither package has a test suite; the only real gate is a browser.
