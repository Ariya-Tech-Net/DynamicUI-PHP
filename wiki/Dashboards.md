# Dashboards

The one screen every panel has, and the one screen every panel used to hand-write.

Before 1.10.0 a dashboard fell outside the contract: it is not a table, a form or a
detail page, so each app built its own page, its own chart components and its own
response shape, and none of it was reusable by the next one. `DynamicDashboard` makes it
the same kind of object as everything else — the backend describes it, one component
renders it, and **adding a chart is a backend change**.

The exact JSON is [`NUXT_INTEGRATION.md` §12](https://gitlab.com/ariya-projects/dynamicui/php/-/blob/main/NUXT_INTEGRATION.md#12-dashboards-dynamicdashboard). This page is the tour.

---

## The shortest useful dashboard

```php
use AriyaTech\DynamicUI\Models\Dashboard\{DynamicDashboard, StatCard, ChartWidget, ChartSeries, ChartSlice};

DynamicDashboard::make(__('Overview'))
    ->greeting(__('Welcome back, :name', ['name' => $user->name]))
    ->stats(
        StatCard::make('today', __('Today'), $today)
            ->icon(LucideIcons::CalendarClock)->color(BadgeColor::Blue)->trend(12.5),
        StatCard::make('patients', __('Patients'), $patients)
            ->icon(LucideIcons::Users)->color(BadgeColor::Green),
    )
    ->widgets(
        ChartWidget::area($months)->title(__('Revenue'))
            ->series(ChartSeries::make('2026', $revenue))
            ->valuePrefix('$')->twoThirds(),
        ChartWidget::donut()->title(__('By status'))
            ->slices(ChartSlice::make(__('Confirmed'), 128), ChartSlice::make(__('Pending'), 31))
            ->third(),
    )
    ->refreshEvery(30);
```

Serve it from a [[Dynamic-Pages]] resolver:

```php
DynamicPage::dashboard($dashboard)->layout('admin');
```

…and the catch-all route renders it. Nothing to add on the frontend.

---

## No charting dependency

Every plot is plain SVG and CSS. There is nothing to install, nothing to keep in step
with a major version, and nothing that ships 200 KB to draw six bars.

The consequence is that the chart list is **closed** — line, area, bar, stacked bar,
horizontal bar, donut, pie, radial — and that is a feature, not a limitation waiting to
be lifted: a backend can only ask for a shape the panel can actually draw, instead of
naming one and having the widget silently vanish from the page.

If you need something else, the maths a charting library would have given you is
exported (`plotPoints`, `smoothPath`, `areaPath`, `arcSlices`, `valueBounds`,
`alignSeries`, `colorAt`, `CHART_PALETTE`) — or ship an `html` widget and draw it
yourself.

---

## Five widgets

| `type` | What it is |
|---|---|
| `chart` | one of the eight kinds above |
| `list` | a ranked leaderboard, one bar per row |
| `table` | a static table — **a [[Show-Pages]] `TableSection`, verbatim** |
| `html` | server-authored markup, sanitized before `v-html` |
| `calendar` | resources × days, with weekly availability and one-off events |

`table` being the show page's section rather than a new shape is the single most useful
thing here: badge columns, money cells, image cells, row tints, actions columns and
remote sorting all work on day one, and they cannot drift from how they behave on a show
page. For a table that **filters and pages**, don't embed it — that is a `table` dynamic
page, and the dashboard should link to it.

---

## The three things people get wrong

### `width` is usually a fraction

`quarter` · `third` · `half` · `two_thirds` · `three_quarters` · `full`.

The grid is 12 columns on desktop, 6 on tablet and 1 on mobile, and a fraction is the
one description that survives all three.

An explicit **1–12** works too — `->span(5)` — for the splits six fractions cannot
express. The renderer halves it for tablet, which is the reinterpretation a fraction
avoids, so reach for it only when the count is genuinely what you mean. Out of range
clamps to 1–12: a count with no matching literal class would silently render full width.

On the frontend side the span classes are written out **literally** — a computed
`lg:col-span-${n}` is invisible to Tailwind's scanner, so every widget would render full
width in production while dev looked perfect.

### A `null` in a series is a gap, not a zero

The line breaks across it rather than interpolating through, because a line drawn
straight through a missing month invents data. A series with *any* gap also gets no area
fill — closing the shape across a gap would fill under data that does not exist.

A series shorter than `labels` is padded with nulls (silently: that is the normal state
of a current-month bucket), and a longer one is truncated.

### Availability and events are matched on different axes

```php
AvailabilityWindow::make($doctorId, 6, '09:00', '15:00');       // every Saturday
CalendarEvent::make($doctorId, '2026-06-20', '10:30', 'Mona N.'); // one Saturday
```

Availability **repeats weekly** and is matched to a column by `dayOfWeek`
(`0` = Sunday … `6` = Saturday). An event is a **one-off** matched by its `date`, and an
event whose date is not one of `days` is simply not rendered.

Keep each resource's colour **stable across requests**, or the same doctor looks like a
different one between two polls.

---

## Live data

```php
->refreshEvery(30)   // seconds
```

The frontend polls, **pauses while the tab is hidden**, and fires once the moment the tab
regains focus. A dashboard left open overnight costs nothing and is current the second it
is looked at again — instead of showing yesterday until the next tick, which is what a
bare `setInterval` gives you.

A §10 dashboard re-resolves the **whole page**: the figures *are* the descriptor, and the
title, the stat set and the widget list can all legitimately change between polls.

Send it for anything an operator watches. Leave it off for a report, where a figure that
moves under the reader is a nuisance rather than a feature.

---

## Zero is a value

More than anywhere else in the package, a dashboard is full of legitimate zeroes: a stat
of `0`, a slice of `0`, Sunday's `dayOfWeek` of `0`. Those are exactly the values a bare
`array_filter()` deletes — and deleting them is invisible in a payload and very visible
on the screen (a missing tile, a status that vanished from the legend, every Sunday shift
in the system gone).

Filter on `fn ($v) => $v !== null`, never bare `array_filter()`. The package's tests pin
each of those three cases.

---

## Rendering it yourself

```vue
<DynamicDashboardComponent :dashboard="schema" :reload="reload" />
```

`reload` is what makes `refreshInterval` do anything — the component never decides *where*
the data comes from, because a §10 dashboard re-resolves its page while a host-routed one
hits its own endpoint, and only the caller knows which.

The pieces are exported individually too: `DashboardStatCard`, `DashboardWidgetCard`,
`DashboardWidgetComponent`, `DashboardList`, `DashboardCalendar`, `DashboardChart`,
`DashboardLineChart`, `DashboardBarChart`, `DashboardArcChart`.
