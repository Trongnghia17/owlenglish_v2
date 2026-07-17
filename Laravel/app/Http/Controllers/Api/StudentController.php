<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\UserContact;
use App\Models\UserIdentity;
use App\Models\OtpCode;
use App\Models\User;
use App\Models\TestResult;
use App\Services\ZaloZNSService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\UserDevice;
use Carbon\Carbon;

class StudentController extends Controller
{
    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'name' => 'sometimes|required|string|max:255',
            'birthday' => 'sometimes|nullable|date|before_or_equal:today',
        ]);

        $oldAvatar = $user->avatar_url;
        $newAvatar = $request->hasFile('avatar')
            ? $request->file('avatar')->store('avatars', 'public')
            : null;

        try {
            DB::transaction(function () use ($request, $user, $newAvatar) {
                if ($request->has('name')) {
                    $user->name = trim($request->input('name'));
                }
                if ($request->has('birthday')) {
                    $user->birthday = $request->input('birthday') ?: null;
                }
                if ($newAvatar) {
                    $user->avatar_url = $newAvatar;
                }
                $user->save();
            });
        } catch (\Throwable $e) {
            if ($newAvatar) Storage::disk('public')->delete($newAvatar);
            throw $e;
        }

        if ($newAvatar && $oldAvatar && !str_starts_with($oldAvatar, 'http')) {
            Storage::disk('public')->delete($oldAvatar);
        }

        $user = $user->fresh();

        return response()->json([
            'message' => 'Cập nhật thông tin thành công',
            'user' => $user
        ]);
    }

    public function sendContactOtp(Request $request, ZaloZNSService $zaloService)
    {
        $request->validate([
            'type' => 'required|in:email,phone',
            'value' => $request->input('type') === 'email'
                ? 'required|email|max:191'
                : ['required', 'regex:/^(0|\+?84)(3|5|7|8|9)[0-9]{8}$/'],
        ]);

        $user = $request->user();
        $type = $request->type;
        $value = $type === 'email'
            ? mb_strtolower(trim($request->value))
            : $this->canonicalPhone($request->value);

        if (($type === 'email' ? $user->email : $this->canonicalPhone($user->phone ?? '')) === $value) {
            return response()->json(['message' => 'Thông tin này đang được sử dụng'], 422);
        }

        $values = $type === 'phone' ? $this->phoneVariants($value) : [$value];
        $provider = $type === 'email' ? 'local_email' : 'zalo_oa';
        $exists = UserContact::where('type', $type)->whereIn('value', $values)
            ->where('user_id', '!=', $user->id)->exists()
            || User::whereIn($type, $values)->whereKeyNot($user->id)->exists()
            || UserIdentity::where('provider', $provider)->whereIn('provider_user_id', $values)
                ->where('user_id', '!=', $user->id)->exists();

        if ($exists) {
            return response()->json(['message' => $type === 'email' ? 'Email đã được sử dụng' : 'Số điện thoại đã được sử dụng'], 422);
        }

        $channel = $type === 'email' ? 'email' : 'zalo_oa';
        $otp = (string) random_int(100000, 999999);

        if ($type === 'email') {
            Mail::send('emails.otp', ['otp' => $otp], function ($message) use ($value) {
                $message->to($value)->subject('Xác minh thay đổi email');
            });
        } else {
            $result = $zaloService->sendOtp($this->zaloPhone($value), $otp);
            if (($result['error'] ?? 1) !== 0) {
                return response()->json(['message' => 'Gửi OTP qua Zalo thất bại'], 500);
            }
        }

        OtpCode::where('channel', $channel)->where('destination', $value)
            ->where('purpose', 'link_contact')->whereNull('used_at')
            ->update(['used_at' => now()]);

        OtpCode::create([
            'channel' => $channel,
            'destination' => $value,
            'purpose' => 'link_contact',
            'code_hash' => Hash::make($otp),
            'context' => ['user_id' => $user->id, 'type' => $type, 'value' => $value],
            'expires_at' => now()->addMinutes(5),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json(['message' => $type === 'email' ? 'OTP đã được gửi qua email' : 'OTP đã được gửi qua Zalo OA']);
    }

    public function verifyContactOtp(Request $request)
    {
        $request->validate([
            'type' => 'required|in:email,phone',
            'value' => 'required|string',
            'otp' => 'required|digits:6',
        ]);

        $user = $request->user();
        $type = $request->type;
        $value = $type === 'email'
            ? mb_strtolower(trim($request->value))
            : $this->canonicalPhone($request->value);
        $channel = $type === 'email' ? 'email' : 'zalo_oa';

        $otpRecord = OtpCode::where('channel', $channel)->where('destination', $value)
            ->where('purpose', 'link_contact')->whereNull('used_at')
            ->where('expires_at', '>', now())->latest()->first();

        if (!$otpRecord || $otpRecord->attempts >= $otpRecord->max_attempts
            || (int) ($otpRecord->context['user_id'] ?? 0) !== $user->id
            || ($otpRecord->context['value'] ?? null) !== $value) {
            return response()->json(['message' => 'OTP không hợp lệ hoặc đã hết hạn'], 422);
        }

        if (!Hash::check($request->otp, $otpRecord->code_hash)) {
            $otpRecord->increment('attempts');
            return response()->json(['message' => 'OTP không hợp lệ hoặc đã hết hạn'], 422);
        }

        DB::transaction(function () use ($user, $type, $value, $channel, $otpRecord) {
            $lockedOtp = OtpCode::whereKey($otpRecord->id)->lockForUpdate()->first();
            if (!$lockedOtp || $lockedOtp->used_at) abort(422, 'OTP đã được sử dụng');

            UserContact::where('user_id', $user->id)->where('type', $type)
                ->update(['is_primary' => false]);
            UserContact::updateOrCreate(
                ['user_id' => $user->id, 'type' => $type, 'value' => $value],
                ['is_primary' => true, 'verified_at' => now()]
            );

            $field = $type === 'email' ? 'email' : 'phone';
            $verifiedField = $type === 'email' ? 'email_verified_at' : 'phone_verified_at';
            $user->update([$field => $value, $verifiedField => now()]);

            UserIdentity::updateOrCreate(
                ['provider' => $channel === 'email' ? 'local_email' : 'zalo_oa', 'provider_user_id' => $value],
                ['user_id' => $user->id, 'is_primary' => true, 'verified_at' => now()]
            );
            $lockedOtp->update(['used_at' => now()]);
        });

        return response()->json(['message' => 'Cập nhật thông tin đăng nhập thành công', 'user' => $user->fresh()]);
    }

    private function canonicalPhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', trim($phone));
        return str_starts_with($phone, '84') ? '0' . substr($phone, 2) : $phone;
    }

    private function zaloPhone(string $phone): string
    {
        return '84' . substr($this->canonicalPhone($phone), 1);
    }

    private function phoneVariants(string $phone): array
    {
        $national = $this->canonicalPhone($phone);
        $international = '84' . substr($national, 1);
        return array_values(array_unique([$national, $international, '+' . $international]));
    }

    public function loginHistory(Request $request)
    {
        $user = $request->user();
        // Lấy device theo user (sắp xếp mới nhất)
        $devices = UserDevice::where('user_id', $user->id)
            ->orderBy('logged_in_at', 'desc')
            ->get();

        $result = $devices->map(function ($device) {
            return [
                'id'          => $device->id,
                'device'      => $device->device_name,
                'actionLabel' => $device->status === 'active'
                    ? 'Đăng xuất'
                    : 'Xóa khỏi thiết bị',
                'loginAt'     => $this->formatDate($device->logged_in_at),
                'lastActive'  => $this->formatDate($device->last_activity_at),
                'location'    => collect([$device->location_city, $device->location_country])
                    ->filter()->implode(', ') ?: 'Không xác định',
                'status'      => $device->status,
            ];
        });

        return response()->json($result);
    }

    public function learningOverview(Request $request)
    {
        $user = $request->user();
        $submitted = TestResult::query()
            ->where('user_id', $user->id)
            ->where('status', 'submitted');

        $totalTests = (clone $submitted)->count();
        $averageScore = $totalTests > 0 ? round((float) (clone $submitted)->avg('score'), 1) : 0;
        $totalSeconds = (int) (clone $submitted)->sum('time_spent');

        $mapResult = static function (TestResult $result): array {
            $skillType = strtolower((string) ($result->skill?->skill_type ?? 'reading'));
            return [
                'id' => $result->id,
                'title' => $result->test?->name ?? $result->skill?->name ?? $result->section?->title ?? 'Bài luyện tập',
                'skill' => ucfirst($skillType),
                'score' => round((float) $result->score, 1),
                'answered_questions' => (int) $result->answered_questions,
                'total_questions' => (int) $result->total_questions,
                'time_spent' => (int) $result->time_spent,
                'date' => $result->created_at?->format('d/m/Y'),
            ];
        };

        $recent = (clone $submitted)->with(['skill', 'section', 'test'])
            ->latest()->limit(3)->get()->map($mapResult)->values();
        $draft = TestResult::with(['skill', 'section', 'test'])
            ->where('user_id', $user->id)->where('status', 'draft')
            ->latest('updated_at')->first();

        return response()->json([
            'state' => $totalTests === 0 && !$draft ? 'empty' : 'active',
            'user' => ['name' => $user->name],
            'stats' => [
                'total_tests' => $totalTests,
                'average_score' => $averageScore,
                'total_hours' => round($totalSeconds / 3600, 1),
            ],
            'draft' => $draft ? $mapResult($draft) : null,
            'recent_results' => $recent,
        ]);
    }

    public function deviceAction(Request $request)
    {
        $request->validate([
            'device_id' => 'required|integer',
            'action'    => 'required|string|in:logout,remove'
        ]);

        $user = $request->user();
        $device = UserDevice::where('id', $request->device_id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        if ($request->action === 'logout') {
            $user->tokens()->whereKey((int) $device->session_id)->delete();
            $device->update([
                'status' => 'logged_out',
                'last_activity_at' => now(),
            ]);
        }

        if ($request->action === 'remove') {
            $user->tokens()->whereKey((int) $device->session_id)->delete();
            $device->delete();
        }

        return response()->json(['message' => 'Success']);
    }

    private function formatDate($datetime)
    {
        if (!$datetime) return null;

        return Carbon::parse($datetime)->format('H:i · d/m/Y');
    }

    public function StudentPayment(Request $request)
    {
        $user = $request->user();

        $payments = Payment::with('package')
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'order_code' => $payment->order_code,
                    'amount' => (int) $payment->amount,
                    'currency' => $payment->currency ?? 'VND',
                    'package_name' => optional($payment->package)->name,
                    'payment_method' => $payment->payment_method,
                    'status' => $payment->status, // enum: pending|success|failed|canceled|expired
                    'paid_at' => $payment->paid_at
                        ? $payment->paid_at->format('H:i · d/m/Y')
                        : $payment->created_at->format('H:i · d/m/Y'),
                ];
            });

        return response()->json($payments);
    }
}
