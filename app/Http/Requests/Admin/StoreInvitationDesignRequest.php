<?php

namespace App\Http\Requests\Admin;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvitationDesignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() && $this->route('event') instanceof Event;
    }

    public function rules(): array
    {
        return [
            'template' => [
                Rule::requiredIf(! $this->route('event')->invitationDesign()->exists()),
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png',
                'max:'.config('invitations.max_template_size_kb'),
            ],
            'configuration' => ['required', 'array:first_name,last_name,qr'],
            'configuration.first_name' => ['required', 'array:x,y,font_size,color,opacity'],
            'configuration.first_name.x' => ['required', 'numeric', 'between:0,1'],
            'configuration.first_name.y' => ['required', 'numeric', 'between:0,1'],
            'configuration.first_name.font_size' => ['required', 'integer', 'between:8,400'],
            'configuration.first_name.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'configuration.first_name.opacity' => ['required', 'numeric', 'between:0,1'],
            'configuration.last_name' => ['required', 'array:x,y,font_size,color,opacity'],
            'configuration.last_name.x' => ['required', 'numeric', 'between:0,1'],
            'configuration.last_name.y' => ['required', 'numeric', 'between:0,1'],
            'configuration.last_name.font_size' => ['required', 'integer', 'between:8,400'],
            'configuration.last_name.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'configuration.last_name.opacity' => ['required', 'numeric', 'between:0,1'],
            'configuration.qr' => ['required', 'array:x,y,width,height'],
            'configuration.qr.x' => ['required', 'numeric', 'between:0,1'],
            'configuration.qr.y' => ['required', 'numeric', 'between:0,1'],
            'configuration.qr.width' => ['required', 'numeric', 'between:0.01,1'],
            'configuration.qr.height' => ['required', 'numeric', 'between:0.01,1'],
        ];
    }
}
