<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;
use AriyaTech\DynamicUI\Tests\TestCase;

/** `->voice()` on a field: `voice: true`, `{languages}`, or no key at all. */
class VoiceInputTest extends TestCase
{
    public function test_voice_is_omitted_by_default(): void
    {
        $this->assertArrayNotHasKey('voice', DynamicInput::textarea('notes', 'Notes')->toArray());
    }

    public function test_voice_on_every_language(): void
    {
        $this->assertTrue(DynamicInput::textarea('notes', 'Notes')->voice()->toArray()['voice']);
    }

    public function test_voice_restricted_to_languages(): void
    {
        $this->assertSame(
            ['languages' => ['ar', 'ku']],
            DynamicInput::text('address', 'Address')->voice(['ar', 'ku'])->toArray()['voice'],
        );
    }

    public function test_voice_can_be_turned_off_again(): void
    {
        $this->assertArrayNotHasKey('voice', DynamicInput::text('a', 'A')->voice()->voice(false)->toArray());
    }
}
