<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;

/**
 * A signature pad — draw with a mouse, stylus or finger.
 *
 *   SignatureInput::make('signature', 'Sign here')->value($contract->signature_url)
 *
 * It submits a **base64 PNG data URL** string:
 *
 *   "data:image/png;base64,iVBORw0KGgoAAAANSUhEUg…"
 *
 * A data URL rather than a `file`, because a canvas has no file to upload and forcing
 * one would push the whole form to `multipart/form-data` just for this field. The
 * trade is that the payload is ~33% larger than the raw bytes and lands in the request
 * body — fine for a signature (tens of KB), wrong for a photo.
 *
 * On EDIT the `value` is the stored image's URL (an `https://…` string, not a data
 * URL) so the pad can show what was signed. Only a freshly-drawn signature comes back
 * as `data:` — which is exactly how you tell "unchanged" from "re-signed":
 *
 *   $signature = $request->validated()['signature'];
 *
 *   if (Str::startsWith($signature, 'data:image/')) {           // re-signed
 *       $binary = base64_decode(Str::after($signature, 'base64,'));
 *       Storage::disk('public')->put($path = "signatures/{$contract->id}.png", $binary);
 *       $contract->update(['signature_url' => Storage::url($path)]);
 *   }
 *   // else: untouched — the URL came back as-is, so there is nothing to write.
 */
class SignatureInput extends DynamicInput {

    /** Pen colour used by the pad. */
    public string $penColor = '#111827';

    /** Canvas height in px. */
    public int $height = 200;

    public static function make(string $name, string $label): static
    {
        return parent::make($name, $label)->type(DynamicInputTypes::Signature);
    }

    public function penColor(string $color): static
    {
        $this->penColor = $color;

        return $this;
    }

    public function height(int $height): static
    {
        $this->height = $height;

        return $this;
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), [
            'penColor' => $this->penColor,
            'height'   => $this->height,
        ]);
    }

    /**
     * A string — either a `data:image/…;base64,…` URL (freshly signed) or the stored
     * URL (untouched). Both are strings, so the rule stays a plain `string`; validate
     * the `data:` prefix at the point where you actually decode it, not here, or an
     * unchanged edit would fail validation for no reason.
     */
    public function validationRules(): array
    {
        return [
            $this->ruleKey() => [$this->required ? 'required' : 'nullable', 'string'],
        ];
    }
}
