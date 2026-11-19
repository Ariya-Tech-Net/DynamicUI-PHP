<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\Models\Form\DynamicForm;
use AriyaTech\DynamicUI\Schemas\ResourceForm;
use AriyaTech\DynamicUI\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * `deleteAction` (NUXT_INTEGRATION.md §2.19): a "Delete" button on an edit form.
 */
class FormDeleteActionTest extends TestCase
{
    #[Test]
    public function a_form_without_a_delete_action_omits_the_key(): void
    {
        $this->assertArrayNotHasKey('deleteAction', DynamicForm::make('/save', '/back')->toArray());
        $this->assertArrayNotHasKey('deleteAction', DynamicForm::make('/save', '/back')->deleteAction('  ')->toArray());
    }

    #[Test]
    public function a_delete_action_sends_only_what_it_was_given(): void
    {
        $this->assertSame(['url' => '/items/1'], DynamicForm::make('/save', '/back')->deleteAction('/items/1')->toArray()['deleteAction']);
        $this->assertSame(
            ['url' => '/items/1', 'label' => 'Remove', 'redirectTo' => '/items'],
            DynamicForm::make('/save', '/back')->deleteAction('/items/1', 'Remove', '/items')->toArray()['deleteAction'],
        );
    }

    #[Test]
    public function a_resource_form_adds_it_on_edit_only_and_reuses_its_redirect(): void
    {
        $schema = new class extends ResourceForm {
            protected function fields(mixed $model): array { return []; }
            protected function submitUrl(mixed $model): string { return '/save'; }
            protected function redirectTo(mixed $model): string { return '/items'; }
            protected function deleteUrl(mixed $model): ?string { return '/items/' . $model->id . '/destroy'; }
        };

        $this->assertArrayNotHasKey('deleteAction', $schema->build()->toArray());
        $this->assertSame(
            ['url' => '/items/7/destroy', 'redirectTo' => '/items'],
            $schema->build((object) ['id' => 7])->toArray()['deleteAction'],
        );
    }
}
