<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserContact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = $request->query('status', 'all');
        $allowedPerPage = [10, 15, 25, 50];
        $perPage = (int) $request->query('per_page', 15);
        $perPage = in_array($perPage, $allowedPerPage, true) ? $perPage : 15;

        $statistics = User::query()
            ->where('role_id', 6)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active')
            ->selectRaw('SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive')
            ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as new_this_month', [now()->startOfMonth()])
            ->first();

        $query = User::query()
            ->with('identities:id,user_id,provider')
            ->where('role_id', 6);

        if ($q) {
            $query->where(function ($w) use ($q) {
                $w->where('name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%");
            });
        }

        if (in_array($status, ['active', 'inactive'], true)) {
            $query->where('is_active', $status === 'active');
        } else {
            $status = 'all';
        }

        $students = $query
            ->latest('created_at')
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.students.index', compact(
            'students',
            'q',
            'status',
            'perPage',
            'allowedPerPage',
            'statistics'
        ));
    }

    public function create()
    {
        return view('admin.students.create');
    }

    public function store(Request $request)
    {
        $messages = [
            'name.required' => 'Tên học sinh không được để trống.',
            'name.max' => 'Tên học sinh không được vượt quá 191 ký tự.',

            'email.email' => 'Email không đúng định dạng.',
            'email.max' => 'Email không được vượt quá 191 ký tự.',
            'email.unique' => 'Email này đã tồn tại trong hệ thống.',

            'phone.max' => 'Số điện thoại không được vượt quá 30 ký tự.',
            'phone.unique' => 'Số điện thoại này đã tồn tại.',
            'password.min' => 'Mật khẩu phải chứa ít nhất 6 ký tự.',
        ];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['nullable', 'email', 'max:191', Rule::unique('users', 'email'), Rule::unique('user_contacts', 'value')->where('type', 'email')],
            'phone' => ['nullable', 'string', 'max:30', Rule::unique('users', 'phone'), Rule::unique('user_contacts', 'value')->where('type', 'phone')],
            'password' => ['nullable', 'string', 'min:6'],
            'is_active' => ['nullable', 'boolean'],
        ], $messages);

        if (empty($data['password'])) {
            $data['password'] = 'password123';
        }

        $data['password'] = Hash::make($data['password']);
        $data['role_id'] = 6;
        $data['is_active'] = $request->boolean('is_active', true);
        $data['email_verified_at'] = ! empty($data['email']) ? now() : null;
        $data['phone_verified_at'] = ! empty($data['phone']) ? now() : null;

        DB::transaction(function () use ($data) {
            $student = User::create($data);
            $this->syncLoginContacts($student);
        });

        return redirect()->route('admin.students.index')->with('success', 'Tạo học sinh thành công.');
    }


    public function edit(User $student)
    {
        if ($student->role_id != 6) {
            abort(404);
        }

        return view('admin.students.edit', compact('student'));
    }

    public function update(Request $request, User $student)
    {
        if ($student->role_id != 6) {
            abort(404);
        }

        $messages = [
            'name.required' => 'Tên học sinh không được để trống.',
            'name.max' => 'Tên học sinh không được vượt quá 191 ký tự.',

            'email.email' => 'Email không đúng định dạng.',
            'email.max' => 'Email không được vượt quá 191 ký tự.',
            'email.unique' => 'Email này đã được sử dụng.',

            'phone.max' => 'Số điện thoại không được vượt quá 30 ký tự.',
            'phone.unique' => 'Số điện thoại này đã được sử dụng.',

            'password.min' => 'Mật khẩu phải có ít nhất 6 ký tự.',
        ];

        $emailContactId = $student->contacts()->where('type', 'email')->value('id');
        $phoneContactId = $student->contacts()->where('type', 'phone')->value('id');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['nullable', 'email', 'max:191', Rule::unique('users', 'email')->ignore($student->id), Rule::unique('user_contacts', 'value')->where('type', 'email')->ignore($emailContactId)],
            'phone' => ['nullable', 'string', 'max:30', Rule::unique('users', 'phone')->ignore($student->id), Rule::unique('user_contacts', 'value')->where('type', 'phone')->ignore($phoneContactId)],
            'password' => ['nullable', 'string', 'min:6'],
        ], $messages);

        // Nếu có nhập mật khẩu → hash
        if (!empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']); // Không đổi mật khẩu
        }

        $data['email_verified_at'] = ! empty($data['email']) ? now() : null;
        $data['phone_verified_at'] = ! empty($data['phone']) ? now() : null;

        DB::transaction(function () use ($student, $data) {
            $student->update($data);
            $this->syncLoginContacts($student->fresh());
        });

        return redirect()->route('admin.students.index')->with('success', 'Cập nhật học sinh thành công.');
    }


    public function toggleStatus(User $student)
    {
        if ($student->role_id !== 6) {
            abort(404);
        }

        $student->update(['is_active' => ! $student->is_active]);

        $message = $student->is_active
            ? "Đã bật hoạt động cho học sinh {$student->name}."
            : "Đã tắt hoạt động của học sinh {$student->name}.";

        return back()->with('success', $message);
    }

    public function destroy(User $student)
    {
        if ($student->role_id != 6) {
            abort(404);
        }

        DB::transaction(function () use ($student) {
            $student->delete();
        });

        return redirect()->route('admin.students.index')->with('success', 'Xoá học sinh thành công.');
    }

    private function syncLoginContacts(User $student): void
    {
        foreach (['email', 'phone'] as $type) {
            $value = $student->{$type};

            if (empty($value)) {
                $student->contacts()->where('type', $type)->delete();
                continue;
            }

            UserContact::updateOrCreate(
                ['user_id' => $student->id, 'type' => $type],
                [
                    'value' => $value,
                    'is_primary' => true,
                    'verified_at' => now(),
                ]
            );
        }
    }
}
