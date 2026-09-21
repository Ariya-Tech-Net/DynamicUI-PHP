<?php

namespace AriyaTech\DynamicUI\enums;

/**
 * Which chart a {@see \AriyaTech\DynamicUI\Models\Dashboard\ChartWidget} draws
 * (NUXT_INTEGRATION.md §12.3).
 *
 * The frontend draws every one of these with plain SVG and CSS — there is no
 * charting dependency to install, and none of these cases can be added to without
 * a frontend release. That is deliberate: a dashboard is server-composed, so the
 * set of shapes it can ask for has to be a CLOSED contract, or a backend can
 * describe a chart the panel cannot draw and the widget silently disappears.
 */
enum ChartType: string {
    /** A line through the points, no fill. */
    case Line = 'line';
    /** The same line with a gradient fill down to the baseline. */
    case Area = 'area';
    /** Vertical bars, one group per label. */
    case Bar = 'bar';
    /** Vertical bars with every series stacked into one column per label. */
    case StackedBar = 'stacked_bar';
    /** Horizontal bars — the right pick when the labels are names, not dates. */
    case HorizontalBar = 'horizontal_bar';
    /** A ring with the total in the middle. */
    case Donut = 'donut';
    /** The same, with no hole. */
    case Pie = 'pie';
    /** Concentric progress arcs — one per slice, each as a share of the total. */
    case Radial = 'radial';

    /**
     * Whether this chart is driven by SLICES (one value each) rather than by
     * series plotted against shared x labels.
     *
     * The two are different payloads, not two renderings of one: a slice carries
     * its own label and colour and has no x position, while a series carries a
     * `data` array that is positional against `labels`. Sending the wrong one is
     * the most likely mistake with this widget, so the split is named here and
     * validated in {@see \AriyaTech\DynamicUI\Models\Dashboard\ChartWidget}.
     */
    public function usesSlices(): bool
    {
        return in_array($this, [self::Donut, self::Pie, self::Radial], true);
    }

    /** Whether the chart plots `series` against shared x `labels`. */
    public function usesSeries(): bool
    {
        return ! $this->usesSlices();
    }
}
