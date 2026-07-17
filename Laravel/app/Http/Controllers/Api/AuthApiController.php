<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\OtpCode;
use App\Models\User;
use App\Models\UserContact;
use App\Models\UserIdentity;
use App\Services\ZaloZNSService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Jenssegers\Agent\Agent;
use Stevebauman\Location\Facades\Location;
use Carbon\Carbon;
use Exception;
use Illuminate\Validation\ValidationException;

class AuthApiController extends Controller
{
    /** Step 1: Redirect sang Google */
    public function googleRedirect()
    {
        // stateless cho SPA (không dùng session state)
        return Socialite::driver('google')
            ->stateless()
            ->scopes(['openid', 'email', 'profile'])
            ->redirect();
    }

    /** Step 2: Callback từ Google */
    public function googleCallback(Request $request)
    {
        $frontend = config('app.frontend_url', env('FRONTEND_APP_URL', 'http://localhost:5173'));
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
            // Dữ liệu từ Google
            // dd($googleUser);
            $googleId = $googleUser->getId();           // sub
            $email    = $googleUser->getEmail();        // có thể null!
            $name     = $googleUser->getName();
            $avatar   = $googleUser->getAvatar();
            // dd($googleId);
            if (!$googleId) {
                return redirect()->away($frontend . '/login?error=google_no_id');
            }

            /** Tìm/ tạo user + link user_identities */
            $user = DB::transaction(function () use ($googleId, $email, $name, $avatar, $googleUser) {
                // 1) Tìm theo user_identities (provider=google)
                $identity = UserIdentity::where('provider', 'google')
                    ->where('provider_user_id', $googleId)
                    ->first();

                if ($identity) {
                    $user = $identity->user;
                } else {
                    // 2) Nếu chưa link identity, thử khớp theo email (nếu có)
                    $user = null;
                    if ($email) {
                        $user = $this->findUserByVerifiedEmail($email);

                        // Nếu user chưa có, tạo mới
                        if (!$user) {
                            $user = User::create([
                                'name'  => $name ?: 'User ' . Str::random(6),
                                'email' => $email ? mb_strtolower($email) : null,
                                'avatar_url' => $avatar,
                                'email_verified_at' => now(), // OAuth coi như verified
                                'password' => null,            // social only
                                'role_id' => 6,
                            ]);
                        }

                        // đảm bảo có contact email
                        if ($email) {
                            UserContact::firstOrCreate(
                                ['type' => 'email', 'value' => mb_strtolower($email)],
                                ['user_id' => $user->id, 'is_primary' => true, 'verified_at' => now()]
                            );
                        }
                    }

                    // 3) Nếu không có email (trường hợp hiếm) → vẫn tạo user
                    if (!$user) {
                        $user = User::create([
                            'name'  => $name ?: 'Google User',
                            'avatar_url' => $avatar,
                            'password' => null,
                            'role_id' => 6,
                        ]);
                    }

                    // 4) Tạo identity google
                    UserIdentity::firstOrCreate([
                        'user_id'          => $user->id,
                        'provider'         => 'google',
                        'provider_user_id' => $googleId,
                        'email_at_signup'  => $email,
                        'verified_at'      => now(),
                        'access_token'     => encrypt($googleUser->token ?? ''),           // bảo mật
                        'refresh_token'    => encrypt($googleUser->refreshToken ?? ''),    // có thể null
                        'token_expires_at' => isset($googleUser->expiresIn)
                            ? now()->addSeconds(intval($googleUser->expiresIn))
                            : null,
                    ]);

                    // cập nhật avatar nếu trống
                    if (!$user->avatar_url && $avatar) {
                        $user->update(['avatar_url' => $avatar]);
                    }
                }

                return $user;
            });

            // Phát token Sanctum
            if (!$user->is_active) {
                return redirect()->away($frontend . '/login?error=account_disabled');
            }

            $token = $user->createToken('api')->plainTextToken;
            $device = $this->logDevice($request, $user, $token);
            
            // Redirect về FE kèm token + provider
            $url = $frontend . '/oauth/callback?provider=google'
                . '&token=' . urlencode($token)
                . '&device_id=' . urlencode((string) $device->id);
            
            return redirect()->away($url);
        } catch (\Throwable $e) {
            return redirect()->away($frontend . '/login?error=google_callback');
        }
    }

    public function facebookRedirect()
    {
        // Yêu cầu quyền email (có thể user không cấp/FB không trả email nếu chưa verify)
        return Socialite::driver('facebook')
            ->stateless()
            ->scopes(['email'])
            ->redirect();
    }

    public function facebookCallback()
    {
        $frontend = config('app.frontend_url', env('FRONTEND_APP_URL', 'http://localhost:5173'));

        try {
            $fbUser = Socialite::driver('facebook')->stateless()->user();

            $fbId   = $fbUser->getId();       // Facebook numeric id
            $email  = $fbUser->getEmail();    // Có thể null!
            $name   = $fbUser->getName();
            $avatar = $fbUser->getAvatar();

            if (!$fbId) {
                return redirect()->away($frontend . '/login?error=facebook_no_id');
            }

            $user = DB::transaction(function () use ($fbId, $email, $name, $avatar, $fbUser) {
                // 1) Tìm theo user_identities
                $identity = UserIdentity::where('provider', 'facebook')
                    ->where('provider_user_id', $fbId)
                    ->first();

                if ($identity) {
                    $user = $identity->user;
                } else {
                    // 2) Nếu chưa link, cố gắng match theo email (nếu có)
                    $user = null;
                    if ($email) {
                        $user = $this->findUserByVerifiedEmail($email);
                        if (!$user) {
                            $user = User::create([
                                'name'  => $name ?: 'FB User ' . Str::random(6),
                                'email' => mb_strtolower($email),
                                'avatar_url' => $avatar,
                                'email_verified_at' => now(),
                                'password' => null,
                                'role_id' => 6,
                            ]);
                        }

                        UserContact::firstOrCreate(
                            ['type' => 'email', 'value' => mb_strtolower($email)],
                            ['user_id' => $user->id, 'is_primary' => true, 'verified_at' => now()]
                        );
                    }

                    // 3) Nếu không có email, vẫn tạo user
                    if (!$user) {
                        $user = User::create([
                            'name'  => $name ?: 'Facebook User',
                            'avatar_url' => $avatar,
                            'password' => null,
                            'role_id' => 6,
                        ]);
                    }

                    // 4) Tạo identity facebook
                    UserIdentity::create([
                        'user_id'          => $user->id,
                        'provider'         => 'facebook',
                        'provider_user_id' => $fbId,
                        'email_at_signup'  => $email,
                        'verified_at'      => now(),
                        'access_token'     => encrypt($fbUser->token ?? ''),
                        'refresh_token'    => null, // Facebook thường không có refresh token kiểu OAuth2 chuẩn
                        'token_expires_at' => null, // bạn có thể lưu thêm expires nếu SDK trả về
                    ]);

                    if (!$user->avatar_url && $avatar) {
                        $user->update(['avatar_url' => $avatar]);
                    }
                }

                return $user;
            });

            if (!$user->is_active) {
                return redirect()->away($frontend . '/login?error=account_disabled');
            }

            $token = $user->createToken('api')->plainTextToken;
            $device = $this->logDevice(request(), $user, $token);

            $url = $frontend . '/oauth/callback?provider=facebook&token=' . urlencode($token)
                . '&device_id=' . urlencode((string) $device->id);
            return redirect()->away($url);
        } catch (\Throwable $e) {
            report($e);
            return redirect()->away($frontend . '/login?error=facebook_callback');
        }
    }

    // Gửi OTP
    public function sendOtp(Request $request)
    {
        $request->validate([
            'channel' => 'required|in:email',
            'destination' => 'required|email',
            'email' => 'required|email|same:destination',
            'purpose' => 'required|in:register,link_contact,reset_password',
        ]);

        $email = $request->email;
        if ($request->purpose === 'register') {
            $request->validate([
                'phone' => ['required', 'regex:/^(0|\+?84)(3|5|7|8|9)[0-9]{8}$/'],
            ]);
            $this->assertRegistrationIdentifiersAvailable($email, $request->phone);
        }

        if ($request->purpose === 'reset_password' && !$this->findUserByLogin($email)) {
            return response()->json(['message' => 'Không tìm thấy tài khoản với email này'], 404);
        }

        $otp = random_int(100000, 999999);

        Mail::send('emails.otp', ['otp' => $otp], function ($message) use ($email) {
            $message->to($email)
                ->subject('Mã xác thực OTP');
        });

        OtpCode::where('channel', 'email')
            ->where('destination', $email)
            ->where('purpose', $request->purpose)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        OtpCode::create([
            'channel' => 'email',
            'destination' => $email,
            'code_hash' => Hash::make($otp),
            'purpose' => $request->purpose,
            'context' => $request->purpose === 'register' ? [
                'email' => mb_strtolower(trim($email)),
                'phone' => $this->canonicalPhone($request->phone),
            ] : null,
            'expires_at' => now()->addMinutes(5),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'OTP đã được gửi qua email'
        ], 200);
    }

    // Gửi OTP qua Zalo zns
    public function sendOtpZalo(Request $request, ZaloZNSService $zaloService)
    {
        $request->validate([
            'channel' => 'required|in:zalo_oa',
            'destination' => ['required', 'regex:/^(0|\+?84)(3|5|7|8|9)[0-9]{8}$/'],
            'phone' => ['required', 'same:destination', 'regex:/^(0|\+?84)(3|5|7|8|9)[0-9]{8}$/'],
            'purpose' => 'required|in:register,link_contact,reset_password',
        ]);
        $phone = $this->normalizePhone($request->phone);
        if ($request->purpose === 'register') {
            $request->validate(['email' => 'required|email']);
            $this->assertRegistrationIdentifiersAvailable($request->email, $request->phone);
        }

        if ($request->purpose === 'reset_password' && !$this->findUserByLogin($request->phone)) {
            return response()->json(['message' => 'Không tìm thấy tài khoản với số điện thoại này'], 404);
        }

        $otp = random_int(100000, 999999);
        if ($request->channel === 'zalo_oa') {
            $res = $zaloService->sendOtp($phone, $otp);

            if (($res['error'] ?? 1) !== 0) {
                return response()->json([
                    'message' => 'Gửi Zalo OTP thất bại',
                ], 500);
            }
        }

        OtpCode::where('channel', 'zalo_oa')
            ->where('destination', $request->phone)
            ->where('purpose', $request->purpose)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        OtpCode::create([
            'channel' => 'zalo_oa',
            'destination' => $request->phone,
            'code_hash' => Hash::make($otp),
            'purpose' => $request->purpose,
            'context' => $request->purpose === 'register' ? [
                'email' => mb_strtolower(trim($request->email)),
                'phone' => $this->canonicalPhone($request->phone),
            ] : null,
            'expires_at' => now()->addMinutes(5),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'message' => 'OTP đã được gửi',
        ]);
    }

    protected function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone);

        if (str_starts_with($phone, '0')) {
            return '84' . substr($phone, 1);
        }

        if (str_starts_with($phone, '84')) {
            return $phone;
        }

        throw new Exception('Số điện thoại không hợp lệ');
    }

    private function canonicalPhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', trim($phone));

        if (str_starts_with($phone, '84')) {
            return '0' . substr($phone, 2);
        }

        return $phone;
    }

    private function assertRegistrationIdentifiersAvailable(string $email, string $phone): void
    {
        $email = mb_strtolower(trim($email));
        $phones = $this->phoneVariants($phone);
        $errors = [];

        if (User::where('email', $email)->exists()
            || UserContact::where('type', 'email')->where('value', $email)->exists()) {
            $errors['email'] = 'Email đã được sử dụng';
        }

        if (User::whereIn('phone', $phones)->exists()
            || UserContact::where('type', 'phone')->whereIn('value', $phones)->exists()) {
            $errors['phone'] = 'Số điện thoại đã được sử dụng';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }


    public function verifyOtp(Request $request)
    {
        $request->validate([
            'channel' => 'required|in:email,zalo_oa',
            'destination' => 'required|string',
            'otp' => 'required|digits:6',
            'password' => 'required|string|min:6|confirmed',
            'purpose' => 'required|in:register,link_contact,reset_password',
        ]);

        $otpRecord = OtpCode::where('channel', $request->channel)
            ->where('destination', $request->destination)
            ->where('purpose', $request->purpose)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if (!$otpRecord || $otpRecord->attempts >= $otpRecord->max_attempts) {
            return response()->json([
                'message' => 'OTP không hợp lệ hoặc đã hết hạn'
            ], 400);
        }

        if (!Hash::check($request->otp, $otpRecord->code_hash)) {
            $otpRecord->increment('attempts');

            return response()->json([
                'message' => 'OTP không hợp lệ hoặc đã hết hạn'
            ], 400);
        }

        if ($request->purpose === 'reset_password') {
            $user = $this->findUserByLogin($request->destination);

            if (!$user) {
                return response()->json(['message' => 'Không tìm thấy tài khoản'], 404);
            }

            DB::transaction(function () use ($user, $request, $otpRecord) {
                $user->update(['password' => $request->password]);
                $user->tokens()->delete();
                $otpRecord->update(['used_at' => now()]);
            });

            return response()->json([
                'message' => 'Đổi mật khẩu thành công',
            ]);
        }

        if ($request->purpose !== 'register') {
            return response()->json(['message' => 'Mục đích OTP chưa được hỗ trợ'], 422);
        }

        $request->validate([
            'email' => 'required|email',
            'phone' => ['required', 'regex:/^(0|\+?84)(3|5|7|8|9)[0-9]{8}$/'],
        ]);

        $email = mb_strtolower(trim($request->email));
        $phone = $this->canonicalPhone($request->phone);

        if (($otpRecord->context['email'] ?? null) !== $email
            || ($otpRecord->context['phone'] ?? null) !== $phone) {
            throw ValidationException::withMessages([
                'otp' => 'Thông tin đăng ký không khớp với yêu cầu OTP',
            ]);
        }

        $user = DB::transaction(function () use ($request, $otpRecord, $email, $phone) {
            $lockedOtp = OtpCode::whereKey($otpRecord->id)->lockForUpdate()->first();

            if (!$lockedOtp || $lockedOtp->used_at || $lockedOtp->expires_at->isPast()) {
                throw ValidationException::withMessages(['otp' => 'OTP không hợp lệ hoặc đã hết hạn']);
            }

            $this->assertRegistrationIdentifiersAvailable($email, $phone);

            $user = User::create([
                'email' => $email,
                'phone' => $phone,
                'password' => $request->password,
                'email_verified_at' => $request->channel === 'email' ? now() : null,
                'phone_verified_at' => $request->channel === 'zalo_oa' ? now() : null,
                'role_id' => 6,
            ]);

            UserContact::create([
                'user_id' => $user->id,
                'type' => 'email',
                'value' => $email,
                'is_primary' => true,
                'verified_at' => $request->channel === 'email' ? now() : null,
            ]);

            UserContact::create([
                'user_id' => $user->id,
                'type' => 'phone',
                'value' => $phone,
                'is_primary' => true,
                'verified_at' => $request->channel === 'zalo_oa' ? now() : null,
            ]);

            UserIdentity::create([
                'user_id' => $user->id,
                'provider' => $request->channel === 'email' ? 'local_email' : 'zalo_oa',
                'provider_user_id' => $request->channel === 'email' ? $email : $phone,
                'is_primary' => true,
                'verified_at' => now(),
            ]);

            $lockedOtp->update(['used_at' => now()]);

            return $user;
        });

        return response()->json([
            'message' => 'Xác thực thành công',
            'user' => $user,
        ]);
    }


    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $username = trim($request->username);
        $password = $request->password;

        $user = $this->findUserByLogin($username);

        if (!$user || !Hash::check($password, $user->password)) {
            return response()->json(['message' => 'Thông tin đăng nhập không chính xác'], 401);
        }

        if (!$user->is_active) {
            return response()->json(['message' => 'Tài khoản đã bị vô hiệu hóa'], 403);
        }

        // Nếu muốn check xác thực email/phone
        if (!$user->email_verified_at && !$user->phone_verified_at) {
            return response()->json(['message' => 'Tài khoản chưa được xác thực'], 403);
        }

        $token = $user->createToken('auth_token')->plainTextToken;
        $device = $this->logDevice($request, $user, $token);
        return response()->json([
            'message' => 'Đăng nhập thành công',
            'user'    => $user,
            'token'   => $token,
            'device_id' => $device->id, 
        ]);
    }

    private function findUserByLogin(string $username): ?User
    {
        if (filter_var($username, FILTER_VALIDATE_EMAIL)) {
            return $this->findUserByVerifiedEmail($username);
        }

        foreach ($this->phoneVariants($username) as $phone) {
            $contact = UserContact::with('user')
                ->where('type', 'phone')
                ->where('value', $phone)
                ->whereNotNull('verified_at')
                ->first();

            if ($contact?->user) {
                return $contact->user;
            }

            $user = User::where('phone', $phone)
                ->whereNotNull('phone_verified_at')
                ->first();

            if ($user) {
                return $user;
            }
        }

        return null;
    }

    private function findUserByVerifiedEmail(string $email): ?User
    {
        $email = mb_strtolower(trim($email));

        $contact = UserContact::with('user')
            ->where('type', 'email')
            ->where('value', $email)
            ->whereNotNull('verified_at')
            ->first();

        return $contact?->user
            ?? User::where('email', $email)->whereNotNull('email_verified_at')->first();
    }

    private function phoneVariants(string $phone): array
    {
        $phone = preg_replace('/\D/', '', trim($phone));

        if (str_starts_with($phone, '84')) {
            $national = '0' . substr($phone, 2);
            return array_values(array_unique([$national, $phone, '+' . $phone]));
        }

        if (str_starts_with($phone, '0')) {
            $international = '84' . substr($phone, 1);
            return array_values(array_unique([$phone, $international, '+' . $international]));
        }

        return [$phone];
    }

    private function logDevice(Request $request, $user, $token)
    {
        $ua = $request->userAgent();
        $agent = new Agent();
        $agent->setUserAgent($ua);

        // Parse thông tin thiết bị
        $deviceName = $agent->device() ?: 'Unknown Device';
        $deviceType = $agent->isDesktop() ? 'Desktop' : ($agent->isTablet() ? 'Tablet' : ($agent->isPhone() ? 'Phone' : 'Other'));

        $platform = $agent->platform() ?: null;
        $browser  = $agent->browser() ?: null;

        $deviceHash = hash('sha256', $request->ip() . '|' . $ua);
        try {
            $location = Location::get($request->ip());
        } catch (\Throwable $e) {
            report($e);
            $location = null;
        }

        $locationCity = is_object($location) ? ($location->cityName ?? null) : null;
        $locationCountry = is_object($location) ? ($location->countryName ?? null) : null;
        return \App\Models\UserDevice::create([
            'user_id'           => $user->id,

            'device_name'       => $deviceName,
            'device_type'       => $deviceType,
            'platform'          => $platform,
            'browser'           => $browser,

            'ip'                => $request->ip(),
            'user_agent'        => $ua,
            'device_hash'       => $deviceHash,

            'logged_in_at'     => now(),
            'last_activity_at' => now(),
            'location_city'    => $locationCity,
            'location_country' => $locationCountry,
            'status'            => 'active',

            'session_id'        => Str::before($token, '|'),
        ]);
    }

}
