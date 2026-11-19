<?php

namespace AriyaTech\DynamicUI\Models\Form;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Support\DevMode;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A complete dynamic form: where it submits, which fields it contains and how
 * its buttons read. Fields are {@see Inputs\DynamicInput} / {@see Inputs\SelectInput}
 * objects (or {@see DynamicInputContainer} groups); the form serializes them for
 * you, so call sites no longer need to sprinkle `->toArray()` on every field.
 *
 * Build it fluently:
 *
 *   return DynamicForm::make($submitLink, $redirectTo)
 *       ->method(FormMethods::Put)
 *       ->title('Edit coupon')
 *       ->add(DynamicInput::text('code', 'Code')->value($coupon->code))
 *       ->add(SelectInput::make('type', 'Type')->staticOptions($options));
 *
 * `$redirectTo` is either a URL (go there on success) or a LIST of
 * {@see RedirectOption}s — then the frontend ASKS the user which one, offering
 * "stay on this page" as well.
 */
class DynamicForm implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public string $submitLink;
    /** @var string|array<int, RedirectOption|array> a URL, or destinations to choose from */
    public string|array $redirectTo;
    public FormMethods $formMethod = FormMethods::Post;
    /** @var array<int, DynamicInputContainer|Inputs\DynamicInput|array> */
    public array $inputs = [];
    public string $formTitle;
    public ?string $cancelButtonTitle;
    public ?string $actionButtonTitle;
    /** Hex colour or image URL painted behind the form (§2.16); null ⇒ default surface. */
    public ?string $background = null;
    /** @var array<int, FormFillAction> "fill from the server" buttons beside the submit (§2.18) */
    public array $fillActions = [];
    /**
     * A "Delete" button on an EDIT form (§2.19): the record's DELETE endpoint, plus an
     * optional label and where to go once it is gone. Null ⇒ no button.
     *
     * @var array{url: string, label?: string, redirectTo?: string}|null
     */
    public ?array $deleteAction = null;

    public function __construct(
        string       $submitLink,
        array        $inputs,
        string|array $redirectTo,
        FormMethods  $formMethod = FormMethods::Post,
        string       $formTitle = '',
        ?string      $cancelButtonTitle = null,
        ?string      $actionButtonTitle = null,
    ) {
        $this->submitLink = $submitLink;
        $this->formMethod = $formMethod;
        $this->redirectTo = $redirectTo;
        $this->inputs = $inputs;
        $this->formTitle = $formTitle;
        $this->cancelButtonTitle = $cancelButtonTitle;
        $this->actionButtonTitle = $actionButtonTitle;
    }

    // ---------------------------------------------------------------------
    // Fluent builder.
    // ---------------------------------------------------------------------

    /**
     * @param string|array<int, RedirectOption|array> $redirectTo a URL, or the
     *        destinations to let the user pick from after a successful save.
     */
    public static function make(string $submitLink, string|array $redirectTo): self
    {
        return new self(submitLink: $submitLink, inputs: [], redirectTo: $redirectTo);
    }

    /**
     * Where to go after a successful submit: one URL, or several
     * {@see RedirectOption}s for the frontend to offer as a choice (with
     * "stay on this page" always available alongside).
     *
     *   ->redirectTo([
     *       RedirectOption::make('Back to list', route('invoices.index'), LucideIcons::List),
     *       RedirectOption::make('Add payment', route('payments.create', $invoice), LucideIcons::CreditCard),
     *   ])
     *
     * @param string|array<int, RedirectOption|array> $to
     */
    public function redirectTo(string|array $to): self
    {
        $this->redirectTo = $to;
        return $this;
    }

    /**
     * A backdrop for this page: a hex colour (`#0f172a`, `#fff`) or an image URL
     * under the same rules an icon uses — absolute `http(s)`, a base64
     * `data:image/…`, or a root-relative path. The frontend VALIDATES it before it
     * reaches the style attribute and ignores anything else, so an unrecognised
     * value degrades to the default surface rather than breaking the page.
     */
    public function background(?string $background): self
    {
        $this->background = $background;
        return $this;
    }

    public function method(FormMethods $method): self
    {
        $this->formMethod = $method;
        return $this;
    }

    public function title(string $title): self
    {
        $this->formTitle = $title;
        return $this;
    }

    public function cancelButton(?string $title): self
    {
        $this->cancelButtonTitle = $title;
        return $this;
    }

    public function actionButton(?string $title): self
    {
        $this->actionButtonTitle = $title;
        return $this;
    }

    /**
     * A button beside the submit that sends the current values to an endpoint and
     * fills the form with its answer, without saving (§2.18) — e.g. translate the
     * Arabic into the other languages:
     *
     *   ->fillAction(FormFillAction::translate(route('admin.products.translate')))
     *   ->fillAction('Suggest a description', route('admin.products.suggest'), LucideIcons::Sparkles)
     */
    public function fillAction(FormFillAction|string $action, ?string $url = null, ?LucideIcons $icon = null): self
    {
        $this->fillActions[] = $action instanceof FormFillAction
            ? $action
            : FormFillAction::make($action, (string) $url, $icon);

        return $this;
    }

    /** Append a single field, container, or already-serialized array. */
    /**
     * A "Delete" button beside the submit (§2.19), for an edit form. The frontend asks
     * for confirmation (the same modal a table's delete uses), sends DELETE to `$url`,
     * then navigates to `$redirectTo` — or, when that is null, to the form's own
     * `redirectTo` if it is a single URL, else back. A null `$url` removes the button.
     */
    public function deleteAction(?string $url, ?string $label = null, ?string $redirectTo = null): self
    {
        $this->deleteAction = is_string($url) && trim($url) !== ''
            ? array_filter(['url' => $url, 'label' => $label, 'redirectTo' => $redirectTo], fn ($v) => $v !== null && $v !== '')
            : null;

        return $this;
    }

    public function add(Arrayable|array $input): self
    {
        $this->inputs[] = $input;
        return $this;
    }

    /** Append many fields/containers/arrays at once (nulls are skipped). */
    public function addMany(iterable $inputs): self
    {
        foreach ($inputs as $input)
        {
            if ($input !== null)
            {
                $this->inputs[] = $input;
            }
        }
        return $this;
    }

    /**
     * Laravel validation rules derived from the form's fields (type + required +
     * select options), keyed by dot-notation name. A FormRequest can use these
     * as a base and merge extra constraints (unique, min, regex, …):
     *
     *   public function rules(): array {
     *       return array_merge($this->repository->getDynamicForm()->validationRules(), [
     *           'email' => ['required', 'email', Rule::unique('admins', 'email')],
     *       ]);
     *   }
     *
     * Only field/container objects contribute; pre-serialized array inputs are skipped.
     *
     * @return array<string, array>
     */
    public function validationRules(): array
    {
        $rules = [];
        foreach ($this->inputs as $input)
        {
            if ($input instanceof Inputs\DynamicInput || $input instanceof DynamicInputContainer)
            {
                $rules = array_merge($rules, $input->validationRules());
            }
        }

        return $rules;
    }

    /**
     * The flat list of field names this form submits — nothing else. Handy for
     * eyeballing (or copying into Postman) exactly which keys the endpoint
     * expects, without wading through the full schema (labels, types, options):
     *
     *   return response()->json($form->toFormRequest());
     *   // ["first_name", "last_name", "email", "lat", "lng", "roles[0][id]", ...]
     *
     * Names come straight from each field's {@see Inputs\DynamicInput::formRequestNames()},
     * so a map expands to its lat/lng keys and repeatable rows keep their bracket
     * notation. Duplicates are collapsed; only field/container objects contribute
     * (pre-serialized array inputs are skipped, like {@see validationRules()}).
     *
     * @return string[]
     */
    public function toFormRequest(): array
    {
        $names = [];
        foreach ($this->inputs as $input)
        {
            if ($input instanceof Inputs\DynamicInput || $input instanceof DynamicInputContainer)
            {
                $names = array_merge($names, $input->formRequestNames());
            }
        }

        return array_values(array_unique($names));
    }

    public function toArray(): array
    {
        if (DevMode::isActive())
        {
            return $this->toDevArray();
        }

        $data = [
            'submitLink'        => $this->submitLink,
            // A string ships as-is; a list of destinations is serialized like any
            // other value object, so the frontend gets [{name, url, icon?}, …].
            'redirectTo'        => is_array($this->redirectTo)
                ? array_values(array_map(
                    fn ($option) => $option instanceof Arrayable ? $option->toArray() : $option,
                    $this->redirectTo
                ))
                : $this->redirectTo,
            'formMethod'        => $this->formMethod,
            'inputs'            => array_map(
                fn ($input) => $input instanceof Arrayable ? $input->toArray() : $input,
                $this->inputs
            ),
            'formTitle'         => $this->formTitle,
            'cancelButtonTitle' => $this->cancelButtonTitle,
            'actionButtonTitle' => $this->actionButtonTitle,
        ];

        // Unlike the keys above — which the contract documents as nullable and the
        // frontend already expects to see — `background` is OMITTED when unset,
        // matching how every other optional field ships. Only add it when there is
        // something to say.
        if ($this->background !== null)
        {
            $data['background'] = $this->background;
        }

        // Omitted when none, like `background`.
        if ($this->fillActions !== [])
        {
            $data['fillActions'] = array_map(fn (FormFillAction $action) => $action->toArray(), $this->fillActions);
        }

        // Omitted when none, like `background`.
        if ($this->deleteAction !== null)
        {
            $data['deleteAction'] = $this->deleteAction;
        }

        return $data;
    }

    /** Flatten every input to {name, value, type} — no form structure. */
    private function toDevArray(): array
    {
        $fields = [];
        foreach ($this->inputs as $input)
        {
            if ($input instanceof DynamicInputContainer)
            {
                $fields = array_merge($fields, $input->toDevArray());
            }
            elseif ($input instanceof Inputs\DynamicInput)
            {
                $fields[] = $input->toDevArray();
            }
        }
        return $fields;
    }
}
