# Releasing

Two repos, released in **LOCKSTEP**: the version NUMBERS always match, and only the tag
PREFIX differs.

| Repo | Tag format | Must match |
|---|---|---|
| `dynamicui/nuxt` | `1.1.1` (**unprefixed**) | `package.json` → `version`, exactly |
| `dynamicui/php` | `v1.1.1` (**`v`-prefixed**) | nothing — composer reads the tag |

**A change to either half releases BOTH**, even when the other half has no code change:
bump it, tag it, and open its changelog entry with "no code changed; version alignment".
The two halves are one contract (`NUXT_INTEGRATION.md`), and a pair of version numbers
that drift apart stops being able to say which frontend a given backend answers.

There is **no build step**. Nuxt compiles the layer's sources in place, so a fix ships as a
git tag, not a publish pipeline.

## Cut a release

```bash
# nuxt
# 1. bump "version" in package.json  (it MUST equal the tag)
# 2. add a CHANGELOG.md entry
git commit -am "release: 1.1.1"
git tag -a 1.1.1 -m "1.1.1"
git push origin main
git push origin 1.1.1

# php
# 1. add a CHANGELOG.md entry
# 2. composer test
git commit -am "release: v1.1.1"
git tag -a v1.1.1 -m "v1.1.1"
git push origin main
git push origin v1.1.1
```

Push the branch and the tag as **separate commands**, and verify both landed
(`git ls-remote origin refs/heads/main refs/tags/1.1.1`). Chained with `&&`, an earlier
command exiting non-zero has silently skipped the commit while the tag still went up —
leaving a tag on origin pointing at code nobody else has.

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

`php/` has a real suite — `composer test` (PHPUnit + testbench, `tests/Serialization`).
`nuxt/` has no test or build step and must not gain one: it is distributed as source, and
the only gate on that half is **running the app in a browser**.
