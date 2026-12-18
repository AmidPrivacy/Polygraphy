<?php

namespace App\Http\Resources\Admin;

use App\Models\Design;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A design shared as a template: the customer's original (template_source_id null) or
 * the cleaned copy made on approval.
 *
 * @mixin Design
 */
class TemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'product_id' => $this->product_id,
            'product' => $this->whenLoaded('product', fn () => $this->product->name_az),
            'template_approved' => $this->template_approved,
            'template_approved_at' => $this->template_approved_at?->toIso8601String(),
            'template_source_id' => $this->template_source_id,
            'template_copy_id' => $this->whenLoaded('templateCopy', fn () => $this->templateCopy?->id),
            'layout_json' => $this->when($this->template_source_id !== null, fn () => $this->layout_json),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
