<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\Models\Table\DynamicTable;
use AriyaTech\DynamicUI\Models\Table\TableColumn;
use AriyaTech\DynamicUI\Models\Table\TableFilter;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

/**
 * "All" in the rows-per-page select (§3.8): opt-in per table, sent as
 * `per_page: 0`, capped at the table's limit.
 */
class ShowAllTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('show_all_rows', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        foreach (range(1, 30) as $i)
        {
            ShowAllRow::query()->insert(['name' => "row {$i}"]);
        }
    }

    private function table(): DynamicTable
    {
        return DynamicTable::make()->add(TableColumn::text('name'));
    }

    #[Test]
    public function the_limit_is_emitted_only_when_the_table_opts_in(): void
    {
        $this->assertNull($this->table()->toArray()['showAllLimit']);
        $this->assertSame(1000, $this->table()->allowShowAll()->toArray()['showAllLimit']);
        $this->assertSame(5000, $this->table()->allowShowAll(5000)->toArray()['showAllLimit']);
        // A non-positive cap is "not offered", not an unlimited one.
        $this->assertNull($this->table()->allowShowAll(0)->toArray()['showAllLimit']);
    }

    #[Test]
    public function per_page_zero_is_accepted_only_from_an_opted_in_table(): void
    {
        $this->assertContains('min:1', TableFilter::for($this->table())->validationRules()['per_page']);
        $this->assertContains('min:0', TableFilter::for($this->table()->allowShowAll())->validationRules()['per_page']);
    }

    #[Test]
    public function zero_returns_every_row_on_one_page_under_the_cap(): void
    {
        $page = TableFilter::for($this->table()->allowShowAll())
            ->apply(ShowAllRow::query(), ['per_page' => 0, 'sort_column' => 'name']);

        $this->assertSame(30, $page->total());
        $this->assertCount(30, $page->items());
        $this->assertSame(1, $page->lastPage());
    }

    #[Test]
    public function past_the_cap_it_keeps_paging_at_the_cap(): void
    {
        $page = TableFilter::for($this->table()->allowShowAll(25))
            ->apply(ShowAllRow::query(), ['per_page' => 0, 'sort_column' => 'name']);

        $this->assertCount(25, $page->items());
        $this->assertSame(2, $page->lastPage());
    }

    #[Test]
    public function zero_from_a_table_that_did_not_opt_in_is_the_default_page(): void
    {
        // Not paginate(0) — Laravel would silently use the model's own per-page (15).
        $page = TableFilter::for($this->table())
            ->apply(ShowAllRow::query(), ['per_page' => 0, 'sort_column' => 'name']);

        $this->assertCount(20, $page->items());
    }
}

class ShowAllRow extends Model
{
    protected $table = 'show_all_rows';
    public $timestamps = false;
}
