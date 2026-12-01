<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Self-service profile. Employees may update contact details only; HR controls employment data.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();
        $user->load(['roles', 'employee.department', 'employee.designation', 'employee.office', 'employee.reportingManager', 'employee.documents']);

        return view('profile.edit', ['user' => $user, 'employee' => $user->employee]);
    }

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $employee = $user->employee;

        if ($employee === null) {
            $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
            $user->update(['name' => $data['name']]);

            return $this->respond($request, __('Profile updated.'), route('profile.edit'));
        }

        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:40'],
            'present_address' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'emergency_contact_relation' => ['nullable', 'string', 'max:60'],
            'photo' => ['nullable', 'image', 'mimes:'.config('hr.uploads.image_mimes'), 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
        ]);

        if ($request->hasFile('photo')) {
            if ($employee->photo_path) {
                Storage::disk('local')->delete($employee->photo_path);
            }

            $data['photo_path'] = $request->file('photo')->store('employees/photos', 'local');
        }

        unset($data['photo']);
        $employee->update($data);

        return $this->respond($request, __('Profile updated.'), route('profile.edit'));
    }
}
