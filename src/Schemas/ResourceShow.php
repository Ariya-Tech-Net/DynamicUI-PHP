<?php

namespace AriyaTech\DynamicUI\Schemas;

use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\Models\Show\DynamicShow;
use AriyaTech\DynamicUI\Models\Show\Sections\ShowSection;
use AriyaTech\DynamicUI\Models\Show\ShowTab;

/**
 * A resource's read-only detail page, as a class instead of a method
 * (README.md Part 5).
 *
 * The simple case is one tab of sections, and writing it out longhand means
 * inventing a tab key and a tab label for a tab the user will never see as a
 * tab. So there are two ways in, and a subclass picks exactly one:
 *
 *   • implement {@see sections()} — they land in a single implicit tab
 *   • implement {@see tabs()}     — full control, several tabs
 *
 *   class ServiceShow extends ResourceShow
 *   {
 *       protected function title(mixed $model): string  { return $model->name; }
 *       protected function subtitle(mixed $model): ?string { return trans('clinic::service.service'); }
 *       protected function icon(mixed $model): LucideIcons|string|null { return LucideIcons::Stethoscope; }
 *
 *       protected function actions(mixed $model): array
 *       {
 *           return [ShowAction::link(trans('common.edit'), route('nuxt_admin.services.edit', $model->id), LucideIcons::Pen)];
 *       }
 *
 *       protected function sections(mixed $model): array
 *       {
 *           return [
 *               KeyValueSection::make(trans('clinic::service.service'), LucideIcons::Stethoscope)
 *                   ->add(ShowField::text(trans('clinic::service.name'), $model->name))
 *                   ->add(ShowField::money(trans('clinic::service.price'), $model->price)),
 *           ];
 *       }
 *   }
 *
 *   (new ServiceShow)->build($service);   // a DynamicShow
 *   (new ServiceShow)->page($service);    // a §10 DynamicPage
 *
 * See {@see ResourceForm} for why `$model` is `mixed` and why `build()` is final.
 */
abstract class ResourceShow {

    /** The page heading — usually the record's own name. */
    abstract protected function title(mixed $model): string;

    // ------------------------------------------------------------------
    // Content — implement ONE of these two
    // ------------------------------------------------------------------

    /**
     * Sections for a single, implicit tab. The common case.
     *
     * @return ShowSection[]
     */
    protected function sections(mixed $model): array
    {
        return [];
    }

    /**
     * The tab {@see sections()} are placed in.
     *
     * Overridable, but rarely worth it: a one-tab show renders with no tab bar,
     * so nothing here reaches the screen. It exists because the payload still
     * carries the tab, and a hand-written page being converted to this class
     * would otherwise silently lose its tab icon — which is a diff in the JSON
     * even when it is not a diff on the screen.
     *
     * The icon defaults to the PAGE's, which is what the hand-written version of
     * this pattern almost always passed.
     */
    protected function implicitTab(mixed $model): ShowTab
    {
        return ShowTab::make('overview', trans('common.overview'), $this->icon($model));
    }

    /**
     * Tabs, when the page genuinely has more than one.
     *
     * Implementing this IGNORES {@see sections()} — they are two spellings of the
     * same slot, and merging them would put the sections in an unpredictable tab.
     * {@see build()} raises rather than guessing if a subclass fills both.
     *
     * @return ShowTab[]
     */
    protected function tabs(mixed $model): array
    {
        return [];
    }

    // ------------------------------------------------------------------
    // Hooks
    // ------------------------------------------------------------------

    protected function subtitle(mixed $model): ?string
    {
        return null;
    }

    /** A Lucide case, or an image URL the frontend renders as an <img> (§6.0). */
    protected function icon(mixed $model): LucideIcons|string|null
    {
        return null;
    }

    /**
     * Page-level buttons — edit, print, a state transition.
     *
     * @return \AriyaTech\DynamicUI\Models\Show\ShowAction[]
     */
    protected function actions(mixed $model): array
    {
        return [];
    }

    /** A hex colour or image URL behind the page (§6.7). */
    protected function background(mixed $model): ?string
    {
        return null;
    }

    /** Last word before the page is returned. */
    protected function finish(DynamicShow $show, mixed $model): DynamicShow
    {
        return $show;
    }

    // ------------------------------------------------------------------
    // Assembly
    // ------------------------------------------------------------------

    final public function build(mixed $model): DynamicShow
    {
        $tabs = $this->tabs($model);
        $sections = $this->sections($model);

        if ($tabs && $sections)
        {
            // Loud, because the alternative is silent. A subclass that fills both
            // has almost certainly renamed one method and forgotten the other, and
            // picking a winner here means half the page vanishes with no signal.
            throw new \LogicException(static::class . ' implements both tabs() and sections(); implement exactly one.');
        }

        $show = DynamicShow::make(
            $this->title($model),
            $this->subtitle($model),
            $this->icon($model),
        )->background($this->background($model));

        if ($actions = $this->actions($model))
        {
            $show->actions($actions);
        }

        foreach ($tabs as $tab)
        {
            $show->tab($tab);
        }

        // The tab is built HERE rather than through `DynamicShow::section()`,
        // which would create its own — and create it without an icon. That is a
        // real difference in the payload, and it is exactly the sort of thing a
        // page being converted to this class loses without anyone noticing.
        if ($sections)
        {
            $tab = $this->implicitTab($model);

            foreach ($sections as $section)
            {
                $tab->add($section);
            }

            $show->tab($tab);
        }

        return $this->finish($show, $model);
    }

    /** The same page, wrapped as a §10 dynamic page. */
    final public function page(mixed $model): DynamicPage
    {
        return DynamicPage::show($this->build($model));
    }
}
