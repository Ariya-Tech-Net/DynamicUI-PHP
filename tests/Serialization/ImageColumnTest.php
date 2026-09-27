<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;
use AriyaTech\DynamicUI\Models\Table\TableColumn;
use AriyaTech\DynamicUI\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The two image shapes a table column can take, and the fact that they are DIFFERENT.
 *
 * `->image($key)` hangs a thumbnail beside a text cell; `imageCell()` makes the cell
 * itself the picture. Only the second emits `display_type: "image"`, which is the only
 * thing the frontend dispatches the click-to-upload editor on (NUXT_INTEGRATION.md
 * §3.6) — so a column built the first way and marked `->editable()` renders a text box
 * over the URL and a thumbnail that does nothing. These tests pin the difference.
 */
class ImageColumnTest extends TestCase
{
    #[Test]
    public function an_image_cell_renders_as_an_image(): void
    {
        $column = TableColumn::imageCell('avatar', 'Photo')->toArray();

        $this->assertSame(DynamicInputTypes::Image, $column['display_type']);
        // `type` is the FILTER control and stays a string, so the column keeps an
        // ordinary text filter rather than losing one to the renderer change.
        $this->assertSame(DynamicInputTypes::String, $column['type']);
        $this->assertSame('avatar', $column['search_key']);
        $this->assertSame('avatar', $column['display_key']);
        $this->assertSame('Photo', $column['display_name']);
    }

    #[Test]
    public function an_image_cell_can_read_the_url_from_another_key(): void
    {
        $column = TableColumn::imageCell('avatar', 'Photo', 'avatar_url')->toArray();

        $this->assertSame('avatar_url', $column['image_key']);
    }

    #[Test]
    public function an_image_cell_with_no_image_key_omits_it(): void
    {
        // Absent ⇒ the frontend falls back to the column's own display_key, which is
        // the whole point of the shorthand. An `image_key: null` in the payload would
        // be noise, and the falsy-value contract says absent means "not set".
        $column = TableColumn::imageCell('avatar')->toArray();

        $this->assertArrayNotHasKey('image_key', $column);
    }

    #[Test]
    public function an_image_cell_is_editable_when_asked(): void
    {
        $column = TableColumn::imageCell('avatar')->editable()->toArray();

        $this->assertTrue($column['editable']);
        $this->assertSame(DynamicInputTypes::Image, $column['display_type']);
    }

    #[Test]
    public function a_text_column_with_image_stays_text(): void
    {
        // The avatar-beside-a-name shape. If this ever started emitting
        // display_type: "image" it would turn every such column into a picture cell
        // and lose the name it was there to show.
        $column = TableColumn::text('name', 'Name')->image('photo_url')->toArray();

        $this->assertSame(DynamicInputTypes::String, $column['display_type']);
        $this->assertSame('photo_url', $column['image_key']);
    }

    #[Test]
    public function an_avatar_beside_the_value_can_be_the_upload_target(): void
    {
        // The editable avatar with no second column: the name stays text and stays
        // read-only (`editable` is the VALUE's editor), only the picture uploads.
        $column = TableColumn::text('name', 'Name')->image('profile_url', editable: true)->toArray();

        $this->assertTrue($column['image_editable']);
        $this->assertSame('profile_url', $column['image_key']);
        $this->assertSame(DynamicInputTypes::String, $column['display_type']);
        $this->assertArrayNotHasKey('editable', $column);
    }

    #[Test]
    public function a_read_only_avatar_does_not_emit_the_flag(): void
    {
        $this->assertArrayNotHasKey('image_editable', TableColumn::text('name')->image('photo_url')->toArray());
    }
}
