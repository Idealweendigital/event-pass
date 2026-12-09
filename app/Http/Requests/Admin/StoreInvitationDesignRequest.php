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
            'configuration' => ['required', 'array:first_name,last_name,full_name,qr'],
            'configuration.first_name' => ['required', 'array:x,y,font_size,font_family,color,opacity'],
            'configuration.first_name.x' => ['required', 'numeric', 'between:0,1'],
            'configuration.first_name.y' => ['required', 'numeric', 'between:0,1'],
            'configuration.first_name.font_size' => ['required', 'integer', 'between:8,400'],
            'configuration.first_name.font_family' => ['required', 'in:Vazirmatn,Arial'],
            'configuration.first_name.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'configuration.first_name.opacity' => ['required', 'numeric', 'between:0,1'],
            'configuration.last_name' => ['required', 'array:x,y,font_size,font_family,color,opacity'],
            'configuration.last_name.x' => ['required', 'numeric', 'between:0,1'],
            'configuration.last_name.y' => ['required', 'numeric', 'between:0,1'],
            'configuration.last_name.font_size' => ['required', 'integer', 'between:8,400'],
            'configuration.last_name.font_family' => ['required', 'in:Vazirmatn,Arial'],
            'configuration.last_name.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'configuration.last_name.opacity' => ['required', 'numeric', 'between:0,1'],
            'configuration.full_name' => ['sometimes', 'array:enabled,gender_enabled,prefix,suffix,male_prefix,male_suffix,female_prefix,female_suffix,x,y,font_size,font_family,color,opacity'],
            'configuration.full_name.enabled' => ['required_with:configuration.full_name', 'boolean'],
            'configuration.full_name.gender_enabled' => ['required_with:configuration.full_name', 'boolean'],
            'configuration.full_name.prefix' => ['nullable', 'string', 'max:255'],
            'configuration.full_name.suffix' => ['nullable', 'string', 'max:255'],
            'configuration.full_name.male_prefix' => ['nullable', 'string', 'max:255'],
            'configuration.full_name.male_suffix' => ['nullable', 'string', 'max:255'],
            'configuration.full_name.female_prefix' => ['nullable', 'string', 'max:255'],
            'configuration.full_name.female_suffix' => ['nullable', 'string', 'max:255'],
            'configuration.full_name.x' => ['required_with:configuration.full_name', 'numeric', 'between:0,1'],
            'configuration.full_name.y' => ['required_with:configuration.full_name', 'numeric', 'between:0,1'],
            'configuration.full_name.font_size' => ['required_with:configuration.full_name', 'integer', 'between:8,400'],
            'configuration.full_name.font_family' => ['required_with:configuration.full_name', 'in:Vazirmatn,Arial'],
            'configuration.full_name.color' => ['required_with:configuration.full_name', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'configuration.full_name.opacity' => ['required_with:configuration.full_name', 'numeric', 'between:0,1'],
            'configuration.qr' => ['required', 'array:x,y,width,height'],
            'configuration.qr.x' => ['required', 'numeric', 'between:0,1'],
            'configuration.qr.y' => ['required', 'numeric', 'between:0,1'],
            'configuration.qr.width' => ['required', 'numeric', 'between:0.01,1'],
            'configuration.qr.height' => ['required', 'numeric', 'between:0.01,1'],
        ];
    }
}
