<?php

namespace AriyaTech\DynamicUI\Tests\Contract;

use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\enums\BadgeColor;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Dashboard\ChartSeries;
use AriyaTech\DynamicUI\Models\Dashboard\ChartSlice;
use AriyaTech\DynamicUI\Models\Dashboard\ChartWidget;
use AriyaTech\DynamicUI\Models\Dashboard\DynamicDashboard;
use AriyaTech\DynamicUI\Models\Dashboard\HtmlWidget;
use AriyaTech\DynamicUI\Models\Dashboard\ListWidget;
use AriyaTech\DynamicUI\Models\Dashboard\ListWidgetItem;
use AriyaTech\DynamicUI\Models\Dashboard\StatCard;
use AriyaTech\DynamicUI\Models\Form\DynamicForm;
use AriyaTech\DynamicUI\Models\Form\FormTab;
use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;
use AriyaTech\DynamicUI\Models\Form\Inputs\SelectInput;
use AriyaTech\DynamicUI\Models\Form\SelectInputValue;
use AriyaTech\DynamicUI\Models\Form\TabbedForm;
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\Models\Platform\DynamicPlatform;
use AriyaTech\DynamicUI\Models\Platform\DynamicTheme;
use AriyaTech\DynamicUI\Models\Show\DynamicShow;
use AriyaTech\DynamicUI\Models\Show\Sections\KeyValueSection;
use AriyaTech\DynamicUI\Models\Show\ShowField;
use AriyaTech\DynamicUI\Models\Show\ShowTab;
use AriyaTech\DynamicUI\Models\Sidebar\DynamicSidebar;
use AriyaTech\DynamicUI\Models\Sidebar\SidebarItem;
use AriyaTech\DynamicUI\Models\Table\ColumnAction;
use AriyaTech\DynamicUI\Models\Table\DynamicTable;
use AriyaTech\DynamicUI\Models\Table\TableColumn;
use AriyaTech\DynamicUI\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Real payloads from the real builders, for the OTHER renderers' tests.
 *
 * The Flutter renderer (`dynamic_ui`) parses these files in its own suite, so
 * a builder change that alters what goes over the wire shows up there as a
 * failing test, not as a blank screen on a phone. Run with
 * `DUI_FIXTURES=/path/to/flutter/test/fixtures composer test` to refresh the
 * files; without it this only checks every fixture builds and encodes.
 */
class FixtureExportTest extends TestCase
{
    /** @return array<string, array> */
    private function fixtures(): array
    {
        $form = DynamicForm::make('https://api.test/v1/notes', 'https://app.test/notes')
            ->title('Write to the administration')
            ->actionButton('Send')
            ->add(DynamicInput::text('subject', 'Subject')->placeholder('What is it about?')->helper('A few words'))
            ->add(DynamicInput::textarea('message', 'Message'))
            ->add(DynamicInput::email('email', 'Email')->optional())
            ->add(DynamicInput::number('amount', 'Amount')->prefix('$')->optional())
            ->add(DynamicInput::boolean('urgent', 'Urgent')->value(false)->optional())
            ->add(DynamicInput::date('due', 'Due')->optional())
            ->add(SelectInput::make('kind', 'Kind')->staticOptions([
                new SelectInputValue('0', 'General'),
                new SelectInputValue('1', 'Billing'),
            ])->value('0'))
            ->add(DynamicInput::rating('rating', 'Rating')->optional())
            ->add(DynamicInput::tags('tags', 'Tags')->optional())
            ->add(DynamicInput::color('color', 'Colour')->optional())
            ->add(DynamicInput::image('photo', 'Photo')->optional());

        // §2.19 — an edit form with a "Delete" button.
        $editForm = DynamicForm::make('https://api.test/v1/notes/7', 'https://app.test/notes')
            ->method(FormMethods::Put)
            ->add(DynamicInput::text('subject', 'Subject')->value('Old subject'))
            ->deleteAction('https://api.test/v1/notes/7', 'Remove', 'https://app.test/notes');

        $tabbed = TabbedForm::make('Profile', 'Your details', LucideIcons::User)
            ->tab(FormTab::make('details', 'Details', DynamicForm::make('https://api.test/v1/profile', '')->add(DynamicInput::text('name', 'Name'))))
            ->tab(FormTab::make('password', 'Password', DynamicForm::make('https://api.test/v1/password', '')->add(DynamicInput::password('password', 'Password'))));

        $table = DynamicTable::make([
            TableColumn::text('name', 'Name')->image('photo_url'),
            TableColumn::badge('status', 'Status', BadgeColor::Green),
            TableColumn::number('score', 'Score'),
            TableColumn::date('created_at', 'Created'),
            TableColumn::actions('actions', 'Actions'),
        ]);

        $show = DynamicShow::make('Sara', 'Student', LucideIcons::User)
            ->tab(ShowTab::make('overview', 'Overview')->add(
                KeyValueSection::make('Details')
                    ->add(ShowField::text('Email', 'sara@example.com'))
                    ->add(ShowField::number('Points', 0))
                    ->add(ShowField::badge('Status', 'Active', BadgeColor::Green))
            ));

        $dashboard = DynamicDashboard::make('Home')
            ->stats(
                StatCard::make('lessons', 'Lessons', 12)->icon(LucideIcons::BookOpen)->color(BadgeColor::Blue)->trend(8),
                StatCard::make('points', 'Points', 0),
            )
            ->widgets(
                ChartWidget::line(['Mon', 'Tue', 'Wed'])->title('Progress')->series(ChartSeries::make('Done', [1, 0, 3])),
                ChartWidget::donut()->title('Results')->slices(ChartSlice::make('Passed', 3), ChartSlice::make('Failed', 1)),
                ListWidget::make()->title('Top courses')->items(ListWidgetItem::make('Math', 10)),
                HtmlWidget::make('<p>Hello <b>there</b></p>')->title('Welcome'),
            );

        $sidebar = DynamicSidebar::make('Academy', '/')
            ->withoutPlatformSettings()
            ->item(SidebarItem::make('/', 'Home', LucideIcons::Home))
            ->item(SidebarItem::make('/notes', 'Notes', LucideIcons::MessageSquare)->badge(2));

        $platform = DynamicPlatform::make('Academy')
            ->icon('https://api.test/logo.png')
            ->theme(DynamicTheme::preset('emerald'))
            ->uiTheme('material')
            ->contactEmail('help@academy.test')
            ->contactPhone('+964 750 000 0000')
            ->contactAddress('Erbil, 100m Street')
            ->contactHours('Sun–Thu 9:00–17:00');

        return [
            'form'        => ['data' => $form->toArray()],
            'edit_form'   => ['data' => $editForm->toArray()],
            'tabbed_form' => ['data' => $tabbed->toArray()],
            'table'       => ['table_data' => $table->toArray()],
            'show'        => ['show' => $show->toArray()],
            'dashboard'   => ['dashboard' => $dashboard->toArray()],
            'sidebar'     => ['sidebar' => $sidebar->toArray()],
            'platform'    => ['platform' => $platform->toArray()],
            'page_form'   => ['page' => DynamicPage::form($form)->toArray()],
            'page_table'  => ['page' => DynamicPage::table($table, 'https://api.test/v1/students', 'students')->toArray()],
            'page_show'   => ['page' => DynamicPage::show($show)->toArray()],
        ];
    }

    #[Test]
    public function every_fixture_builds_and_encodes(): void
    {
        $fixtures = $this->fixtures();
        $out = getenv('DUI_FIXTURES') ?: null;

        foreach ($fixtures as $name => $payload)
        {
            $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $this->assertNotEmpty($json, $name);

            if ($out)
            {
                @mkdir($out, 0777, true);
                file_put_contents("$out/$name.json", $json . "\n");
            }
        }

        $this->assertSame('form', $fixtures['page_form']['page']['type']);
        $this->assertSame('students', $fixtures['page_table']['page']['dataKey']);
        $this->assertSame('material', $fixtures['platform']['platform']['uiTheme']);
    }
}
