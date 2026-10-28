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
 * The header search box (§3.9): opt-in, one term OR-ed across the searchable TEXT
 * columns, AND-ed with the column filters, LIKE wildcards taken literally.
 */
class QuickSearchTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('quick_search_rows', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('city');
            $table->integer('score');
        });

        foreach ([
            ['Alice Stone', 'alice@example.com', 'Homs', 7],
            ['Bob Marsh', 'bob@example.com', 'Damascus', 7],
            ['Carol', 'carol@alice.dev', 'Homs', 3],
            ['50% off', 'promo@example.com', 'Aleppo', 1],
            ['500 off', 'other@example.com', 'Aleppo', 1],
            ['a_b', 'ab@example.com', 'Aleppo', 1],
            ['axb', 'axb@example.com', 'Aleppo', 1],
        ] as [$name, $email, $city, $score])
        {
            QuickSearchRow::query()->insert(compact('name', 'email', 'city', 'score'));
        }
    }

    private function table(): DynamicTable
    {
        return DynamicTable::make()
            ->add(TableColumn::text('name'))                  // columns are searchable by default
            ->add(TableColumn::text('email'))
            ->add(tap(TableColumn::text('city'), fn (TableColumn $c) => $c->searchable = false))
            ->add(TableColumn::number('score'));              // searchable, but not text
    }

    /** @return array<int, string> */
    private function names(DynamicTable $table, array $filters): array
    {
        return collect(TableFilter::for($table)->apply(QuickSearchRow::query(), $filters + ['sort_column' => 'id'])->items())
            ->pluck('name')->all();
    }

    #[Test]
    public function the_flag_is_emitted_only_when_the_table_opts_in(): void
    {
        $this->assertFalse($this->table()->toArray()['quickSearch']);
        $this->assertTrue($this->table()->quickSearch()->toArray()['quickSearch']);
    }

    /**
     * MySQL compares a JSON column (`*_translations`) as binary and PostgreSQL's LIKE
     * is case-sensitive outright — `case_sensitive_like` makes SQLite behave the same,
     * so this fails on a bare LIKE. Both the quick search and a column's
     * contains / starts-with / ends-with filter must still match regardless of case.
     */
    #[Test]
    public function matching_ignores_case_even_where_like_does_not(): void
    {
        \Illuminate\Support\Facades\DB::statement('PRAGMA case_sensitive_like = ON');

        $this->assertSame(['Alice Stone', 'Carol'], $this->names($this->table()->quickSearch(), ['search' => 'ALICE']));
        $this->assertSame(['Bob Marsh'], $this->names($this->table()->quickSearch(), ['search' => 'bOb mArSh']));

        $contains = [['column' => 'name', 'method' => 'contains', 'value' => 'STONE']];
        $this->assertSame(['Alice Stone'], $this->names($this->table(), ['filters' => $contains]));

        $starts = [['column' => 'name', 'method' => 'starts_with', 'value' => 'car']];
        $this->assertSame(['Carol'], $this->names($this->table(), ['filters' => $starts]));
    }

    #[Test]
    public function it_ors_the_term_across_the_searchable_text_columns(): void
    {
        // "alice" is in Alice's name AND in Carol's email.
        $this->assertSame(['Alice Stone', 'Carol'], $this->names($this->table()->quickSearch(), ['search' => 'alice']));
    }

    #[Test]
    public function non_searchable_and_non_text_columns_are_not_searched(): void
    {
        $this->assertSame([], $this->names($this->table()->quickSearch(), ['search' => 'Homs'])); // city: not searchable
        $this->assertSame([], $this->names($this->table()->quickSearch(), ['search' => '7']));    // score: a number
    }

    #[Test]
    public function search_is_ignored_on_a_table_that_did_not_opt_in(): void
    {
        $this->assertCount(7, $this->names($this->table(), ['search' => 'alice']));
    }

    #[Test]
    public function like_wildcards_in_the_term_are_literal(): void
    {
        $table = $this->table()->quickSearch();
        $this->assertSame(['50% off'], $this->names($table, ['search' => '50%']));
        $this->assertSame(['a_b'], $this->names($table, ['search' => 'a_b']));
    }

    #[Test]
    public function it_ands_with_the_column_filters(): void
    {
        $names = $this->names($this->table()->quickSearch(), [
            'search'  => 'off',
            'filters' => [['column' => 'name', 'method' => 'equals', 'value' => '500 off']],
        ]);

        $this->assertSame(['500 off'], $names);
    }
}

class QuickSearchRow extends Model
{
    protected $table = 'quick_search_rows';
    public $timestamps = false;
}
