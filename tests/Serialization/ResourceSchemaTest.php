<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;
use AriyaTech\DynamicUI\Models\Show\Sections\KeyValueSection;
use AriyaTech\DynamicUI\Models\Show\ShowAction;
use AriyaTech\DynamicUI\Models\Show\ShowField;
use AriyaTech\DynamicUI\Models\Show\ShowTab;
use AriyaTech\DynamicUI\Models\Table\TableColumn;
use AriyaTech\DynamicUI\enums\WidgetWidth;
use AriyaTech\DynamicUI\Models\Dashboard\HtmlWidget;
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\Schemas\ResourceForm;
use AriyaTech\DynamicUI\Schemas\ResourcePages;
use AriyaTech\DynamicUI\Schemas\ResourceShow;
use AriyaTech\DynamicUI\Schemas\ResourceTable;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Http\Request;
use LogicException;
use PHPUnit\Framework\Attributes\Test;

/**
 * The schema base classes (README.md Part 5).
 *
 * What is worth testing here is not that a builder builds — it is that the
 * CREATE and EDIT modes actually diverge where they are supposed to, and that a
 * subclass which only implements the two required methods still produces a
 * payload the frontend can render. Those are the two things a base class like
 * this exists to guarantee, and the two that silently regress when someone adds
 * a hook.
 */
class ResourceSchemaTest extends TestCase
{
    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    private function minimalForm(): ResourceForm
    {
        return new class extends ResourceForm {
            protected function submitUrl(mixed $model): string
            {
                return $model ? "/api/services/{$model->id}" : '/api/services';
            }

            protected function fields(mixed $model): array
            {
                return [DynamicInput::text('name', 'Name')->value($model?->name)];
            }
        };
    }

    // ------------------------------------------------------------------
    // ResourceForm
    // ------------------------------------------------------------------

    #[Test]
    public function two_required_methods_are_enough_to_get_a_renderable_form(): void
    {
        $form = $this->minimalForm()->build()->toArray();

        $this->assertSame('/api/services', $form['submitLink']);
        // `toArray()` keeps the enum instance; it is `json_encode` that turns a
        // backed enum into its value, so assert the enum, not the string.
        $this->assertSame(FormMethods::Post, $form['formMethod']);
        $this->assertSame('name', $form['inputs'][0]['name']);
        // redirectTo is REQUIRED by the frontend contract, so the default has to
        // be an empty string ("stay here") and not a missing key.
        $this->assertSame('', $form['redirectTo']);
    }

    #[Test]
    public function create_and_edit_diverge_on_url_title_and_values(): void
    {
        $subject = new class extends ResourceForm {
            protected function submitUrl(mixed $model): string
            {
                return $model ? "/api/services/{$model->id}" : '/api/services';
            }

            protected function createTitle(): ?string
            {
                return 'Create service';
            }

            protected function editTitle(mixed $model): ?string
            {
                return 'Edit ' . $model->name;
            }

            protected function redirectTo(mixed $model): string|array|null
            {
                return '/services';
            }

            protected function fields(mixed $model): array
            {
                return [DynamicInput::text('name', 'Name')->value($model?->name)];
            }
        };

        $create = $subject->build()->toArray();
        $edit = $subject->build((object) ['id' => 7, 'name' => 'Cleaning'])->toArray();

        $this->assertSame('/api/services', $create['submitLink']);
        $this->assertSame('Create service', $create['formTitle']);
        // Create mode carries a NULL value. The key is always present — the
        // frontend reads `value` unconditionally — so the base class must not be
        // "helping" by inventing one from the absent model.
        $this->assertNull($create['inputs'][0]['value']);

        $this->assertSame('/api/services/7', $edit['submitLink']);
        $this->assertSame('Edit Cleaning', $edit['formTitle']);
        $this->assertSame('Cleaning', $edit['inputs'][0]['value']);
        $this->assertSame('/services', $edit['redirectTo']);
    }

    #[Test]
    public function edit_title_falls_back_to_the_create_title(): void
    {
        // So a resource with one heading for both modes overrides one method.
        $subject = new class extends ResourceForm {
            protected function submitUrl(mixed $model): string { return '/x'; }
            protected function createTitle(): ?string { return 'Service'; }
            protected function fields(mixed $model): array { return []; }
        };

        $this->assertSame('Service', $subject->build()->toArray()['formTitle']);
        $this->assertSame('Service', $subject->build((object) [])->toArray()['formTitle']);
    }

    #[Test]
    public function the_method_hook_can_switch_verb_per_mode(): void
    {
        $subject = new class extends ResourceForm {
            protected function submitUrl(mixed $model): string { return '/x'; }
            protected function fields(mixed $model): array { return []; }

            protected function method(mixed $model): FormMethods
            {
                return $model ? FormMethods::Put : FormMethods::Post;
            }
        };

        $this->assertSame(FormMethods::Post, $subject->build()->toArray()['formMethod']);
        $this->assertSame(FormMethods::Put, $subject->build((object) [])->toArray()['formMethod']);
    }

    #[Test]
    public function rules_are_derived_from_the_built_inputs(): void
    {
        $subject = new class extends ResourceForm {
            protected function submitUrl(mixed $model): string { return '/x'; }

            protected function fields(mixed $model): array
            {
                return [
                    DynamicInput::text('name', 'Name'),
                    DynamicInput::number('price', 'Price')->required(false),
                ];
            }
        };

        $rules = $subject->rules();

        $this->assertArrayHasKey('name', $rules);
        $this->assertArrayHasKey('price', $rules);
    }

    #[Test]
    public function a_form_wraps_itself_as_a_dynamic_page(): void
    {
        $page = $this->minimalForm()->page()->toArray();

        $this->assertSame('form', $page['type']);
        $this->assertSame('/api/services', $page['schema']['submitLink']);
    }

    // ------------------------------------------------------------------
    // ResourceShow
    // ------------------------------------------------------------------

    #[Test]
    public function sections_land_in_one_implicit_tab(): void
    {
        $subject = new class extends ResourceShow {
            protected function title(mixed $model): string { return $model->name; }
            protected function subtitle(mixed $model): ?string { return 'Service'; }
            protected function icon(mixed $model): LucideIcons|string|null { return LucideIcons::Stethoscope; }

            protected function actions(mixed $model): array
            {
                return [ShowAction::link('Edit', '/services/1/edit', LucideIcons::Pen)];
            }

            protected function sections(mixed $model): array
            {
                return [
                    KeyValueSection::make('Service')->add(ShowField::text('Name', $model->name)),
                ];
            }
        };

        $show = $subject->build((object) ['name' => 'Cleaning'])->toArray();

        $this->assertSame('Cleaning', $show['title']);
        $this->assertSame('Service', $show['subtitle']);
        $this->assertSame('Stethoscope', $show['icon']);
        $this->assertCount(1, $show['actions']);
        // One tab, created implicitly — the frontend renders a one-tab show with
        // no tab bar, which is the point of not making the author invent a key.
        $this->assertCount(1, $show['tabs']);
        $this->assertSame('overview', $show['tabs'][0]['key']);
        $this->assertCount(1, $show['tabs'][0]['sections']);
        // The implicit tab inherits the PAGE's icon. Not cosmetic: a hand-written
        // page converted to sections() otherwise silently drops its tab icon,
        // which is a diff in the payload even where it is none on the screen.
        $this->assertSame('Stethoscope', $show['tabs'][0]['icon']);
    }

    #[Test]
    public function tabs_are_used_verbatim_when_implemented(): void
    {
        $subject = new class extends ResourceShow {
            protected function title(mixed $model): string { return 'X'; }

            protected function tabs(mixed $model): array
            {
                return [
                    ShowTab::make('overview', 'Overview'),
                    ShowTab::make('history', 'History'),
                ];
            }
        };

        $this->assertCount(2, $subject->build(null)->toArray()['tabs']);
    }

    #[Test]
    public function implementing_both_tabs_and_sections_throws(): void
    {
        // Loud on purpose: picking a winner would make half the page vanish with
        // no signal, and the cause is almost always a half-finished rename.
        $subject = new class extends ResourceShow {
            protected function title(mixed $model): string { return 'X'; }
            protected function tabs(mixed $model): array { return [ShowTab::make('a', 'A')]; }
            protected function sections(mixed $model): array { return [KeyValueSection::make('B')]; }
        };

        $this->expectException(LogicException::class);
        $subject->build(null);
    }

    // ------------------------------------------------------------------
    // ResourceTable
    // ------------------------------------------------------------------

    #[Test]
    public function a_table_emits_only_the_hooks_that_were_implemented(): void
    {
        $subject = new class extends ResourceTable {
            protected function columns(): array
            {
                return [TableColumn::text('name'), TableColumn::actions('actions')];
            }
        };

        $table = $subject->build()->toArray();

        $this->assertCount(2, $table['columns']);
        // A create button nobody asked for is the one thing a base class must not
        // invent — it advertises a route that may not exist. The keys are always
        // present in a table payload, so "not invented" means NULL here.
        $this->assertNull($table['createUrl']);
        $this->assertNull($table['exportUrl']);
        $this->assertNull($table['editableUrl']);
        $this->assertFalse($table['enableCards']);
    }

    #[Test]
    public function a_table_page_carries_the_rows_endpoint(): void
    {
        $subject = new class extends ResourceTable {
            protected function columns(): array { return [TableColumn::text('name')]; }
            protected function dataUrl(): ?string { return 'https://api.test/admin/services'; }
            protected function dataKey(): ?string { return 'services'; }
            protected function createUrl(): ?string { return '/services/create'; }
            protected function enableCards(): bool { return true; }
        };

        $page = $subject->page()->toArray();

        $this->assertSame('table', $page['type']);
        $this->assertSame('https://api.test/admin/services', $page['dataUrl']);
        $this->assertSame('services', $page['dataKey']);
        $this->assertTrue($page['schema']['enableCards']);

        $this->assertSame('cards', $subject->page(cards: true)->toArray()['type']);
    }

    // ------------------------------------------------------------------
    // ResourcePages
    // ------------------------------------------------------------------

    private function pages(): ResourcePages
    {
        return new class extends ResourcePages {
            public array $records = [7 => 'Cleaning'];

            protected function title(): string { return 'Services'; }

            protected function resourceTable(): ?ResourceTable
            {
                return new class extends ResourceTable {
                    protected function columns(): array { return [TableColumn::text('name')]; }
                    protected function dataUrl(): ?string { return '/api/services'; }
                    protected function dataKey(): ?string { return 'services'; }
                };
            }

            protected function resourceForm(): ?ResourceForm
            {
                return new class extends ResourceForm {
                    protected function submitUrl(mixed $model): string { return '/api/services'; }
                    protected function fields(mixed $model): array { return [DynamicInput::text('name', 'Name')]; }
                };
            }

            protected function resourceShow(): ?ResourceShow
            {
                return new class extends ResourceShow {
                    protected function title(mixed $model): string { return (string) $model; }
                    protected function sections(mixed $model): array { return [KeyValueSection::make('S')]; }
                };
            }

            protected function layout(): ?string { return 'admin'; }

            protected function find(string $id): mixed { return $this->records[(int) $id] ?? null; }
        };
    }

    #[Test]
    public function pages_wires_the_three_builders_into_four_entry_points(): void
    {
        $pages = $this->pages();
        $request = Request::create('/admin/api/dynamic-page');

        $index = $pages->index($request)->toArray();
        $this->assertSame('table', $index['type']);
        $this->assertSame('Services', $index['title']);
        $this->assertSame('admin', $index['layout']);
        // Taken off the ResourceTable rather than restated on the pages class.
        $this->assertSame('/api/services', $index['dataUrl']);
        $this->assertSame('services', $index['dataKey']);

        $this->assertSame('form', $pages->create($request)->toArray()['type']);
        $this->assertSame('form', $pages->edit('7', $request)->toArray()['type']);

        $show = $pages->show('7', $request)->toArray();
        $this->assertSame('show', $show['type']);
        // A show carries its own header, so a page-level title would be drawn a
        // second time above it.
        $this->assertArrayNotHasKey('title', $show);
    }

    #[Test]
    public function a_missing_record_returns_null_rather_than_an_empty_page(): void
    {
        // Null is what the frontend renders as its own 404. An empty show page
        // looks like a record that exists and has no data.
        $request = Request::create('/admin/api/dynamic-page');

        $this->assertNull($this->pages()->show('404', $request));
        $this->assertNull($this->pages()->edit('404', $request));
    }

    #[Test]
    public function pages_with_nothing_wired_resolves_nothing(): void
    {
        // The inert default: a resource that has declared only a title must not
        // produce a half-built page for any of the four paths.
        $subject = new class extends ResourcePages {
            protected function title(): string { return 'X'; }
        };
        $request = Request::create('/');

        $this->assertNull($subject->index($request));
        $this->assertNull($subject->create($request));
        $this->assertNull($subject->show('1', $request));
    }

    // ------------------------------------------------------------------
    // Widget width: named fraction or an explicit 1-12
    // ------------------------------------------------------------------

    #[Test]
    public function a_widget_width_may_be_an_explicit_column_count(): void
    {
        $this->assertSame(5, HtmlWidget::make('')->span(5)->toArray()['width']);
        // The enum still serialises to its name, so both spellings share one key.
        $this->assertSame('half', HtmlWidget::make('')->width(WidgetWidth::Half)->toArray()['width']);
    }

    #[Test]
    public function an_out_of_range_column_count_is_clamped(): void
    {
        // Clamped rather than rejected: the frontend maps a count to a LITERAL
        // Tailwind class, so a 0 or a 13 has no class and the widget silently
        // falls back to full width, breaking the row it was meant to share.
        $this->assertSame(1, HtmlWidget::make('')->span(0)->toArray()['width']);
        $this->assertSame(1, HtmlWidget::make('')->span(-4)->toArray()['width']);
        $this->assertSame(12, HtmlWidget::make('')->span(99)->toArray()['width']);
    }

    #[Test]
    public function a_table_page_without_a_data_url_throws(): void
    {
        // Otherwise it renders an empty table and no error, which is a long way
        // to debug from.
        $subject = new class extends ResourceTable {
            protected function columns(): array { return [TableColumn::text('name')]; }
        };

        $this->expectException(LogicException::class);
        $subject->page();
    }
}
