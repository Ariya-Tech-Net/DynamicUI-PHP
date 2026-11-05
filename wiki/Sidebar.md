# Sidebar (the app shell)

`<DuiSidebar>` is a responsive drawer on mobile and a persistent column on desktop that
collapses to an icon rail. Auto-imported by the layer.

```vue
<DuiSidebar
  variant="panel"
  :nav="nav"
  home="/dashboard"
  :brand-name="appName"
  logo="/icon-512.png"
  :user="user"
  collapse-cookie="admin_sidebar_collapsed"
  :menu-label="$t('ui.menu')">

  <template #header-actions="{ context }">
    <NotificationsBell v-if="context === 'mobile'" align="end" />
  </template>

  <template #footer-controls>
    <NotificationsBell side="top" align="start" />
  </template>

  <template #profile-menu>
    <DuiLangDropdown />
    <DuiDarkModeToggle />
    <button @click="logout">{{ $t("ui.logout") }}</button>
  </template>

  <slot />
</DuiSidebar>
```

## Nav items

```ts
const nav = [
  { to: "/dashboard", label: "navigation.dashboard", icon: LayoutDashboard },
  { to: "/orders", label: "navigation.orders", icon: ShoppingBag, badge: pendingOrders },

  // A GROUP — an item with children.
  {
    label: "navigation.settings", icon: Settings, to: "",
    children: [
      { to: "/countries", label: "navigation.countries", icon: Globe },
      { to: "/provinces", label: "navigation.provinces", icon: Map },
      { to: "/roles",     label: "navigation.roles",     icon: ShieldCheck },
    ],
  },
];
```

| Key | Meaning |
|---|---|
| `to` | route. Ignored on a group — a group is not a link. |
| `label` | i18n key, or a plain string (looked up only if the key exists). |
| `icon` | a Lucide **component**, not a name. |
| `exact` | exact-active matching (for an overview link like `/`). |
| `badge` | a count. |
| `children` | sub-items ⇒ this item becomes a collapsible group. |
| `page` | this link's page descriptor, sent by the backend (see [Preloading pages](#preloading-pages)). |

### Groups

- A group **auto-opens when it owns the current route**. Without that, a deep link lands the
  user on a page whose nav entry is hidden inside a shut group, and the sidebar looks like
  nothing is selected.
- A group with **no `badge` of its own shows the SUM of its children's** — otherwise a shut
  group swallows the very count it exists to surface (`Orders (12)` collapses to `Orders`,
  and the 12 pending orders become invisible).
- In the **collapsed rail**, clicking a group **expands the rail** rather than opening a
  flyout: there's no room for a submenu in an 80px column, and a flyout would be a second
  popup layer to manage.

## Preloading pages

A sidebar click normally asks `dynamic-page` what the URL is. Ask for the answers with the nav, and
table links skip that request:

```php
return $sidebar->preloadPages(app(AdminPageResolver::class), request(), except: ['/']);
```

`<DuiSidebar>` picks them up with no other change. Only pointer pages are kept (a `schemaUrl` and no
inline schema), because an inline schema can hold live values, like a dashboard's stats, that would
stay frozen at login. List such pages in `except` so their handlers don't run on every session request.

The route still asks the API for a URL with a query string, after a language switch, and on a reload.

## Slots

| Slot | Where it renders | Props |
|---|---|---|
| `#header-actions` | **both** the mobile top bar and the desktop brand row | `{ context: "mobile" \| "desktop" }` |
| `#footer-controls` | bottom bar, above the profile trigger — **stays in the collapsed rail** | `{ compact }` |
| `#profile-menu` | inside the profile popup | `{ compact }` |

**Put always-visible controls in `#header-actions`.** On mobile the footer is behind the
drawer, so a control down there costs the user a tap just to *see* it.

> ### A popover in the footer must open UPWARD
>
> `#footer-controls` sits at the bottom of the column. A popover that opens downward falls
> off the viewport and is unreachable. Pass `side="top"`:
>
> ```vue
> <NotificationsBell side="top" align="start" />
> ```

## Variants

- `panel` — light/dark-gray back-office.
- `account` — dark/gold customer portal.

Collapse state persists per-portal via `collapseCookie`, so an admin panel and a client
portal in the same app remember it independently.
