<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\enums\OnlineStatus;
use AriyaTech\DynamicUI\Models\Show\DynamicShow;
use AriyaTech\DynamicUI\Models\Show\ShowColumn;
use AriyaTech\DynamicUI\Models\Show\ShowField;
use AriyaTech\DynamicUI\Models\Table\TableColumn;
use AriyaTech\DynamicUI\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * `->onlineStatus()` — a presence dot hung BESIDE another value, the way `->image()`
 * hangs an avatar (NUXT_INTEGRATION.md §3.1, §6.1, §6.3). It decorates the column or
 * field it is called on and never changes how that value renders, and the value
 * normalisation matches the frontend's, so a boolean `is_online` flag and a status
 * string land on the same dot.
 */
class OnlineStatusTest extends TestCase
{
    #[Test]
    public function a_table_column_carries_the_status_key_beside_its_own_value(): void
    {
        $column = TableColumn::text('name', 'Name')->image('photo_url')->onlineStatus('is_online')->toArray();

        $this->assertSame('is_online', $column['status_key']);
        $this->assertSame('photo_url', $column['image_key']);
        // The column is still the NAME column — the dot is an add-on, not a renderer.
        $this->assertSame('name', $column['display_key']);
        $this->assertSame('string', json_decode(json_encode($column), true)['display_type']);
        $this->assertSame(['online', 'away', 'busy', 'offline'], array_keys($column['status_labels']));
    }

    #[Test]
    public function a_column_without_it_sends_no_status_keys(): void
    {
        $column = TableColumn::text('name', 'Name')->toArray();

        $this->assertArrayNotHasKey('status_key', $column);
        $this->assertArrayNotHasKey('status_labels', $column);
    }

    #[Test]
    public function labels_merge_over_the_defaults_and_follow_the_locale(): void
    {
        app()->setLocale('ar');
        $labels = TableColumn::text('name')->onlineStatus('status', ['online' => 'في الحصة'])->toArray()['status_labels'];

        $this->assertSame('في الحصة', $labels['online']);
        $this->assertSame('بعيد', $labels['away']);
    }

    #[Test]
    public function a_show_field_normalises_its_status(): void
    {
        $field = ShowField::text('Name', 'Ahmad')->onlineStatus(true)->toArray();
        $this->assertSame('online', $field['status']);
        $this->assertSame('Ahmad', $field['value']);
        $this->assertSame('text', $field['type']);

        $this->assertSame('offline', ShowField::text('Name', 'x')->onlineStatus(null)->toArray()['status']);
        $this->assertSame('busy', ShowField::text('Name', 'x')->onlineStatus(OnlineStatus::Busy)->toArray()['status']);
        $this->assertArrayNotHasKey('status', ShowField::text('Name', 'x')->toArray());
    }

    #[Test]
    public function a_show_column_carries_its_status_key(): void
    {
        $column = ShowColumn::make('name', 'Name')->onlineStatus('status')->toArray();

        $this->assertSame('status', $column['status_key']);
        $this->assertSame(OnlineStatus::labels(), $column['status_labels']);
    }

    #[Test]
    public function the_show_header_carries_a_status(): void
    {
        $show = DynamicShow::make('Ahmad', icon: 'https://x.test/a.png')->onlineStatus('away')->toArray();

        $this->assertSame('away', $show['status']);
        $this->assertArrayHasKey('status_labels', $show);
        $this->assertArrayNotHasKey('status', DynamicShow::make('Ahmad')->toArray());
    }

    #[Test]
    public function values_normalise_like_the_frontend(): void
    {
        $this->assertSame(OnlineStatus::Online, OnlineStatus::fromValue(1));
        $this->assertSame(OnlineStatus::Online, OnlineStatus::fromValue('ONLINE'));
        $this->assertSame(OnlineStatus::Away, OnlineStatus::fromValue('idle'));
        $this->assertSame(OnlineStatus::Busy, OnlineStatus::fromValue('dnd'));
        $this->assertSame(OnlineStatus::Offline, OnlineStatus::fromValue(false));
        $this->assertSame(OnlineStatus::Offline, OnlineStatus::fromValue('something else'));
    }

    #[Test]
    public function last_seen_maps_to_online_away_offline(): void
    {
        $minutesAgo = fn (int $m) => (new \DateTimeImmutable())->modify("-{$m} minutes");

        $this->assertSame(OnlineStatus::Online, OnlineStatus::fromLastSeen($minutesAgo(2)));
        $this->assertSame(OnlineStatus::Away, OnlineStatus::fromLastSeen($minutesAgo(20)));
        $this->assertSame(OnlineStatus::Offline, OnlineStatus::fromLastSeen($minutesAgo(90)));
        $this->assertSame(OnlineStatus::Offline, OnlineStatus::fromLastSeen(null));
        $this->assertSame(OnlineStatus::Offline, OnlineStatus::fromLastSeen('not a date'));
    }
}
