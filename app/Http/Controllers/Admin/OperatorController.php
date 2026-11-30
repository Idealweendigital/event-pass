<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OperatorController extends Controller
{
    public function index(): View
    {
        return view('admin.operators.index', ['operators' => User::where('role', 'operator')->latest()->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['password'] = Hash::make($data['password']);
        $data['role'] = 'operator';
        $data['name'] = $data['first_name'].' '.$data['last_name'];
        $data['email'] = $data['username'].'@local.invalid';
        User::create($data);

        return back()->with('success', 'اپراتور ایجاد شد.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'operator', 404);
        $data = $this->validated($request, $user);
        if (filled($data['password'] ?? null)) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }
        $data['name'] = $data['first_name'].' '.$data['last_name'];
        $data['email'] = $data['username'].'@local.invalid';
        $user->update($data);

        return back()->with('success', 'اطلاعات اپراتور به‌روزرسانی شد.');
    }

    public function destroy(User $user): RedirectResponse
    {
        abort_unless($user->role === 'operator', 404);
        if ($user->attendances()->exists()) {
            return back()->withErrors(['operator' => 'اپراتوری که سابقه پذیرش دارد قابل حذف نیست.']);
        }
        $user->delete();

        return back()->with('success', 'حساب اپراتور حذف شد.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', Rule::unique('users', 'username')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
        ]);
    }
}
