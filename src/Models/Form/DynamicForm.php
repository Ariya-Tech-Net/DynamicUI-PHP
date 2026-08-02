<?php

namespace AriyaTech\DynamicUI\Models\Form;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\FormMethods;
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
 */
class DynamicForm implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public string $submitLink;
    public string $redirectTo;
    public FormMethods $formMethod = FormMethods::Post;
    /** @var array<int, DynamicInputContainer|Inputs\DynamicInput|array> */
    public array $inputs = [];
    public string $formTitle;
    public ?string $cancelButtonTitle;
    public ?string $actionButtonTitle;

    public function __construct(
        string      $submitLink,
        array       $inputs,
        string      $redirectTo,
        FormMethods $formMethod = FormMethods::Post,
        string      $formTitle = '',
        ?string     $cancelButtonTitle = null,
        ?string     $actionButtonTitle = null,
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

    public static function make(string $submitLink, string $redirectTo): self
    {
        return new self(submitLink: $submitLink, inputs: [], redirectTo: $redirectTo);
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

    /** Append a single field, container, or already-serialized array. */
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

        return [
            'submitLink'        => $this->submitLink,
            'redirectTo'        => $this->redirectTo,
            'formMethod'        => $this->formMethod,
            'inputs'            => array_map(
                fn ($input) => $input instanceof Arrayable ? $input->toArray() : $input,
                $this->inputs
            ),
            'formTitle'         => $this->formTitle,
            'cancelButtonTitle' => $this->cancelButtonTitle,
            'actionButtonTitle' => $this->actionButtonTitle,
        ];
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
