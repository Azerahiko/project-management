<?php

namespace App\Http\Requests\Api;

use App\Enums\ProjectRole;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectMemberRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('projects.manage_members') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isUpdate = $this->route('user') !== null;

        return [
            'user_id' => $isUpdate ? ['sometimes', 'integer', 'exists:users,id'] : ['required', 'integer', 'exists:users,id'],
            'role' => ['sometimes', 'string', Rule::in(array_column(ProjectRole::assignable(), 'value'))],
            'project_role' => ['sometimes', 'string', Rule::in(array_column(ProjectRole::projectRoles(), 'value'))],
            'specialization' => ['sometimes', 'string', Rule::in(array_column(ProjectRole::specializations(), 'value')), 'required_if:project_role,developer'],
        ];
    }

    /**
     * Ensure at least one of legacy `role` or new `project_role` is provided.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->filled('role') && ! $this->filled('project_role')) {
                $validator->errors()->add('project_role', 'Peran proyek atau role wajib diisi salah satu.');
            }
        });
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $project = $this->route('project');

        if (! $project instanceof Project) {
            return;
        }

        // Prevent adding the project owner as a member (they're already owner)
        if ($this->has('user_id') && (int) $this->input('user_id') === $project->owner_id) {
            throw ValidationException::withMessages([
                'user_id' => 'Tidak dapat menambahkan pemilik proyek sebagai anggota.',
            ]);
        }
    }
}
