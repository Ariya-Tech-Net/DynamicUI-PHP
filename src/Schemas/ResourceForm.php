<?php

namespace AriyaTech\DynamicUI\Schemas;

use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\Models\Form\DynamicForm;
use AriyaTech\DynamicUI\Models\Page\DynamicPage;

/**
 * A resource's create/edit form, as a class instead of a method
 * (README.md Part 5).
 *
 * Every `getDynamicForm(?Model $m)` ever written in a host app opens with the
 * same eight lines: build the URL two different ways depending on whether `$m`
 * is null, pick the create or the edit title, pick the create or the edit button
 * label, set the method, set the redirect. Then come the fields — the only part
 * that is actually about this resource.
 *
 * This class is that preamble. A subclass implements {@see fields()} and
 * {@see submitUrl()}; everything else has a default it can override one method
 * at a time.
 *
 *   class ServiceForm extends ResourceForm
 *   {
 *       protected function submitUrl(mixed $model): string
 *       {
 *           return $model
 *               ? route('admin.services.edit', $model->id)
 *               : route('admin.services.create');
 *       }
 *
 *       protected function redirectTo(mixed $model): string|array|null
 *       {
 *           return '/services';
 *       }
 *
 *       protected function fields(mixed $model): array
 *       {
 *           return [
 *               DynamicInput::text('name', trans('clinic::service.name'))->value($model?->name),
 *               DynamicInput::number('price', trans('clinic::service.price'))->value($model?->price),
 *           ];
 *       }
 *   }
 *
 *   (new ServiceForm)->build($service);        // a DynamicForm
 *   (new ServiceForm)->page($service);         // a §10 DynamicPage
 *   (new ServiceForm)->build()->validationRules();  // the create rules, derived
 *
 * ── Why `$model` is `mixed` and not `?Model` ────────────────────────────────
 * This package deliberately does not depend on Eloquent for its schema layer —
 * `illuminate/database` is a requirement for `SearchableModel`, not for the
 * value objects — and a form is routinely built from something that is not a
 * model at all: a settings array, a DTO, a request in progress. Typing it to
 * `Model` would exclude those for no benefit, since nothing here calls a model
 * method. Subclasses narrow it in their own docblocks.
 *
 * ── Why `build()` is final ──────────────────────────────────────────────────
 * The thing that goes wrong with a base class like this is a subclass that
 * overrides the assembly and quietly stops applying one of the hooks — most
 * often the edit `method()`, which then POSTs an update. The hooks are the
 * extension surface; the assembly is not.
 */
abstract class ResourceForm {

    /**
     * The inputs, in order. `$model` is null when creating.
     *
     * @return array<int, \Illuminate\Contracts\Support\Arrayable|array>
     */
    abstract protected function fields(mixed $model): array;

    /** Where the form POSTs. Usually a create route or an edit route by id. */
    abstract protected function submitUrl(mixed $model): string;

    // ------------------------------------------------------------------
    // Hooks — override only what differs
    // ------------------------------------------------------------------

    /**
     * Where the frontend goes after a successful save: a URL, an array of
     * {@see \AriyaTech\DynamicUI\Models\Form\RedirectOption}s to choose from
     * (§2.15), or null to stay put.
     */
    protected function redirectTo(mixed $model): string|array|null
    {
        return null;
    }

    /**
     * Defaults to POST for both create and edit.
     *
     * POST rather than PUT on edit because that is what most of these APIs
     * actually route — an edit endpoint that takes a file upload has to be POST
     * anyway, and a form that switches verb by mode is the kind of thing that
     * works until the first `multipart` field is added. Override the whole method
     * if your API is stricter about it:
     *
     *   protected function method(mixed $model): FormMethods
     *   {
     *       return $model ? FormMethods::Put : FormMethods::Post;
     *   }
     */
    protected function method(mixed $model): FormMethods
    {
        return FormMethods::Post;
    }

    /** The heading. Override {@see createTitle()}/{@see editTitle()} instead when only the copy differs. */
    protected function title(mixed $model): ?string
    {
        return $model ? $this->editTitle($model) : $this->createTitle();
    }

    protected function createTitle(): ?string
    {
        return null;
    }

    protected function editTitle(mixed $model): ?string
    {
        return $this->createTitle();
    }

    /** The submit button's label. */
    protected function actionLabel(mixed $model): ?string
    {
        return null;
    }

    protected function cancelLabel(mixed $model): ?string
    {
        return null;
    }

    /** A hex colour or image URL behind the form (§2.16). */
    protected function background(mixed $model): ?string
    {
        return null;
    }

    /**
     * The record's DELETE endpoint, for a "Delete" button on the EDIT form (§2.19).
     * Null (the default) ⇒ no button; never asked for a create form.
     *
     *   protected function deleteUrl(mixed $model): ?string
     *   {
     *       return route('admin.services.destroy', $model);
     *   }
     */
    protected function deleteUrl(mixed $model): ?string
    {
        return null;
    }

    /**
     * Last word before the form is returned — for anything the hooks above do not
     * cover, without having to reimplement the assembly.
     *
     *   protected function finish(DynamicForm $form, mixed $model): DynamicForm
     *   {
     *       return $model?->locked ? $form->actionButton(null) : $form;
     *   }
     */
    protected function finish(DynamicForm $form, mixed $model): DynamicForm
    {
        return $form;
    }

    // ------------------------------------------------------------------
    // Assembly
    // ------------------------------------------------------------------

    final public function build(mixed $model = null): DynamicForm
    {
        $form = DynamicForm::make(
            submitLink: $this->submitUrl($model),
            // `?? ''` and not a nullable parameter: `redirectTo` is required by
            // DynamicForm's signature, and an empty string is how the frontend is
            // already told "no redirect" (§2.15). Threading a null through would
            // mean changing that contract for one convenience class.
            redirectTo: $this->redirectTo($model) ?? '',
        )->method($this->method($model));

        if (($title = $this->title($model)) !== null)
        {
            $form->title($title);
        }

        // These two DO accept null and mean something by it — an explicit null
        // hides the button — so unlike the title they are set unconditionally.
        $form->actionButton($this->actionLabel($model));
        $form->cancelButton($this->cancelLabel($model));
        $form->background($this->background($model));

        $form->addMany($this->fields($model));

        if ($model !== null && ($deleteUrl = $this->deleteUrl($model)) !== null)
        {
            // After the delete, the same place a save goes — when that is one URL.
            $redirect = $this->redirectTo($model);
            $form->deleteAction($deleteUrl, redirectTo: is_string($redirect) && $redirect !== '' ? $redirect : null);
        }

        return $this->finish($form, $model);
    }

    /** The same form, wrapped as a §10 dynamic page. */
    final public function page(mixed $model = null): DynamicPage
    {
        return DynamicPage::form($this->build($model));
    }

    /**
     * The FormRequest rules this form implies, derived from the inputs (§2.4).
     *
     * Build-mode matters: a `required` field is only required where the form
     * shows it, and an edit form that pre-fills a value may relax it. Pass the
     * model you are validating an update for.
     */
    final public function rules(mixed $model = null): array
    {
        return $this->build($model)->validationRules();
    }
}
