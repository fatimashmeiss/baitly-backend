<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\MaintenanceStaff;
use App\Models\Resident;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function sendResetLink(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'role' => 'nullable|string|in:resident,admin,maintenance_staff',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Password reset validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = strtolower(trim($request->email));
        $role = $request->role;

        $accountData = $this->findAccountByEmail($email, $role);

        if (!$accountData) {
            return response()->json([
                'message' => 'If this email exists, a reset link has been sent.',
            ]);
        }

        $plainToken = Str::random(64);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'token' => Hash::make($plainToken),
                'created_at' => now(),
            ]
        );

        $frontendUrl = rtrim(
            env('FRONTEND_URL', 'http://localhost:3000'),
            '/'
        );

        $resetUrl =
            $frontendUrl .
            '/reset-password?email=' . urlencode($email) .
            '&token=' . urlencode($plainToken) .
            '&role=' . urlencode($accountData['role']);

        $subject = 'Reset Your Baitly Password';

        $messageBody =
            "Hello " . $accountData['name'] . ",\n\n" .
            "We received a request to reset your Baitly password.\n\n" .
            "Click the link below to reset your password:\n" .
            $resetUrl . "\n\n" .
            "This link will expire in 60 minutes.\n\n" .
            "If you did not request this, you can ignore this email.\n\n" .
            "Baitly Team";

        try {
            Mail::raw(
                $messageBody,
                function ($message) use (
                    $email,
                    $accountData,
                    $subject
                ) {
                    $message->to(
                        $email,
                        $accountData['name']
                    );

                    $message->subject($subject);
                }
            );
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Reset link was created, but email could not be sent.',
                'error' => $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'message' => 'If this email exists, a reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'token' => 'required|string',
            'role' => 'nullable|string|in:resident,admin,maintenance_staff',
            'password' => 'required|string|min:6|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Password reset validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = strtolower(trim($request->email));
        $token = $request->token;
        $role = $request->role;

        $resetRecord = DB::table('password_reset_tokens')
            ->where('email', $email)
            ->first();

        if (!$resetRecord) {
            return response()->json([
                'message' => 'Invalid or expired reset link.',
            ], 422);
        }

        $createdAt = Carbon::parse($resetRecord->created_at);

        if ($createdAt->addMinutes(60)->isPast()) {
            DB::table('password_reset_tokens')
                ->where('email', $email)
                ->delete();

            return response()->json([
                'message' => 'This reset link has expired. Please request a new one.',
            ], 422);
        }

        if (!Hash::check($token, $resetRecord->token)) {
            return response()->json([
                'message' => 'Invalid or expired reset link.',
            ], 422);
        }

        $accountData = $this->findAccountByEmail($email, $role);

        if (!$accountData) {
            return response()->json([
                'message' => 'Account not found.',
            ], 404);
        }

        $account = $accountData['account'];

        $account->password = Hash::make($request->password);

        if (Schema::hasColumn($accountData['table'], 'api_token')) {
            $account->api_token = null;
        }

        $account->save();

        DB::table('password_reset_tokens')
            ->where('email', $email)
            ->delete();

        return response()->json([
            'message' => 'Password reset successfully. You can now login with your new password.',
        ]);
    }

    private function findAccountByEmail(
        $email,
        $requestedRole = null
    ) {
        $roles = $requestedRole
            ? [$requestedRole]
            : [
                'resident',
                'admin',
                'maintenance_staff',
            ];

        foreach ($roles as $role) {
            if ($role === 'resident') {
                $resident = Resident::where('email', $email)->first();

                if ($resident) {
                    return [
                        'account' => $resident,
                        'role' => 'resident',
                        'table' => 'resident',
                        'name' => $this->getFullName(
                            $resident,
                            'Resident'
                        ),
                    ];
                }
            }

            if ($role === 'admin') {
                $admin = Admin::where('email', $email)->first();

                if ($admin) {
                    return [
                        'account' => $admin,
                        'role' => 'admin',
                        'table' => 'admin',
                        'name' => $this->getFullName(
                            $admin,
                            'Admin'
                        ),
                    ];
                }
            }

            if ($role === 'maintenance_staff') {
                $staff = MaintenanceStaff::where(
                    'email',
                    $email
                )->first();

                if ($staff) {
                    return [
                        'account' => $staff,
                        'role' => 'maintenance_staff',
                        'table' => 'maintenancestaff',
                        'name' => $this->getFullName(
                            $staff,
                            'Maintenance Staff'
                        ),
                    ];
                }
            }
        }

        return null;
    }

    private function getFullName($user, $fallback)
    {
        $name = trim(
            ($user->first_name ?? '') .
            ' ' .
            ($user->last_name ?? '')
        );

        return $name ?: ($user->email ?? $fallback);
    }
}