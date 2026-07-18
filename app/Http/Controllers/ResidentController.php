<?php

namespace App\Http\Controllers;

use App\Models\Resident;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

class ResidentController extends Controller
{
    public function index()
    {
        $query = Resident::with([
            'bookings',
            'reviews',
            'notifications',
        ]);

        /*
         * Normally registered residents remain in the database while waiting
         * for email verification, but they must not appear in Manage Residents.
         *
         * Admin-created residents are stored with email_verified_at = now(),
         * so they appear immediately.
         */
        if (Schema::hasColumn('resident', 'email_verified_at')) {
            $query->whereNotNull('email_verified_at');
        }

        return response()->json($query->get());
    }

    public function show($id)
    {
        $resident = Resident::with([
            'bookings',
            'reviews',
            'notifications',
        ])->find($id);

        if (!$resident) {
            return response()->json([
                'message' => 'Resident not found',
            ], 404);
        }

        return response()->json($resident);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:50',
            'email' => 'required|email|max:100|unique:resident,email',
            'password' => 'required|string|min:6|max:255',
            'phone' => 'nullable|string|max:20',
            'user_type' => 'required|string|in:student,employee',
            'university_name' => 'nullable|string|max:100',
            'major' => 'nullable|string|max:100',
            'company_name' => 'nullable|string|max:100',
            'job_position' => 'nullable|string|max:100',
            'profile_image' => 'nullable|string|max:255',
            'created_by_admin' => 'nullable|boolean',
            'admin_created' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Resident validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $createdByAdmin = $request->boolean('created_by_admin') || $request->boolean('admin_created');
        $plainVerificationToken = $createdByAdmin ? null : Str::random(64);

        $data = [
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => strtolower($request->email),
            'password' => Hash::make($request->password),
            'api_token' => null,
            'phone' => $request->phone,
            'user_type' => $request->user_type,
            'university_name' => $request->user_type === 'student' ? $request->university_name : null,
            'major' => $request->user_type === 'student' ? $request->major : null,
            'company_name' => $request->user_type === 'employee' ? $request->company_name : null,
            'job_position' => $request->user_type === 'employee' ? $request->job_position : null,
            'profile_image' => $request->profile_image,
        ];

        if (Schema::hasColumn('resident', 'email_verified_at')) {
            $data['email_verified_at'] = $createdByAdmin ? now() : null;
        }

        if (Schema::hasColumn('resident', 'email_verification_token')) {
            $data['email_verification_token'] = $createdByAdmin ? null : Hash::make($plainVerificationToken);
        }

        if (Schema::hasColumn('resident', 'email_verification_sent_at')) {
            $data['email_verification_sent_at'] = $createdByAdmin ? null : now();
        }

        if (Schema::hasColumn('resident', 'created_at')) {
            $data['created_at'] = now();
        }

        $resident = Resident::create($data);

        if (!$createdByAdmin) {
            $this->sendVerificationEmail($resident, $plainVerificationToken);
        }

        $message = $createdByAdmin
            ? 'Resident added successfully. This admin-created account is already email verified.'
            : 'Resident registered successfully. Please check your email and verify your account before logging in.';

        return response()->json([
            'message' => $message,
            'data' => $resident->load([
                'bookings',
                'reviews',
                'notifications',
            ]),
        ], 201);
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:100',
            'password' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Login validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $resident = Resident::whereRaw('LOWER(email) = ?', [
            strtolower($request->email),
        ])->first();

        if (!$resident) {
            return response()->json([
                'message' => 'Account not found. Please register first.',
            ], 404);
        }

        if (Schema::hasColumn('resident', 'status')) {
            if (strtolower($resident->status) === 'inactive') {
                return response()->json([
                    'message' => 'Your account is inactive. Please contact the admin.',
                ], 403);
            }
        }

        if (!$this->passwordMatches($request->password, $resident->password)) {
            return response()->json([
                'message' => 'Incorrect password. Please try again.',
            ], 401);
        }

        if (
            Schema::hasColumn('resident', 'email_verified_at') &&
            !$resident->email_verified_at
        ) {
            return response()->json([
                'message' => 'Please verify your email before logging in. Check your inbox or spam folder.',
            ], 403);
        }

        if ($this->passwordNeedsHashing($resident->password)) {
            $resident->password = Hash::make($request->password);
        }

        $apiToken = Str::random(80);
        $resident->api_token = $apiToken;
        $resident->save();

        $residentData = $resident->load([
            'bookings',
            'reviews',
            'notifications',
        ])->toArray();

        $residentData['api_token'] = $apiToken;
        $residentData['user_role'] = 'resident';

        return response()->json([
            'message' => 'Login successful',
            'data' => $residentData,
        ]);
    }

    public function verifyEmail(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Email verification validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $resident = Resident::whereRaw('LOWER(email) = ?', [
            strtolower($request->email),
        ])->first();

        if (!$resident) {
            return response()->json([
                'message' => 'Account not found.',
            ], 404);
        }

        if (
            Schema::hasColumn('resident', 'email_verified_at') &&
            $resident->email_verified_at
        ) {
            return response()->json([
                'message' => 'Email is already verified. You can login now.',
            ]);
        }

        if (!$resident->email_verification_token) {
            return response()->json([
                'message' => 'Verification token is missing. Please request a new verification email.',
            ], 422);
        }

        if (
            Schema::hasColumn('resident', 'email_verification_sent_at') &&
            $resident->email_verification_sent_at
        ) {
            $sentAt = Carbon::parse($resident->email_verification_sent_at);

            if ($sentAt->addHours(24)->isPast()) {
                return response()->json([
                    'message' => 'This verification link has expired. Please request a new verification email.',
                ], 422);
            }
        }

        if (!Hash::check($request->token, $resident->email_verification_token)) {
            return response()->json([
                'message' => 'Invalid verification link.',
            ], 422);
        }

        if (Schema::hasColumn('resident', 'email_verified_at')) {
            $resident->email_verified_at = now();
        }

        if (Schema::hasColumn('resident', 'email_verification_token')) {
            $resident->email_verification_token = null;
        }

        if (Schema::hasColumn('resident', 'email_verification_sent_at')) {
            $resident->email_verification_sent_at = null;
        }

        $resident->save();

        return response()->json([
            'message' => 'Email verified successfully. You can now login.',
        ]);
    }

    public function resendVerification(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Resend verification validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $resident = Resident::whereRaw('LOWER(email) = ?', [
            strtolower($request->email),
        ])->first();

        if (!$resident) {
            return response()->json([
                'message' => 'If this email exists, a verification link has been sent.',
            ]);
        }

        if (
            Schema::hasColumn('resident', 'email_verified_at') &&
            $resident->email_verified_at
        ) {
            return response()->json([
                'message' => 'This email is already verified. You can login now.',
            ]);
        }

        $plainVerificationToken = Str::random(64);

        if (Schema::hasColumn('resident', 'email_verification_token')) {
            $resident->email_verification_token = Hash::make($plainVerificationToken);
        }

        if (Schema::hasColumn('resident', 'email_verification_sent_at')) {
            $resident->email_verification_sent_at = now();
        }

        $resident->save();

        $this->sendVerificationEmail($resident, $plainVerificationToken);

        return response()->json([
            'message' => 'Verification email has been sent. Please check your inbox or spam folder.',
        ]);
    }

    public function logout(Request $request)
    {
        $token = $this->getTokenFromRequest($request);

        if (!$token) {
            return response()->json([
                'message' => 'Token is required',
            ], 401);
        }

        $resident = Resident::where('api_token', $token)->first();

        if (!$resident) {
            return response()->json([
                'message' => 'Invalid token',
            ], 401);
        }

        $resident->api_token = null;
        $resident->save();

        return response()->json([
            'message' => 'Logged out successfully',
        ]);
    }

    public function update(Request $request, $id)
    {
        $resident = Resident::find($id);

        if (!$resident) {
            return response()->json([
                'message' => 'Resident not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'first_name' => 'sometimes|required|string|max:50',
            'last_name' => 'sometimes|required|string|max:50',
            'email' => 'sometimes|required|email|max:100|unique:resident,email,' . $id . ',resident_id',
            'password' => 'nullable|string|min:6|max:255',
            'phone' => 'nullable|string|max:20',
            'user_type' => 'sometimes|required|string|in:student,employee',
            'university_name' => 'nullable|string|max:100',
            'major' => 'nullable|string|max:100',
            'company_name' => 'nullable|string|max:100',
            'job_position' => 'nullable|string|max:100',
            'profile_image' => 'nullable|string|max:255',
            'email_verified_at' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Resident update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->has('first_name')) {
            $resident->first_name = $request->first_name;
        }

        if ($request->has('last_name')) {
            $resident->last_name = $request->last_name;
        }

        if ($request->has('email')) {
            $newEmail = strtolower($request->email);

            if ($newEmail !== strtolower($resident->email)) {
                $resident->email = $newEmail;

                if (Schema::hasColumn('resident', 'email_verified_at')) {
                    $resident->email_verified_at = null;
                }
            }
        }

        if ($request->has('password') && $request->password !== null) {
            $resident->password = Hash::make($request->password);
        }

        if ($request->has('phone')) {
            $resident->phone = $request->phone;
        }

        if ($request->has('user_type')) {
            $resident->user_type = $request->user_type;

            if ($request->user_type === 'student') {
                $resident->company_name = null;
                $resident->job_position = null;
            }

            if ($request->user_type === 'employee') {
                $resident->university_name = null;
                $resident->major = null;
            }
        }

        if ($request->has('university_name')) {
            $resident->university_name = $request->university_name;
        }

        if ($request->has('major')) {
            $resident->major = $request->major;
        }

        if ($request->has('company_name')) {
            $resident->company_name = $request->company_name;
        }

        if ($request->has('job_position')) {
            $resident->job_position = $request->job_position;
        }

        if ($request->has('profile_image')) {
            $resident->profile_image = $request->profile_image;
        }

        if ($request->has('email_verified_at') && Schema::hasColumn('resident', 'email_verified_at')) {
            $resident->email_verified_at = $request->email_verified_at;
        }

        $resident->save();

        return response()->json([
            'message' => 'Resident updated successfully',
            'data' => $resident->load([
                'bookings',
                'reviews',
                'notifications',
            ]),
        ]);
    }

    public function destroy($id)
    {
        $resident = Resident::find($id);

        if (!$resident) {
            return response()->json([
                'message' => 'Resident not found',
            ], 404);
        }

        $resident->delete();

        return response()->json([
            'message' => 'Resident deleted successfully',
        ]);
    }

    private function sendVerificationEmail($resident, $plainVerificationToken)
    {
        $frontendUrl = rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/');

        $verificationUrl =
            $frontendUrl .
            '/verify-email?email=' . urlencode($resident->email) .
            '&token=' . urlencode($plainVerificationToken);

        $subject = 'Verify Your Baitly Email';

        $name = trim(($resident->first_name ?? '') . ' ' . ($resident->last_name ?? ''));

        $messageBody =
            "Hello " . ($name ?: 'Resident') . ",\n\n" .
            "Thank you for registering with Baitly.\n\n" .
            "Please verify your email by clicking the link below:\n" .
            $verificationUrl . "\n\n" .
            "This link will expire in 24 hours.\n\n" .
            "If you did not create this account, you can ignore this email.\n\n" .
            "Baitly Team";

        Mail::raw($messageBody, function ($message) use ($resident, $name, $subject) {
            $message->to($resident->email, $name ?: $resident->email);
            $message->subject($subject);
        });
    }

    private function passwordMatches($plainPassword, $storedPassword)
    {
        if ($plainPassword === $storedPassword) {
            return true;
        }

        try {
            return Hash::check($plainPassword, $storedPassword);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function passwordNeedsHashing($storedPassword)
    {
        try {
            return Hash::needsRehash($storedPassword);
        } catch (\Throwable $e) {
            return true;
        }
    }

    private function getTokenFromRequest(Request $request)
    {
        $header = $request->header('Authorization');

        if ($header && str_starts_with($header, 'Bearer ')) {
            return substr($header, 7);
        }

        return $request->api_token;
    }
}