<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\enums\BadgeColor;
use AriyaTech\DynamicUI\enums\DynamicPageType;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\enums\WidgetWidth;
use AriyaTech\DynamicUI\Models\Dashboard\AvailabilityWindow;
use AriyaTech\DynamicUI\Models\Dashboard\CalendarEvent;
use AriyaTech\DynamicUI\Models\Dashboard\CalendarResource;
use AriyaTech\DynamicUI\Models\Dashboard\CalendarWidget;
use AriyaTech\DynamicUI\Models\Dashboard\ChartSeries;
use AriyaTech\DynamicUI\Models\Dashboard\ChartSlice;
use AriyaTech\DynamicUI\Models\Dashboard\ChartWidget;
use AriyaTech\DynamicUI\Models\Dashboard\DynamicDashboard;
use AriyaTech\DynamicUI\Models\Dashboard\HtmlWidget;
use AriyaTech\DynamicUI\Models\Dashboard\ListWidget;
use AriyaTech\DynamicUI\Models\Dashboard\ListWidgetItem;
use AriyaTech\DynamicUI\Models\Dashboard\StatCard;
use AriyaTech\DynamicUI\Models\Dashboard\TableWidget;
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\Models\Show\ShowColumn;
use AriyaTech\DynamicUI\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * What a dashboard actually emits (§12).
 *
 * Two things here are worth a test rather than a reading: the widget FRAME always
 * survives (a subclass fills `content()`, and nothing it returns may take `type`
 * or `width` with it), and the zero values a dashboard is full of survive too —
 * a stat of 0, a slice of 0, Sunday's `dayOfWeek` of 0. Those are exactly the
 * values a bare `array_filter()` deletes, and deleting them is invisible in a
 * payload and very visible on the screen.
 */
class DynamicDashboardTest extends TestCase
{
    #[Test]
    public function an_empty_dashboard_still_carries_both_lists(): void
    {
        $dashboard = DynamicDashboard::make('Overview')->toArray();

        // Present-and-empty, not absent: a dashboard still being built should
        // render its own empty state, not look like an unparseable response.
        $this->assertSame([], $dashboard['stats']);
        $this->assertSame([], $dashboard['widgets']);
        $this->assertSame('Overview', $dashboard['title']);
        $this->assertArrayNotHasKey('refreshInterval', $dashboard);
        $this->assertArrayNotHasKey('meta', $dashboard);
    }

    #[Test]
    public function a_stat_card_of_zero_survives(): void
    {
        $stat = StatCard::make('cancelled', 'Cancelled', 0)
            ->icon(LucideIcons::CalendarX2)
            ->color(BadgeColor::Red)
            ->trend(0)
            ->toArray();

        $this->assertSame(0, $stat['value']);
        $this->assertSame(0, $stat['trend']);
        $this->assertSame('CalendarX2', $stat['icon']);
        $this->assertSame('red', $stat['color']);
        // Never sent, never invented.
        $this->assertArrayNotHasKey('sparkline', $stat);
        $this->assertArrayNotHasKey('link', $stat);
    }

    #[Test]
    public function a_server_formatted_value_stays_a_string(): void
    {
        $stat = StatCard::make('revenue', 'Revenue', '1.2k')->affix('$')->toArray();

        $this->assertSame('1.2k', $stat['value']);
        $this->assertSame('$', $stat['prefix']);
    }

    #[Test]
    public function the_widget_frame_survives_whatever_the_subclass_returns(): void
    {
        $widget = HtmlWidget::make('<p>hi</p>')->title('Notice')->half()->toArray();

        $this->assertSame('html', $widget['type']);
        $this->assertSame('half', $widget['width']);
        $this->assertSame('Notice', $widget['title']);
        $this->assertSame('<p>hi</p>', $widget['html']);
    }

    #[Test]
    public function a_widget_defaults_to_full_width(): void
    {
        $this->assertSame(
            WidgetWidth::Full->value,
            HtmlWidget::make('')->toArray()['width'],
        );
    }

    #[Test]
    public function a_cartesian_chart_emits_labels_and_series_but_no_slices(): void
    {
        $widget = ChartWidget::area(['Jan', 'Feb'])
            ->title('Revenue')
            ->series(ChartSeries::make('2026', [0, 1840])->color('#f04888'))
            ->valuePrefix('$')
            ->twoThirds()
            ->toArray();

        $this->assertSame('chart', $widget['type']);
        $this->assertSame('area', $widget['chart']);
        $this->assertSame(['Jan', 'Feb'], $widget['labels']);
        $this->assertSame([0, 1840], $widget['series'][0]['data']);
        $this->assertSame('$', $widget['valuePrefix']);
        $this->assertSame('two_thirds', $widget['width']);
        // A donut's half of the payload must not be along for the ride — an empty
        // `slices: []` reads as "the backend forgot the data" to anyone debugging.
        $this->assertArrayNotHasKey('slices', $widget);
    }

    #[Test]
    public function a_slice_chart_emits_slices_but_no_labels_or_series(): void
    {
        $widget = ChartWidget::donut()
            ->slices(ChartSlice::make('Cancelled', 0), ChartSlice::make('Confirmed', 128))
            ->centerLabel('Appointments')
            ->toArray();

        $this->assertSame('donut', $widget['chart']);
        // A zero-value slice keeps its legend row: "0 cancelled" is information.
        $this->assertSame(0, $widget['slices'][0]['value']);
        $this->assertSame('Appointments', $widget['centerLabel']);
        $this->assertArrayNotHasKey('labels', $widget);
        $this->assertArrayNotHasKey('series', $widget);
    }

    #[Test]
    public function points_dispatches_on_the_chart_type(): void
    {
        $bar = ChartWidget::bar()->points(['Cleaning' => 42, 'Whitening' => 31])->toArray();
        $this->assertSame(['Cleaning', 'Whitening'], $bar['labels']);
        $this->assertSame([42, 31], $bar['series'][0]['data']);

        // The same call on a donut fills slices — otherwise a caller who picked
        // donut() would get an empty chart with no way to see why.
        $pie = ChartWidget::pie()->points(['Cleaning' => 42])->toArray();
        $this->assertSame('Cleaning', $pie['slices'][0]['label']);
        $this->assertSame(42, $pie['slices'][0]['value']);
    }

    #[Test]
    public function an_empty_series_keeps_its_data_key(): void
    {
        // An ABSENT `data` makes the frontend treat the series as malformed and
        // skip it; an empty one draws nothing and keeps its legend entry.
        $series = ChartSeries::make('Forecast')->toArray();

        $this->assertSame([], $series['data']);
    }

    #[Test]
    public function a_list_widget_keeps_a_zero_row(): void
    {
        $widget = ListWidget::make()
            ->items(
                ListWidgetItem::make('Dr. Sara', 42)->color('#3b82f6'),
                ListWidgetItem::make('Dr. Omar', 0),
            )
            ->toArray();

        $this->assertSame('list', $widget['type']);
        $this->assertSame(0, $widget['items'][1]['value']);
        $this->assertArrayNotHasKey('max', $widget);
    }

    #[Test]
    public function a_table_widget_wraps_a_show_table_section_verbatim(): void
    {
        // The whole point of the widget: this is the SAME payload a show page's
        // table tab sends, so the frontend renders it with the same component and
        // badges/money/row tints cannot drift between the two screens.
        $widget = TableWidget::make()
            ->title('Upcoming')
            ->columns([ShowColumn::make('patient', 'Patient')])
            ->rows([['patient' => 'Mona N.']])
            ->toArray();

        $this->assertSame('table', $widget['type']);
        $this->assertSame('table', $widget['section']['type']);
        $this->assertSame('patient', $widget['section']['columns'][0]['key']);
        $this->assertSame([['patient' => 'Mona N.']], $widget['section']['rows']);
        // The header is the widget's; filling the section's too renders it twice.
        $this->assertArrayNotHasKey('title', $widget['section']);
    }

    #[Test]
    public function sunday_survives_on_an_availability_window(): void
    {
        // dayOfWeek 0 is Sunday. A bare array_filter() here would have turned every
        // Sunday shift in the system into no shift at all.
        $window = AvailabilityWindow::make(7, 0, '09:00', '17:00')->toArray();

        $this->assertSame(0, $window['dayOfWeek']);
        $this->assertSame(7, $window['resourceId']);
    }

    #[Test]
    public function a_calendar_emits_all_four_lists_even_when_empty(): void
    {
        $widget = CalendarWidget::make(['2026-06-20'])
            ->resources(CalendarResource::make(1, 'Dr. Sara')->color('#3b82f6'))
            ->events(
                CalendarEvent::make(1, '2026-06-20', '10:30', 'Mona N.')
                    ->status('confirmed', BadgeColor::Green),
            )
            ->toArray();

        $this->assertSame('calendar', $widget['type']);
        $this->assertSame(['2026-06-20'], $widget['days']);
        $this->assertSame('Dr. Sara', $widget['resources'][0]['name']);
        // Absent would be indistinguishable from a backend that forgot to send it.
        $this->assertSame([], $widget['availability']);
        $this->assertSame('green', $widget['events'][0]['statusColor']);
    }

    #[Test]
    public function a_dashboard_page_carries_the_schema_as_an_array(): void
    {
        $page = DynamicPage::dashboard(
            DynamicDashboard::make('Overview')->refreshEvery(30),
        )->layout('admin')->toArray();

        $this->assertSame(DynamicPageType::Dashboard->value, $page['type']);
        $this->assertSame('admin', $page['layout']);
        $this->assertIsArray($page['schema']);
        $this->assertSame(30, $page['schema']['refreshInterval']);
        // A dashboard renders no rows, so it must not be handed a dataUrl slot.
        $this->assertArrayNotHasKey('dataUrl', $page);
    }
}
