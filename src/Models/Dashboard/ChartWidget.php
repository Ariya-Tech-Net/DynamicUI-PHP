<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

use AriyaTech\DynamicUI\enums\ChartType;

/**
 * A chart on a dashboard (NUXT_INTEGRATION.md §12.3).
 *
 * Two payload shapes, picked by the chart type — see {@see ChartType::usesSlices()}:
 *
 *   // Cartesian: shared x labels, one `data` array per series.
 *   ChartWidget::line(['Jan', 'Feb', 'Mar'])
 *       ->title('Revenue')
 *       ->series(ChartSeries::make('2026', [1200, 1840, 1610]))
 *       ->valuePrefix('$')
 *       ->twoThirds();
 *
 *   // Slices: each carries its own label; the frontend computes the percentages.
 *   ChartWidget::donut()
 *       ->title('By status')
 *       ->slices(
 *           ChartSlice::make('Confirmed', 128)->color('#22c55e'),
 *           ChartSlice::make('Pending', 31)->color('#f59e0b'),
 *       )
 *       ->centerLabel('Appointments')
 *       ->third();
 *
 * The shorthand {@see points()} covers the common single-series case, where a
 * chart is really just a list of (label, value) pairs and naming the series adds
 * nothing.
 */
class ChartWidget extends DashboardWidget {

    /** @var array<int, string> shared x labels; positional against each series' `data` */
    public array $labels = [];
    /** @var ChartSeries[] */
    public array $series = [];
    /** @var ChartSlice[] */
    public array $slices = [];

    public ?string $valuePrefix = null;
    public ?string $valueSuffix = null;
    /** Plot height in px. The width is the grid's; only the height is a choice. */
    public ?int $height = null;
    public ?bool $showLegend = null;
    public ?bool $showGrid = null;
    /** Donut/pie only — the caption under the total in the middle. */
    public ?string $centerLabel = null;

    public function __construct(
        public ChartType $chart = ChartType::Line,
    ) {
    }

    // ------------------------------------------------------------------
    // Named constructors — one per chart, so the call site reads as the shape
    // ------------------------------------------------------------------

    /** @param array<int, string> $labels */
    public static function line(array $labels = []): self
    {
        return (new self(ChartType::Line))->labels($labels);
    }

    /** @param array<int, string> $labels */
    public static function area(array $labels = []): self
    {
        return (new self(ChartType::Area))->labels($labels);
    }

    /** @param array<int, string> $labels */
    public static function bar(array $labels = []): self
    {
        return (new self(ChartType::Bar))->labels($labels);
    }

    /** @param array<int, string> $labels */
    public static function stackedBar(array $labels = []): self
    {
        return (new self(ChartType::StackedBar))->labels($labels);
    }

    /** @param array<int, string> $labels */
    public static function horizontalBar(array $labels = []): self
    {
        return (new self(ChartType::HorizontalBar))->labels($labels);
    }

    public static function donut(): self
    {
        return new self(ChartType::Donut);
    }

    public static function pie(): self
    {
        return new self(ChartType::Pie);
    }

    public static function radial(): self
    {
        return new self(ChartType::Radial);
    }

    // ------------------------------------------------------------------
    // Data
    // ------------------------------------------------------------------

    /** @param array<int, string> $labels */
    public function labels(array $labels): self
    {
        $this->labels = array_values($labels);
        return $this;
    }

    public function series(ChartSeries ...$series): self
    {
        array_push($this->series, ...$series);
        return $this;
    }

    public function slices(ChartSlice ...$slices): self
    {
        array_push($this->slices, ...$slices);
        return $this;
    }

    /**
     * The single-series shorthand: a `label => value` map becomes both the x
     * labels and the one series (or, for a donut/pie/radial, the slices).
     *
     *   ChartWidget::bar()->points(['Cleaning' => 42, 'Whitening' => 31]);
     *
     * It dispatches on the chart type rather than taking a side, because the same
     * `label => value` data genuinely is both shapes — and a caller who picked
     * `donut()` and then got an empty chart because the helper filled `series`
     * would have no way to see why from the call site.
     *
     * @param array<string, int|float> $points
     */
    public function points(array $points, ?string $name = null): self
    {
        if ($this->chart->usesSlices())
        {
            foreach ($points as $label => $value)
            {
                $this->slices[] = ChartSlice::make((string) $label, $value);
            }

            return $this;
        }

        $this->labels($this->labels ?: array_map('strval', array_keys($points)));
        $this->series[] = ChartSeries::make($name ?? '', array_values($points));

        return $this;
    }

    // ------------------------------------------------------------------
    // Presentation
    // ------------------------------------------------------------------

    /** Shown before / after every value in tooltips and axis labels. */
    public function valuePrefix(?string $prefix): self
    {
        $this->valuePrefix = $prefix;
        return $this;
    }

    public function valueSuffix(?string $suffix): self
    {
        $this->valueSuffix = $suffix;
        return $this;
    }

    public function height(?int $px): self
    {
        $this->height = $px;
        return $this;
    }

    public function showLegend(bool $show = true): self
    {
        $this->showLegend = $show;
        return $this;
    }

    public function showGrid(bool $show = true): self
    {
        $this->showGrid = $show;
        return $this;
    }

    /** Donut/pie: the caption under the total in the middle. */
    public function centerLabel(?string $label): self
    {
        $this->centerLabel = $label;
        return $this;
    }

    public function type(): string
    {
        return 'chart';
    }

    protected function content(): array
    {
        // Only the half of the payload this chart actually reads is emitted. A
        // donut carrying an empty `series: []` would read to anyone debugging it
        // as "the backend forgot the data", when the slices are right there.
        $data = $this->chart->usesSlices()
            ? ['slices' => array_map(fn (ChartSlice $s) => $s->toArray(), $this->slices)]
            : [
                'labels' => $this->labels,
                'series' => array_map(fn (ChartSeries $s) => $s->toArray(), $this->series),
            ];

        return array_merge($data, array_filter([
            'chart'       => $this->chart->value,
            'valuePrefix' => $this->valuePrefix,
            'valueSuffix' => $this->valueSuffix,
            'height'      => $this->height,
            'showLegend'  => $this->showLegend,
            'showGrid'    => $this->showGrid,
            'centerLabel' => $this->centerLabel,
        ], fn ($v) => $v !== null));
    }
}
